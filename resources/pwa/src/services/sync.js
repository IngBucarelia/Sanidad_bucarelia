import { db, buildImageKey, getProtectedVersionKeys, saveConnection, setMeta } from '../db';
import {
    fetchAssignedProjects,
    fetchPublishedProject,
    fetchProtectedImageBlob,
    fetchWorkers,
} from './api';

/**
 * Collect all unique option images referenced in a published form definition.
 */
function extractImagesFromDefinition(definition) {
    const seen = new Map();
    const screens = Array.isArray(definition?.screens) ? definition.screens : [];

    for (const screen of screens) {
        const options = Array.isArray(screen?.options) ? screen.options : [];

        for (const option of options) {
            if (option?.image_id !== undefined && option?.image_id !== null && option?.image_url) {
                const imageId = String(option.image_id);

                if (!seen.has(imageId)) {
                    seen.set(imageId, {
                        image_id: Number(option.image_id),
                        image_url: option.image_url,
                    });
                }
            }
        }
    }

    return Array.from(seen.values());
}

/**
 * Synchronize assigned projects, their latest published versions (including frozen lists),
 * and all referenced images into IndexedDB.
 *
 * SAFETY GUARANTEE:
 * - Never clears or modifies `records` (draft or pending).
 * - Never deletes old `versions` or `images` still referenced by draft/pending records.
 */
export async function syncAllProjects(connections, { force = false, onProgress = null } = {}) {
    const report = (message, current = 0, total = 0) => {
        if (typeof onProgress === 'function') {
            onProgress({ message, current, total });
        }
    };

    report('Consultando proyectos conectados...', 0, 1);

    const remoteProjectsByUuid = new Map();
    const errors = [];
    const connectionList = Array.isArray(connections) ? connections : [];
    let hasInstallationScope = false;

    for (const connection of connectionList) {
        if (!connection?.token || !connection?.project_uuid) {
            continue;
        }

        try {
            const result = await fetchAssignedProjects(connection.token);
            const projects = result.projects;
            hasInstallationScope = hasInstallationScope || result.installationScoped;

            for (const project of projects) {
                remoteProjectsByUuid.set(project.uuid, {
                    ...project,
                    _connection: connection,
                });
            }
        } catch (error) {
            errors.push({
                projectUuid: connection.project_uuid,
                message: error?.message || 'No se pudo sincronizar este proyecto.',
                status: Number(error?.status || 0),
            });
        }
    }

    const remoteProjects = Array.from(remoteProjectsByUuid.values());
    const protectedVersionKeys = await getProtectedVersionKeys();
    const now = new Date().toISOString();

    let updatedCount = 0;
    let imagesDownloaded = 0;
    let imagesFailed = 0;

    const existingProjects = await db.projects.toArray();
    const existingByUuid = new Map(existingProjects.map((project) => [project.uuid, project]));
    const remoteUuids = new Set(remoteProjects.map((project) => project.uuid));
    if (!hasInstallationScope) {
        for (const error of errors) {
            remoteUuids.add(error.projectUuid);
        }
    }

    const total = remoteProjects.length;

    for (let i = 0; i < total; i += 1) {
        const remote = remoteProjects[i];
        const token = remote._connection.token;
        const existing = existingByUuid.get(remote.uuid);
        const publishedVersion =
            remote.published_version !== null && remote.published_version !== undefined
                ? Number(remote.published_version)
                : null;

        report(`Revisando «${remote.name}»...`, i + 1, total);

        let syncedVersion = existing?.synced_version ?? null;
        let syncedAt = existing?.synced_at ?? null;
        let imageCount = existing?.image_count ?? 0;

        if (publishedVersion !== null) {
            const cachedVersion = await db.versions.get([remote.uuid, publishedVersion]);
            const needsVersionDownload = force || !cachedVersion || syncedVersion !== publishedVersion;

            let definition = cachedVersion?.definition ?? null;

            if (needsVersionDownload) {
                report(`Descargando formulario de «${remote.name}» (v${publishedVersion})...`, i + 1, total);
                const publishedData = await fetchPublishedProject(token, remote.uuid);

                if (publishedData?.definition) {
                    definition = publishedData.definition;

                    await db.versions.put({
                        project_uuid: remote.uuid,
                        version: Number(publishedData.version),
                        published_at: publishedData.published_at || now,
                        definition,
                        synced_at: now,
                    });

                    syncedVersion = Number(publishedData.version);
                    syncedAt = now;
                    updatedCount += 1;
                }
            }

            if (definition) {
                const referencedImages = extractImagesFromDefinition(definition);
                imageCount = referencedImages.length;

                for (const img of referencedImages) {
                    const imageKey = buildImageKey(remote.uuid, publishedVersion, img.image_id);
                    const cachedImage = await db.images.get(imageKey);

                    if (!cachedImage || force) {
                        report(`Descargando imágenes de «${remote.name}»...`, i + 1, total);

                        try {
                            const blob = await fetchProtectedImageBlob(token, img.image_url);

                            await db.images.put({
                                id: imageKey,
                                project_uuid: remote.uuid,
                                version: publishedVersion,
                                image_id: img.image_id,
                                image_url: img.image_url,
                                mime_type: blob.type || 'image/jpeg',
                                blob,
                                size: blob.size || 0,
                                synced_at: now,
                            });

                            imagesDownloaded += 1;
                        } catch {
                            imagesFailed += 1;
                        }
                    }
                }
            }
        }

        await db.projects.put({
            uuid: remote.uuid,
            name: remote.name,
            description: remote.description || '',
            role: remote.role || '',
            published_version: publishedVersion,
            synced_version: syncedVersion,
            image_count: imageCount,
            synced_at: syncedAt,
            assigned: true,
            device_uuid: remote._connection.device_uuid,
            device_name: remote._connection.device_name,
        });

        try {
            const workers = await fetchWorkers(token, remote.uuid);
            await db.transaction('rw', db.workers, async () => {
                await db.workers.where('project_uuid').equals(remote.uuid).delete();
                await db.workers.bulkPut(
                    workers.map((worker) => ({
                        project_uuid: remote.uuid,
                        document_number: String(worker.document_number || ''),
                        name: String(worker.name || ''),
                        synced_at: now,
                    }))
                );
            });
        } catch (error) {
            errors.push({
                projectUuid: remote.uuid,
                message: error?.message || 'No se pudo actualizar el catálogo de trabajadores.',
                status: Number(error?.status || 0),
            });
        }

        await saveConnection({
            project_uuid: remote.uuid,
            project_name: remote.name,
            token,
            device_uuid: remote._connection.device_uuid,
            device_name: remote._connection.device_name,
            activated_at: remote._connection.activated_at,
        });
    }

    // Mark projects that are no longer assigned (without deleting if they have pending records)
    for (const oldProject of existingProjects) {
        if (!remoteUuids.has(oldProject.uuid)) {
            const hasProtected = Array.from(protectedVersionKeys).some((key) =>
                key.startsWith(`${oldProject.uuid}:`)
            );

            if (hasProtected) {
                await db.projects.update(oldProject.uuid, { assigned: false });
            } else {
                await db.projects.delete(oldProject.uuid);
                await db.versions.where('project_uuid').equals(oldProject.uuid).delete();
                await db.images.where('project_uuid').equals(oldProject.uuid).delete();
                await db.workers.where('project_uuid').equals(oldProject.uuid).delete();
                await db.connections.delete(oldProject.uuid);
            }
        }
    }

    await setMeta('last_updated_at', now);

    return {
        updatedCount,
        totalProjects: remoteProjects.length,
        imagesDownloaded,
        imagesFailed,
        lastUpdatedAt: now,
        errors,
    };
}

