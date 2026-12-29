<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import QrScanner from 'qr-scanner';
import { getMeta, setMeta } from '../db';
import { activateDevice, ApiError } from '../services/api';
import AppBrandIcon from './AppBrandIcon.vue';

const props = defineProps({
    appName: {
        type: String,
        default: 'Sanidad Bucarelia',
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
    isIos: {
        type: Boolean,
        default: false,
    },
    isInstalled: {
        type: Boolean,
        default: false,
    },
    isSecureContext: {
        type: Boolean,
        default: true,
    },
    initialCode: {
        type: String,
        default: '',
    },
    canCancel: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['activated', 'install', 'cancel']);

const code = ref(String(props.initialCode || '').toUpperCase());
const deviceName = ref('');
const loading = ref(false);
const scanning = ref(false);
const errorMessage = ref('');
const fieldErrors = ref({});
const videoRef = ref(null);
const qrFileRef = ref(null);
let scanner = null;

function normalizeCode(value) {
    return String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);
}

function codeFromQr(raw) {
    const value = String(raw || '').trim();

    try {
        const url = new URL(value);
        return normalizeCode(url.searchParams.get('activation') || '');
    } catch {
        return /^[A-Z0-9]{6,12}$/i.test(value) ? normalizeCode(value) : '';
    }
}

function createUuid() {
    if (typeof crypto !== 'undefined') {
        if (typeof crypto.randomUUID === 'function') {
            return crypto.randomUUID();
        }

        if (typeof crypto.getRandomValues === 'function') {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;
            const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

            return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
        }
    }

    const randomHex = (length) =>
        Array.from({ length }, () => Math.floor(Math.random() * 16).toString(16)).join('');

    return `${randomHex(8)}-${randomHex(4)}-4${randomHex(3)}-${(
        8 + Math.floor(Math.random() * 4)
    ).toString(16)}${randomHex(3)}-${randomHex(12)}`;
}

async function ensureInstallationId() {
    let installationId = await getMeta('device_installation_id', null);
    const validUuid =
        typeof installationId === 'string'
        && /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(
            installationId
        );

    if (!validUuid) {
        installationId = createUuid();
        await setMeta('device_installation_id', installationId);
    }

    return installationId;
}

async function submit() {
    errorMessage.value = '';
    fieldErrors.value = {};
    code.value = normalizeCode(code.value);

    if (props.isIos && !props.isInstalled) {
        errorMessage.value = 'En iPhone, instala primero la app y activa el celular desde la app instalada.';
        return;
    }

    if (!props.isOnline) {
        errorMessage.value = 'Necesitas conexión a internet para activar el celular.';
        return;
    }

    if (code.value.length < 6) {
        errorMessage.value = 'Escribe el código completo que aparece en el panel.';
        return;
    }

    const cleanDeviceName = deviceName.value.trim();
    if (cleanDeviceName.length < 2) {
        errorMessage.value = 'Escribe un nombre para reconocer este celular.';
        fieldErrors.value = { device_name: ['Escribe el nombre que tendrá este celular.'] };
        return;
    }

    loading.value = true;

    try {
        const installationId = await ensureInstallationId();
        const payload = await activateDevice({
            code: code.value,
            installationId,
            deviceName: cleanDeviceName,
        });
        await setMeta('device_name', cleanDeviceName);

        emit('activated', {
            project_uuid: payload?.project?.uuid,
            project_name: payload?.project?.name,
            token: payload?.token,
            device_uuid: payload?.device?.uuid,
            device_name: payload?.device?.name,
            activated_at: payload?.device?.activated_at,
        });
    } catch (error) {
        errorMessage.value =
            error instanceof ApiError
                ? error.message
                : 'No se pudo activar el celular. Intenta nuevamente.';
        fieldErrors.value = error?.errors || {};
    } finally {
        loading.value = false;
    }
}

async function startScanner() {
    errorMessage.value = '';

    if (props.isIos && !props.isInstalled) {
        emit('install');
        return;
    }

    if (!props.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        errorMessage.value =
            'La cámara del navegador necesita una conexión HTTPS. Puedes elegir una foto del QR o escribir el código.';
        return;
    }

    try {
        scanning.value = true;
        await nextTick();

        if (!scanner) {
            scanner = new QrScanner(
                videoRef.value,
                (result) => {
                    code.value = codeFromQr(result?.data || result);
                    stopScanner();
                    if (!code.value) {
                        errorMessage.value = 'El QR no contiene un código de activación válido.';
                    }
                },
                {
                    preferredCamera: 'environment',
                    highlightScanRegion: true,
                    highlightCodeOutline: true,
                    returnDetailedScanResult: true,
                }
            );
        }

        await scanner.start();
    } catch (error) {
        scanning.value = false;
        errorMessage.value = scannerErrorMessage(error);
    }
}

function scannerErrorMessage(error) {
    if (!window.isSecureContext || error?.name === 'SecurityError') {
        return 'La cámara solo funciona al abrir la app mediante HTTPS. Puedes elegir una foto del QR o escribir el código.';
    }

    if (error?.name === 'NotAllowedError' || error?.name === 'PermissionDeniedError') {
        return 'El navegador bloqueó el permiso de cámara. Habilítalo en la configuración del sitio o usa una foto del QR.';
    }

    if (error?.name === 'NotFoundError' || error?.name === 'DevicesNotFoundError') {
        return 'El navegador no encontró una cámara disponible. Puedes elegir una foto del QR o escribir el código.';
    }

    if (error?.name === 'NotReadableError' || error?.name === 'TrackStartError') {
        return 'La cámara está ocupada por otra aplicación. Ciérrala e intenta nuevamente, o usa una foto del QR.';
    }

    return 'No se pudo abrir la cámara. Puedes elegir una foto del QR o escribir el código manualmente.';
}

async function scanQrImage(event) {
    const file = event?.target?.files?.[0];

    if (!file) {
        return;
    }

    errorMessage.value = '';

    try {
        const result = await QrScanner.scanImage(file, { returnDetailedScanResult: true });
        code.value = codeFromQr(result?.data || result);

        if (!code.value) {
            errorMessage.value = 'La imagen no contiene un código de activación válido.';
            return;
        }

        await submit();
    } catch {
        errorMessage.value = 'No se encontró un QR válido en esa imagen. Intenta con otra foto.';
    } finally {
        if (qrFileRef.value) {
            qrFileRef.value.value = '';
        }
    }
}

function openQrImagePicker() {
    qrFileRef.value?.click();
}

function stopScanner() {
    scanner?.stop();
    scanning.value = false;
}

onMounted(async () => {
    if (props.initialCode) {
        code.value = normalizeCode(props.initialCode);
    }

    deviceName.value = String(await getMeta('device_name', '')).trim();
});

onBeforeUnmount(() => {
    scanner?.destroy();
});
</script>

<template>
    <div class="mx-auto flex w-full max-w-md flex-col justify-center">
        <div class="overflow-hidden rounded-3xl border-2 border-border bg-surface shadow-soft">
            <div class="bg-linear-to-br from-sidebar via-primary to-primary-light px-6 py-7 text-white">
                <AppBrandIcon :app-name="appName" dark />
                <h1 class="mt-5 text-2xl font-bold tracking-tight">Conectar celular</h1>
                <p class="mt-1.5 text-sm text-white/75">
                    Escanea el QR o escribe el código que aparece en el proyecto.
                </p>
            </div>

            <div class="space-y-4 p-6">
                <button
                    v-if="canCancel"
                    type="button"
                    class="text-xs font-bold text-primary underline"
                    @click="emit('cancel')"
                >
                    Volver a los proyectos
                </button>
                <div
                    v-if="!isInstalled"
                    role="status"
                    class="rounded-2xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-text"
                >
                    Instala primero la aplicación para abrirla desde el icono del celular.
                    <span v-if="isIos" class="block text-xs text-text/65">
                        En iPhone, debes completar este paso antes de activar el proyecto.
                    </span>
                    <button type="button" class="mt-2 font-bold text-primary underline" @click="emit('install')">
                        Instalar aplicación
                    </button>
                </div>

                <div v-show="scanning" class="overflow-hidden rounded-2xl bg-black">
                    <video ref="videoRef" class="aspect-square w-full object-cover" playsinline muted />
                    <button
                        type="button"
                        class="w-full bg-surface px-4 py-3 text-sm font-bold text-primary"
                        @click="stopScanner"
                    >
                        Cancelar escaneo
                    </button>
                </div>

                <button
                    v-if="!scanning"
                    type="button"
                    class="min-h-[52px] w-full rounded-2xl border-2 border-primary bg-primary/5 px-4 py-3 text-sm font-bold text-primary transition hover:bg-primary/10 disabled:opacity-50"
                    :disabled="!isOnline || loading"
                    @click="startScanner"
                >
                    Escanear QR
                </button>

                <input
                    ref="qrFileRef"
                    type="file"
                    accept="image/*"
                    capture="environment"
                    class="hidden"
                    @change="scanQrImage"
                />
                <button
                    v-if="!scanning"
                    type="button"
                    class="min-h-[48px] w-full rounded-2xl border border-primary/30 bg-surface px-4 py-2.5 text-sm font-semibold text-primary transition hover:border-primary/60 hover:bg-primary/5 disabled:opacity-50"
                    :disabled="!isOnline || loading"
                    @click="openQrImagePicker"
                >
                    Tomar o elegir foto del QR
                </button>

                <div class="relative flex items-center gap-3 py-1 text-xs font-semibold text-text/40">
                    <span class="h-px flex-1 bg-border" />
                    o escribe el código
                    <span class="h-px flex-1 bg-border" />
                </div>

                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-2xl border border-danger/25 bg-danger/10 px-4 py-3 text-sm font-medium text-danger"
                >
                    {{ errorMessage }}
                </div>

                <form class="space-y-4" @submit.prevent="submit">
                    <div>
                        <label for="device-name" class="mb-1.5 block text-sm font-semibold text-text">
                            Nombre de este celular
                        </label>
                        <input
                            id="device-name"
                            v-model="deviceName"
                            type="text"
                            autocomplete="off"
                            maxlength="120"
                            required
                            placeholder="Ej.: Celular de Juan"
                            class="w-full rounded-2xl border border-border bg-background/40 px-4 py-3 text-base font-semibold text-text placeholder:text-text/35 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        <p class="mt-1.5 text-xs leading-relaxed text-text/60">
                            Usa el nombre de la persona o una identificación fácil de reconocer en el panel.
                        </p>
                        <p v-if="fieldErrors.device_name?.[0]" class="mt-1.5 text-xs font-medium text-danger">
                            {{ fieldErrors.device_name[0] }}
                        </p>
                    </div>

                    <div>
                        <label for="activation-code" class="mb-1.5 block text-sm font-semibold text-text">
                            Código de activación
                        </label>
                        <input
                            id="activation-code"
                            :value="code"
                            type="text"
                            inputmode="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            maxlength="12"
                            required
                            class="w-full rounded-2xl border border-border bg-background/40 px-4 py-3 text-center font-mono text-lg font-bold uppercase tracking-[0.18em] text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            @input="code = normalizeCode($event.target.value)"
                        />
                        <p v-if="fieldErrors.code?.[0]" class="mt-1.5 text-xs font-medium text-danger">
                            {{ fieldErrors.code[0] }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="loading || !isOnline"
                        class="min-h-[52px] w-full rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-white shadow-soft-sm transition hover:bg-primary-light disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ loading ? 'Activando...' : 'Activar este proyecto' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
