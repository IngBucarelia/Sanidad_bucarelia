import { ref } from 'vue';
import { pwaConfig } from './config';

export const updateAvailable = ref(false);
export const updateDeferredByForm = ref(false);
export const checkingSwUpdate = ref(false);

let registration = null;
let waitingWorker = null;
let reloadRequestedByApp = false;
let isFillingRecordGetter = () => false;

/**
 * Configure a callback telling the updater whether the user is currently filling a record.
 * While true, the app MUST NEVER activate a waiting Service Worker or reload the page.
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

    if (isFillingRecordGetter()) {
        updateDeferredByForm.value = true;
    }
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
            if (!reloadRequestedByApp) {
                return;
            }

            // Double-check the safety lock before ever reloading
            if (isFillingRecordGetter()) {
                updateDeferredByForm.value = true;
                return;
            }

            reloadRequestedByApp = false;
            window.location.reload();
        });

        return registration;
    } catch (error) {
        console.warn('No se pudo registrar el Service Worker:', error);
        return null;
    }
}

export async function checkForCodeUpdate() {
    if (!registration) {
        return { supported: 'serviceWorker' in navigator, foundUpdate: false };
    }

    checkingSwUpdate.value = true;

    try {
        await registration.update();

        if (registration.waiting) {
            markWaitingWorker(registration.waiting);
            return { supported: true, foundUpdate: true };
        }

        return { supported: true, foundUpdate: updateAvailable.value };
    } catch {
        return { supported: true, foundUpdate: false };
    } finally {
        checkingSwUpdate.value = false;
    }
}

/**
 * Safely activate a waiting Service Worker and reload ONLY if no record is being filled.
 */
export function applyPendingUpdate() {
    if (!waitingWorker) {
        return false;
    }

    if (isFillingRecordGetter()) {
        updateDeferredByForm.value = true;
        return false;
    }

    reloadRequestedByApp = true;
    waitingWorker.postMessage({ type: 'SKIP_WAITING' });

    return true;
}
