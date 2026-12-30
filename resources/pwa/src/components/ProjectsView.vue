<script setup>
import { ref } from 'vue';
import { deleteLocalRecord } from '../db';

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
    isOnline: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits([
    'open-project',
    'resume-draft',
    'draft-deleted',
    'connect-project',
    'change-worker',
]);

const discardDialogRef = ref(null);
const draftToDiscard = ref(null);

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
        <section class="rounded-3xl border-2 border-border bg-surface p-6 shadow-soft-sm sm:p-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h1 class="break-words text-2xl font-bold tracking-tight text-text sm:text-3xl">
                        {{ worker?.name || 'Trabajador' }}
                    </h1>
                    <p class="mt-1 break-words text-lg font-semibold text-text/65 sm:text-xl">
                        Cédula {{ worker?.document_number || '' }}
                    </p>
                </div>

                <button
                    type="button"
                    class="inline-flex min-h-[52px] w-full shrink-0 items-center justify-center rounded-2xl border-2 border-primary bg-primary/5 px-5 py-3 text-base font-bold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 sm:w-auto"
                    @click="emit('change-worker')"
                >
                    Cambiar trabajador
                </button>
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
            <div class="flex flex-wrap items-center justify-between gap-3 px-1">
                <h2 class="text-lg font-bold tracking-tight text-text sm:text-xl">
                    Proyectos conectados
                </h2>

                <button
                    type="button"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-2xl border-2 border-border bg-surface px-4 py-2 text-sm font-bold text-primary transition hover:border-primary/40 hover:bg-primary/5"
                    @click="emit('connect-project')"
                >
                    Conectar proyecto
                </button>
            </div>

            <div
                v-if="projects.length === 0"
                class="rounded-3xl border-2 border-dashed border-border bg-surface p-8 text-center shadow-soft-sm"
            >
                <p class="text-base font-bold text-text">
                    No hay proyectos conectados.
                </p>
                <p class="mt-1 text-sm leading-relaxed text-text/65">
                    {{
                        isOnline
                            ? 'Conecta un proyecto para comenzar a registrar información.'
                            : 'Conéctate a internet y luego conecta un proyecto.'
                    }}
                </p>
                <button
                    v-if="isOnline"
                    type="button"
                    class="mt-5 min-h-[52px] w-full rounded-2xl bg-primary px-5 py-3 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light sm:w-auto"
                    @click="emit('connect-project')"
                >
                    Conectar proyecto
                </button>
            </div>

            <div v-else class="space-y-3">
                <article
                    v-for="project in projects"
                    :key="project.uuid"
                    class="flex flex-col gap-5 rounded-3xl border-2 border-border bg-surface p-5 shadow-soft-sm sm:flex-row sm:items-center sm:justify-between sm:p-6"
                >
                    <h3 class="min-w-0 break-words text-xl font-bold leading-snug text-text sm:text-2xl">
                        {{ project.name }}
                    </h3>

                    <button
                        type="button"
                        :disabled="!project.offline_ready"
                        class="min-h-[56px] w-full shrink-0 rounded-2xl bg-primary px-6 py-3 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:cursor-not-allowed disabled:bg-border disabled:text-text/50 sm:w-auto sm:min-w-[13rem]"
                        @click="emit('open-project', project)"
                    >
                        {{ project.offline_ready ? 'Iniciar registro' : 'No disponible aún' }}
                    </button>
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
