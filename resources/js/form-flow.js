function isSingleSelectionType(type) {
    return type === 'single_choice' || type === 'single_choice_with_number';
}

function selectedOptionKey(type, answer) {
    if (type === 'single_choice_with_number') {
        if (!answer || typeof answer !== 'object' || Array.isArray(answer)) {
            return null;
        }

        return answer.option ?? null;
    }

    return answer ?? null;
}

function normalizeDefinition(definition) {
    const rawScreens = Array.isArray(definition?.screens) ? definition.screens : [];
    const screensById = {};
    const flowGroups = {};

    rawScreens.forEach((raw) => {
        const id = Number(raw.id);
        const flowId = typeof raw.flowId === 'string' && raw.flowId !== '' ? raw.flowId : 'main';
        const screen = {
            ...raw,
            id,
            flowId,
            order: Number(raw.order ?? 0),
            type: String(raw.type ?? ''),
            source_guid: raw.source_guid === null || raw.source_guid === undefined ? null : String(raw.source_guid),
            title: String(raw.title ?? ''),
            help: String(raw.help ?? ''),
            is_required: Boolean(raw.is_required),
            is_return_point: Boolean(raw.is_return_point),
            options: Array.isArray(raw.options) ? raw.options : [],
            next_screen_id: raw.next_screen_id === null || raw.next_screen_id === undefined
                ? null
                : Number(raw.next_screen_id),
            buttons: Array.isArray(raw.buttons) ? raw.buttons : [],
        };

        screensById[id] = screen;
        flowGroups[flowId] = flowGroups[flowId] || [];
        flowGroups[flowId].push(screen);
    });

    const flowIds = {};

    Object.keys(flowGroups).forEach((flowId) => {
        flowGroups[flowId].sort((a, b) => (a.order - b.order) || (a.id - b.id));
        flowIds[flowId] = flowGroups[flowId].map((screen) => screen.id);
    });

    const branchTrigger = {};

    Object.values(screensById).forEach((screen) => {
        screen.options.forEach((option) => {
            const branchFlowId = option?.branch_flow_id;

            if (
                typeof branchFlowId === 'string'
                && Array.isArray(flowIds[branchFlowId])
                && flowIds[branchFlowId].length > 0
                && !branchTrigger[branchFlowId]
            ) {
                branchTrigger[branchFlowId] = {
                    screenId: screen.id,
                    optionKey: option.key,
                };
            }
        });
    });

    let startScreenId = Number(definition?.startScreenId);

    if (!screensById[startScreenId]) {
        startScreenId = flowIds.main?.[0] ?? Object.values(screensById)[0]?.id ?? null;
    }

    return {
        screensById,
        flowIds,
        branchTrigger,
        startScreenId: startScreenId ?? null,
    };
}

function nextAfterInFlow(flowIds, branchTrigger, screensById, flowId, screenId, guard) {
    if (guard.has(flowId)) {
        return null;
    }

    guard.add(flowId);

    const ids = flowIds[flowId] || [];
    const index = ids.indexOf(screenId);

    if (index !== -1 && index + 1 < ids.length) {
        return ids[index + 1];
    }

    if (flowId === 'main') {
        return null;
    }

    const trigger = branchTrigger[flowId];

    if (!trigger) {
        return null;
    }

    const parentScreen = screensById[trigger.screenId];

    if (!parentScreen) {
        return null;
    }

    return nextAfterInFlow(flowIds, branchTrigger, screensById, parentScreen.flowId, parentScreen.id, guard);
}

function resolveNextScreenId(normalized, screenId, selectedOptionKey = null) {
    const screen = normalized.screensById[screenId];

    if (!screen) {
        return null;
    }

    if (isSingleSelectionType(screen.type) && selectedOptionKey !== null && selectedOptionKey !== undefined) {
        const selected = String(selectedOptionKey);
        const option = screen.options.find((candidate) => String(candidate.key) === selected);
        const targetScreenId = Number(option?.target_screen_id);

        if (Number.isInteger(targetScreenId) && normalized.screensById[targetScreenId]) {
            return targetScreenId;
        }

        const branchFlowId = option?.branch_flow_id;

        if (
            typeof branchFlowId === 'string'
            && Array.isArray(normalized.flowIds[branchFlowId])
            && normalized.flowIds[branchFlowId].length > 0
        ) {
            return normalized.flowIds[branchFlowId][0];
        }
    }

    const directNext = Number(screen.next_screen_id);

    if (Number.isInteger(directNext) && normalized.screensById[directNext]) {
        return directNext;
    }

    if (definitionUsesGraph(normalized)) {
        return null;
    }

    return nextAfterInFlow(
        normalized.flowIds,
        normalized.branchTrigger,
        normalized.screensById,
        screen.flowId,
        screen.id,
        new Set(),
    );
}

function definitionUsesGraph(normalized) {
    return Object.values(normalized.screensById).some((screen) =>
        screen.source_guid !== null
        || (screen.type !== 'start' && screen.next_screen_id !== null)
        || screen.buttons.length > 0
        || screen.options.some((option) => option.target_screen_id !== null && option.target_screen_id !== undefined)
    );
}

