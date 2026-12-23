import './bootstrap';
import { analyzeFormFlow, createFormFlow } from './form-flow';

window.FormFlow = { analyzeFormFlow, createFormFlow };

const cloneAnswers = (answers) => {
    try {
        return JSON.parse(JSON.stringify(answers || {}));
    } catch (error) {
        return {};
    }
};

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

let simulatorRegistered = false;

const registerFormFlowSimulator = (Alpine) => {
    if (! Alpine || simulatorRegistered) {
        return;
    }

    simulatorRegistered = true;

    Alpine.data('formFlowSimulator', (definition) => ({
        runner: null,
        definition: definition || { startScreenId: null, screens: [] },
        currentScreen: null,
        currentScreenId: null,
        answers: {},
        completed: false,
        historyLength: 0,
        visitedReturnPoints: [],
        validationError: '',
        totalScreens: 0,
        visitedCount: 0,

        init() {
            this.runner = createFormFlow(this.definition);
            this.totalScreens = Object.keys(this.runner.screensById).length;
            this.syncFromRunner();
        },

        syncFromRunner() {
            this.currentScreenId = this.runner.currentScreenId;
            this.currentScreen = this.runner.getCurrentScreen();
            this.answers = cloneAnswers(this.runner.answers);
            this.completed = this.runner.completed;
            this.historyLength = this.runner.history.length;
            this.visitedReturnPoints = this.runner.getVisitedReturnPoints().map((screen) => ({
                id: screen.id,
                title: String(screen.title || '').trim() !== '' ? screen.title : 'Sin título',
            }));
            this.visitedCount = this.runner.visitedScreenIds.length;
        },

        isChosen(key) {
            if (! this.currentScreen) {
                return false;
            }

            const value = this.answers[this.currentScreen.id];

            if (this.currentScreen.type === 'multiple_choice') {
                return Array.isArray(value) && value.includes(key);
            }

            return value === key;
        },

        chooseSingle(key) {
            if (! this.currentScreen) {
                return;
            }

            this.answers[this.currentScreen.id] = key;
            this.validationError = '';
        },

        toggleMulti(key) {
            if (! this.currentScreen) {
                return;
            }

            const current = Array.isArray(this.answers[this.currentScreen.id])
                ? [...this.answers[this.currentScreen.id]]
                : [];
            const index = current.indexOf(key);

            if (index >= 0) {
                current.splice(index, 1);
            } else {
                current.push(key);
            }

            this.answers[this.currentScreen.id] = current;
            this.validationError = '';
        },

        showOptionMedia(option) {
            if (! this.currentScreen || ! option) {
                return false;
            }

            return this.currentScreen.options_display !== 'text_only'
                && Boolean(option.image_url || option.icon);
        },

        shouldStackOption(option) {
            return this.currentScreen?.options_display === 'icon_only' && this.showOptionMedia(option);
        },

        showOptionLabel(option) {
            return this.currentScreen?.options_display !== 'icon_only' || ! this.showOptionMedia(option);
        },

        iconSymbol(name) {
            return iconSymbols[name] || '•';
        },

        numberHint() {
            if (! this.currentScreen) {
                return '';
            }

            const min = this.currentScreen.min;
            const max = this.currentScreen.max;
            const hasMin = min !== null && min !== undefined && String(min) !== '';
            const hasMax = max !== null && max !== undefined && String(max) !== '';

            if (hasMin && hasMax) {
                return `Entre ${min} y ${max}`;
            }

            if (hasMin) {
                return `Mínimo ${min}`;
            }

            if (hasMax) {
                return `Máximo ${max}`;
            }

            return '';
        },

        maxPhotos() {
            return Math.max(1, Number(this.currentScreen?.max_photos ?? 1) || 1);
        },

        photoCount() {
            if (! this.currentScreen) {
                return 0;
            }

            const count = Number(this.answers[this.currentScreen.id] ?? 0);

            return Number.isFinite(count) && count > 0 ? Math.floor(count) : 0;
        },

        photoIndexes() {
            return Array.from({ length: this.photoCount() }, (_, index) => index + 1);
        },

        addPhoto() {
            if (! this.currentScreen) {
                return;
            }

            const count = this.photoCount();

            if (count < this.maxPhotos()) {
                this.answers[this.currentScreen.id] = count + 1;
                this.validationError = '';
            }
        },

        removePhoto() {
            if (! this.currentScreen) {
                return;
            }

            const count = this.photoCount();

            if (count > 0) {
                this.answers[this.currentScreen.id] = count - 1;
            }
        },

        fail(message) {
            this.validationError = message;

            return false;
        },

        validateCurrent() {
            const screen = this.currentScreen;

            if (! screen || screen.type === 'start') {
                return true;
            }

            const value = this.answers[screen.id];

            if (screen.type === 'single_choice') {
                if (screen.is_required && (value === undefined || value === null || value === '')) {
                    return this.fail('Elige una opción para continuar.');
                }

                return true;
            }

            if (screen.type === 'multiple_choice') {
                const selected = Array.isArray(value) ? value : [];

                if (screen.is_required && selected.length === 0) {
                    return this.fail('Selecciona al menos una opción para continuar.');
                }

                return true;
            }

            if (screen.type === 'number') {
                const raw = String(value ?? '').trim();

                if (raw === '') {
                    return screen.is_required ? this.fail('Escribe un número para continuar.') : true;
                }

                const number = Number(raw);

                if (! Number.isFinite(number)) {
                    return this.fail('Escribe un número válido.');
                }

                const min = screen.min !== null && screen.min !== undefined && String(screen.min) !== ''
                    ? Number(screen.min)
                    : null;
                const max = screen.max !== null && screen.max !== undefined && String(screen.max) !== ''
                    ? Number(screen.max)
                    : null;

                if (min !== null && Number.isFinite(min) && number < min) {
                    return this.fail(`El número debe ser mayor o igual a ${screen.min}.`);
                }

                if (max !== null && Number.isFinite(max) && number > max) {
                    return this.fail(`El número debe ser menor o igual a ${screen.max}.`);
                }

                return true;
            }

            if (screen.type === 'text') {
                if (screen.is_required && String(value ?? '').trim() === '') {
                    return this.fail('Escribe una respuesta para continuar.');
                }

                return true;
            }

            if (screen.type === 'date') {
                if (screen.is_required && ! String(value ?? '').trim()) {
                    return this.fail('Selecciona una fecha para continuar.');
                }

                return true;
            }

            if (screen.type === 'photo') {
                if (screen.is_required && this.photoCount() < 1) {
                    return this.fail('Agrega al menos una foto para continuar.');
                }

                return true;
            }

            return true;
        },

        next() {
            if (this.completed || ! this.currentScreen) {
                return;
            }

            if (! this.validateCurrent()) {
                return;
            }

            this.runner.answers = cloneAnswers(this.answers);
            this.runner.goNext();
            this.validationError = '';
            this.syncFromRunner();
        },

        back() {
            if (this.historyLength === 0) {
                return;
            }

            this.runner.answers = cloneAnswers(this.answers);
            this.runner.goBack();
            this.validationError = '';
            this.syncFromRunner();
        },

        restart() {
            this.runner.restart();
            this.validationError = '';
            this.syncFromRunner();
        },

        returnTo(screenId) {
            const target = Number(screenId);

            if (! this.runner.screensById[target]) {
                return;
            }

            this.runner.answers = cloneAnswers(this.answers);

            if (this.runner.returnToReturnPoint(target)) {
                this.validationError = '';
                this.syncFromRunner();
            }
        },

        progressPercent() {
            if (this.totalScreens === 0) {
                return 0;
            }

            if (this.completed) {
                return 100;
            }

            return Math.min(100, Math.round((this.visitedCount / this.totalScreens) * 100));
        },

        flowLocationLabel() {
            if (this.completed) {
                return 'Completado';
            }

            if (! this.currentScreen) {
                return 'Sin pantallas';
            }

            return this.currentScreen.flowId === 'main' ? 'Flujo principal' : 'Rama';
        },
    }));
};

document.addEventListener('alpine:init', () => registerFormFlowSimulator(window.Alpine));

if (window.Alpine) {
    registerFormFlowSimulator(window.Alpine);
}
