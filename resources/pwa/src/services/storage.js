import { setMeta } from '../db';

/**
 * Request persistent storage so the browser does not evict IndexedDB data
 * (downloaded forms, images, and pending records) under storage pressure.
 */
export async function requestPersistentStorage() {
    if (typeof navigator === 'undefined' || !navigator.storage) {
        return {
            supported: false,
            persisted: false,
            usageBytes: null,
            quotaBytes: null,
        };
    }

    let persisted = false;

    try {
        if (typeof navigator.storage.persisted === 'function') {
            persisted = await navigator.storage.persisted();
        }

        if (!persisted && typeof navigator.storage.persist === 'function') {
            persisted = await navigator.storage.persist();
        }

        await setMeta('persistent_storage_granted', persisted);
    } catch {
        persisted = false;
    }

    let usageBytes = null;
    let quotaBytes = null;

    try {
        if (typeof navigator.storage.estimate === 'function') {
            const estimate = await navigator.storage.estimate();
            usageBytes = typeof estimate.usage === 'number' ? estimate.usage : null;
            quotaBytes = typeof estimate.quota === 'number' ? estimate.quota : null;
        }
    } catch {
        // Ignore estimate errors on restricted browsers
    }

    return {
        supported: true,
        persisted,
        usageBytes,
        quotaBytes,
    };
}

export function formatBytes(bytes) {
    if (bytes === null || bytes === undefined || !Number.isFinite(bytes)) {
        return '—';
    }

    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    if (bytes < 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;

    return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
}
