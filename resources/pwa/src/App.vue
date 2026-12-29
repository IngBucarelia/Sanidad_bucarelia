<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    countPendingRecords,
    findWorker,
    findProjectWorker,
    getMeta,
    listConnections,
    listDraftRecords,
    listPendingRecords,
    removeMeta,
    saveConnection,
    setMeta,
    updateConnectionTokens,
} from './db';
import { pwaConfig } from './services/config';
import { useInstallPrompt } from './services/install';
import { processUploadQueue, uploadSingleQueuedRecord } from './services/queue';
import { requestPersistentStorage } from './services/storage';
import {
    loadLocalProjects,
    loadProjectVersionWithImages,
    syncAllProjects,
} from './services/sync';
import {
    applyPendingUpdate,
    checkForCodeUpdate,
    registerPwaServiceWorker,
    setRecordLockChecker,
    updateAvailable,
    updateDeferredByForm,
} from './services/updater';
import AppBrandIcon from './components/AppBrandIcon.vue';
import ActivationView from './components/ActivationView.vue';
import FormRunnerView from './components/FormRunnerView.vue';
import IosInstallDialog from './components/IosInstallDialog.vue';
import ProjectsView from './components/ProjectsView.vue';
import QueueView from './components/QueueView.vue';
import WorkerIdentityView from './components/WorkerIdentityView.vue';

const {
    isIos,
    isInstalled,
    isSecureContext,
    hasNativePrompt,
    canShowInstallButton,
    promptAndroidInstall,
} = useInstallPrompt();

const booting = ref(true);
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const connections = ref([]);
const selectedWorker = ref(null);
const showActivation = ref(false);
const projects = ref([]);
const pendingTotal = ref(0);
const pendingRecords = ref([]);
const draftRecords = ref([]);
const showQueueView = ref(false);
const lastUpdatedAt = ref(null);

// Queue upload state
const processingQueue = ref(false);
const queueProgress = ref({ current: 0, total: 0, uploaded: 0, failed: 0, projectName: '' });
const reconnectedNoticeCount = ref(0);
const storageInfo = ref({
    supported: false,
    persisted: false,
    usageBytes: null,
    quotaBytes: null,
});

const syncing = ref(false);
const applyingUpdate = ref(false);
const syncMessage = ref('');
const statusToast = ref('');
const statusTone = ref('info'); // 'info' | 'success' | 'warning' | 'danger'

// Active form runner state + update safety lock
const activeForm = ref(null);
const isFillingRecord = ref(false);

const iosDialogRef = ref(null);
const initialActivationCode = new URLSearchParams(window.location.search).get('activation') || '';

let toastTimer = null;

function showToast(message, tone = 'info') {
    statusToast.value = message;
    statusTone.value = tone;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
        statusToast.value = '';
    }, 5000);
}

const formattedLastUpdate = computed(() => {
    if (!lastUpdatedAt.value) {
        return 'Sin actualizar';
    }

    try {
        return new Intl.DateTimeFormat('es-CO', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(lastUpdatedAt.value));
    } catch {
        return lastUpdatedAt.value;
    }
});

async function refreshLocalState() {
    connections.value = await listConnections();
    projects.value = await loadLocalProjects();
    pendingTotal.value = await countPendingRecords();
    pendingRecords.value = await listPendingRecords();
    draftRecords.value = await listDraftRecords();
    lastUpdatedAt.value = await getMeta('last_updated_at', null);
}

