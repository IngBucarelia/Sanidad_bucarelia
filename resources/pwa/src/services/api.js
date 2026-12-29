import { pwaConfig } from './config';

export class ApiError extends Error {
    constructor(message, { status = 0, errors = null, retryAfter = null } = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
        this.retryAfter = retryAfter;
    }
}

function buildUrl(path) {
    const cleanBase = pwaConfig.apiBase.replace(/\/+$/, '');
    const cleanPath = path.startsWith('/') ? path : `/${path}`;

    return `${cleanBase}${cleanPath}`;
}

const requestVersionHeader = {
    'X-App-Version': typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '1.0.0',
};

async function parseErrorResponse(response) {
    const retryAfter = response.headers.get('Retry-After');
    let payload = null;

    try {
        payload = await response.json();
    } catch {
        payload = null;
    }

    if (response.status === 429) {
        const wait = retryAfter ? ` Intenta nuevamente en ${retryAfter} segundos.` : '';

        return new ApiError(`Demasiados intentos.${wait}`, {
            status: 429,
            retryAfter,
        });
    }

    const message =
        payload?.message ||
        (response.status === 401
            ? 'Este celular no está activado. Conecta el proyecto nuevamente.'
            : response.status === 403
              ? 'Este celular fue desactivado. El registro permanece en la cola local.'
              : response.status === 404
                ? 'El recurso solicitado no está disponible.'
                : 'No se pudo completar la solicitud.');

    return new ApiError(message, {
        status: response.status,
        errors: payload?.errors || null,
        retryAfter,
    });
}

async function requestJson(path, { method = 'GET', token = null, body = null } = {}) {
    const headers = {
        Accept: 'application/json',
        ...requestVersionHeader,
    };

    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }

    if (body !== null) {
        headers['Content-Type'] = 'application/json';
    }

    let response;

    try {
        response = await fetch(buildUrl(path), {
            method,
            headers,
            body: body !== null ? JSON.stringify(body) : undefined,
            cache: 'no-store',
        });
    } catch {
        throw new ApiError('Sin conexión con el servidor. Verifica tu acceso a internet.', { status: 0 });
    }

    if (!response.ok) {
        throw await parseErrorResponse(response);
    }

    try {
        return await response.json();
    } catch {
        return null;
    }
}

export function detectDeviceName() {
    if (typeof navigator === 'undefined') {
        return 'Navegador móvil';
    }

    const ua = navigator.userAgent || '';

    if (/iPhone/i.test(ua)) return 'PWA iPhone';
    if (/iPad/i.test(ua)) return 'PWA iPad';
    if (/Android/i.test(ua)) return 'PWA Android';

    return 'PWA Escritorio';
}

export async function activateDevice({ code, installationId, deviceName }) {
    return requestJson('/device-activations', {
        method: 'POST',
        body: {
            code: String(code || '').trim(),
            installation_id: installationId,
            device_name: deviceName || detectDeviceName(),
            app_version: requestVersionHeader['X-App-Version'],
        },
    });
}

export async function fetchCurrentDevice(token) {
    return (await requestJson('/device', { token }))?.data || null;
}

export async function fetchAssignedProjects(token) {
    const payload = await requestJson('/device/projects', { token });

    return {
        projects: Array.isArray(payload?.data) ? payload.data : [],
        installationScoped: payload?.meta?.scope === 'installation',
    };
}

export async function fetchPublishedProject(token, projectUuid) {
    const payload = await requestJson(`/device/projects/${encodeURIComponent(projectUuid)}/published`, { token });

    return payload?.data || null;
}

/**
 * Download a published option image using the Bearer token.
 */
export async function fetchProtectedImageBlob(token, imageUrl) {
    let response;

    try {
        response = await fetch(imageUrl, {
            method: 'GET',
            headers: {
                Authorization: `Bearer ${token}`,
                Accept: 'image/*,*/*',
                ...requestVersionHeader,
            },
            cache: 'no-store',
        });
    } catch {
        throw new ApiError('Sin conexión para descargar una imagen.', { status: 0 });
    }

    if (!response.ok) {
        throw await parseErrorResponse(response);
    }

    return response.blob();
}

/**
 * Upload a single captured record with all its compressed photos using multipart/form-data.
 * The server is idempotent by UUID and validates against the exact form version captured.
 */
export async function uploadRecordWithPhotos(token, record) {
    const formData = new FormData();
    formData.append('uuid', String(record.id));
    formData.append('project_uuid', String(record.project_uuid));
    formData.append('version', String(record.version));
    formData.append('answers', JSON.stringify(record.answers || {}));
    formData.append('worker_document', String(record.worker_document || ''));
    formData.append('worker_name', String(record.worker_name || ''));
    formData.append('app_version', String(record.app_version || requestVersionHeader['X-App-Version']));
    formData.append('flow_path', JSON.stringify(Array.isArray(record.flow_path) ? record.flow_path : []));

    if (record.gps) {
        formData.append('gps', JSON.stringify(record.gps));
    }

    if (record.captured_at) {
        formData.append('captured_at', String(record.captured_at));
    }

    const photosMeta = [];
    let fileIndex = 0;

    for (const [screenId, items] of Object.entries(record.photos || {})) {
        if (!Array.isArray(items)) {
            continue;
        }

        for (const photo of items) {
            if (!photo?.blob) {
                continue;
            }

            const fileKey = `photo_${fileIndex}`;
            const ext = photo.mime_type === 'image/png' ? 'png' : 'jpg';
            formData.append(fileKey, photo.blob, `${photo.id}.${ext}`);

            photosMeta.push({
                uuid: photo.id,
                screen_id: Number(screenId),
                width: photo.width ?? null,
                height: photo.height ?? null,
                captured_at: photo.captured_at ?? null,
                file_key: fileKey,
            });

            fileIndex += 1;
        }
    }

    formData.append('photos_meta', JSON.stringify(photosMeta));

    let response;

    try {
        response = await fetch(buildUrl('/device/records'), {
            method: 'POST',
            headers: {
                Authorization: `Bearer ${token}`,
                Accept: 'application/json',
                ...requestVersionHeader,
            },
            body: formData,
            cache: 'no-store',
        });
    } catch {
        throw new ApiError('Sin conexión con el servidor. El registro permanece en la cola.', { status: 0 });
    }

    if (!response.ok) {
        throw await parseErrorResponse(response);
    }

    const payload = await response.json();

    return {
        data: payload?.data || null,
        expectedPhotosCount: photosMeta.length,
    };
}

export async function fetchWorkers(token, projectUuid) {
    const path = projectUuid
        ? `/device/projects/${encodeURIComponent(projectUuid)}/workers`
        : '/device/workers';
    const payload = await requestJson(path, { token });

    return Array.isArray(payload?.data) ? payload.data : [];
}

