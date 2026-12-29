import { ref } from 'vue';
import { pwaConfig } from './config';

export const updateAvailable = ref(false);
export const checkingSwUpdate = ref(false);

let registration = null;
let waitingWorker = null;
let reloadRequestedByApp = false;
let reloadDeferredUntilFormCloses = false;
let resolveActivationWait = null;
let activationInFlight = null;
let isFillingRecordGetter = () => false;

/**
 * Configure a callback telling the updater whether the user is currently filling a record.
 * The worker may activate in the background, but the page reload waits until the record closes.
 */
export function setRecordLockChecker(getter) {
    if (typeof getter === 'function') {
        isFillingRecordGetter = getter;
    }
}

function markWaitingWorker(worker) {
    if (!worker) {
        return;
    }

    waitingWorker = worker;
    updateAvailable.value = true;

    window.setTimeout(() => {
        applyPendingUpdate();
    }, 0);
}

function completeActivationWait(result) {
    if (resolveActivationWait) {
        resolveActivationWait(result);
        resolveActivationWait = null;
    }
}

function reloadWithUpdatedApp() {
    if (!reloadRequestedByApp) {
        return;
    }

    if (isFillingRecordGetter()) {
        reloadDeferredUntilFormCloses = true;
        return;
    }

    reloadRequestedByApp = false;
    reloadDeferredUntilFormCloses = false;
    updateAvailable.value = false;
    completeActivationWait(true);
    window.location.reload();
}

function waitForInstallation(worker) {
    if (!worker) {
        return Promise.resolve(null);
    }

    if (worker.state === 'installed' || worker.state === 'activated') {
        return Promise.resolve(worker);
    }

    if (worker.state === 'redundant') {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const timeout = window.setTimeout(() => finish(null), 30000);
        const onStateChange = () => {
            if (worker.state === 'installed' || worker.state === 'activated') {
                finish(worker);
            } else if (worker.state === 'redundant') {
                finish(null);
            }
        };
        const finish = (result) => {
            window.clearTimeout(timeout);
            worker.removeEventListener('statechange', onStateChange);
            resolve(result);
        };

        worker.addEventListener('statechange', onStateChange);
        onStateChange();
    });
}

export async function registerPwaServiceWorker() {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator)) {
        return null;
    }

    try {
        registration = await navigator.serviceWorker.register(pwaConfig.swUrl, {
            scope: pwaConfig.swScope,
            updateViaCache: 'none',
        });

        if (registration.waiting) {
            markWaitingWorker(registration.waiting);
        }

        registration.addEventListener('updatefound', () => {
            const newWorker = registration.installing;

            if (!newWorker) {
                return;
            }

            newWorker.addEventListener('statechange', () => {
                if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                    markWaitingWorker(newWorker);
                }
            });
        });

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            reloadWithUpdatedApp();
        });

        return registration;
    } catch (error) {
        console.warn('No se pudo registrar el Service Worker:', error);
        return null;
    }
}

export async function checkForCodeUpdate() {
    if (!registration) {
        registration = await registerPwaServiceWorker();
    }

    if (!registration) {
        return { supported: 'serviceWorker' in navigator, foundUpdate: false };
    }

    checkingSwUpdate.value = true;
    let updateWorker = null;
    const onUpdateFound = () => {
        updateWorker = registration.installing || registration.waiting;
    };

    try {
        registration.addEventListener('updatefound', onUpdateFound);
        await registration.update();
        updateWorker = updateWorker || registration.waiting || registration.installing;

        const installedWorker = await waitForInstallation(updateWorker);
        if (installedWorker) {
            markWaitingWorker(installedWorker);
            return { supported: true, foundUpdate: true };
        }

        return { supported: true, foundUpdate: updateAvailable.value };
    } catch {
        return { supported: true, foundUpdate: false };
    } finally {
        registration.removeEventListener('updatefound', onUpdateFound);
        checkingSwUpdate.value = false;
    }
}

/**
 * Activate a waiting Service Worker and defer reloading until no record is being filled.
 */
export function applyPendingUpdate() {
    if (activationInFlight) {
        return activationInFlight;
    }

    activationInFlight = applyPendingUpdateInternal().finally(() => {
        activationInFlight = null;
    });

    return activationInFlight;
}

async function applyPendingUpdateInternal() {
    const worker = waitingWorker || registration?.waiting;

    if (!worker) {
        if (reloadDeferredUntilFormCloses && !isFillingRecordGetter()) {
            reloadRequestedByApp = true;
            reloadWithUpdatedApp();
            return { applied: true, reason: null };
        }

        return { applied: false, reason: 'not-ready' };
    }

    reloadRequestedByApp = true;

    const activationResult = await new Promise((resolve) => {
        let finished = false;
        let timeoutId = null;

        const finish = (result) => {
            if (finished) {
                return;
            }

            finished = true;
            window.clearTimeout(timeoutId);
            worker.removeEventListener('statechange', onStateChange);
            if (resolveActivationWait === finish) {
                resolveActivationWait = null;
            }
            resolve(result);
        };
        const onStateChange = () => {
            if (worker.state === 'activated') {
                finish(true);
                waitingWorker = null;
                reloadWithUpdatedApp();
            }
        };

        resolveActivationWait = finish;
        worker.addEventListener('statechange', onStateChange);
        timeoutId = window.setTimeout(() => finish(false), 8000);

        try {
            worker.postMessage({ type: 'SKIP_WAITING' });
            onStateChange();
        } catch {
            finish(false);
        }
    });

    if (!activationResult) {
        reloadRequestedByApp = false;
    }

    return {
        applied: activationResult,
        reason: activationResult ? null : 'activation-timeout',
    };
}