/**
 * Load locally stored projects enriched with cached image & pending record counts.
 */
export async function loadLocalProjects() {
    const projects = await db.projects.orderBy('name').toArray();
    const pendingRecords = await db.records.where('status').anyOf(['draft', 'pending']).toArray();

    const pendingByProject = new Map();

    for (const record of pendingRecords) {
        pendingByProject.set(
            record.project_uuid,
            (pendingByProject.get(record.project_uuid) || 0) + 1
        );
    }

    const enriched = [];

    for (const project of projects) {
        let cachedImages = 0;

        if (project.synced_version !== null && project.synced_version !== undefined) {
            cachedImages = await db.images
                .where({ project_uuid: project.uuid, version: project.synced_version })
                .count();
        }

        enriched.push({
            ...project,
            cached_images: cachedImages,
            pending_records: pendingByProject.get(project.uuid) || 0,
            offline_ready:
                project.assigned !== false
                && project.synced_version !== null
                && project.synced_version !== undefined,
        });
    }

    return enriched;
}

/**
 * Load a project's stored published definition and build a Map of image_id -> Blob.
 */
export async function loadProjectVersionWithImages(projectUuid, version) {
    const versionRow = await db.versions.get([projectUuid, Number(version)]);

    if (!versionRow) {
        return null;
    }

    const imageRows = await db.images
        .where({ project_uuid: projectUuid, version: Number(version) })
        .toArray();

    const imageBlobs = new Map();

    for (const row of imageRows) {
        if (row.blob) {
            imageBlobs.set(Number(row.image_id), row.blob);
        }
    }

    return {
        ...versionRow,
        imageBlobs,
    };
}
