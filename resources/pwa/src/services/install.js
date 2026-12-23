import { computed, ref } from 'vue';

const deferredPrompt = ref(null);
const isInstalled = ref(false);
const isIos = ref(false);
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

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt.value = event;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt.value = null;
        isInstalled.value = true;
    });

    if (typeof window.matchMedia === 'function') {
        const media = window.matchMedia('(display-mode: standalone)');
        const onChange = (event) => {
            if (event.matches) {
                isInstalled.value = true;
                deferredPrompt.value = null;
            }
        };

        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', onChange);
        }
    }
}

export function useInstallPrompt() {
    initInstallPrompt();

    const canShowInstallButton = computed(() => {
        if (isInstalled.value) {
            return false;
        }

        return Boolean(deferredPrompt.value) || isIos.value;
    });

    async function promptAndroidInstall() {
        if (!deferredPrompt.value) {
            return 'unavailable';
        }

        const promptEvent = deferredPrompt.value;
        deferredPrompt.value = null;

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
        hasNativePrompt: computed(() => Boolean(deferredPrompt.value)),
        canShowInstallButton,
        promptAndroidInstall,
    };
}