async function handleProcessQueue() {
    if (!isOnline.value || connections.value.length === 0 || processingQueue.value) {
        return;
    }

    processingQueue.value = true;
    reconnectedNoticeCount.value = 0;

    try {
        const result = await processUploadQueue(connections.value, {
            onProgress: (info) => {
                queueProgress.value = info;
            },
            onStateChange: () => {
                refreshLocalState();
            },
        });

        await refreshLocalState();

        if (result.accessRevoked) {
            showToast(
                'Un celular fue desactivado. Los registros afectados permanecen en la cola.',
                'warning'
            );
            return;
        }

        if (result.total === 0) {
            showToast('No hay registros pendientes en la cola.', 'info');
        } else if (result.failed === 0) {
            showToast(`Se subieron ${result.uploaded} registro(s) correctamente.`, 'success');
        } else {
            showToast(
                `Subidos: ${result.uploaded}. Con error: ${result.failed}. Revisa la cola para reintentar.`,
                'warning'
            );
        }
    } finally {
        processingQueue.value = false;
        queueProgress.value = { current: 0, total: 0, uploaded: 0, failed: 0, projectName: '' };
    }
}

async function handleRetrySingleRecord(record) {
    if (!isOnline.value || connections.value.length === 0 || processingQueue.value) {
        return;
    }

    processingQueue.value = true;

    try {
        const connection = connections.value.find((item) => item.project_uuid === record.project_uuid);
        const result = await uploadSingleQueuedRecord(connection, record, {
            onStateChange: () => {
                refreshLocalState();
            },
        });

        await refreshLocalState();

        if (result.accessRevoked) {
            showToast('Este celular fue desactivado. El registro sigue guardado en la cola.', 'warning');
            return;
        }

        if (result.status === 'uploaded') {
            showToast('Registro subido correctamente.', 'success');
        } else {
            showToast(result.error || 'No se pudo subir el registro.', 'danger');
        }
    } finally {
        processingQueue.value = false;
    }
}

async function runFullUpdate({ manual = false, forceForms = false } = {}) {
    if (!isOnline.value) {
        if (manual) {
            showToast('Estás sin conexión. Conéctate a internet para actualizar.', 'warning');
        }
        return;
    }

    if (syncing.value) {
        return;
    }

    syncing.value = true;
    syncMessage.value = 'Buscando actualizaciones...';

    try {
        const swResult = await checkForCodeUpdate();
        let formsUpdated = 0;
        let formsSyncFailed = false;

        if (connections.value.length > 0) {
            const syncResult = await syncAllProjects(connections.value, {
                force: forceForms,
                onProgress: ({ message }) => {
                    syncMessage.value = message;
                },
            });

            formsUpdated = syncResult.updatedCount;
            lastUpdatedAt.value = syncResult.lastUpdatedAt;
            await refreshLocalState();
            if (manual && syncResult.errors.length > 0) {
                formsSyncFailed = true;
                showToast(syncResult.errors[0].message, syncResult.errors[0].status === 403 ? 'warning' : 'danger');
            }
        } else {
            const now = new Date().toISOString();
            await setMeta('last_updated_at', now);
            lastUpdatedAt.value = now;
        }

        if (swResult.foundUpdate) {
            if (isFillingRecord.value) {
                updateDeferredByForm.value = true;
                showToast(
                    'Nueva versión de la app lista. Se aplicará al terminar el registro actual.',
                    'warning'
                );
            } else if (manual) {
                showToast('Nueva versión encontrada. Aplicando actualización...', 'success');
                const updateResult = await applyPendingUpdate();
                if (!updateResult.applied) {
                    showToast('No se pudo activar la actualización todavía. Usa «Aplicar ahora» de nuevo.', 'warning');
                }
            } else {
                showToast('Hay una nueva versión de la app disponible.', 'info');
            }
        } else if (manual && !formsSyncFailed) {
            const msg =
                formsUpdated > 0
                    ? `Actualizado: ${formsUpdated} formulario(s) descargado(s).`
                    : 'La app y los formularios ya están al día.';
            showToast(msg, 'success');
        }
    } catch (error) {
        if (error?.status === 401 || error?.status === 403) {
            showToast('Un acceso de dispositivo fue revocado. La cola local se conserva.', 'warning');
        } else if (manual) {
            showToast(error?.message || 'No se pudo completar la actualización.', 'danger');
        }
    } finally {
        syncing.value = false;
        syncMessage.value = '';
    }
}

