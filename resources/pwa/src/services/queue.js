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
 * Process a single queued record strictly belonging to the current user.
 * Deletes it from IndexedDB ONLY after the server confirms both the record
 * and ALL its photos were saved.
 */
export async function uploadSingleQueuedRecord(token, userId, record, { onStateChange = null } = {}) {
    if (record.user_id !== null && record.user_id !== undefined && Number(record.user_id) !== Number(userId)) {
        return {
            status: 'skipped',
            error: 'Este registro pertenece a otro usuario.',
            authExpired: false,
        };
    }

    await updateRecordUploadState(record.id, {
        upload_status: 'uploading',
        upload_error: null,
        incrementAttempts: true,
    });
    onStateChange?.();

    try {
        const { data, expectedPhotosCount } = await uploadRecordWithPhotos(token, record);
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
            authExpired: false,
        };
    } catch (error) {
        const isAuthExpired = error instanceof ApiError && error.status === 401;
        const message = isAuthExpired
            ? 'Tu sesión venció. Inicia sesión nuevamente para subir este registro.'
            : extractReadableError(error);

        await updateRecordUploadState(record.id, {
            upload_status: 'error',
            upload_error: message,
        });
        onStateChange?.();

        return {
            status: 'error',
            error: message,
            authExpired: isAuthExpired,
        };
    }
}

/**
 * Process the authenticated user's queue record by record.
 * - One error does NOT stop the remaining records.
 * - If the session expired (401), stops cleanly and keeps the entire queue intact.
 */
export async function processUploadQueue(token, userId, { onProgress = null, onStateChange = null } = {}) {
    const queue = await listPendingRecords(userId);
    const total = queue.length;

    let uploaded = 0;
    let failed = 0;
    let authExpired = false;

    for (let index = 0; index < total; index += 1) {
        const record = queue[index];

        onProgress?.({
            current: index + 1,
            total,
            uploaded,
            failed,
            projectName: record.project_name || 'Registro',
        });

        const result = await uploadSingleQueuedRecord(token, userId, record, { onStateChange });

        if (result.authExpired) {
            authExpired = true;
            failed += 1;
            break;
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
        authExpired,
    };
}
