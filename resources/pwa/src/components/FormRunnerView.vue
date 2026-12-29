<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { createFormFlow } from '@shared/form-flow';
import { saveLocalRecord } from '../db';
import {
    GPS_GOOD_ACCURACY_METERS,
    createInitialGpsState,
    formatCoordinates,
    formatGpsBadgeLabel,
    startGpsWatcher,
} from '../services/gps';
import { compressPhotoFile } from '../services/image-compressor';
import { formatBytes } from '../services/storage';

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    version: {
        type: Number,
        required: true,
    },
    definition: {
        type: Object,
        required: true,
    },
    worker: {
        type: Object,
        default: null,
    },
    workerAvailable: {
        type: Boolean,
        default: false,
    },
    imageBlobs: {
        type: Map,
        default: () => new Map(),
    },
    initialDraft: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'record-saved', 'filling-change', 'change-worker']);

const iconSymbols = {
    leaf: '🌿',
    bug: '🐛',
    flask: '🧪',
    users: '👥',
    map: '🗺️',
    shield: '🛡️',
    heart: '❤️',
    folder: '📁',
    clipboard: '📋',
    droplet: '💧',
    sun: '☀️',
    warning: '⚠️',
    check: '✅',
    close: '❌',
    camera: '📷',
    calendar: '📅',
};

function generateUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `rec-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function clonePlain(value) {
    try {
        return JSON.parse(JSON.stringify(value ?? {}));
    } catch {
        return {};
    }
}

const recordId = ref(props.initialDraft?.id || generateUuid());
const createdAt = ref(props.initialDraft?.created_at || new Date().toISOString());

const runner = createFormFlow(props.definition);

// Restore previous half-filled flow state if resuming a draft.
if (props.initialDraft?.flow_state) {
    const fs = props.initialDraft.flow_state;
    if (fs.currentScreenId !== null && runner.screensById[fs.currentScreenId]) {
        runner.currentScreenId = fs.currentScreenId;
    }
    if (Array.isArray(fs.history)) {
        runner.history = fs.history.filter((id) => Boolean(runner.screensById[id]));
    }
    if (Array.isArray(fs.visitedScreenIds) && fs.visitedScreenIds.length > 0) {
        runner.visitedScreenIds = fs.visitedScreenIds.filter((id) => Boolean(runner.screensById[id]));
    }
    runner.completed = Boolean(fs.completed);
}
if (props.initialDraft?.answers) {
    runner.answers = clonePlain(props.initialDraft.answers);
}

const currentScreen = ref(null);
const answers = ref(clonePlain(runner.answers));
const photosByScreen = ref(restorePhotos(props.initialDraft?.photos));
const completed = ref(false);
const savedPending = ref(false);
const historyLength = ref(0);
const visitedReturnPoints = ref([]);
const validationError = ref('');
const photoError = ref('');
const compressingPhoto = ref(false);
const savingRecord = ref(false);
const pendingSaveButton = ref(null);
const draftSavedAt = ref(props.initialDraft?.updated_at || null);
const totalScreens = Object.keys(runner.screensById).length;
const visitedCount = ref(0);

// GPS tracking
const gps = ref(
    props.initialDraft?.gps
        ? { ...createInitialGpsState(), ...props.initialDraft.gps }
        : createInitialGpsState()
);
let stopGps = null;

// Native modal dialog for GPS warning before final save
const gpsDialogRef = ref(null);
const choiceNumberDialogRef = ref(null);
const choiceNumberInputRef = ref(null);
const fileInputRef = ref(null);

// Object URLs for option images & captured photos — revoked on unmount.
const optionObjectUrls = new Map();
const photoObjectUrls = new Map();

function restorePhotos(raw) {
    const restored = {};
    if (!raw || typeof raw !== 'object') {
        return restored;
    }

    for (const [screenId, items] of Object.entries(raw)) {
        if (Array.isArray(items)) {
            restored[screenId] = items.filter((item) => item && item.blob);
        }
    }

    return restored;
}

function getOptionImageUrl(option) {
    if (!option || option.image_id === undefined || option.image_id === null) {
        return null;
    }

    const imageId = Number(option.image_id);
    if (optionObjectUrls.has(imageId)) {
        return optionObjectUrls.get(imageId);
    }

    const blob = props.imageBlobs.get(imageId);
    if (!blob) {
        return null;
    }

    const url = URL.createObjectURL(blob);
    optionObjectUrls.set(imageId, url);
    return url;
}

function getCapturedPhotoUrl(photo) {
    if (!photo?.id || !photo?.blob) {
        return '';
    }

    if (photoObjectUrls.has(photo.id)) {
        return photoObjectUrls.get(photo.id);
    }

    const url = URL.createObjectURL(photo.blob);
    photoObjectUrls.set(photo.id, url);
    return url;
}

function syncFromRunner() {
    closeChoiceNumberDialog();
    currentScreen.value = runner.getCurrentScreen();
    answers.value = clonePlain(runner.answers);
    ensureQuantityAnswers();
    completed.value = runner.completed;
    historyLength.value = runner.history.length;
    visitedReturnPoints.value = runner.getVisitedReturnPoints().map((screen) => ({
        id: screen.id,
        title: String(screen.title || '').trim() !== '' ? screen.title : 'Sin título',
    }));
    visitedCount.value = runner.visitedScreenIds.length;
}

function ensureQuantityAnswers() {
    const screen = currentScreen.value;
    if (!screen || screen.type !== 'list_with_quantities') {
        return;
    }

    const existing = answers.value[screen.id];
    const map = existing && typeof existing === 'object' && !Array.isArray(existing)
        ? { ...existing }
        : {};

    for (const option of screen.options || []) {
        const key = String(option.key);
        if (map[key] === undefined || map[key] === null || map[key] === '') {
            map[key] = 0;
        }
    }

    answers.value = { ...answers.value, [screen.id]: map };
}

function quantityValue(optionKey) {
    const screen = currentScreen.value;
    if (!screen) return 0;

    const map = answers.value[screen.id];
    if (!map || typeof map !== 'object' || Array.isArray(map)) {
        return 0;
    }

    const value = map[optionKey];
    return value === undefined || value === null ? 0 : value;
}

function setQuantity(optionKey, rawValue) {
    if (!currentScreen.value) return;

    const screenId = currentScreen.value.id;
    const existing = answers.value[screenId];
    const map = existing && typeof existing === 'object' && !Array.isArray(existing)
        ? { ...existing }
        : {};
    map[optionKey] = rawValue;
    answers.value = { ...answers.value, [screenId]: map };
    validationError.value = '';
}

const progressPercent = computed(() => {
    if (totalScreens === 0) return 0;
    if (completed.value || savedPending.value) return 100;

    return Math.min(100, Math.round((visitedCount.value / totalScreens) * 100));
});

const progressStageLabel = computed(() => {
    if (savedPending.value) return 'Guardado como pendiente';
    if (completed.value) return 'Revisión final';
    if (currentScreen.value?.flowId === 'main') return `Flujo principal (${props.project.name})`;

    return 'Rama';
});

const numberHint = computed(() => {
    const screen = currentScreen.value;
    if (!screen) return '';

    const hasMin = screen.min !== null && screen.min !== undefined && String(screen.min) !== '';
    const hasMax = screen.max !== null && screen.max !== undefined && String(screen.max) !== '';

    if (hasMin && hasMax) return `Entre ${screen.min} y ${screen.max}`;
    if (hasMin) return `Mínimo ${screen.min}`;
    if (hasMax) return `Máximo ${screen.max}`;

    return '';
});

const choiceOptionLabel = computed(() => {
    const screen = currentScreen.value;
    if (!screen) return 'la opción elegida';

    const answer = answers.value[screen.id];
    const selectedKey = answer && typeof answer === 'object' && !Array.isArray(answer)
        ? String(answer.option ?? '')
        : '';

    return screen.options?.find((option) => String(option.key) === selectedKey)?.label || 'la opción elegida';
});

const currentScreenPhotos = computed(() => {
    if (!currentScreen.value) return [];
    return photosByScreen.value[String(currentScreen.value.id)] || [];
});

const gpsBadgeLabel = computed(() => formatGpsBadgeLabel(gps.value));

const gpsNeedsWarning = computed(() => {
    return gps.value.flag !== 'ok' || gps.value.latitude === null || gps.value.longitude === null;
});

const gpsWarningMessage = computed(() => {
    if (gps.value.status === 'searching') {
        return 'Todavía estamos buscando la señal GPS. Puedes reintentar o guardar marcando el registro como «Sin GPS».';
    }

    if (gps.value.status === 'unavailable' || gps.value.status === 'error' || gps.value.latitude === null) {
        return gps.value.error_message || 'No hay ubicación GPS disponible. Puedes reintentar o guardar marcando el registro como «Sin GPS».';
    }

    if (gps.value.flag === 'low_accuracy') {
        return `La precisión GPS actual es baja (±${gps.value.accuracy} m, recomendado ≤ ${GPS_GOOD_ACCURACY_METERS} m). Puedes reintentar o guardar marcando el registro.`;
    }

    return '';
});

function buildRecordPayload(status, gpsOverride = null) {
    const now = new Date().toISOString();
    const gpsSnapshot = gpsOverride || gps.value;
    const cleanedPhotos = {};
    const rawLatitude = gpsSnapshot.latitude;
    const rawLongitude = gpsSnapshot.longitude;
    const latitude = Number(rawLatitude);
    const longitude = Number(rawLongitude);
    const hasCoordinates =
        rawLatitude !== null
        && rawLatitude !== undefined
        && rawLatitude !== ''
        && rawLongitude !== null
        && rawLongitude !== undefined
        && rawLongitude !== ''
        && Number.isFinite(latitude)
        && Number.isFinite(longitude)
        && latitude >= -90
        && latitude <= 90
        && longitude >= -180
        && longitude <= 180;

    for (const [screenId, items] of Object.entries(photosByScreen.value)) {
        if (Array.isArray(items) && items.length > 0) {
            cleanedPhotos[screenId] = items.map((item) => ({
                id: item.id,
                mime_type: item.mime_type,
                width: item.width,
                height: item.height,
                size: item.size,
                original_size: item.original_size,
                blob: item.blob,
                captured_at: item.captured_at,
            }));
        }
    }

    const gpsPayload = {
        latitude: hasCoordinates ? latitude : null,
        longitude: hasCoordinates ? longitude : null,
        accuracy: hasCoordinates ? gpsSnapshot.accuracy ?? null : null,
        flag: hasCoordinates ? gpsSnapshot.flag || 'ok' : 'missing',
        status: gpsSnapshot.status || 'idle',
        captured_at: hasCoordinates ? gpsSnapshot.captured_at || null : null,
        error_message: gpsSnapshot.error_message || '',
    };

    return {
        id: recordId.value,
        project_uuid: props.project.uuid,
        project_name: props.project.name,
        version: Number(props.version),
        user_id: null,
        worker_document: props.worker?.document_number ?? '',
        worker_name: props.worker?.name ?? '',
        device_uuid: props.project?.device_uuid ?? null,
        app_version: typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '1.0.0',
        status,
        answers: clonePlain(answers.value),
        photos: cleanedPhotos,
        flow_state: {
            currentScreenId: runner.currentScreenId,
            history: [...runner.history],
            visitedScreenIds: [...runner.visitedScreenIds],
            completed: Boolean(runner.completed),
        },
        flow_path: runner.getPath(),
        gps: gpsPayload,
        captured_at: status === 'pending' ? now : (props.initialDraft?.captured_at || null),
        created_at: createdAt.value,
    };
}

let draftSaveTimer = null;

async function persistDraftImmediate() {
    if (savedPending.value) {
        return;
    }

    const payload = buildRecordPayload('draft');
    await saveLocalRecord(payload);
    draftSavedAt.value = new Date().toISOString();
    emit('record-saved');
}

function scheduleDraftSave() {
    if (savedPending.value) {
        return;
    }

    if (draftSaveTimer) {
        clearTimeout(draftSaveTimer);
    }

    draftSaveTimer = setTimeout(() => {
        persistDraftImmediate().catch(() => {});
    }, 300);
}

// Auto-save half-filled answers whenever the user types or changes a field
watch(
    answers,
    () => {
        scheduleDraftSave();
    },
    { deep: true }
);

function startOrRetryGps() {
    if (typeof stopGps === 'function') {
        stopGps();
        stopGps = null;
    }

    stopGps = startGpsWatcher({
        existingReading: gps.value.latitude !== null ? gps.value : null,
        onUpdate: (nextState) => {
            gps.value = nextState;
            scheduleDraftSave();
        },
    });
}

function isChosen(key) {
    const screen = currentScreen.value;
    if (!screen) return false;

    const value = answers.value[screen.id];

    return screen.type === 'multiple_choice'
        ? Array.isArray(value) && value.includes(key)
        : screen.type === 'single_choice_with_number'
          ? value && typeof value === 'object' && !Array.isArray(value) && String(value.option) === String(key)
          : value === key;
}

function chooseSingle(key) {
    if (!currentScreen.value) return;

    const screenId = currentScreen.value.id;

    if (currentScreen.value.type === 'single_choice_with_number') {
        const existing = answers.value[screenId];
        const sameOption = existing
            && typeof existing === 'object'
            && !Array.isArray(existing)
            && String(existing.option) === String(key);

        answers.value = {
            ...answers.value,
            [screenId]: {
                option: String(key),
                value: sameOption ? existing.value ?? '' : '',
            },
        };
    } else {
        answers.value[screenId] = key;
    }

    validationError.value = '';
    scheduleDraftSave();

    if (currentScreen.value.type === 'single_choice_with_number') {
        openChoiceNumberDialog();
    }
}

async function openChoiceNumberDialog() {
    if (!choiceNumberDialogRef.value || choiceNumberDialogRef.value.open) {
        return;
    }

    choiceNumberDialogRef.value.showModal();
    await nextTick();
    choiceNumberInputRef.value?.focus();
}

function closeChoiceNumberDialog() {
    if (choiceNumberDialogRef.value?.open) {
        choiceNumberDialogRef.value.close();
    }
}

function onChoiceNumberDialogClose() {
    if (choiceNumberDialogRef.value) {
        choiceNumberDialogRef.value.returnValue = '';
    }
}

function choiceNumberValue() {
    const screen = currentScreen.value;
    if (!screen) return '';

    const answer = answers.value[screen.id];
    return answer && typeof answer === 'object' && !Array.isArray(answer)
        ? answer.value ?? ''
        : '';
}

function setChoiceNumber(rawValue) {
    const screen = currentScreen.value;
    if (!screen) return;

    const answer = answers.value[screen.id];
    const option = answer && typeof answer === 'object' && !Array.isArray(answer)
        ? answer.option ?? null
        : null;

    answers.value = {
        ...answers.value,
        [screen.id]: {
            option,
            value: rawValue,
        },
    };
    validationError.value = '';
    scheduleDraftSave();
}

function toggleMulti(key) {
    if (!currentScreen.value) return;

    const current = Array.isArray(answers.value[currentScreen.value.id])
        ? [...answers.value[currentScreen.value.id]]
        : [];
    const index = current.indexOf(key);

    if (index >= 0) {
        current.splice(index, 1);
    } else {
        current.push(key);
    }

    answers.value[currentScreen.value.id] = current;
    validationError.value = '';
    scheduleDraftSave();
}

function showOptionMedia(option) {
    if (!currentScreen.value || !option) return false;

    return currentScreen.value.options_display !== 'text_only' && Boolean(getOptionImageUrl(option) || option.icon);
}

function showOptionLabel(option) {
    return currentScreen.value?.options_display !== 'icon_only' || !showOptionMedia(option);
}

function iconSymbol(name) {
    return iconSymbols[name] || '•';
}

function maxPhotos() {
    return Math.max(1, Number(currentScreen.value?.max_photos ?? 1) || 1);
}

function triggerPhotoInput() {
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
        fileInputRef.value.click();
    }
}

async function handlePhotoSelected(event) {
    const files = Array.from(event.target?.files || []);
    if (!files.length || !currentScreen.value) {
        return;
    }

    photoError.value = '';
    validationError.value = '';

    const screenKey = String(currentScreen.value.id);
    const existing = [...(photosByScreen.value[screenKey] || [])];
    const remainingSlots = Math.max(0, maxPhotos() - existing.length);

    if (remainingSlots === 0) {
        photoError.value = `Ya alcanzaste el máximo de ${maxPhotos()} foto(s).`;
        return;
    }

    compressingPhoto.value = true;

    try {
        for (const file of files.slice(0, remainingSlots)) {
            const compressed = await compressPhotoFile(file);
            existing.push(compressed);
        }

        photosByScreen.value = {
            ...photosByScreen.value,
            [screenKey]: existing,
        };

        // Keep numeric count in answers synced for flow validation consistency
        answers.value[currentScreen.value.id] = existing.length;
        await persistDraftImmediate();
    } catch (error) {
        photoError.value = error?.message || 'No se pudo procesar la foto.';
    } finally {
        compressingPhoto.value = false;
    }
}

async function removeCapturedPhoto(photoId) {
    if (!currentScreen.value) return;

    const screenKey = String(currentScreen.value.id);
    const nextList = (photosByScreen.value[screenKey] || []).filter((item) => item.id !== photoId);

    const url = photoObjectUrls.get(photoId);
    if (url) {
        URL.revokeObjectURL(url);
        photoObjectUrls.delete(photoId);
    }

    photosByScreen.value = {
        ...photosByScreen.value,
        [screenKey]: nextList,
    };

    answers.value[currentScreen.value.id] = nextList.length;
    await persistDraftImmediate();
}

function validateCurrent() {
    const screen = currentScreen.value;
    if (!screen || screen.type === 'start') return true;

    const value = answers.value[screen.id];

    if (screen.type === 'worker_document') {
        if (!props.workerAvailable || !props.worker?.document_number || !props.worker?.name) {
            validationError.value =
                'Esta cédula no está activa en este proyecto. Cambia el trabajador o actualiza la app.';
            return false;
        }
        return true;
    }

    if (screen.type === 'single_choice') {
        if (screen.is_required && (value === undefined || value === null || value === '')) {
            validationError.value = 'Elige una opción para continuar.';
            return false;
        }
        return true;
    }

    if (screen.type === 'single_choice_with_number') {
        if (!validateChoiceNumberAnswer()) {
            const answer = value && typeof value === 'object' && !Array.isArray(value) ? value : {};
            if (String(answer.option ?? '').trim() !== '') {
                openChoiceNumberDialog();
            }
            return false;
        }
        return true;
    }

    if (screen.type === 'multiple_choice') {
        if (screen.is_required && (!Array.isArray(value) || value.length === 0)) {
            validationError.value = 'Selecciona al menos una opción para continuar.';
            return false;
        }
        return true;
    }

    if (screen.type === 'list_with_quantities') {
        if (value !== undefined && value !== null && (typeof value !== 'object' || Array.isArray(value))) {
            validationError.value = 'Las cantidades no son válidas.';
            return false;
        }

        const normalized = {};
        let hasPositive = false;

        for (const option of screen.options || []) {
            const raw = value && value[option.key] !== undefined && value[option.key] !== null
                ? String(value[option.key]).trim()
                : '';

            if (raw === '') {
                normalized[option.key] = 0;
                continue;
            }

            if (!/^\d+$/.test(raw)) {
                validationError.value = `Escribe una cantidad entera mayor o igual a 0 para «${option.label}».`;
                return false;
            }

            const quantity = Number(raw);
            if (!Number.isSafeInteger(quantity) || quantity < 0) {
                validationError.value = `Escribe una cantidad entera mayor o igual a 0 para «${option.label}».`;
                return false;
            }

            normalized[option.key] = quantity;
            if (quantity > 0) {
                hasPositive = true;
            }
        }

        if (screen.is_required && !hasPositive) {
            validationError.value = 'Escribe al menos una cantidad mayor a 0 para continuar.';
            return false;
        }

        answers.value = { ...answers.value, [screen.id]: normalized };
        return true;
    }

    if (screen.type === 'number') {
        const raw = String(value ?? '').trim();
        if (raw === '') {
            if (screen.is_required) {
                validationError.value = 'Escribe un número para continuar.';
                return false;
            }
            return true;
        }
        const num = Number(raw);
        if (!Number.isFinite(num)) {
            validationError.value = 'Escribe un número válido.';
            return false;
        }
        if (screen.min !== null && screen.min !== undefined && String(screen.min) !== '' && num < Number(screen.min)) {
            validationError.value = `El número debe ser mayor o igual a ${screen.min}.`;
            return false;
        }
        if (screen.max !== null && screen.max !== undefined && String(screen.max) !== '' && num > Number(screen.max)) {
            validationError.value = `El número debe ser menor o igual a ${screen.max}.`;
            return false;
        }
        return true;
    }

    if (screen.type === 'text' && screen.is_required && String(value ?? '').trim() === '') {
        validationError.value = 'Escribe una respuesta para continuar.';
        return false;
    }

    if (screen.type === 'date' && screen.is_required && !String(value ?? '').trim()) {
        validationError.value = 'Selecciona una fecha para continuar.';
        return false;
    }

    if (screen.type === 'photo' && screen.is_required && currentScreenPhotos.value.length < 1) {
        validationError.value = 'Agrega al menos una foto para continuar.';
        return false;
    }

    return true;
}

function validateChoiceNumberAnswer() {
    const screen = currentScreen.value;
    if (!screen || screen.type !== 'single_choice_with_number') {
        return false;
    }

    const value = answers.value[screen.id];
    const answer = value && typeof value === 'object' && !Array.isArray(value) ? value : {};
    const option = String(answer.option ?? '').trim();
    const rawNumber = String(answer.value ?? '').trim();

    if (screen.is_required && option === '') {
        validationError.value = 'Elige una opción para continuar.';
        return false;
    }

    if (option === '') {
        return true;
    }

    if (rawNumber === '') {
        validationError.value = 'Escribe el valor correspondiente a la opción elegida.';
        return false;
    }

    const number = Number(rawNumber);
    if (!Number.isFinite(number)) {
        validationError.value = 'Escribe un número válido.';
        return false;
    }

    if (screen.min !== null && screen.min !== undefined && String(screen.min) !== '' && number < Number(screen.min)) {
        validationError.value = `El número debe ser mayor o igual a ${screen.min}.`;
        return false;
    }

    if (screen.max !== null && screen.max !== undefined && String(screen.max) !== '' && number > Number(screen.max)) {
        validationError.value = `El número debe ser menor o igual a ${screen.max}.`;
        return false;
    }

    answers.value = {
        ...answers.value,
        [screen.id]: {
            option,
            value: number,
        },
    };
    return true;
}

function confirmChoiceNumber() {
    if (validateChoiceNumberAnswer()) {
        closeChoiceNumberDialog();
    }
}

async function finalizeSave({ allowBadGps = false, button = null } = {}) {
    if (savingRecord.value) {
        return;
    }

    const actionButton = button || pendingSaveButton.value;

    if (!allowBadGps && gpsNeedsWarning.value) {
        pendingSaveButton.value = actionButton;
        if (gpsDialogRef.value && !gpsDialogRef.value.open) {
            gpsDialogRef.value.showModal();
        }
        return;
    }

    savingRecord.value = true;

    try {
        const payload = buildRecordPayload('pending');
        await saveLocalRecord(payload);

        if (gpsDialogRef.value?.open) {
            gpsDialogRef.value.close();
        }

        const target = actionButton?.target_screen_id
            ? runner.getScreen(Number(actionButton.target_screen_id))
            : null;
        const shouldReturnToProjects = !target || target.type === 'start';

        if (!shouldReturnToProjects) {
            recordId.value = generateUuid();
            createdAt.value = new Date().toISOString();
            runner.answers = clonePlain(answers.value);
            runner.goTo(Number(target.id));

            validationError.value = '';
            photoError.value = '';
            syncFromRunner();
            persistDraftImmediate().catch(() => {});
        } else {
            savedPending.value = true;
            if (typeof stopGps === 'function') {
                stopGps();
                stopGps = null;
            }
            emit('filling-change', false);
        }

        emit('record-saved');
        pendingSaveButton.value = null;

        if (shouldReturnToProjects) {
            emit('close');
        }
    } finally {
        savingRecord.value = false;
    }
}

async function saveWithButton(button) {
    if (savingRecord.value || savedPending.value) {
        return;
    }

    if (!validateCurrent()) {
        return;
    }

    pendingSaveButton.value = button;
    await finalizeSave({ allowBadGps: false, button });
}

function safeButtonStyle(button) {
    const color = String(button?.color || '').trim();

    return /^#[0-9a-f]{6,8}$/i.test(color) || /^rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+(?:\s*,\s*[\d.]+\s*)?\)$/i.test(color)
        ? { backgroundColor: color, borderColor: color }
        : {};
}

function onGpsDialogRetry() {
    if (gpsDialogRef.value?.open) {
        gpsDialogRef.value.close();
    }
    startOrRetryGps();
}

function onGpsDialogClose() {
    if (gpsDialogRef.value) {
        gpsDialogRef.value.returnValue = '';
    }
    pendingSaveButton.value = null;
}

async function goNext() {
    if (completed.value || savedPending.value || !currentScreen.value) return;
    if (!validateCurrent()) return;

    runner.answers = clonePlain(answers.value);
    runner.goNext();
    if (runner.getCurrentScreen()?.type === 'start') {
        photosByScreen.value = {};
        for (const url of photoObjectUrls.values()) {
            URL.revokeObjectURL(url);
        }
        photoObjectUrls.clear();
    }
    validationError.value = '';
    photoError.value = '';
    syncFromRunner();

    await persistDraftImmediate();
}

async function goBack() {
    if (savedPending.value) return;

    if (completed.value) {
        runner.goBack();
        completed.value = false;
        validationError.value = '';
        syncFromRunner();
        await persistDraftImmediate();
        return;
    }

    if (historyLength.value === 0) return;

    runner.answers = clonePlain(answers.value);
    runner.goBack();
    validationError.value = '';
    photoError.value = '';
    syncFromRunner();
    if (runner.getCurrentScreen()?.type === 'start') {
        photosByScreen.value = {};
    }
    await persistDraftImmediate();
}

async function returnTo(screenId) {
    runner.answers = clonePlain(answers.value);

    if (runner.returnToReturnPoint(Number(screenId))) {
        validationError.value = '';
        photoError.value = '';
        syncFromRunner();
        await persistDraftImmediate();
    }
}

function startNewRecord() {
    if (draftSaveTimer) {
        clearTimeout(draftSaveTimer);
    }

    for (const url of photoObjectUrls.values()) {
        URL.revokeObjectURL(url);
    }
    photoObjectUrls.clear();

    recordId.value = generateUuid();
    createdAt.value = new Date().toISOString();
    photosByScreen.value = {};
    savedPending.value = false;
    validationError.value = '';
    photoError.value = '';
    gps.value = createInitialGpsState();
    runner.restart();
    syncFromRunner();
    emit('filling-change', true);
    startOrRetryGps();
    persistDraftImmediate().catch(() => {});
}

async function handleClose() {
    if (!savedPending.value) {
        await persistDraftImmediate().catch(() => {});
    }
    emit('close');
}

async function requestWorkerChange() {
    if (!savedPending.value) {
        await persistDraftImmediate().catch(() => {});
    }
    emit('change-worker');
}

onMounted(() => {
    syncFromRunner();
    emit('filling-change', true);
    startOrRetryGps();
    persistDraftImmediate().catch(() => {});
});

onBeforeUnmount(() => {
    if (draftSaveTimer) {
        clearTimeout(draftSaveTimer);
    }

    if (typeof stopGps === 'function') {
        stopGps();
        stopGps = null;
    }

    emit('filling-change', false);

    for (const url of optionObjectUrls.values()) {
        URL.revokeObjectURL(url);
    }
    optionObjectUrls.clear();

    for (const url of photoObjectUrls.values()) {
        URL.revokeObjectURL(url);
    }
    photoObjectUrls.clear();
});
</script>

<template>
    <div class="mx-auto flex w-full max-w-2xl flex-col gap-3 pb-28">
        <!-- Top bar -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <button
                type="button"
                class="inline-flex min-h-[44px] items-center gap-2 rounded-full border-2 border-border bg-surface px-4 py-2 text-sm font-bold text-text shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                @click="handleClose"
            >
                <span aria-hidden="true">←</span>
                <span>Salir</span>
            </button>

            <button
                v-if="!savedPending"
                type="button"
                class="min-h-[42px] rounded-full border-2 border-border bg-surface px-4 py-2 text-xs font-bold text-primary transition hover:bg-background"
                @click="requestWorkerChange"
            >
                Cambiar trabajador
            </button>
        </div>

        <!-- Live GPS status bar -->
        <div
            v-if="!savedPending"
            role="status"
            aria-live="polite"
            class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-2 px-4 py-2.5 text-sm font-semibold shadow-soft-sm"
            :class="{
                'border-primary/40 bg-accent/25 text-sidebar': gps.flag === 'ok' && gps.latitude !== null,
                'border-warning bg-warning/15 text-text': gps.flag === 'low_accuracy' || gps.status === 'searching',
                'border-danger/40 bg-danger/10 text-danger': gps.status === 'error' || gps.status === 'unavailable',
            }"
        >
            <div class="flex min-w-0 items-center gap-2">
                <span
                    class="h-2.5 w-2.5 shrink-0 rounded-full"
                    :class="{
                        'bg-primary': gps.flag === 'ok' && gps.latitude !== null,
                        'bg-warning animate-pulse': gps.status === 'searching',
                        'bg-warning': gps.flag === 'low_accuracy',
                        'bg-danger': gps.status === 'error' || gps.status === 'unavailable',
                    }"
                    aria-hidden="true"
                />
                <span class="truncate">
                    {{ gps.status === 'searching' && gps.latitude === null ? 'Buscando GPS...' : gpsBadgeLabel }}
                </span>
            </div>

            <button
                v-if="gps.flag !== 'ok'"
                type="button"
                class="min-h-[36px] shrink-0 rounded-full bg-surface px-3 py-1 text-xs font-bold text-text border border-border transition hover:bg-background"
                @click="startOrRetryGps"
            >
                Reintentar GPS
            </button>
        </div>

        <!-- Main high-contrast card -->
        <div class="overflow-hidden rounded-3xl border-2 border-border bg-surface shadow-soft">
            <!-- Progress header -->
            <div class="border-b border-border bg-background/60 px-5 py-3.5 sm:px-6">
                <div class="flex items-center justify-between text-xs font-bold text-text/80">
                    <span>{{ progressStageLabel }}</span>
                    <span>{{ progressPercent }}%</span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-border">
                    <div
                        class="h-full rounded-full bg-primary transition-[width] duration-300"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
            </div>

            <!-- Content -->
            <div class="p-5 sm:p-7">
                <!-- Saved confirmation -->
                <div v-if="savedPending" class="py-6 text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-accent text-3xl font-bold text-sidebar shadow-soft-sm">
                        ✓
                    </div>
                    <h1 class="mt-4 text-2xl font-bold text-text">Registro guardado</h1>
                    <p class="mt-2 text-sm font-medium text-text/75">
                        Quedó guardado en el teléfono como <strong>pendiente</strong>.
                    </p>

                    <dl class="mx-auto mt-5 max-w-sm space-y-2 rounded-2xl border border-border bg-background/60 p-4 text-left text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="font-semibold text-text/60">UUID:</dt>
                            <dd class="font-mono font-bold text-text">{{ recordId.slice(0, 12) }}…</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="font-semibold text-text/60">Versión:</dt>
                            <dd class="font-bold text-text">v{{ version }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="font-semibold text-text/60">GPS:</dt>
                            <dd class="font-bold text-text">{{ gpsBadgeLabel }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="font-semibold text-text/60">Coordenadas:</dt>
                            <dd class="font-bold text-text">{{ formatCoordinates(gps) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
                        <button
                            type="button"
                            class="min-h-[52px] rounded-2xl border-2 border-primary bg-surface px-6 py-3 text-base font-bold text-primary transition hover:bg-background"
                            @click="startNewRecord"
                        >
                            Nuevo registro
                        </button>
                        <button
                            type="button"
                            class="min-h-[52px] rounded-2xl bg-primary px-6 py-3 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light"
                            @click="emit('close')"
                        >
                            Ver proyectos y pendientes
                        </button>
                    </div>
                </div>

                <!-- Final summary before saving -->
                <div v-else-if="completed" class="space-y-5">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-text">Listo para guardar</h1>
                        <p class="mt-1 text-sm text-text/75">
                            Se guardará primero en este dispositivo como <strong>pendiente</strong>.
                        </p>
                    </div>

                    <div
                        class="rounded-2xl border-2 p-4"
                        :class="
                            gps.flag === 'ok'
                                ? 'border-primary/40 bg-accent/20'
                                : 'border-warning bg-warning/15'
                        "
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.12em] text-text/70">Ubicación GPS</p>
                                <p class="mt-1 text-base font-bold text-text">{{ gpsBadgeLabel }}</p>
                                <p class="mt-0.5 font-mono text-xs text-text/75">{{ formatCoordinates(gps) }}</p>
                            </div>
                            <button
                                v-if="gps.flag !== 'ok'"
                                type="button"
                                class="min-h-[42px] shrink-0 rounded-xl border border-border bg-surface px-3.5 py-2 text-xs font-bold text-text"
                                @click="startOrRetryGps"
                            >
                                Reintentar
                            </button>
                        </div>
                        <p v-if="gpsNeedsWarning" class="mt-2 text-xs font-medium text-text/80">
                            {{ gpsWarningMessage }}
                        </p>
                    </div>
                </div>

                <!-- Active question screen -->
                <div v-else-if="currentScreen">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-if="currentScreen.is_required"
                            class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-[0.1em] text-primary"
                        >
                            Obligatorio
                        </span>
                        <span
                            v-if="draftSavedAt"
                            class="text-[11px] font-medium text-text/50"
                        >
                            Borrador guardado automáticamente
                        </span>
                    </div>

                    <h1 class="mt-2 text-2xl font-bold leading-snug tracking-tight text-text">
                        {{ currentScreen.title || 'Pantalla sin título' }}
                    </h1>
                    <p v-if="currentScreen.help" class="mt-2 text-base leading-relaxed text-text/75">
                        {{ currentScreen.help }}
                    </p>

                    <p
                        v-if="validationError"
                        role="alert"
                        class="mt-4 rounded-2xl border-2 border-danger/40 bg-danger/10 px-4 py-3 text-sm font-bold text-danger"
                    >
                        {{ validationError }}
                    </p>

                    <div v-if="currentScreen.type === 'worker_document'" class="mt-5">
                        <div
                            class="rounded-2xl border-2 p-4 text-center"
                            :class="workerAvailable ? 'border-primary/25 bg-accent/20' : 'border-danger/30 bg-danger/10'"
                        >
                            <p class="text-xs font-bold uppercase tracking-wide text-text/50">Cédula</p>
                            <p class="mt-1 font-mono text-xl font-bold text-text">
                                {{ worker?.document_number || 'Sin trabajador seleccionado' }}
                            </p>
                            <p class="mt-3 text-xs font-bold uppercase tracking-wide text-text/50">Trabajador</p>
                            <p class="mt-1 text-lg font-bold" :class="workerAvailable ? 'text-primary' : 'text-danger'">
                                {{ worker?.name || 'No encontrado en este proyecto' }}
                            </p>
                            <p class="mt-2 text-xs leading-relaxed text-text/60">
                                {{
                                    workerAvailable
                                        ? 'Confirma que esta es tu cédula antes de continuar.'
                                        : 'La cédula no está activa en el catálogo descargado. Cambia el trabajador o actualiza la app.'
                                }}
                            </p>
                        </div>
                    </div>

                    <!-- Single / multiple choice (high-contrast big touch targets) -->
                    <div
                        v-else-if="currentScreen.type === 'single_choice' || currentScreen.type === 'single_choice_with_number' || currentScreen.type === 'multiple_choice'"
                        class="mt-5 grid gap-3"
                        :class="
                            currentScreen.options_display === 'icon_only'
                                ? 'grid-cols-2 sm:grid-cols-3'
                                : 'grid-cols-1'
                        "
                    >
                        <button
                            v-for="option in currentScreen.options"
                            :key="option.key"
                            type="button"
                            :aria-pressed="isChosen(option.key)"
                            class="flex min-h-[64px] items-center gap-3.5 rounded-2xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/50 active:scale-[0.99]"
                            :class="[
                                isChosen(option.key)
                                    ? 'border-primary bg-primary/12 text-text shadow-soft-sm'
                                    : 'border-border bg-surface text-text hover:border-primary/50 hover:bg-background/70',
                                currentScreen.options_display === 'icon_only' ? 'flex-col justify-center text-center' : '',
                            ]"
                            @click="
                                currentScreen.type === 'multiple_choice'
                                    ? toggleMulti(option.key)
                                    : chooseSingle(option.key)
                            "
                        >
                            <img
                                v-if="showOptionMedia(option) && getOptionImageUrl(option)"
                                :src="getOptionImageUrl(option)"
                                :alt="option.label || 'Opción'"
                                class="h-16 w-16 shrink-0 rounded-xl border border-border object-cover"
                            />
                            <span
                                v-else-if="showOptionMedia(option) && option.icon"
                                class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-background text-3xl"
                                aria-hidden="true"
                            >
                                {{ iconSymbol(option.icon) }}
                            </span>

                            <span v-if="showOptionLabel(option)" class="min-w-0 flex-1 text-base font-bold leading-snug">
                                <span>{{ option.label }}</span>
                                <span
                                    v-if="currentScreen.type === 'single_choice_with_number' && isChosen(option.key)"
                                    class="mt-1 block text-xs font-semibold"
                                    :class="choiceNumberValue() === '' ? 'text-danger' : 'text-primary'"
                                >
                                    {{ choiceNumberValue() === '' ? 'Toca para agregar el valor' : `Valor: ${choiceNumberValue()}` }}
                                </span>
                            </span>

                            <span
                                v-if="currentScreen.options_display !== 'icon_only'"
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold"
                                :class="
                                    isChosen(option.key)
                                        ? 'border-primary bg-primary text-white'
                                        : 'border-border bg-surface text-transparent'
                                "
                                aria-hidden="true"
                            >
                                ✓
                            </span>
                        </button>

                    </div>

                    <!-- List with quantities -->
                    <div v-else-if="currentScreen.type === 'list_with_quantities'" class="mt-5 space-y-3">
                        <p
                            v-if="!currentScreen.options || currentScreen.options.length === 0"
                            class="rounded-2xl border-2 border-dashed border-border bg-background/40 px-4 py-6 text-center text-sm font-medium text-text/65"
                        >
                            Esta pantalla no tiene opciones para responder.
                        </p>

                        <div
                            v-for="option in currentScreen.options"
                            :key="option.key"
                            class="flex items-center gap-3 rounded-2xl border-2 border-border bg-surface p-4"
                        >
                            <img
                                v-if="getOptionImageUrl(option)"
                                :src="getOptionImageUrl(option)"
                                :alt="option.label || 'Opción'"
                                class="h-14 w-14 shrink-0 rounded-xl border border-border object-cover"
                            />
                            <span
                                v-else-if="option.icon"
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-background text-2xl"
                                aria-hidden="true"
                            >
                                {{ iconSymbol(option.icon) }}
                            </span>

                            <span class="min-w-0 flex-1 text-base font-bold leading-snug text-text">
                                {{ option.label }}
                            </span>

                            <label class="shrink-0">
                                <span class="sr-only">Cantidad para {{ option.label }}</span>
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    inputmode="numeric"
                                    :value="quantityValue(option.key)"
                                    class="min-h-[52px] w-24 rounded-2xl border-2 border-border bg-surface px-3 py-2 text-right text-lg font-bold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/25"
                                    @input="setQuantity(option.key, $event.target.value)"
                                />
                            </label>
                        </div>
                    </div>

                    <!-- Number input -->
                    <div v-else-if="currentScreen.type === 'number'" class="mt-5">
                        <input
                            v-model="answers[currentScreen.id]"
                            type="number"
                            inputmode="decimal"
                            class="min-h-[60px] w-full rounded-2xl border-2 border-border bg-surface px-4 py-4 text-xl font-bold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/25"
                            placeholder="Escribe un número"
                        />
                        <p v-if="numberHint" class="mt-2 text-sm font-medium text-text/65">
                            {{ numberHint }}
                        </p>
                    </div>

                    <!-- Text input -->
                    <div v-else-if="currentScreen.type === 'text'" class="mt-5">
                        <textarea
                            v-model="answers[currentScreen.id]"
                            rows="4"
                            class="w-full rounded-2xl border-2 border-border bg-surface px-4 py-3.5 text-base font-medium text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/25"
                            placeholder="Escribe tu respuesta"
                        />
                    </div>

                    <!-- Date input -->
                    <div v-else-if="currentScreen.type === 'date'" class="mt-5">
                        <input
                            v-model="answers[currentScreen.id]"
                            type="date"
                            class="min-h-[60px] w-full rounded-2xl border-2 border-border bg-surface px-4 py-3.5 text-base font-bold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/25"
                        />
                    </div>

                    <!-- Real photo capture with compression -->
                    <div v-else-if="currentScreen.type === 'photo'" class="mt-5 space-y-4">
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept="image/*"
                            capture="environment"
                            class="sr-only"
                            @change="handlePhotoSelected"
                        />

                        <p class="text-sm font-semibold text-text/75">
                            Fotos guardadas: <strong class="text-text">{{ currentScreenPhotos.length }}</strong> de {{ maxPhotos() }}
                        </p>

                        <p
                            v-if="photoError"
                            role="alert"
                            class="rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2.5 text-sm font-semibold text-danger"
                        >
                            {{ photoError }}
                        </p>

                        <button
                            type="button"
                            :disabled="compressingPhoto || currentScreenPhotos.length >= maxPhotos()"
                            class="flex min-h-[60px] w-full items-center justify-center gap-2.5 rounded-2xl border-2 border-primary bg-primary px-5 py-4 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:opacity-50"
                            @click="triggerPhotoInput"
                        >
                            <span v-if="compressingPhoto">Comprimiendo foto...</span>
                            <span v-else>Tomar o elegir foto</span>
                        </button>

                        <div v-if="currentScreenPhotos.length > 0" class="grid grid-cols-2 gap-3">
                            <div
                                v-for="photo in currentScreenPhotos"
                                :key="photo.id"
                                class="overflow-hidden rounded-2xl border-2 border-border bg-background/50"
                            >
                                <img
                                    :src="getCapturedPhotoUrl(photo)"
                                    alt="Foto capturada"
                                    class="h-36 w-full object-cover"
                                />
                                <div class="flex items-center justify-between gap-2 p-2.5">
                                    <span class="truncate text-[11px] font-semibold text-text/70">
                                        {{ formatBytes(photo.size) }}
                                    </span>
                                    <button
                                        type="button"
                                        class="rounded-xl bg-danger/10 px-2.5 py-1 text-xs font-bold text-danger hover:bg-danger/20"
                                        @click="removeCapturedPhoto(photo.id)"
                                    >
                                        Quitar
                                    </button>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div v-else-if="currentScreen.type === 'save'" class="mt-5 space-y-3">
                        <p
                            v-if="!currentScreen.buttons?.length"
                            class="rounded-2xl border-2 border-dashed border-border bg-background/40 px-4 py-6 text-center text-sm font-medium text-text/65"
                        >
                            Esta pantalla no tiene botones de guardado.
                        </p>
                        <button
                            v-for="button in currentScreen.buttons || []"
                            :key="button.id"
                            type="button"
                            :disabled="savingRecord"
                            class="min-h-[58px] w-full rounded-2xl border-2 border-primary bg-primary px-5 py-3 text-base font-bold text-white shadow-soft-sm transition hover:opacity-90 disabled:opacity-60"
                            :style="safeButtonStyle(button)"
                            @click="saveWithButton(button)"
                        >
                            {{ savingRecord && pendingSaveButton?.id === button.id ? 'Guardando...' : button.label }}
                        </button>
                    </div>

                    <div
                        v-else-if="currentScreen.type === 'unknown'"
                        class="mt-5 rounded-2xl border-2 border-warning/50 bg-warning/10 p-4 text-sm"
                    >
                        <p class="font-bold text-text">Control no reconocido</p>
                        <p class="mt-1 font-mono text-xs text-text/70">
                            {{ currentScreen.source_type || 'Type no disponible' }}
                        </p>
                        <p class="mt-1 text-xs text-text/65">
                            {{ currentScreen.source_metadata?.source_name || currentScreen.title }}
                        </p>
                    </div>

                    <div
                        v-if="currentScreen.type !== 'save' && currentScreen.buttons?.length"
                        class="mt-5 space-y-3 border-t border-border pt-5"
                    >
                        <button
                            v-for="button in currentScreen.buttons"
                            :key="`embedded-${button.id}`"
                            type="button"
                            :disabled="savingRecord"
                            class="min-h-[58px] w-full rounded-2xl border-2 border-primary bg-primary px-5 py-3 text-base font-bold text-white shadow-soft-sm transition hover:opacity-90 disabled:opacity-60"
                            :style="safeButtonStyle(button)"
                            @click="saveWithButton(button)"
                        >
                            {{ button.label }}
                        </button>
                    </div>

                    <!-- Return points -->
                    <div v-if="visitedReturnPoints.length > 0" class="mt-6 border-t border-border pt-4">
                        <p class="text-xs font-bold uppercase tracking-[0.12em] text-text/55">
                            Volver a un punto anterior
                        </p>
                        <div class="mt-2.5 flex flex-wrap gap-2">
                            <button
                                v-for="point in visitedReturnPoints"
                                :key="point.id"
                                type="button"
                                class="min-h-[42px] rounded-full border-2 border-border bg-background/70 px-4 py-1.5 text-xs font-bold text-text hover:bg-background"
                                @click="returnTo(point.id)"
                            >
                                {{ point.title }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky one-handed bottom action bar -->
        <div
            v-if="!savedPending"
            class="fixed inset-x-0 bottom-0 z-20 border-t-2 border-border bg-surface/95 px-4 pt-3 pb-[max(0.9rem,env(safe-area-inset-bottom))] shadow-[0_-10px_28px_-16px_rgb(18_41_27_/_0.3)] backdrop-blur"
        >
            <div class="mx-auto flex max-w-2xl items-center gap-3">
                <button
                    type="button"
                    :disabled="!completed && historyLength === 0"
                    class="min-h-[56px] min-w-[104px] rounded-2xl border-2 border-border bg-surface px-5 py-3.5 text-base font-bold text-text transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:opacity-40"
                    @click="goBack"
                >
                    Atrás
                </button>

                <button
                    v-if="completed"
                    type="button"
                    :disabled="savingRecord"
                    class="min-h-[56px] flex-1 rounded-2xl bg-primary px-6 py-3.5 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:opacity-60"
                    @click="finalizeSave({ allowBadGps: false })"
                >
                    {{ savingRecord ? 'Guardando...' : 'Guardar registro' }}
                </button>

                <button
                    v-else-if="currentScreen?.type !== 'save' && !currentScreen?.buttons?.length"
                    type="button"
                    class="min-h-[56px] flex-1 rounded-2xl bg-primary px-6 py-3.5 text-base font-bold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                    @click="goNext"
                >
                    {{ currentScreen?.type === 'start' ? 'Comenzar' : 'Continuar' }}
                </button>
            </div>
        </div>

        <dialog
            ref="choiceNumberDialogRef"
            aria-labelledby="choice-number-dialog-title"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[min(92vw,26rem)] overflow-y-auto rounded-3xl border-2 border-primary bg-surface p-6 text-text shadow-soft"
            @close="onChoiceNumberDialogClose"
        >
            <p class="text-xs font-bold uppercase tracking-[0.12em] text-primary">Opción seleccionada</p>
            <h1 id="choice-number-dialog-title" class="mt-1 break-words text-xl font-bold text-text">
                {{ choiceOptionLabel }}
            </h1>

            <label
                :for="`choice-number-${currentScreen?.id ?? 'selected'}`"
                class="mt-5 block text-sm font-bold text-text"
            >
                Valor de la opción elegida
            </label>
            <input
                ref="choiceNumberInputRef"
                :id="`choice-number-${currentScreen?.id ?? 'selected'}`"
                :value="choiceNumberValue()"
                type="number"
                step="any"
                inputmode="decimal"
                :min="currentScreen?.min ?? undefined"
                :max="currentScreen?.max ?? undefined"
                class="mt-2 min-h-[60px] w-full rounded-2xl border-2 border-border bg-surface px-4 py-4 text-xl font-bold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/25"
                placeholder="Escribe el valor"
                @input="setChoiceNumber($event.target.value)"
                @keydown.enter.prevent="confirmChoiceNumber"
            />
            <p v-if="numberHint" class="mt-2 text-sm font-medium text-text/65">
                {{ numberHint }}
            </p>
            <p
                v-if="validationError"
                role="alert"
                class="mt-3 rounded-2xl border-2 border-danger/30 bg-danger/10 px-4 py-3 text-sm font-bold text-danger"
            >
                {{ validationError }}
            </p>

            <div class="mt-6 flex gap-2.5">
                <form method="dialog" class="flex-1">
                    <button
                        type="submit"
                        class="min-h-[50px] w-full rounded-2xl border-2 border-border bg-surface px-4 py-3 text-sm font-bold text-text hover:bg-background"
                    >
                        Cancelar
                    </button>
                </form>
                <button
                    type="button"
                    class="min-h-[50px] flex-1 rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-white hover:bg-primary-light"
                    @click="confirmChoiceNumber"
                >
                    Aceptar
                </button>
            </div>
        </dialog>

        <!-- Native modal warning for missing or low-accuracy GPS -->
        <dialog
            ref="gpsDialogRef"
            aria-labelledby="gps-warning-title"
            class="m-auto w-[min(92vw,26rem)] rounded-3xl border-2 border-warning bg-surface p-6 text-text shadow-soft"
            @close="onGpsDialogClose"
        >
            <h1 id="gps-warning-title" class="text-xl font-bold text-text">
                Revisar ubicación GPS
            </h1>
            <p class="mt-2.5 text-sm leading-relaxed text-text/80">
                {{ gpsWarningMessage }}
            </p>
            <p class="mt-2 text-xs font-medium text-text/60">
                Si decides guardar ahora, el registro quedará marcado para revisión.
            </p>

            <div class="mt-6 flex flex-col gap-2.5">
                <button
                    type="button"
                    autofocus
                    class="min-h-[50px] w-full rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-white transition hover:bg-primary-light"
                    @click="onGpsDialogRetry"
                >
                    Reintentar GPS
                </button>

                <button
                    type="button"
                    class="min-h-[50px] w-full rounded-2xl border-2 border-warning bg-warning/15 px-4 py-3 text-sm font-bold text-text transition hover:bg-warning/25"
                    @click="finalizeSave({ allowBadGps: true })"
                >
                    Guardar marcándolo ({{ gps.latitude !== null ? 'precisión baja' : 'sin GPS' }})
                </button>

                <form method="dialog">
                    <button
                        type="submit"
                        class="min-h-[44px] w-full rounded-2xl px-4 py-2 text-sm font-semibold text-text/70 hover:bg-background"
                    >
                        Cancelar
                    </button>
                </form>
            </div>
        </dialog>
    </div>
</template>
