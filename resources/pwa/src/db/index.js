import Dexie from 'dexie';

/**
 * Local IndexedDB database for Sanidad Bucarelia collector PWA.
 *
 * MIGRATION SAFETY POLICY:
 * - Never call db.delete(), table.clear() on `records`, or drop the `records` store.
 * - For future schema changes, always increment the version number (`db.version(N).stores(...)`)
 *   and keep `records` intact (adding only new indexes/fields or using `.upgrade()`).
 * - Draft and pending records MUST survive every app update and database migration.
 */
export const db = new Dexie('sanidad_bucarelia_pwa');

// Version 1 (initial release - Phase 10)
db.version(1).stores({
    meta: 'key',
    projects: 'uuid, name, synced_at',
    versions: '[project_uuid+version], project_uuid, version',
    images: 'id, project_uuid, version',
    records: 'id, project_uuid, version, status, updated_at',
});

// Version 2 (Phase 11 - Capture): additive indexes only; preserves all existing records.
db.version(2)
    .stores({
        meta: 'key',
        projects: 'uuid, name, synced_at',
        versions: '[project_uuid+version], project_uuid, version',
        images: 'id, project_uuid, version',
        records: 'id, project_uuid, version, user_id, status, captured_at, updated_at',
    })
    .upgrade(async (tx) => {
        await tx
            .table('records')
            .toCollection()
            .modify((record) => {
                if (record.user_id === undefined) record.user_id = null;
                if (record.captured_at === undefined) record.captured_at = record.updated_at || record.created_at || null;
                if (record.gps === undefined) record.gps = null;
                if (record.photos === undefined) record.photos = {};
                if (record.flow_state === undefined) record.flow_state = null;
            });
    });

// Version 3 (Phase 12 - Upload queue): additive upload tracking fields; never deletes records.
db.version(3)
    .stores({
        meta: 'key',
        projects: 'uuid, name, synced_at',
        versions: '[project_uuid+version], project_uuid, version',
        images: 'id, project_uuid, version',
        records: 'id, project_uuid, version, user_id, status, upload_status, captured_at, updated_at',
    })
    .upgrade(async (tx) => {
        await tx
            .table('records')
            .toCollection()
            .modify((record) => {
                if (record.upload_status === undefined) record.upload_status = 'pending';
                if (record.upload_error === undefined) record.upload_error = null;
                if (record.upload_attempts === undefined) record.upload_attempts = 0;
            });
    });

/**
 * Helper for safe meta storage.
 */
export async function getMeta(key, fallback = null) {
    const row = await db.meta.get(key);

    return row ? row.value : fallback;
}

export async function setMeta(key, value) {
    await db.meta.put({
        key,
        value,
        updated_at: new Date().toISOString(),
    });
}

export async function removeMeta(key) {
    await db.meta.delete(key);
}

/**
 * Build deterministic key for cached option images.
 */
export function buildImageKey(projectUuid, version, imageId) {
    return `${projectUuid}:${version}:${imageId}`;
}

/**
 * Count local records belonging to a user (or unassigned legacy) with status === 'pending'.
 */
export async function countPendingRecords(userId = null) {
    const rows = await db.records.where('status').equals('pending').toArray();

    if (userId === null || userId === undefined) {
        return rows.length;
    }

    return rows.filter((r) => r.user_id === null || r.user_id === undefined || Number(r.user_id) === Number(userId)).length;
}

/**
 * Count local draft records (in-progress, interrupted).
 */
export async function countDraftRecords(userId = null) {
    const rows = await db.records.where('status').equals('draft').toArray();

    if (userId === null || userId === undefined) {
        return rows.length;
    }

    return rows.filter((r) => r.user_id === null || r.user_id === undefined || Number(r.user_id) === Number(userId)).length;
}

/**
 * List all pending queue records belonging strictly to the given user (ordered oldest first for FIFO upload).
 */
export async function listPendingRecords(userId = null) {
    const rows = await db.records.where('status').equals('pending').toArray();
    const filtered =
        userId === null || userId === undefined
            ? rows
            : rows.filter((r) => r.user_id === null || r.user_id === undefined || Number(r.user_id) === Number(userId));

    return filtered.sort((a, b) =>
        String(a.captured_at || a.updated_at || '').localeCompare(String(b.captured_at || b.updated_at || ''))
    );
}

/**
 * Update upload state of a queued record without modifying answers or photos.
 */
export async function updateRecordUploadState(id, { upload_status, upload_error = null, incrementAttempts = false } = {}) {
    const existing = await db.records.get(id);
    if (!existing) {
        return;
    }

    await db.records.update(id, {
        upload_status,
        upload_error,
        upload_attempts: incrementAttempts ? (Number(existing.upload_attempts) || 0) + 1 : (Number(existing.upload_attempts) || 0),
        updated_at: new Date().toISOString(),
    });
}

/**
 * List all draft (half-filled) records ordered newest first.
 */
export async function listDraftRecords(userId = null) {
    const rows = await db.records.where('status').equals('draft').toArray();
    const filtered =
        userId === null || userId === undefined
            ? rows
            : rows.filter((r) => r.user_id === null || r.user_id === undefined || Number(r.user_id) === Number(userId));

    return filtered.sort((a, b) =>
        String(b.updated_at || b.created_at || '').localeCompare(String(a.updated_at || a.created_at || ''))
    );
}

/**
 * Get a single record by UUID.
 */
export async function getLocalRecord(id) {
    return db.records.get(id);
}

/**
 * Save or update a local record without touching any other records.
 */
export async function saveLocalRecord(record) {
    const now = new Date().toISOString();

    await db.records.put({
        ...record,
        updated_at: now,
        created_at: record.created_at || now,
    });
}

/**
 * Delete a single local record by UUID (called only after user confirmation).
 */
export async function deleteLocalRecord(id) {
    await db.records.delete(id);
}

/**
 * Get project versions that must be preserved because a draft/pending record references them.
 */
export async function getProtectedVersionKeys() {
    const protectedRecords = await db.records
        .where('status')
        .anyOf(['draft', 'pending'])
        .toArray();

    return new Set(
        protectedRecords.map((record) => `${record.project_uuid}:${record.version}`)
    );
}
