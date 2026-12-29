import { computed, ref } from 'vue';

const deferredPrompt = ref(null);
const isInstalled = ref(false);
const isIos = ref(false);
const isSecureContext = ref(true);
const initialized = ref(false);

function detectStandalone() {
    if (typeof window === 'undefined') {
        return false;
    }

    const displayStandalone =
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(display-mode: standalone)').matches;

    const iosStandalone = window.navigator.standalone === true;

    return displayStandalone || iosStandalone;
}

function detectIosDevice() {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const ua = navigator.userAgent || '';
    const isClassicIos = /iPhone|iPad|iPod/i.test(ua);
    const isIpadOs = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;

    return isClassicIos || isIpadOs;
}

export function initInstallPrompt() {
    if (initialized.value || typeof window === 'undefined') {
        return;
    }

    initialized.value = true;
    isInstalled.value = detectStandalone();
    isIos.value = detectIosDevice();
    isSecureContext.value = window.isSecureContext !== false;
    deferredPrompt.value = window.__PWA_INSTALL_PROMPT__ || null;

    const captureInstallPrompt = (event) => {
        event.preventDefault();
        deferredPrompt.value = event;
        window.__PWA_INSTALL_PROMPT__ = event;
    };

    window.addEventListener('beforeinstallprompt', captureInstallPrompt);
    window.addEventListener('pwa-install-prompt-ready', () => {
        deferredPrompt.value = window.__PWA_INSTALL_PROMPT__ || deferredPrompt.value;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt.value = null;
        window.__PWA_INSTALL_PROMPT__ = null;
        isInstalled.value = true;
    });

    if (typeof window.matchMedia === 'function') {
        const media = window.matchMedia('(display-mode: standalone)');
        const onChange = (event) => {
            if (event.matches) {
                isInstalled.value = true;
                deferredPrompt.value = null;
                window.__PWA_INSTALL_PROMPT__ = null;
            }
        };

        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', onChange);
        }
    }
}

export function useInstallPrompt() {
    initInstallPrompt();

    const canShowInstallButton = computed(() => ! isInstalled.value);

    async function promptAndroidInstall() {
        const promptEvent = deferredPrompt.value || window.__PWA_INSTALL_PROMPT__;

        if (!promptEvent) {
            return 'unavailable';
        }

        deferredPrompt.value = null;
        window.__PWA_INSTALL_PROMPT__ = null;

        await promptEvent.prompt();
        const choice = await promptEvent.userChoice;

        if (choice?.outcome === 'accepted') {
            isInstalled.value = true;
            return 'accepted';
        }

        return 'dismissed';
    }

    return {
        isInstalled,
        isIos,
        isSecureContext,
        hasNativePrompt: computed(() => Boolean(deferredPrompt.value)),
        canShowInstallButton,
        promptAndroidInstall,
    };
}
