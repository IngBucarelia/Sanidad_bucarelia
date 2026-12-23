/**
 * Compress captured photos client-side before storing them as Blobs in IndexedDB.
 * Targets readable field evidence with small footprint suitable for offline storage
 * and future slow mobile uploads.
 */

const DEFAULT_MAX_DIMENSION = 1280;
const DEFAULT_QUALITY = 0.72;
const FALLBACK_QUALITY = 0.55;
const TARGET_MAX_BYTES = 600 * 1024; // 600 KB

async function loadImageSource(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            const bitmap = await createImageBitmap(file, {
                imageOrientation: 'from-image',
            });

            return {
                source: bitmap,
                width: bitmap.width,
                height: bitmap.height,
                cleanup: () => bitmap.close(),
            };
        } catch {
            // Fallback to HTMLImageElement below
        }
    }

    const objectUrl = URL.createObjectURL(file);

    try {
        const img = await new Promise((resolve, reject) => {
            const element = new Image();
            element.onload = () => resolve(element);
            element.onerror = () => reject(new Error('No se pudo leer la imagen seleccionada.'));
            element.src = objectUrl;
        });

        return {
            source: img,
            width: img.naturalWidth || img.width,
            height: img.naturalHeight || img.height,
            cleanup: () => URL.revokeObjectURL(objectUrl),
        };
    } catch (error) {
        URL.revokeObjectURL(objectUrl);
        throw error;
    }
}

function canvasToJpegBlob(canvas, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) => {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(new Error('No se pudo comprimir la foto.'));
                }
            },
            'image/jpeg',
            quality
        );
    });
}

function computeScaledSize(width, height, maxDimension) {
    if (width <= maxDimension && height <= maxDimension) {
        return { width, height };
    }

    const ratio = width >= height ? maxDimension / width : maxDimension / height;

    return {
        width: Math.max(1, Math.round(width * ratio)),
        height: Math.max(1, Math.round(height * ratio)),
    };
}

export async function compressPhotoFile(
    file,
    { maxDimension = DEFAULT_MAX_DIMENSION, quality = DEFAULT_QUALITY } = {}
) {
    if (!file || !file.type?.startsWith('image/')) {
        throw new Error('Selecciona un archivo de imagen válido.');
    }

    const originalSize = file.size || 0;
    const loaded = await loadImageSource(file);

    try {
        const target = computeScaledSize(loaded.width, loaded.height, maxDimension);
        const canvas = document.createElement('canvas');
        canvas.width = target.width;
        canvas.height = target.height;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error('Tu navegador no permite procesar imágenes.');
        }

        // White background for transparent PNGs converted to JPEG
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, target.width, target.height);
        ctx.drawImage(loaded.source, 0, 0, target.width, target.height);

        let blob = await canvasToJpegBlob(canvas, quality);

        if (blob.size > TARGET_MAX_BYTES && quality > FALLBACK_QUALITY) {
            blob = await canvasToJpegBlob(canvas, FALLBACK_QUALITY);
        }

        const photoId =
            typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
                ? crypto.randomUUID()
                : `photo-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

        return {
            id: photoId,
            mime_type: blob.type || 'image/jpeg',
            width: target.width,
            height: target.height,
            size: blob.size,
            original_size: originalSize,
            blob,
            captured_at: new Date().toISOString(),
        };
    } finally {
        loaded.cleanup();
    }
}
