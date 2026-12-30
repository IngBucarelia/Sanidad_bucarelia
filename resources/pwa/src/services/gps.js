export const GPS_GOOD_ACCURACY_METERS = 50;

export function createInitialGpsState() {
    return {
        status: 'idle', // 'idle' | 'searching' | 'ready' | 'low_accuracy' | 'error' | 'unavailable'
        latitude: null,
        longitude: null,
        accuracy: null,
        captured_at: null,
        flag: 'missing', // 'ok' | 'low_accuracy' | 'missing'
        error_message: '',
    };
}

/**
 * Start watching the device GPS location when a collector begins a record.
 * Keeps the most accurate reading received during capture.
 *
 * Returns a stop() function to clean up the watch cleanly.
 */
export function startGpsWatcher({ onUpdate, existingReading = null } = {}) {
    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
        const unavailableState = {
            ...createInitialGpsState(),
            status: 'unavailable',
            flag: 'missing',
            error_message: 'Este dispositivo no permite obtener ubicación GPS.',
        };
        onUpdate?.(unavailableState);
        return () => {};
    }

    let bestAccuracy =
        existingReading && typeof existingReading.accuracy === 'number'
            ? existingReading.accuracy
            : Infinity;

    const currentBest = existingReading?.latitude != null
        ? { ...existingReading }
        : createInitialGpsState();

    onUpdate?.({
        ...currentBest,
        status: currentBest.latitude != null ? currentBest.status : 'searching',
        error_message: '',
    });

    const handleSuccess = (position) => {
        const coords = position?.coords;
        if (!coords) {
            return;
        }

        const accuracy = Number.isFinite(coords.accuracy) ? Math.round(coords.accuracy) : null;
        const shouldReplace =
            currentBest.latitude === null ||
            (accuracy !== null && accuracy <= bestAccuracy) ||
            (accuracy !== null && bestAccuracy === Infinity);

        if (!shouldReplace) {
            return;
        }

        if (accuracy !== null) {
            bestAccuracy = accuracy;
        }

        const isGood = accuracy !== null && accuracy <= GPS_GOOD_ACCURACY_METERS;

        currentBest.latitude = Number(coords.latitude.toFixed(7));
        currentBest.longitude = Number(coords.longitude.toFixed(7));
        currentBest.accuracy = accuracy;
        currentBest.captured_at = new Date(position.timestamp || Date.now()).toISOString();
        currentBest.flag = isGood ? 'ok' : 'low_accuracy';
        currentBest.status = isGood ? 'ready' : 'low_accuracy';
        currentBest.error_message = '';

        onUpdate?.({ ...currentBest });
    };

    const handleError = (error) => {
        // Keep a previously obtained reading if one exists, only updating error context if none.
        if (currentBest.latitude !== null) {
            return;
        }

        let message = 'No se pudo obtener la ubicación GPS.';

        if (error?.code === 1) {
            message = 'Permiso de ubicación denegado. Activa el GPS y permite el acceso.';
        } else if (error?.code === 2) {
            message = 'Ubicación no disponible en este momento. Verifica la señal GPS.';
        } else if (error?.code === 3) {
            message = 'Se agotó el tiempo buscando señal GPS.';
        }

        currentBest.status = 'error';
        currentBest.flag = 'missing';
        currentBest.error_message = message;

        onUpdate?.({ ...currentBest });
    };

    const watchId = navigator.geolocation.watchPosition(handleSuccess, handleError, {
        enableHighAccuracy: true,
        timeout: 20000,
        maximumAge: 0,
    });

    return () => {
        try {
            navigator.geolocation.clearWatch(watchId);
        } catch {
            // Ignore cleanup errors
        }
    };
}

export function formatCoordinates(gps) {
    if (!gps || gps.latitude === null || gps.latitude === undefined || gps.longitude === null || gps.longitude === undefined) {
        return 'Sin coordenadas';
    }

    return `${Number(gps.latitude).toFixed(6)}, ${Number(gps.longitude).toFixed(6)}`;
}

export function formatGpsBadgeLabel(gps) {
    if (
        !gps
        || gps.flag === 'missing'
        || gps.latitude === null
        || gps.latitude === undefined
        || gps.latitude === ''
        || gps.longitude === null
        || gps.longitude === undefined
        || gps.longitude === ''
        || !Number.isFinite(Number(gps.latitude))
        || !Number.isFinite(Number(gps.longitude))
    ) {
        return 'GPS inactivo';
    }

    return 'GPS activo';
}
