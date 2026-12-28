import {
    deleteLocalRecord,
    listPendingRecords,
    setMeta,
    updateRecordUploadState,
} from '../db';
import { ApiError, uploadRecordWithPhotos } from './api';

function extractReadableError(error) {
    if (error instanceof ApiError) {
        if (error.errors && typeof error.errors === 'object') {
            const firstFieldErrors = Object.values(error.errors).find(
                (list) => Array.isArray(list) && list.length > 0
            );
            if (firstFieldErrors) {
                return firstFieldErrors[0];
            }
        }

        return error.message;
    }

    return error?.message || 'Error inesperado al subir el registro.';
}

/**
 * Process a single queued record with the connection for its project.
 * Deletes it from IndexedDB ONLY after the server confirms both the record
 * and ALL its photos were saved.
 */
export async function uploadSingleQueuedRecord(connection, record, { onStateChange = null } = {}) {
    if (!record.worker_document || !record.worker_name) {
        const message = 'Este registro es anterior a la activación por celular. Se conserva localmente para revisión manual.';
        await updateRecordUploadState(record.id, { upload_status: 'error', upload_error: message });
        onStateChange?.();

        return { status: 'error', error: message, accessRevoked: false };
    }

    if (!connection?.token || connection.project_uuid !== record.project_uuid) {
        const message = 'Conecta nuevamente este celular al proyecto para subir el registro. La cola se conserva.';
        await updateRecordUploadState(record.id, { upload_status: 'error', upload_error: message });
        onStateChange?.();

        return { status: 'error', error: message, accessRevoked: false };
    }

    await updateRecordUploadState(record.id, {
        upload_status: 'uploading',
        upload_error: null,
        incrementAttempts: true,
    });
    onStateChange?.();

    try {
        const { data, expectedPhotosCount } = await uploadRecordWithPhotos(connection.token, record);
        const confirmedStatus = data?.status === 'created' || data?.status === 'already_exists';
        const savedPhotosCount = Number(data?.saved_photos_count ?? -1);
        const serverExpected = Number(data?.expected_photos_count ?? expectedPhotosCount);

        if (!confirmedStatus || savedPhotosCount < serverExpected || savedPhotosCount < expectedPhotosCount) {
            throw new Error(
                `El servidor no confirmó todas las fotos (${Math.max(0, savedPhotosCount)}/${expectedPhotosCount}).`
            );
        }

        // Delete locally ONLY after full server confirmation of record + all photos
        await deleteLocalRecord(record.id);

        if (data?.synced_at) {
            await setMeta('last_synced_at', data.synced_at);
        }

        onStateChange?.();

        return {
            status: 'uploaded',
            error: null,
            accessRevoked: false,
        };
    } catch (error) {
        const isAccessRevoked = error instanceof ApiError && (error.status === 401 || error.status === 403);
        const message = isAccessRevoked
            ? 'Este celular fue desactivado o perdió su activación. La cola local se conserva.'
            : extractReadableError(error);

        await updateRecordUploadState(record.id, {
            upload_status: 'error',
            upload_error: message,
        });
        onStateChange?.();

        return {
            status: 'error',
            error: message,
            accessRevoked: isAccessRevoked,
        };
    }
}

/**
 * Process the phone queue record by record.
 * - One error does NOT stop the remaining records.
 * - Revoked devices keep every affected record locally.
 */
export async function processUploadQueue(connections, { onProgress = null, onStateChange = null } = {}) {
    const queue = await listPendingRecords();
    const total = queue.length;
    const connectionByProject = new Map(
        (Array.isArray(connections) ? connections : []).map((connection) => [connection.project_uuid, connection])
    );

    let uploaded = 0;
    let failed = 0;
    let accessRevoked = false;

    for (let index = 0; index < total; index += 1) {
        const record = queue[index];

        onProgress?.({
            current: index + 1,
            total,
            uploaded,
            failed,
            projectName: record.project_name || 'Registro',
        });

        const result = await uploadSingleQueuedRecord(connectionByProject.get(record.project_uuid), record, {
            onStateChange,
        });

        if (result.accessRevoked) {
            accessRevoked = true;
            failed += 1;
            continue;
        }

        if (result.status === 'uploaded') {
            uploaded += 1;
        } else if (result.status === 'error') {
            failed += 1;
        }
    }

    return {
        total,
        uploaded,
        failed,
        accessRevoked,
    };
}
