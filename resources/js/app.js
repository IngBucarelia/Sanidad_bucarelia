import './bootstrap';
import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import { analyzeFormFlow, createFormFlow } from './form-flow';
import QRCode from 'qrcode';

window.FormFlow = { analyzeFormFlow, createFormFlow };

const registerProjectActivationQr = (Alpine) => {
    if (!Alpine || window.__projectActivationQrRegistered) {
        return;
    }

    window.__projectActivationQrRegistered = true;

    Alpine.data('projectActivationQr', (url) => ({
        url,
        error: '',

        async render() {
            await this.$nextTick();

            try {
                await QRCode.toCanvas(this.$refs.canvas, this.url, {
                    width: 260,
                    margin: 2,
                    color: {
                        dark: '#10261A',
                        light: '#FFFFFF',
                    },
                });
            } catch {
                this.error = 'No se pudo generar el QR. Usa el código escrito.';
            }
        },

        init() {
            this.render();
        },
    }));
};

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

    Alpine.data('formFlowSimulator', (definition, initialScreenId = null) => ({
        runner: null,
        definition: definition || { startScreenId: null, screens: [] },
        initialScreenId: initialScreenId ? Number(initialScreenId) : null,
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
            if (this.initialScreenId && this.runner.screensById[this.initialScreenId]) {
                this.runner.currentScreenId = this.initialScreenId;
                this.runner.completed = false;
                this.runner.history = [];
                if (Array.isArray(this.runner.visitedScreenIds) && ! this.runner.visitedScreenIds.includes(this.initialScreenId)) {
                    this.runner.visitedScreenIds = [this.initialScreenId];
                }
            }
            this.syncFromRunner();
        },

        syncFromRunner() {
            this.currentScreenId = this.runner.currentScreenId;
            this.currentScreen = this.runner.getCurrentScreen();
            this.answers = cloneAnswers(this.runner.answers);
            this.ensureQuantityAnswers();
            this.completed = this.runner.completed;
            this.historyLength = this.runner.history.length;
            this.visitedReturnPoints = this.runner.getVisitedReturnPoints().map((screen) => ({
                id: screen.id,
                title: String(screen.title || '').trim() !== '' ? screen.title : 'Sin título',
            }));
            this.visitedCount = this.runner.visitedScreenIds.length;
        },

        ensureQuantityAnswers() {
            if (! this.currentScreen || this.currentScreen.type !== 'list_with_quantities') {
                return;
            }

            const screenId = this.currentScreen.id;
            const existing = this.answers[screenId];
            const map = existing && typeof existing === 'object' && ! Array.isArray(existing)
                ? { ...existing }
                : {};

            (this.currentScreen.options || []).forEach((option) => {
                const key = String(option.key);

                if (map[key] === undefined || map[key] === null || map[key] === '') {
                    map[key] = 0;
                }
            });

            this.answers = { ...this.answers, [screenId]: map };
        },

        quantityValue(optionKey) {
            if (! this.currentScreen) {
                return 0;
            }

            const map = this.answers[this.currentScreen.id];

            if (! map || typeof map !== 'object' || Array.isArray(map)) {
                return 0;
            }

            const value = map[optionKey];

            return value === undefined || value === null ? 0 : value;
        },

        setQuantity(optionKey, rawValue) {
            if (! this.currentScreen) {
                return;
            }

            const screenId = this.currentScreen.id;
            const existing = this.answers[screenId];
            const map = existing && typeof existing === 'object' && ! Array.isArray(existing)
                ? { ...existing }
                : {};
            map[optionKey] = rawValue;
            this.answers = { ...this.answers, [screenId]: map };
            this.validationError = '';
        },

        isChosen(key) {
            if (! this.currentScreen) {
                return false;
            }

            const value = this.answers[this.currentScreen.id];

            if (this.currentScreen.type === 'multiple_choice') {
                return Array.isArray(value) && value.includes(key);
            }

            if (this.currentScreen.type === 'single_choice_with_number') {
                return value && typeof value === 'object' && ! Array.isArray(value) && value.option === key;
            }

            return value === key;
        },

        chooseSingle(key) {
            if (! this.currentScreen) {
                return;
            }

            if (this.currentScreen.type === 'single_choice_with_number') {
                const current = this.answers[this.currentScreen.id];
                const sameOption = current
                    && typeof current === 'object'
                    && ! Array.isArray(current)
                    && current.option === key;
                this.answers = {
                    ...this.answers,
                    [this.currentScreen.id]: {
                        option: key,
                        value: sameOption ? current.value ?? '' : '',
                    },
                };
            } else {
                this.answers[this.currentScreen.id] = key;
            }
            this.validationError = '';

            if (this.currentScreen.type === 'single_choice_with_number') {
                this.focusChoiceNumberInput();
            }
        },

        focusChoiceNumberInput() {
            this.$nextTick(() => {
                const input = this.$refs.choiceNumberInput;

                if (! input) {
                    return;
                }

                input.focus();
                input.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        },

        choiceNumberValue() {
            if (! this.currentScreen) {
                return '';
            }

            const answer = this.answers[this.currentScreen.id];

            return answer && typeof answer === 'object' && ! Array.isArray(answer)
                ? answer.value ?? ''
                : '';
        },

        setChoiceNumber(rawValue) {
            if (! this.currentScreen) {
                return;
            }

            const screenId = this.currentScreen.id;
            const answer = this.answers[screenId];
            const option = answer && typeof answer === 'object' && ! Array.isArray(answer)
                ? answer.option ?? null
                : null;

            this.answers = {
                ...this.answers,
                [screenId]: {
                    option,
                    value: rawValue,
                },
            };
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

        validateChoiceNumberAnswer(focusInput = false) {
            const screen = this.currentScreen;

            if (! screen || screen.type !== 'single_choice_with_number') {
                return false;
            }

            const value = this.answers[screen.id];
            const answer = value && typeof value === 'object' && ! Array.isArray(value) ? value : {};
            const option = String(answer.option ?? '').trim();
            const rawNumber = String(answer.value ?? '').trim();
            const fail = (message) => {
                this.validationError = message;

                if (focusInput && option !== '') {
                    this.focusChoiceNumberInput();
                }

                return false;
            };

            if (screen.is_required && option === '') {
                return fail('Elige una opción para continuar.');
            }

            if (option === '') {
                return true;
            }

            if (rawNumber === '') {
                return fail('Escribe el valor correspondiente a la opción elegida.');
            }

            const number = Number(rawNumber);

            if (! Number.isFinite(number)) {
                return fail('Escribe un número válido.');
            }

            const min = screen.min !== null && screen.min !== undefined && String(screen.min) !== ''
                ? Number(screen.min)
                : null;
            const max = screen.max !== null && screen.max !== undefined && String(screen.max) !== ''
                ? Number(screen.max)
                : null;

            if (min !== null && Number.isFinite(min) && number < min) {
                return fail(`El número debe ser mayor o igual a ${screen.min}.`);
            }

            if (max !== null && Number.isFinite(max) && number > max) {
                return fail(`El número debe ser menor o igual a ${screen.max}.`);
            }

            this.answers = {
                ...this.answers,
                [screen.id]: {
                    option,
                    value: number,
                },
            };

            return true;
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

            if (screen.type === 'single_choice_with_number') {
                return this.validateChoiceNumberAnswer(true);
            }

            if (screen.type === 'multiple_choice') {
                const selected = Array.isArray(value) ? value : [];

                if (screen.is_required && selected.length === 0) {
                    return this.fail('Selecciona al menos una opción para continuar.');
                }

                return true;
            }

            if (screen.type === 'list_with_quantities') {
                if (value !== undefined && value !== null && (typeof value !== 'object' || Array.isArray(value))) {
                    return this.fail('Las cantidades no son válidas.');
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

                    if (! /^\d+$/.test(raw)) {
                        return this.fail(`Escribe una cantidad entera mayor o igual a 0 para «${option.label}».`);
                    }

                    const quantity = Number(raw);

                    if (! Number.isSafeInteger(quantity) || quantity < 0) {
                        return this.fail(`Escribe una cantidad entera mayor o igual a 0 para «${option.label}».`);
                    }

                    normalized[option.key] = quantity;

                    if (quantity > 0) {
                        hasPositive = true;
                    }
                }

                if (screen.is_required && ! hasPositive) {
                    return this.fail('Escribe al menos una cantidad mayor a 0 para continuar.');
                }

                this.answers = { ...this.answers, [screen.id]: normalized };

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

        saveAndGo(button) {
            if (! button || ! this.runner) {
                return;
            }

            if (! this.validateCurrent()) {
                return;
            }

            const targetId = Number(button.target_screen_id);
            if (Number.isInteger(targetId) && this.runner.screensById[targetId]) {
                this.runner.answers = cloneAnswers(this.answers);
                this.runner.goTo(targetId);
                this.validationError = '';
                this.syncFromRunner();
            } else {
                this.runner.completed = true;
                this.currentScreen = null;
                this.completed = true;
            }
        },

        destinationTitle(screenId) {
            const target = this.runner?.screensById[Number(screenId)];

            return target?.title || 'Sin destino';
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

            if (this.completed || this.currentScreen?.type === 'save') {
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

            if (this.currentScreen.type === 'save') {
                return 'Listo para guardar';
            }

            return this.currentScreen.flowId === 'main' ? 'Flujo principal' : 'Rama';
        },
    }));
};

document.addEventListener('alpine:init', () => registerFormFlowSimulator(window.Alpine));
document.addEventListener('alpine:init', () => registerProjectActivationQr(window.Alpine));

const registerProjectRecordsMap = (Alpine) => {
    if (! Alpine || window.__projectRecordsMapRegistered) {
        return;
    }

    window.__projectRecordsMapRegistered = true;

    Alpine.data('projectRecordsMap', (initialPoints = [], showDetails = true) => ({
        map: null,
        directMarkers: [],
        markersById: new Map(),
        points: Array.isArray(initialPoints) ? initialPoints : [],
        pointCount: Array.isArray(initialPoints) ? initialPoints.length : 0,
        showDetails: Boolean(showDetails),

        init() {
            this.$nextTick(() => this.initializeMap());
        },

        initializeMap() {
            if (! this.$refs.mapContainer || this.map || this.$refs.mapContainer.offsetParent === null) {
                return;
            }

            this.map = L.map(this.$refs.mapContainer, {
                scrollWheelZoom: false,
            }).setView([4.5709, -74.2973], 6);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(this.map);

            this.updatePoints(this.points);
        },

        showMap() {
            const revealMap = () => {
                this.$nextTick(() => {
                    this.initializeMap();
                    requestAnimationFrame(() => {
                        this.map?.invalidateSize();
                        this.updatePoints(this.points);
                    });
                });
            };

            revealMap();
            setTimeout(revealMap, 100);
        },

        updatePoints(points) {
            const safePoints = Array.isArray(points) ? points : [];
            this.points = safePoints;

            if (! this.map) {
                this.pointCount = safePoints.length;
                return;
            }

            this.directMarkers.forEach((marker) => marker.remove());
            this.directMarkers = [];
            this.markersById.clear();
            const validPoints = [];

            safePoints.forEach((point) => {
                const latitude = Number(point.lat);
                const longitude = Number(point.lng);

                if (
                    ! Number.isFinite(latitude)
                    || ! Number.isFinite(longitude)
                    || latitude < -90
                    || latitude > 90
                    || longitude < -180
                    || longitude > 180
                ) {
                    return;
                }

                validPoints.push({ point, latitude, longitude });
            });

            const bounds = [];

            validPoints.forEach(({ point, latitude, longitude }) => {
                const markerColor = point.flag === 'ok' ? '#1F5C33' : '#F59E0B';
                const marker = L.marker([latitude, longitude], {
                    icon: L.divIcon({
                        className: 'project-record-map-marker',
                        html: `<span style="display:block;width:28px;height:28px;border:3px solid #fff;border-radius:50% 50% 50% 0;background:${markerColor};box-shadow:0 2px 8px rgba(0,0,0,.35);transform:rotate(-45deg)"><span style="display:block;width:8px;height:8px;margin:7px;border-radius:9999px;background:#fff"></span></span>`,
                        iconSize: [28, 28],
                        iconAnchor: [14, 28],
                        popupAnchor: [0, -26],
                    }),
                    zIndexOffset: 500,
                });

                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
                })[c]);
                const safeCollector = escapeHtml(point.collector || '');
                const accLabel = point.accuracy !== null && point.accuracy !== undefined
                    ? `±${point.accuracy} m`
                    : 'Sin precisión';
                const details = Array.isArray(point.details)
                    ? point.details.slice(0, 6).map((detail) => `
                        <span style="display:block;color:#4b5563;font-size:11px;line-height:1.35;margin-top:3px">
                            <strong style="color:#10261A">${escapeHtml(detail.label)}</strong>: ${escapeHtml(detail.value)}
                        </span>
                    `).join('')
                    : '';
                const detailButton = this.showDetails
                    ? `
                        <button
                            type="button"
                            onclick="window.dispatchEvent(new CustomEvent('open-record-detail-from-map', { detail: { id: ${Number(point.id)} } }))"
                            style="margin-top:7px;background:#1F5C33;color:#fff;border:0;border-radius:9999px;padding:4px 12px;font-size:12px;font-weight:600;cursor:pointer"
                        >
                            Ver detalle
                        </button>
                    `
                    : '';

                marker.bindPopup(`
                    <div style="font-family:system-ui,sans-serif;min-width:190px;max-width:280px">
                        <strong style="color:#10261A;font-size:13px">${safeCollector}</strong><br/>
                        <span style="color:#4b5563;font-size:12px">${point.date || ''} · v${point.version ?? ''}</span><br/>
                        <span style="color:#4b5563;font-size:12px">GPS: ${accLabel} · Fotos: ${point.photos ?? 0}</span><br/>
                        <span style="color:#4b5563;font-family:ui-monospace,monospace;font-size:11px">${latitude.toFixed(6)}, ${longitude.toFixed(6)}</span><br/>
                        ${details}
                        ${detailButton}
                    </div>
                `);

                marker.addTo(this.map);
                this.directMarkers.push(marker);
                this.markersById.set(Number(point.id), marker);
                bounds.push([latitude, longitude]);
            });

            this.pointCount = bounds.length;

            const focusPoints = () => {
                this.map?.invalidateSize();

                if (bounds.length === 1) {
                    this.map?.setView(bounds[0], 18, { animate: false });
                } else if (bounds.length > 1) {
                    const latitudes = bounds.map(([latitude]) => latitude);
                    const longitudes = bounds.map(([, longitude]) => longitude);
                    const minLatitude = Math.min(...latitudes);
                    const maxLatitude = Math.max(...latitudes);
                    const minLongitude = Math.min(...longitudes);
                    const maxLongitude = Math.max(...longitudes);
                    const pointsAreClose = maxLatitude - minLatitude < 0.001 && maxLongitude - minLongitude < 0.001;

                    if (pointsAreClose) {
                        this.map?.setView([
                            (minLatitude + maxLatitude) / 2,
                            (minLongitude + maxLongitude) / 2,
                        ], 18, { animate: false });
                    } else {
                        this.map?.fitBounds(bounds, { padding: [48, 48], maxZoom: 17, animate: false });
                    }
                }
            };

            requestAnimationFrame(focusPoints);
            setTimeout(focusPoints, 250);
        },

        focusPoint(recordId) {
            const id = Number(recordId);
            const point = this.points.find((item) => Number(item.id) === id);
            const marker = this.markersById.get(id);

            if (! point || ! marker || ! this.map) {
                return;
            }

            this.directMarkers.forEach((item) => item.setZIndexOffset(500));
            marker.setZIndexOffset(1000);
            this.$refs.mapContainer?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            this.map.invalidateSize();
            this.map.setView([Number(point.lat), Number(point.lng)], 18, { animate: true });
            setTimeout(() => marker.openPopup(), 250);
        },

        destroy() {
            this.directMarkers.forEach((marker) => marker.remove());
            this.directMarkers = [];
            this.markersById.clear();
            this.map?.remove();
            this.map = null;
        },
    }));
};

document.addEventListener('alpine:init', () => registerProjectRecordsMap(window.Alpine));

if (window.Alpine) {
    registerFormFlowSimulator(window.Alpine);
    registerProjectActivationQr(window.Alpine);
    registerProjectRecordsMap(window.Alpine);
}
