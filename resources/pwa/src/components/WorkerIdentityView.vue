<script setup>
import { ref } from 'vue';
import { findWorker } from '../db';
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
    canConnectProject: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['confirmed', 'sync', 'connect-project']);

const documentNumber = ref('');
const matchingWorker = ref(null);
const message = ref('');

function normalizeDocument(value) {
    return String(value || '').replace(/\D/g, '').slice(0, 20);
}

async function find() {
    message.value = '';
    matchingWorker.value = null;
    documentNumber.value = normalizeDocument(documentNumber.value);

    if (documentNumber.value.length < 4) {
        message.value = 'Escribe una cédula completa.';
        return;
    }

    const worker = await findWorker(documentNumber.value);

    if (!worker) {
        message.value =
            'Esta cédula no está activa en los proyectos descargados. Actualiza la app; si sigue sin aparecer, avisa al coordinador.';
        return;
    }

    matchingWorker.value = worker;
}

function confirm() {
    if (!matchingWorker.value) {
        return;
    }

    emit('confirmed', {
        document_number: matchingWorker.value.document_number,
        name: matchingWorker.value.name,
    });
}

function changeDocument() {
    matchingWorker.value = null;
    message.value = '';
}
</script>

<template>
    <div class="mx-auto flex min-h-[60vh] w-full max-w-md items-center justify-center">
        <div class="w-full overflow-hidden rounded-3xl border-2 border-border bg-surface shadow-soft">
            <div class="bg-sidebar px-6 py-7 text-white">
                <AppBrandIcon :app-name="appName" dark />
                <h1 class="mt-5 text-2xl font-bold tracking-tight">¿Quién va a trabajar?</h1>
                <p class="mt-1.5 text-sm text-white/75">Se recordará en este celular. Podrás cambiarla cuando sea necesario.</p>
            </div>

            <div class="p-6">
                <button
                    v-if="canConnectProject"
                    type="button"
                    class="mb-4 text-xs font-bold text-primary underline"
                    @click="emit('connect-project')"
                >
                    Conectar otro proyecto sin seleccionar trabajador
                </button>

                <div v-if="!matchingWorker" class="space-y-4">
                    <div
                        v-if="message"
                        role="alert"
                        class="rounded-2xl border border-danger/25 bg-danger/10 px-4 py-3 text-sm font-medium text-danger"
                    >
                        {{ message }}
                        <button
                            v-if="isOnline"
                            type="button"
                            class="mt-2 block font-bold text-primary underline"
                            @click="emit('sync')"
                        >
                            Actualizar la app
                        </button>
                    </div>

                    <form class="space-y-4" @submit.prevent="find">
                        <div>
                            <label for="worker-document" class="mb-1.5 block text-sm font-semibold text-text">
                                Cédula del trabajador
                            </label>
                            <input
                                id="worker-document"
                                :value="documentNumber"
                                type="tel"
                                inputmode="numeric"
                                autocomplete="off"
                                required
                                placeholder="Escribe la cédula"
                                class="min-h-[54px] w-full rounded-2xl border-2 border-border bg-background/40 px-4 py-3 text-lg font-bold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                @input="documentNumber = normalizeDocument($event.target.value)"
                            />
                        </div>
                        <button
                            type="submit"
                            class="min-h-[52px] w-full rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-white"
                        >
                            Buscar trabajador
                        </button>
                    </form>
                </div>

                <div v-else class="space-y-5 text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-accent text-2xl font-bold text-sidebar">
                        ✓
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-text/50">Confirma el nombre</p>
                        <h2 class="mt-2 text-xl font-bold text-text">{{ matchingWorker.name }}</h2>
                        <p class="mt-1 font-mono text-sm font-semibold text-text/60">{{ matchingWorker.document_number }}</p>
                    </div>
                    <button
                        type="button"
                        class="min-h-[52px] w-full rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-white"
                        @click="confirm"
                    >
                        Sí, soy este trabajador
                    </button>
                    <button type="button" class="text-sm font-bold text-primary underline" @click="changeDocument">
                        Cambiar cédula
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