function edgesForScreen(normalized, screen, { includeSaveButtons = false, excludeDuplicateSaveEdges = false } = {}) {
    const edges = new Set();
    const directNext = Number(screen.next_screen_id);
    const nextId = Number.isInteger(directNext) && normalized.screensById[directNext]
        ? directNext
        : definitionUsesGraph(normalized)
          ? null
          : nextAfterInFlow(
              normalized.flowIds,
              normalized.branchTrigger,
              normalized.screensById,
              screen.flowId,
              screen.id,
              new Set(),
          );

    const saveTargets = new Set(
        screen.buttons
            .map((button) => Number(button?.target_screen_id))
            .filter((target) => Number.isInteger(target))
    );

    if (
        nextId !== null
        && !(
            excludeDuplicateSaveEdges
            && (saveTargets.has(nextId) || screen.type === 'save')
        )
    ) {
        edges.add(nextId);
    }

    if (isSingleSelectionType(screen.type)) {
        screen.options.forEach((option) => {
            const target = Number(option?.target_screen_id);
            if (Number.isInteger(target) && normalized.screensById[target]) {
                edges.add(target);
                return;
            }

            const branchFlowId = option?.branch_flow_id;

            if (
                typeof branchFlowId === 'string'
                && Array.isArray(normalized.flowIds[branchFlowId])
                && normalized.flowIds[branchFlowId].length > 0
            ) {
                edges.add(normalized.flowIds[branchFlowId][0]);
            }
        });
    }

    screen.options.forEach((option) => {
        const target = Number(option?.target_screen_id);
        if (!isSingleSelectionType(screen.type) && Number.isInteger(target) && normalized.screensById[target]) {
            edges.add(target);
        }
    });

    if (includeSaveButtons) {
        screen.buttons.forEach((button) => {
            const target = Number(button?.target_screen_id);
            if (Number.isInteger(target) && normalized.screensById[target]) {
                edges.add(target);
            }
        });
    }

    return Array.from(edges);
}

function screenLabel(screen) {
    const title = String(screen?.title ?? '').trim();

    return `«${title !== '' ? title : 'Sin título'}»`;
}

export function analyzeFormFlow(definition) {
    const normalized = normalizeDefinition(definition);
    const issues = [];
    const allScreens = Object.values(normalized.screensById);

    if (normalized.startScreenId === null || !normalized.screensById[normalized.startScreenId]) {
        issues.push({
            type: 'unreachable',
            title: 'Pantalla inalcanzable',
            message: 'No encontramos la pantalla de inicio del formulario. Agrega una pantalla de inicio para poder recorrerlo.',
            screen_id: null,
        });
    } else {
        const reachable = new Set([normalized.startScreenId]);
        const queue = [normalized.startScreenId];

        while (queue.length > 0) {
            const currentId = queue.shift();
            const currentScreen = normalized.screensById[currentId];

            if (!currentScreen) {
                continue;
            }

            edgesForScreen(normalized, currentScreen, { includeSaveButtons: true }).forEach((nextId) => {
                if (normalized.screensById[nextId] && !reachable.has(nextId)) {
                    reachable.add(nextId);
                    queue.push(nextId);
                }
            });
        }

        allScreens.forEach((screen) => {
            if (!reachable.has(screen.id)) {
                issues.push({
                    type: 'unreachable',
                    title: 'Pantalla inalcanzable',
                    message: `La pantalla ${screenLabel(screen)} no se puede alcanzar desde el inicio. Revisa si la opción que abre esa rama todavía está disponible en su pantalla.`,
                    screen_id: screen.id,
                });
            }
        });
    }

    const color = {};
    const stack = [];
    let cycleReported = false;

    const visit = (screenId) => {
        if (cycleReported) {
            return;
        }

        color[screenId] = 1;
        stack.push(screenId);
        const screen = normalized.screensById[screenId];

        if (screen) {
            edgesForScreen(normalized, screen, { excludeDuplicateSaveEdges: true }).forEach((nextId) => {
                if (!normalized.screensById[nextId]) {
                    return;
                }

                const nextColor = color[nextId] ?? 0;

                if (nextColor === 0) {
                    visit(nextId);
                } else if (nextColor === 1) {
                    const position = stack.indexOf(nextId);
                    const cycleIds = stack.slice(position === -1 ? 0 : position);
                    const names = cycleIds.map((id) => screenLabel(normalized.screensById[id]));
                    names.push(screenLabel(normalized.screensById[nextId]));

                    issues.push({
                        type: 'cycle',
                        title: 'Ciclo en el flujo',
                        message: `Hay un ciclo en el flujo: ${names.join(' → ')}. La persona quedaría dando vueltas sin poder terminar el formulario.`,
                        screen_id: nextId,
                    });
                    cycleReported = true;
                }
            });
        }

        stack.pop();
        color[screenId] = 2;
    };

    allScreens.forEach((screen) => {
        if ((color[screen.id] ?? 0) === 0 && !cycleReported) {
            visit(screen.id);
        }
    });

    allScreens.forEach((screen) => {
        if (
            screen.type !== 'single_choice'
            && screen.type !== 'single_choice_with_number'
            && screen.type !== 'multiple_choice'
            && screen.type !== 'list_with_quantities'
        ) {
            return;
        }

        const hasCatalog = screen.catalog_id !== null && screen.catalog_id !== undefined;

        if (hasCatalog) {
            if (screen.catalog_missing) {
                issues.push({
                    type: 'empty_list',
                    title: 'Lista vacía',
                    message: `La pantalla ${screenLabel(screen)} usa una lista que ya no está disponible. Elige otra lista o escribe opciones propias.`,
                    screen_id: screen.id,
                });
            } else if (screen.options.length === 0) {
                const catalogName = screen.catalog_name ? `«${screen.catalog_name}»` : 'seleccionada';

                issues.push({
                    type: 'empty_list',
                    title: 'Lista vacía',
                    message: `La pantalla ${screenLabel(screen)} usa la lista ${catalogName}, que está vacía. Agrega elementos a la lista o escribe opciones propias.`,
                    screen_id: screen.id,
                });
            }

            return;
        }

        if (screen.options.length === 0) {
            issues.push({
                type: 'empty_list',
                title: 'Lista vacía',
                message: `La pantalla ${screenLabel(screen)} no tiene opciones. Agrega al menos una opción para que la persona pueda responder.`,
                screen_id: screen.id,
            });
        }
    });

    return issues;
}

