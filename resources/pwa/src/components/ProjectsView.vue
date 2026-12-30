<script setup>
import { computed, ref } from 'vue';
import { deleteLocalRecord } from '../db';
import { formatBytes } from '../services/storage';

const props = defineProps({
    worker: {
        type: Object,
        default: null,
    },
    projects: {
        type: Array,
        default: () => [],
    },
    drafts: {
        type: Array,
        default: () => [],
    },
    syncing: {
        type: Boolean,
        default: false,
    },
    syncMessage: {
        type: String,
        default: '',
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
    pendingTotal: {
        type: Number,
        default: 0,
    },
    storageInfo: {
        type: Object,
        default: () => ({ supported: false, persisted: false, usageBytes: null, quotaBytes: null }),
    },
});

const emit = defineEmits([
    'open-project',
    'resume-draft',
    'open-pending',
    'draft-deleted',
    'sync',
    'connect-project',
    'change-worker',
]);

const discardDialogRef = ref(null);
const draftToDiscard = ref(null);

const storageLabel = computed(() => {
    if (!props.storageInfo?.supported) {
        return 'No disponible';
    }

    return props.storageInfo.persisted ? 'Protegido' : 'Estándar';
});

const storageUsageText = computed(() => {
    if (props.storageInfo?.usageBytes === null || props.storageInfo?.usageBytes === undefined) {
        return '';
    }

    return `${formatBytes(props.storageInfo.usageBytes)} usados`;
});

function formatRole(role) {
    const map = {
        admin: 'Administrador',
        editor: 'Editor',
        collector: 'Recolector',
        viewer: 'Consulta',
    };

    return map[role] || role || 'Asignado';
}

function formatDateTime(iso) {
    if (!iso) return '';

    try {
        return new Intl.DateTimeFormat('es-CO', {
            dateStyle: 'short',
            timeStyle: 'short',
            timeZone: 'America/Bogota',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

function askDiscardDraft(draft) {
    draftToDiscard.value = draft;
    if (discardDialogRef.value && !discardDialogRef.value.open) {
        discardDialogRef.value.showModal();
    }
}

async function confirmDiscardDraft() {
    const target = draftToDiscard.value;
    if (!target) return;

    await deleteLocalRecord(target.id);
    draftToDiscard.value = null;

    if (discardDialogRef.value?.open) {
        discardDialogRef.value.close();
    }

    emit('draft-deleted');
}

function onDiscardClose() {
    if (discardDialogRef.value) {
        discardDialogRef.value.returnValue = '';
    }
}
</script>

<template>
    <div class="mx-auto w-full max-w-4xl space-y-5">
        <!-- Welcome & device status card -->
        <section class="rounded-3xl border-2 border-border bg-surface p-5 shadow-soft-sm sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-primary">
                        Panel de campo
                    </p>
                    <h1 class="mt-1 truncate text-xl font-bold tracking-tight text-text sm:text-2xl">
                        {{ worker?.name || 'Trabajador' }}
                    </h1>
                    <p class="mt-0.5 truncate text-sm text-text/65">
                        Cédula {{ worker?.document_number || '' }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 self-start sm:self-center">
                    <button
                        type="button"
                        class="inline-flex min-h-[42px] items-center justify-center rounded-full border-2 border-border bg-background/60 px-4 py-2 text-xs font-bold text-text/85 transition hover:bg-background"
                        @click="emit('change-worker')"
                    >
                        Cambiar trabajador
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-[42px] items-center justify-center rounded-full bg-primary px-4 py-2 text-xs font-bold text-white transition hover:bg-primary-light"
                        @click="emit('connect-project')"
                    >
                        Conectar proyecto
                    </button>
                </div>
            </div>

            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                <!-- Prominent clickable pending records counter -->
                <button
                    type="button"
                    class="rounded-2xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                    :class="
                        pendingTotal > 0
                            ? 'border-primary bg-primary/10 hover:bg-primary/15'
                            : 'border-border bg-background/50 hover:bg-background'
                    "
                    @click="emit('open-pending')"
                >
                    <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-text/65">
                        Registros pendientes
                    </p>
                    <p class="mt-1 flex items-center justify-between text-xl font-bold text-primary">
                        <span>{{ pendingTotal }}</span>
                        <span class="text-xs font-bold underline">Ver cola</span>
                    </p>
                    <p class="mt-0.5 text-xs text-text/60">
                        Guardados en el teléfono
                    </p>
                </button>

                <div class="rounded-2xl border-2 border-border bg-background/50 p-4">
                    <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-text/65">
                        Proyectos guardados
                    </p>
                    <p class="mt-1 text-xl font-bold text-text">
                        {{ projects.filter((p) => p.offline_ready).length }} / {{ projects.length }}
                    </p>
                    <p class="mt-0.5 text-xs text-text/60">
                        Disponibles sin conexión
                    </p>
                </div>

                <div class="rounded-2xl border-2 border-border bg-background/50 p-4">
                    <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-text/65">
                        Almacenamiento
                    </p>
                    <p class="mt-1 flex items-center gap-2 text-base font-bold text-text">
                        <span
                            class="h-2.5 w-2.5 rounded-full"
                            :class="storageInfo.persisted ? 'bg-primary-light' : 'bg-warning'"
                            aria-hidden="true"
                        />
                        <span>{{ storageLabel }}</span>
                    </p>
                    <p v-if="storageUsageText" class="mt-0.5 text-xs text-text/60">
                        {{ storageUsageText }}
                    </p>
                </div>
            </div>

            <div
                v-if="syncing"
                role="status"
                aria-live="polite"
                class="mt-4 flex items-center gap-3 rounded-2xl border-2 border-primary/25 bg-primary/5 px-4 py-3 text-sm font-semibold text-primary"
            >
                <svg class="h-4 w-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                </svg>
                <span>{{ syncMessage || 'Actualizando proyectos y formularios...' }}</span>
            </div>
        </section>

        <!-- Half-filled drafts (preserved if app closes) -->
        <section v-if="drafts.length > 0" class="space-y-3">
            <h2 class="px-1 text-base font-bold tracking-tight text-text">
                Registros a medias
            </h2>

            <div class="space-y-2.5">
                <article
                    v-for="draft in drafts"
                    :key="draft.id"
                    class="flex flex-col gap-3 rounded-3xl border-2 border-warning bg-warning/10 p-4 shadow-soft-sm sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="truncate text-base font-bold text-text">
                            {{ draft.project_name || 'Registro sin terminar' }}
                        </p>
                        <p class="mt-0.5 text-xs font-medium text-text/70">
                            Versión v{{ draft.version }} · Guardado {{ formatDateTime(draft.updated_at) }}
                        </p>
                        <p v-if="draft.worker_document" class="mt-0.5 text-xs font-medium text-text/60">
                            Trabajador: {{ draft.worker_name }} · {{ draft.worker_document }}
                        </p>
                    </div>

                    <div class="flex shrink-0 gap-2">
                        <button
                            type="button"
                            class="min-h-[46px] flex-1 rounded-2xl bg-primary px-4 py-2 text-sm font-bold text-white shadow-soft-sm transition hover:bg-primary-light sm:flex-initial"
                            @click="emit('resume-draft', draft)"
                        >
                            Continuar registro
                        </button>
                        <button
                            type="button"
                            class="min-h-[46px] rounded-2xl border-2 border-danger/30 bg-surface px-3.5 py-2 text-xs font-bold text-danger transition hover:bg-danger/10"
                            @click="askDiscardDraft(draft)"
                        >
                            Descartar
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- Projects list -->
        <section class="space-y-3">
            <div class="flex items-center justify-between gap-3 px-1">
                <h2 class="text-base font-bold tracking-tight text-text">
                    Proyectos conectados
                </h2>

                <button
                    v-if="isOnline"
                    type="button"
                    :disabled="syncing"
                    class="text-xs font-bold text-primary transition hover:text-primary-light disabled:opacity-50"
                    @click="emit('sync')"
                >
                    Sincronizar ahora
                </button>
            </div>

            <div
                v-if="projects.length === 0"
                class="rounded-3xl border-2 border-dashed border-border bg-surface p-8 text-center shadow-soft-sm"
            >
                <p class="text-sm font-bold text-text">
                    No hay proyectos conectados descargados todavía.
                </p>
                <p class="mt-1 text-xs text-text/65">
                    {{
                        isOnline
                            ? 'Pulsa «Actualizar app» para sincronizar los proyectos conectados.'
                            : 'Conéctate a internet para descargar los proyectos conectados por primera vez.'
                    }}
                </p>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2">
                <article
                    v-for="project in projects"
                    :key="project.uuid"
                    class="flex flex-col justify-between rounded-3xl border-2 border-border bg-surface p-5 shadow-soft-sm transition hover:border-primary/50"
                >
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="truncate text-lg font-bold text-text">
                                    {{ project.name }}
                                </h3>
                                <p class="mt-0.5 text-xs font-semibold text-text/60">
                                    {{ formatRole(project.role) }}
                                </p>
                            </div>

                            <span
                                class="inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-[11px] font-bold"
                                :class="
                                    project.offline_ready
                                        ? 'bg-accent/50 text-sidebar'
                                        : 'bg-warning/20 text-text'
                                "
                            >
                                {{
                                    project.assigned === false
                                        ? 'Acceso retirado'
                                        : project.offline_ready
                                          ? 'Sin conexión'
                                          : 'Sin publicar'
                                }}
                            </span>
                        </div>

                        <p
                            v-if="project.description"
                            class="mt-3 line-clamp-2 text-sm leading-relaxed text-text/75"
                        >
                            {{ project.description }}
                        </p>

                        <dl class="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-text/70">
                            <div class="flex items-center gap-1.5">
                                <dt class="font-medium text-text/55">Versión:</dt>
                                <dd class="font-bold text-text">
                                    {{
                                        project.synced_version !== null
                                            ? `v${project.synced_version}`
                                            : project.published_version !== null
                                              ? `v${project.published_version} (pendiente)`
                                              : '—'
                                    }}
                                </dd>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <dt class="font-medium text-text/55">Imágenes:</dt>
                                <dd class="font-bold text-text">
                                    {{ project.cached_images }} / {{ project.image_count || 0 }}
                                </dd>
                            </div>

                            <div v-if="project.pending_records > 0" class="flex items-center gap-1.5">
                                <dt class="font-medium text-text/55">Pendientes:</dt>
                                <dd class="font-bold text-primary">
                                    {{ project.pending_records }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="mt-5 border-t border-border pt-3.5">
                        <button
                            type="button"
                            :disabled="!project.offline_ready"
                            class="min-h-[52px] w-full rounded-2xl bg-primary px-4 py-3 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:cursor-not-allowed disabled:bg-border disabled:text-text/50"
                            @click="emit('open-project', project)"
                        >
                            {{
                                project.assigned === false
                                    ? 'Acceso retirado'
                                    : project.offline_ready
                                      ? 'Iniciar registro'
                                      : 'No disponible aún'
                            }}
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- Discard draft confirmation dialog -->
        <dialog
            ref="discardDialogRef"
            aria-labelledby="discard-draft-title"
            class="m-auto w-[min(92vw,24rem)] rounded-3xl border-2 border-border bg-surface p-6 text-text shadow-soft"
            @close="onDiscardClose"
        >
            <h1 id="discard-draft-title" class="text-lg font-bold text-text">
                ¿Descartar este borrador?
            </h1>
            <p class="mt-2 text-sm text-text/75">
                Se perderá el avance guardado de
                <strong>{{ draftToDiscard?.project_name || 'este registro' }}</strong>.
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
                    @click="confirmDiscardDraft"
                >
                    Descartar
                </button>
            </div>
        </dialog>
    </div>
</template>