async function handleActivated(connection) {
    await saveConnection(connection);
    await updateConnectionTokens(connection.token);
    if (initialActivationCode) {
        const url = new URL(window.location.href);
        url.searchParams.delete('activation');
        window.history.replaceState({}, '', url);
    }
    await refreshLocalState();
    showActivation.value = false;
    storageInfo.value = await requestPersistentStorage();
    await runFullUpdate({ manual: false, forceForms: false });
    showToast('Celular conectado al proyecto y proyecto guardado localmente.', 'success');
}

async function handleWorkerConfirmed(worker) {
    selectedWorker.value = worker;
    await setMeta('selected_worker', worker);
    showActivation.value = false;
}

function requestWorkerChange() {
    activeForm.value = null;
    isFillingRecord.value = false;
    selectedWorker.value = null;
    removeMeta('selected_worker');
    refreshLocalState();
}

function showConnectProject() {
    activeForm.value = null;
    isFillingRecord.value = false;
    showActivation.value = true;
}

async function handleOpenProject(project) {
    if (!project.offline_ready) {
        return;
    }

    const versionData = await loadProjectVersionWithImages(project.uuid, project.synced_version);

    if (!versionData?.definition) {
        showToast('No se encontró la versión guardada de este formulario.', 'danger');
        return;
    }

    const projectWorker = await findProjectWorker(project.uuid, selectedWorker.value?.document_number || '');

    activeForm.value = {
        project,
        version: versionData.version,
        definition: versionData.definition,
        imageBlobs: versionData.imageBlobs,
        initialDraft: null,
        worker: projectWorker || selectedWorker.value,
        workerAvailable: Boolean(projectWorker),
    };
}

async function handleResumeDraft(draft) {
    const project = projects.value.find((p) => p.uuid === draft.project_uuid) || {
        uuid: draft.project_uuid,
        name: draft.project_name || 'Proyecto',
        synced_version: draft.version,
        offline_ready: true,
    };

    const versionData = await loadProjectVersionWithImages(draft.project_uuid, draft.version);

    if (!versionData?.definition) {
        showToast('No se encontró la versión del formulario para este borrador.', 'danger');
        return;
    }

    if (
        draft.worker_document
        && selectedWorker.value?.document_number
        && String(draft.worker_document) !== String(selectedWorker.value.document_number)
    ) {
        showToast('Cambia al trabajador de este borrador antes de continuar.', 'warning');
        return;
    }

    const projectWorker = selectedWorker.value
        ? await findProjectWorker(project.uuid, selectedWorker.value.document_number)
        : null;

    activeForm.value = {
        project,
        version: versionData.version,
        definition: versionData.definition,
        imageBlobs: versionData.imageBlobs,
        initialDraft: draft,
        worker: projectWorker || selectedWorker.value,
        workerAvailable: Boolean(projectWorker),
    };
}

function handleCloseForm() {
    activeForm.value = null;
    isFillingRecord.value = false;
    refreshLocalState();

    // If a code update was waiting while the collector filled the record, notify cleanly.
    if (updateAvailable.value) {
        updateDeferredByForm.value = false;
        showToast('Ya puedes aplicar la actualización pendiente de la app.', 'info');
    }
}

function handleFillingChange(value) {
    isFillingRecord.value = Boolean(value);

    if (!isFillingRecord.value && updateAvailable.value) {
        updateDeferredByForm.value = false;
    }
}

async function handleInstallClick() {
    if (hasNativePrompt.value) {
        const result = await promptAndroidInstall();
        if (result === 'accepted') {
            showToast('Aplicación instalada en tu dispositivo.', 'success');
        }
        return;
    }

    if (!isSecureContext.value) {
        showToast(
            'La instalación necesita abrir esta página mediante HTTPS. Pide al administrador corregir la dirección segura.',
            'warning'
        );
        return;
    }

    if (iosDialogRef.value) {
        iosDialogRef.value.open();
    }
}