export function createFormFlow(definition) {
    const normalized = normalizeDefinition(definition);

    const runner = {
        screensById: normalized.screensById,
        flowIds: normalized.flowIds,
        branchTrigger: normalized.branchTrigger,
        startScreenId: normalized.startScreenId,
        currentScreenId: null,
        answers: {},
        history: [],
        visitedScreenIds: [],
        completed: false,

        start() {
            this.currentScreenId = this.startScreenId;
            this.answers = {};
            this.history = [];
            this.visitedScreenIds = this.currentScreenId !== null ? [this.currentScreenId] : [];
            this.completed = this.currentScreenId === null;
        },

        restart() {
            this.start();
        },

        getScreen(screenId) {
            return this.screensById[screenId] ?? null;
        },

        getCurrentScreen() {
            return this.currentScreenId !== null ? this.screensById[this.currentScreenId] ?? null : null;
        },

        getAnswer(screenId) {
            return this.answers[screenId];
        },

        setAnswer(value, screenId = this.currentScreenId) {
            if (screenId !== null) {
                this.answers[screenId] = value;
            }
        },

        getNextScreenId(screenId, selectedOptionKey = null) {
            return resolveNextScreenId(normalized, screenId, selectedOptionKey);
        },

        goNext() {
            if (this.completed) {
                return false;
            }

            const current = this.getCurrentScreen();

            if (!current) {
                return false;
            }

            const optionKey = isSingleSelectionType(current.type)
                ? selectedOptionKey(current.type, this.answers[current.id])
                : null;
            const nextId = resolveNextScreenId(normalized, current.id, optionKey);

            this.history.push(current.id);

            if (nextId !== null && this.screensById[nextId]?.type === 'start') {
                this.start();

                return true;
            }

            if (nextId === null || !this.screensById[nextId]) {
                this.completed = true;

                return true;
            }

            this.currentScreenId = nextId;
            this.completed = false;

            if (!this.visitedScreenIds.includes(nextId)) {
                this.visitedScreenIds.push(nextId);
            }

            return true;
        },

        goTo(screenId) {
            const targetId = Number(screenId);
            const target = this.screensById[targetId];

            if (! target) {
                return false;
            }

            if (target.type === 'start' && targetId === this.startScreenId) {
                this.start();

                return true;
            }

            if (this.currentScreenId !== null) {
                this.history.push(this.currentScreenId);
            }

            this.currentScreenId = targetId;
            this.completed = false;

            if (! this.visitedScreenIds.includes(targetId)) {
                this.visitedScreenIds.push(targetId);
            }

            return true;
        },

        goBack() {
            if (this.history.length === 0) {
                return false;
            }

            this.currentScreenId = this.history.pop();

            if (this.screensById[this.currentScreenId]?.type === 'start') {
                this.start();

                return true;
            }

            this.completed = false;

            return true;
        },

        returnToReturnPoint(screenId) {
            const target = this.screensById[screenId];

            if (!target || !target.is_return_point) {
                return false;
            }

            if (this.currentScreenId !== null) {
                this.history.push(this.currentScreenId);
            }

            this.currentScreenId = target.id;
            this.completed = false;

            if (!this.visitedScreenIds.includes(target.id)) {
                this.visitedScreenIds.push(target.id);
            }

            return true;
        },

        getReturnPoints() {
            return Object.values(this.screensById).filter((screen) => screen.is_return_point);
        },

        getVisitedReturnPoints() {
            return this.visitedScreenIds
                .map((screenId) => this.screensById[screenId])
                .filter((screen) => Boolean(screen?.is_return_point));
        },

        getPath() {
            if (this.completed) {
                return [...this.history];
            }

            return this.currentScreenId !== null
                ? [...this.history, this.currentScreenId]
                : [...this.history];
        },
    };

    runner.start();

    return runner;
}
