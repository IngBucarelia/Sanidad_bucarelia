<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { db, deleteLocalRecord } from '../db';
import { formatCoordinates, formatGpsBadgeLabel } from '../services/gps';
import { formatBytes } from '../services/storage';

const props = defineProps({
    records: {
        type: Array,
        default: () => [],
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
    processing: {
        type: Boolean,
        default: false,
    },
    progress: {
        type: Object,
        default: () => ({ current: 0, total: 0, uploaded: 0, failed: 0, projectName: '' }),
    },
});

const emit = defineEmits(['close', 'process-queue', 'retry-record', 'deleted']);

const detailDialogRef = ref(null);
const confirmDialogRef = ref(null);

const selectedRecord = ref(null);
const selectedAnswersList = ref([]);
const selectedPhotoUrls = ref([]);
const recordToDelete = ref(null);

const progressPercent = computed(() => {
    if (!props.progress?.total) {
        return 0;
    }

    return Math.min(100, Math.round((props.progress.current / props.progress.total) * 100));
});

const errorCount = computed(() =>
    props.records.filter((r) => r.upload_status === 'error').length
);

function statusLabel(record) {
    if (record.upload_status === 'uploading') return 'Subiendo';
    if (record.upload_status === 'error') return 'Error';
    return 'Pendiente';
}

function statusBadgeClass(record) {
    if (record.upload_status === 'uploading') {
        return 'bg-primary/15 text-primary border border-primary/30';
    }
    if (record.upload_status === 'error') {
        return 'bg-danger/15 text-danger border border-danger/30';
    }
    return 'bg-warning/20 text-text border border-warning/40';
}

function formatDateTime(iso) {
    if (!iso) return '—';

    try {
        return new Intl.DateTimeFormat('es-CO', {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: 'America/Bogota',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

function countAnswers(record) {
    if (!record?.answers || typeof record.answers !== 'object') return 0;

    return Object.keys(record.answers).length;
}

function countPhotos(record) {
    if (!record?.photos || typeof record.photos !== 'object') return 0;

    return Object.values(record.photos).reduce(
        (total, list) => total + (Array.isArray(list) ? list.length : 0),
        0
    );
}

function revokeSelectedPhotos() {
    for (const item of selectedPhotoUrls.value) {
        URL.revokeObjectURL(item.url);
    }
    selectedPhotoUrls.value = [];
}

async function openDetail(record) {
    revokeSelectedPhotos();
    selectedRecord.value = record;

    let screensById = {};
    try {
        const versionRow = await db.versions.get([record.project_uuid, Number(record.version)]);
        const screens = Array.isArray(versionRow?.definition?.screens)
            ? versionRow.definition.screens
            : [];
        screensById = Object.fromEntries(screens.map((s) => [String(s.id), s]));
    } catch {
        screensById = {};
    }

    const answerEntries = [];
    for (const [screenId, rawValue] of Object.entries(record.answers || {})) {
        const screen = screensById[String(screenId)];
        if (screen?.type === 'photo') {
            continue;
        }

        const label = screen?.title || `Pantalla #${screenId}`;
        let displayValue = rawValue;

        if (screen?.type === 'list_with_quantities') {
            const optionMap = new Map((Array.isArray(screen.options) ? screen.options : []).map((opt) => [String(opt.key), opt.label]));
            const quantityMap = rawValue && typeof rawValue === 'object' && !Array.isArray(rawValue) ? rawValue : {};
            const parts = [];
            const seen = new Set();

            for (const [key, optLabel] of optionMap.entries()) {
                if (Object.prototype.hasOwnProperty.call(quantityMap, key)) {
                    const quantity = Number(quantityMap[key]);
                    if (Number.isInteger(quantity) && quantity > 0) {
                        parts.push(`${optLabel || key}: ${quantity}`);
                    }
                    seen.add(key);
                }
            }

            for (const [key, rawQuantity] of Object.entries(quantityMap)) {
                if (seen.has(key)) continue;
                const quantity = Number(rawQuantity);
                if (Number.isInteger(quantity) && quantity > 0) {
                    parts.push(`${key}: ${quantity}`);
                }
            }

            displayValue = parts.length > 0 ? parts.join(', ') : '—';
        } else if (screen?.type === 'single_choice_with_number') {
            const optionMap = new Map((Array.isArray(screen.options) ? screen.options : []).map((opt) => [String(opt.key), opt.label]));
            const answer = rawValue && typeof rawValue === 'object' && !Array.isArray(rawValue) ? rawValue : {};
            const optionKey = String(answer.option || '');
            const optionLabel = optionMap.get(optionKey) || optionKey;
            const numericValue = answer.value;

            displayValue = optionKey && numericValue !== null && numericValue !== undefined && String(numericValue).trim() !== ''
                ? `${optionLabel}: ${numericValue}`
                : '—';
        } else if (screen?.options && Array.isArray(screen.options)) {
            const optionMap = new Map(screen.options.map((opt) => [String(opt.key), opt.label]));
            if (Array.isArray(rawValue)) {
                displayValue = rawValue.map((v) => optionMap.get(String(v)) || v).join(', ');
            } else {
                displayValue = optionMap.get(String(rawValue)) || rawValue;
            }
        }

        answerEntries.push({
            screenId,
            label,
            value: displayValue === '' || displayValue === null || displayValue === undefined ? '—' : String(displayValue),
        });
    }
    selectedAnswersList.value = answerEntries;

    const photoItems = [];
    for (const [screenId, list] of Object.entries(record.photos || {})) {
        if (!Array.isArray(list)) continue;
        const screen = screensById[String(screenId)];
        for (const photo of list) {
            if (photo?.blob) {
                photoItems.push({
                    id: photo.id,
                    label: screen?.title || 'Foto',
                    size: photo.size || 0,
                    url: URL.createObjectURL(photo.blob),
                });
            }
        }
    }
    selectedPhotoUrls.value = photoItems;

    if (detailDialogRef.value && !detailDialogRef.value.open) {
        detailDialogRef.value.showModal();
    }
}

function closeDetail() {
    if (detailDialogRef.value?.open) {
        detailDialogRef.value.close();
    }
}

function onDetailClose() {
    revokeSelectedPhotos();
    if (detailDialogRef.value) {
        detailDialogRef.value.returnValue = '';
    }
}

function askDelete(record) {
    recordToDelete.value = record;
    if (confirmDialogRef.value && !confirmDialogRef.value.open) {
        confirmDialogRef.value.showModal();
    }
}

async function confirmDelete() {
    const target = recordToDelete.value;
    if (!target) {
        return;
    }

    await deleteLocalRecord(target.id);
    recordToDelete.value = null;

    if (confirmDialogRef.value?.open) {
        confirmDialogRef.value.close();
    }

    if (selectedRecord.value?.id === target.id && detailDialogRef.value?.open) {
        detailDialogRef.value.close();
    }

    emit('deleted', target.id);
}

function onConfirmClose() {
    if (confirmDialogRef.value) {
        confirmDialogRef.value.returnValue = '';
    }
}

onBeforeUnmount(() => {
    revokeSelectedPhotos();
});
</script>

<template>
    <div class="mx-auto w-full max-w-4xl space-y-4">
        <!-- Queue header & process button -->
        <section class="rounded-3xl border-2 border-border bg-surface p-5 shadow-soft-sm sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-primary">
                        Subida de registros
                    </p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-text">
                        Cola ({{ records.length }})
                    </h1>
                    <p class="mt-0.5 text-sm text-text/65">
                        {{
                            !isOnline
                                ? 'Sin conexión. Conéctate a internet para procesar la cola.'
                                : records.length === 0
                                  ? 'No hay registros pendientes por subir.'
                                  : errorCount > 0
                                    ? `${errorCount} registro(s) con error. Puedes reintentar o procesar toda la cola.`
                                    : 'La subida inicia solo cuando pulsas «Procesar cola».'
                        }}
                    </p>
                </div>

                <button
                    type="button"
                    :disabled="!isOnline || processing || records.length === 0"
                    class="inline-flex min-h-[52px] shrink-0 items-center justify-center gap-2 rounded-2xl bg-primary px-6 py-3 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:cursor-not-allowed disabled:bg-border disabled:text-text/50"
                    @click="emit('process-queue')"
                >
                    <svg
                        v-if="processing"
                        class="h-4 w-4 animate-spin"
                        viewBox="0 0 24 24"
                        fill="none"
                        aria-hidden="true"
                    >
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                    </svg>
                    <span>{{ processing ? 'Procesando...' : 'Procesar cola' }}</span>
                </button>
            </div>

            <!-- Live progress bar while processing -->
            <div v-if="processing && progress.total > 0" class="mt-4 rounded-2xl border border-primary/25 bg-primary/5 p-4">
                <div class="flex items-center justify-between gap-2 text-xs font-bold text-primary">
                    <span class="truncate">
                        Subiendo {{ progress.current }} de {{ progress.total }}: {{ progress.projectName }}
                    </span>
                    <span>{{ progressPercent }}%</span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-border">
                    <div
                        class="h-full rounded-full bg-primary transition-[width] duration-300"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
            </div>
        </section>

        <!-- Empty state -->
        <div
            v-if="records.length === 0"
            class="rounded-3xl border-2 border-dashed border-border bg-surface p-8 text-center shadow-soft-sm"
        >
            <p class="text-base font-bold text-text">Tu cola está al día</p>
            <p class="mt-1 text-sm text-text/65">
                Los registros que completes se mostrarán aquí listos para subir.
            </p>
            <button
                type="button"
                class="mt-5 min-h-[46px] rounded-2xl border-2 border-border bg-surface px-5 py-2 text-sm font-bold text-text hover:bg-background"
                @click="emit('close')"
            >
                Ir a proyectos
            </button>
        </div>

        <!-- Queue items -->
        <div v-else class="space-y-3">
            <article
                v-for="record in records"
                :key="record.id"
                class="rounded-3xl border-2 bg-surface p-5 shadow-soft-sm"
                :class="record.upload_status === 'error' ? 'border-danger/40' : 'border-border'"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-text">
                                {{ record.project_name || 'Proyecto' }}
                            </h2>
                            <span class="rounded-full border border-border bg-background px-2.5 py-0.5 text-[11px] font-bold text-primary">
                                v{{ record.version }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                :class="statusBadgeClass(record)"
                            >
                                <span
                                    v-if="record.upload_status === 'uploading'"
                                    class="h-2 w-2 rounded-full bg-primary animate-pulse"
                                    aria-hidden="true"
                                />
                                {{ statusLabel(record) }}
                            </span>
                        </div>

                        <p class="mt-1.5 text-xs font-medium text-text/70">
                            Fecha: <strong class="text-text">{{ formatDateTime(record.captured_at || record.updated_at) }}</strong>
                        </p>
                        <p v-if="record.worker_document" class="mt-0.5 text-xs font-medium text-text/70">
                            Trabajador: <strong class="text-text">{{ record.worker_name }}</strong>
                            · {{ record.worker_document }}
                        </p>
                        <p v-else class="mt-0.5 text-xs font-semibold text-warning">
                            Registro anterior, conservado para revisión manual
                        </p>
                        <p class="mt-0.5 text-xs text-text/55">
                            {{ countAnswers(record) }} respuesta(s) · {{ countPhotos(record) }} foto(s) · {{ formatGpsBadgeLabel(record.gps) }}
                        </p>

                        <div
                            v-if="record.upload_status === 'error' && record.upload_error"
                            role="alert"
                            class="mt-3 rounded-2xl border border-danger/30 bg-danger/10 px-3.5 py-2.5 text-xs font-semibold text-danger"
                        >
                            Motivo: {{ record.upload_error }}
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap gap-2">
                        <button
                            v-if="record.upload_status === 'error'"
                            type="button"
                            :disabled="!isOnline || processing"
                            class="min-h-[44px] rounded-2xl bg-primary px-4 py-2 text-sm font-bold text-white transition hover:bg-primary-light disabled:cursor-not-allowed disabled:opacity-50"
                            @click="emit('retry-record', record)"
                        >
                            Reintentar
                        </button>
                        <button
                            type="button"
                            :disabled="record.upload_status === 'uploading'"
                            class="min-h-[44px] rounded-2xl border-2 border-primary bg-surface px-4 py-2 text-sm font-bold text-primary transition hover:bg-background disabled:opacity-50"
                            @click="openDetail(record)"
                        >
                            Ver
                        </button>
                        <button
                            type="button"
                            :disabled="record.upload_status === 'uploading' || processing"
                            class="min-h-[44px] rounded-2xl border-2 border-danger/30 bg-danger/10 px-4 py-2 text-sm font-bold text-danger transition hover:bg-danger/20 disabled:opacity-50"
                            @click="askDelete(record)"
                        >
                            Eliminar
                        </button>
                    </div>
                </div>
            </article>
        </div>

        <!-- Detail dialog -->
        <dialog
            ref="detailDialogRef"
            aria-labelledby="queue-detail-title"
            class="m-auto max-h-[88dvh] w-[min(94vw,34rem)] overflow-y-auto rounded-3xl border-2 border-border bg-surface p-0 text-text shadow-soft"
            @close="onDetailClose"
        >
            <div v-if="selectedRecord" class="p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h1 id="queue-detail-title" class="text-xl font-bold text-text">
                            {{ selectedRecord.project_name || 'Detalle del registro' }}
                        </h1>
                        <p class="mt-0.5 text-xs font-medium text-text/60">
                            Versión v{{ selectedRecord.version }} · {{ formatDateTime(selectedRecord.captured_at) }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-surface text-text/70 hover:bg-background"
                        aria-label="Cerrar detalle"
                        @click="closeDetail"
                    >
                        ✕
                    </button>
                </div>

                <dl class="mt-4 space-y-1.5 rounded-2xl border border-border bg-background/60 p-3.5 text-xs">
                    <div class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">UUID:</dt>
                        <dd class="truncate font-mono font-bold text-text">{{ selectedRecord.id }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">Estado:</dt>
                        <dd class="font-bold text-text">{{ statusLabel(selectedRecord) }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">Trabajador:</dt>
                        <dd class="text-right font-bold text-text">
                            {{ selectedRecord.worker_name || 'Registro anterior' }}
                            <span v-if="selectedRecord.worker_document"> · {{ selectedRecord.worker_document }}</span>
                        </dd>
                    </div>
                    <div v-if="selectedRecord.device_uuid" class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">Dispositivo:</dt>
                        <dd class="font-mono font-bold text-text">{{ selectedRecord.device_uuid.slice(0, 8) }}…</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">GPS:</dt>
                        <dd class="font-bold text-text">{{ formatGpsBadgeLabel(selectedRecord.gps) }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="font-semibold text-text/60">Coordenadas:</dt>
                        <dd class="font-mono font-bold text-text">{{ formatCoordinates(selectedRecord.gps) }}</dd>
                    </div>
                </dl>

                <div class="mt-5 space-y-3">
                    <h2 class="text-sm font-bold uppercase tracking-[0.12em] text-text/60">Respuestas</h2>
                    <p v-if="selectedAnswersList.length === 0" class="text-sm text-text/60">
                        Sin respuestas registradas.
                    </p>
                    <div
                        v-for="entry in selectedAnswersList"
                        :key="entry.screenId"
                        class="rounded-2xl border border-border bg-surface p-3.5"
                    >
                        <p class="text-xs font-semibold text-text/60">{{ entry.label }}</p>
                        <p class="mt-1 text-sm font-bold text-text">{{ entry.value }}</p>
                    </div>
                </div>

                <div v-if="selectedPhotoUrls.length > 0" class="mt-5 space-y-3">
                    <h2 class="text-sm font-bold uppercase tracking-[0.12em] text-text/60">Fotos</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <figure
                            v-for="photo in selectedPhotoUrls"
                            :key="photo.id"
                            class="overflow-hidden rounded-2xl border border-border bg-background/40"
                        >
                            <img :src="photo.url" :alt="photo.label" class="h-32 w-full object-cover" />
                            <figcaption class="px-2.5 py-1.5 text-[11px] font-semibold text-text/70">
                                {{ formatBytes(photo.size) }}
                            </figcaption>
                        </figure>
                    </div>
                </div>

                <div class="mt-6 flex gap-3">
                    <button
                        type="button"
                        class="min-h-[48px] rounded-2xl border-2 border-danger/30 bg-danger/10 px-4 py-2.5 text-sm font-bold text-danger"
                        @click="askDelete(selectedRecord)"
                    >
                        Eliminar
                    </button>
                    <form method="dialog" class="flex-1">
                        <button
                            type="submit"
                            autofocus
                            class="min-h-[48px] w-full rounded-2xl bg-primary px-4 py-2.5 text-sm font-bold text-white"
                        >
                            Cerrar
                        </button>
                    </form>
                </div>
            </div>
        </dialog>

        <!-- Delete confirmation dialog -->
        <dialog
            ref="confirmDialogRef"
            aria-labelledby="queue-confirm-delete-title"
            class="m-auto w-[min(92vw,24rem)] rounded-3xl border-2 border-border bg-surface p-6 text-text shadow-soft"
            @close="onConfirmClose"
        >
            <h1 id="queue-confirm-delete-title" class="text-lg font-bold text-text">
                ¿Eliminar este registro de la cola?
            </h1>
            <p class="mt-2 text-sm text-text/75">
                Esta acción borrará permanentemente el registro local de
                <strong>{{ recordToDelete?.project_name || 'este proyecto' }}</strong>.
            </p>

            <div class="mt-6 flex gap-3">
                <form method="dialog" class="flex-1">
                    <button
                        type="submit"
                        autofocus
                        class="min-h-[48px] w-full rounded-2xl border-2 border-border bg-surface px-4 py-2.5 text-sm font-bold text-text hover:bg-background"
                    >
                        Cancelar
                    </button>
                </form>

                <button
                    type="button"
                    class="min-h-[48px] flex-1 rounded-2xl bg-danger px-4 py-2.5 text-sm font-bold text-white hover:opacity-90"
                    @click="confirmDelete"
                >
                    Eliminar
                </button>
            </div>
        </dialog>
    </div>
</template>