async function handleApplyUpdateClick() {
    if (isFillingRecord.value) {
        showToast('Termina o cierra el registro actual antes de recargar la app.', 'warning');
        return;
    }

    if (applyingUpdate.value) {
        return;
    }

    applyingUpdate.value = true;
    showToast('Aplicando la nueva versión...', 'info');

    try {
        const result = await applyPendingUpdate();

        if (!result.applied) {
            showToast(
                result.reason === 'not-ready'
                    ? 'La actualización aún no está lista. Pulsa «Actualizar app» e inténtalo de nuevo.'
                    : 'El navegador no activó la actualización. Cierra y vuelve a abrir la aplicación.',
                'warning'
            );
        }
    } finally {
        applyingUpdate.value = false;
    }
}

function onOnline() {
    isOnline.value = true;
    refreshLocalState().then(() => {
        if (pendingTotal.value > 0 && connections.value.length > 0) {
            reconnectedNoticeCount.value = pendingTotal.value;
        }
    });
}

function onOffline() {
    isOnline.value = false;
    reconnectedNoticeCount.value = 0;
}

onMounted(async () => {
    window.addEventListener('online', onOnline);
    window.addEventListener('offline', onOffline);

    setRecordLockChecker(() => isFillingRecord.value);

    // 1. Register Service Worker with /app/ scope
    await registerPwaServiceWorker();

    // 2. Restore device connections and local data without touching pending records
    connections.value = await listConnections();
    await refreshLocalState();
    const savedWorker = await getMeta('selected_worker', null);
    if (savedWorker?.document_number) {
        selectedWorker.value = await findWorker(String(savedWorker.document_number));
    }
    showActivation.value = Boolean(initialActivationCode) || connections.value.length === 0;

    // 3. Request persistent storage so IndexedDB is protected
    storageInfo.value = await requestPersistentStorage();

    booting.value = false;

    // 4. On open with internet, check for code updates and form changes
    if (isOnline.value) {
        runFullUpdate({ manual: false, forceForms: false });
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('online', onOnline);
    window.removeEventListener('offline', onOffline);

    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-background text-text">
        <!-- Top Header -->
        <header class="sticky top-0 z-30 border-b border-border bg-sidebar text-white shadow-soft-sm">
            <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-3 px-4 sm:px-6">
                <AppBrandIcon :app-name="pwaConfig.appName" dark />

                <div class="flex items-center gap-2">
                    <!-- Online / offline indicator -->
                    <span
                        class="hidden items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold sm:inline-flex"
                        :class="isOnline ? 'bg-accent/20 text-accent' : 'bg-warning/20 text-warning'"
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full"
                            :class="isOnline ? 'bg-accent' : 'bg-warning'"
                            aria-hidden="true"
                        />
                        {{ isOnline ? 'En línea' : 'Sin conexión' }}
                    </span>

                    <!-- Botón Descargar app (hidden if already installed) -->
                    <button
                        v-if="canShowInstallButton"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full bg-accent px-3.5 py-2 text-xs font-bold text-sidebar transition hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent/60"
                        @click="handleInstallClick"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path
                                d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"
                            />
                            <path
                                d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"
                            />
                        </svg>
                        <span>Instalar aplicación</span>
                    </button>

                    <!-- Botón Actualizar app -->
                    <button
                        type="button"
                        :disabled="syncing"
                        class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent disabled:opacity-60"
                        @click="runFullUpdate({ manual: true, forceForms: false })"
                    >
                        <svg
                            class="h-3.5 w-3.5"
                            :class="syncing ? 'animate-spin' : ''"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M15.312 11.424a5.5 5.5 0 0 1-9.201 2.466l-.312-.311h2.433a.75.75 0 0 0 0-1.5H3.989a.75.75 0 0 0-.75.75v4.242a.75.75 0 0 0 1.5 0v-2.43l.31.31a7 7 0 0 0 11.712-3.138.75.75 0 0 0-1.449-.39Zm1.23-3.723a.75.75 0 0 0 .219-.53V2.929a.75.75 0 0 0-1.5 0V5.36l-.31-.31A7 7 0 0 0 3.239 8.188a.75.75 0 1 0 1.448.389A5.5 5.5 0 0 1 13.89 6.11l.311.31h-2.432a.75.75 0 0 0 0 1.5h4.243a.75.75 0 0 0 .53-.219Z"
                                clip-rule="evenodd"
                            />
                        </svg>
                        <span class="hidden sm:inline">Actualizar app</span>
                        <span class="sm:hidden">Actualizar</span>
                    </button>
                </div>
            </div>
        </header>

        <!-- Update available bar -->
        <div
            v-if="updateAvailable"
            role="status"
            class="border-b border-primary/20 bg-primary/10 px-4 py-2.5 text-center text-xs font-medium text-text sm:text-sm"
        >
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-center gap-3">
                <span v-if="isFillingRecord">
                    Nueva versión lista. Se aplicará cuando termines el registro actual.
                </span>
                <template v-else>
                    <span>Hay una nueva versión de la app disponible.</span>
                    <button
                        type="button"
                        :disabled="applyingUpdate"
                        class="rounded-full bg-primary px-3.5 py-1 text-xs font-semibold text-white transition hover:bg-primary-light"
                        @click="handleApplyUpdateClick"
                    >
                        {{ applyingUpdate ? 'Aplicando...' : 'Aplicar ahora' }}
                    </button>
                </template>
            </div>
        </div>

        <!-- Top navigation tabs when a worker is active -->
        <nav
            v-if="!booting && connections.length > 0 && selectedWorker && !activeForm && !showActivation"
            aria-label="Navegación principal"
            class="border-b border-border bg-surface"
        >
            <div class="mx-auto flex max-w-5xl gap-2 px-4 py-2 sm:px-6">
                <button
                    type="button"
                    class="min-h-[42px] flex-1 rounded-2xl px-4 py-2 text-sm font-bold transition sm:flex-initial"
                    :class="
                        !showQueueView
                            ? 'bg-primary text-white shadow-soft-sm'
                            : 'bg-background/60 text-text/75 hover:bg-background'
                    "
                    @click="showQueueView = false"
                >
                    Proyectos
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-[42px] flex-1 items-center justify-center gap-2 rounded-2xl px-4 py-2 text-sm font-bold transition sm:flex-initial"
                    :class="
                        showQueueView
                            ? 'bg-primary text-white shadow-soft-sm'
                            : 'bg-background/60 text-text/75 hover:bg-background'
                    "
                    @click="showQueueView = true"
                >
                    <span>Cola</span>
                    <span
                        v-if="pendingTotal > 0"
                        class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                        :class="showQueueView ? 'bg-accent text-sidebar' : 'bg-primary text-white'"
                    >
                        {{ pendingTotal }}
                    </span>
                </button>
            </div>
        </nav>

        <!-- Signal recovered banner -->
        <div
            v-if="reconnectedNoticeCount > 0 && isOnline && !showQueueView && !activeForm"
            role="status"
            aria-live="polite"
            class="mx-auto mt-4 w-full max-w-5xl px-4 sm:px-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-primary/30 bg-accent/30 px-4 py-3 text-sm font-semibold text-sidebar shadow-soft-sm">
                <span>
                    Señal recuperada: tienes <strong>{{ reconnectedNoticeCount }}</strong> registro(s) pendiente(s) por subir.
                </span>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-xl bg-primary px-3.5 py-1.5 text-xs font-bold text-white hover:bg-primary-light"
                        @click="showQueueView = true; reconnectedNoticeCount = 0"
                    >
                        Ir a la cola
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-2.5 py-1.5 text-xs font-bold text-sidebar/70 hover:bg-sidebar/10"
                        @click="reconnectedNoticeCount = 0"
                    >
                        Cerrar
                    </button>
                </div>
            </div>
        </div>

        <!-- Toast feedback -->
        <div
            v-if="statusToast"
            role="status"
            aria-live="polite"
            class="mx-auto mt-4 w-full max-w-5xl px-4 sm:px-6"
        >
            <div
                class="rounded-2xl border px-4 py-3 text-sm font-medium shadow-soft-sm"
                :class="{
                    'border-primary/25 bg-surface text-primary': statusTone === 'success',
                    'border-warning/40 bg-warning/10 text-text': statusTone === 'warning',
                    'border-danger/25 bg-danger/10 text-danger': statusTone === 'danger',
                    'border-border bg-surface text-text': statusTone === 'info',
                }"
            >
                {{ statusToast }}
            </div>
        </div>

        <!-- Main content -->
        <main class="flex-1 px-4 py-6 sm:px-6 sm:py-8">
            <div v-if="booting" class="flex min-h-[50vh] items-center justify-center">
                <p class="text-sm font-medium text-text/60">Cargando aplicación...</p>
            </div>

            <ActivationView
                v-else-if="showActivation || connections.length === 0"
                :app-name="pwaConfig.appName"
                :is-online="isOnline"
                :is-ios="isIos"
                :is-installed="isInstalled"
                :is-secure-context="isSecureContext"
                :initial-code="initialActivationCode"
                :can-cancel="connections.length > 0"
                @activated="handleActivated"
                @install="handleInstallClick"
                @cancel="showActivation = false"
            />

            <WorkerIdentityView
                v-else-if="!selectedWorker"
                :app-name="pwaConfig.appName"
                :is-online="isOnline"
                :can-connect-project="connections.length > 0"
                @confirmed="handleWorkerConfirmed"
                @sync="runFullUpdate({ manual: true, forceForms: true })"
                @connect-project="showConnectProject"
            />

            <FormRunnerView
                v-else-if="activeForm"
                :project="activeForm.project"
                :version="activeForm.version"
                :definition="activeForm.definition"
                :worker="activeForm.worker"
                :worker-available="activeForm.workerAvailable"
                :image-blobs="activeForm.imageBlobs"
                :initial-draft="activeForm.initialDraft"
                :update-deferred="updateDeferredByForm"
                @close="handleCloseForm"
                @record-saved="refreshLocalState"
                @filling-change="handleFillingChange"
                @change-worker="requestWorkerChange"
            />

            <QueueView
                v-else-if="showQueueView"
                :records="pendingRecords"
                :is-online="isOnline"
                :processing="processingQueue"
                :progress="queueProgress"
                @close="showQueueView = false"
                @process-queue="handleProcessQueue"
                @retry-record="handleRetrySingleRecord"
                @deleted="refreshLocalState"
            />

            <ProjectsView
                v-else
                :worker="selectedWorker"
                :projects="projects"
                :drafts="draftRecords"
                :syncing="syncing"
                :sync-message="syncMessage"
                :is-online="isOnline"
                :pending-total="pendingTotal"
                :storage-info="storageInfo"
                @open-project="handleOpenProject"
                @resume-draft="handleResumeDraft"
                @open-pending="showQueueView = true"
                @draft-deleted="refreshLocalState"
                @sync="runFullUpdate({ manual: true, forceForms: false })"
                @connect-project="showConnectProject"
                @change-worker="requestWorkerChange"
            />
        </main>

        <!-- Footer with installed version and last update date -->
        <footer class="border-t border-border bg-surface/80 px-4 py-3 text-xs text-text/60">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2">
                <span>Versión instalada: <strong class="text-text">v{{ pwaConfig.version }}</strong></span>
                <span>Última actualización: <strong class="text-text">{{ formattedLastUpdate }}</strong></span>
                <span class="sm:hidden" :class="isOnline ? 'text-primary font-semibold' : 'text-warning font-semibold'">
                    {{ isOnline ? 'En línea' : 'Sin conexión' }}
                </span>
            </div>
        </footer>

        <!-- Native iPhone/iPad install instructions dialog -->
        <IosInstallDialog ref="iosDialogRef" :is-ios="isIos" />
    </div>
</template>
