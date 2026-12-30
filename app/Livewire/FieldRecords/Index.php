<?php

namespace App\Livewire\FieldRecords;

use App\Models\FieldReport;
use App\Models\Project;
use App\Models\Record;
use App\Models\User;
use App\Services\FieldReportService;
use App\Services\ProjectRecordQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Registros de campo'])]
class Index extends Component
{
    use WithPagination;

    public string $selectedProjectId = '';

    public string $selectedReportId = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $perPage = '25';

    public string $collectorId = '';

    public string $workerDocument = '';

    public string $deviceId = '';

    public string $choiceScreenId = '';

    public string $choiceOptionKey = '';

    public string $dynamicFilterColumnId = '';

    public string $dynamicFilterValue = '';

    /**
     * @var array<string, string>
     */
    public array $columnFilters = [];

    public string $activeView = 'table';

    public bool $editing = false;

    #[Locked]
    public ?int $editingReportId = null;

    #[Locked]
    public ?int $editingColumnIndex = null;

    public string $reportName = '';

    public string $reportDescription = '';

    public string $columnLabel = '';

    /**
     * @var list<string>
     */
    public array $columnSourceIds = [];

    /**
     * @var list<array{label: string, screen_ids: list<string>}>
     */
    public array $columns = [];

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    public function boot(): void
    {
        $this->authorize('viewAny', FieldReport::class);
    }

    public function mount(): void
    {
        $this->resetReportFilters();
        $user = auth()->user();
        $projectId = (int) request()->query('project', 0);

        if (! $user instanceof User || $projectId <= 0) {
            return;
        }

        $project = Project::visibleTo($user)->find($projectId);

        if ($project === null) {
            return;
        }

        $this->selectedProjectId = (string) $project->id;
        $reportId = (int) request()->query('report', 0);

        if ($reportId > 0) {
            $report = $project->fieldReports()->with('columns')->find($reportId);

            if ($report !== null && $user->can('view', $report)) {
                $this->selectedReportId = (string) $report->id;
            }
        }
    }

    public function updatedSelectedProjectId(): void
    {
        $this->selectedReportId = '';
        $this->resetReportFilters();
        $this->cancelEditor(false);
        $this->resetPage();
    }

    public function updatedSelectedReportId(): void
    {
        $this->resetReportFilters();
        $this->cancelEditor(false);
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, $this->pageSizeOptions(), true)
            ? (string) ((int) $this->perPage)
            : '25';
        $this->resetPage();
    }

    public function updatedCollectorId(): void
    {
        $this->resetPage();
    }

    public function updatedWorkerDocument(): void
    {
        $this->resetPage();
    }

    public function updatedDeviceId(): void
    {
        $this->resetPage();
    }

    public function updatedChoiceScreenId(): void
    {
        $this->choiceOptionKey = '';
        $this->resetPage();
    }

    public function updatedChoiceOptionKey(): void
    {
        $this->resetPage();
    }

    public function updatedDynamicFilterColumnId(): void
    {
        $this->dynamicFilterValue = '';
    }

    public function selectReport(int $reportId): void
    {
        $report = $this->findSelectedProjectReport($reportId);

        if ($report === null) {
            return;
        }

        $this->authorize('view', $report);
        $this->selectedReportId = (string) $report->id;
        $this->resetReportFilters();
        $this->cancelEditor(false);
        $this->resetPage();
    }

    public function selectReportView(string $view): void
    {
        if (in_array($view, ['table', 'map'], true)) {
            $this->activeView = $view;

            if ($view === 'map') {
                $this->dispatch('field-report-map-shown');
            }
        }
    }

    public function addColumnFilter(
        FieldReportService $reportService,
        ProjectRecordQueryService $recordService,
    ): void
    {
        $report = $this->selectedReport();
        $project = $this->selectedProject();
        $column = $report?->columns->first(
            fn ($item): bool => (string) $item->id === $this->dynamicFilterColumnId,
        );

        if ($report === null || $project === null || $column === null || $this->dynamicFilterValue === '') {
            return;
        }

        $rows = $reportService->formatRecords(
            $recordService->buildQuery($project, $this->recordFilters())->get(),
            $report,
        );
        $availableFilters = $reportService->columnFilterOptions($rows, $report);
        $availableValues = $availableFilters[$this->dynamicFilterColumnId]['options'] ?? [];

        if (! array_key_exists($this->dynamicFilterValue, $availableValues)) {
            $this->showFeedback('error', 'El valor seleccionado ya no está disponible con los filtros actuales.');

            return;
        }

        $this->columnFilters[$this->dynamicFilterColumnId] = $this->dynamicFilterValue;
        $this->dynamicFilterColumnId = '';
        $this->dynamicFilterValue = '';
        $this->resetPage();
    }

    public function removeColumnFilter(string $columnId): void
    {
        unset($this->columnFilters[$columnId]);
        $this->resetPage();
    }

    public function startCreateReport(): void
    {
        $project = $this->selectedProject();

        if ($project === null) {
            $this->showFeedback('error', 'Selecciona un proyecto válido antes de crear el reporte.');

            return;
        }

        $this->authorize('create', [FieldReport::class, $project]);
        $this->resetValidation();
        $this->editingReportId = null;
        $this->reportName = '';
        $this->reportDescription = '';
        $this->columns = [];
        $this->editing = true;
        $this->selectedReportId = '';
        $this->resetReportFilters();
    }

    public function startEditReport(): void
    {
        $report = $this->selectedReport();

        if ($report === null) {
            return;
        }

        $this->authorize('update', $report);
        $this->resetValidation();
        $this->editingReportId = $report->id;
        $this->reportName = $report->name;
        $this->reportDescription = $report->description ?? '';
        $this->columns = $report->columns->map(fn ($column): array => [
            'label' => $column->label,
            'screen_ids' => array_map('strval', $column->screen_ids),
        ])->values()->all();
        $this->editing = true;
    }

    public function openCreateColumnModal(): void
    {
        if (count($this->columns) >= 50) {
            $this->showFeedback('error', 'Un reporte puede tener máximo 50 columnas.');

            return;
        }

        $this->editingColumnIndex = null;
        $this->columnLabel = '';
        $this->columnSourceIds = [];
        $this->resetValidation();
        $this->dispatch('open-modal', 'field-report-column-modal');
    }

    public function openEditColumnModal(int $index): void
    {
        $column = $this->columns[$index] ?? null;

        if (! is_array($column)) {
            return;
        }

        $this->editingColumnIndex = $index;
        $this->columnLabel = (string) ($column['label'] ?? '');
        $this->columnSourceIds = array_map(
            'strval',
            is_array($column['screen_ids'] ?? null) ? $column['screen_ids'] : [],
        );
        $this->resetValidation();
        $this->dispatch('open-modal', 'field-report-column-modal');
    }

    public function closeColumnModal(): void
    {
        $this->editingColumnIndex = null;
        $this->columnLabel = '';
        $this->columnSourceIds = [];
        $this->resetValidation();
        $this->dispatch('close-modal', 'field-report-column-modal');
    }

    public function saveColumn(FieldReportService $service): void
    {
        $project = $this->selectedProject();

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return;
        }

        $this->columnLabel = trim($this->columnLabel);
        $this->columnSourceIds = array_values(array_unique(array_map('strval', $this->columnSourceIds)));
        $allowedSourceIds = array_map('strval', array_keys($service->screensForProject($project)));
        $allowedSourceIds = array_merge($allowedSourceIds, array_keys(FieldReportService::RECORD_SOURCES));

        $validated = $this->validate([
            'columnLabel' => ['required', 'string', 'max:120'],
            'columnSourceIds' => ['required', 'array', 'min:1'],
            'columnSourceIds.*' => ['required', 'string', Rule::in($allowedSourceIds)],
        ], [
            'columnLabel.required' => 'Escribe el título de la columna.',
            'columnSourceIds.required' => 'Selecciona al menos una fuente de información.',
            'columnSourceIds.min' => 'Selecciona al menos una fuente de información.',
            'columnSourceIds.*.in' => 'La fuente seleccionada ya no está disponible.',
        ]);

        foreach ($this->columns as $index => $column) {
            if (
                $index !== $this->editingColumnIndex
                && strcasecmp((string) ($column['label'] ?? ''), $validated['columnLabel']) === 0
            ) {
                $this->addError('columnLabel', 'Ya existe otra columna con este título.');

                return;
            }
        }

        $column = [
            'label' => $validated['columnLabel'],
            'screen_ids' => $validated['columnSourceIds'],
        ];

        if ($this->editingColumnIndex !== null && array_key_exists($this->editingColumnIndex, $this->columns)) {
            $this->columns[$this->editingColumnIndex] = $column;
        } else {
            $this->columns[] = $column;
        }

        $this->columns = array_values($this->columns);
        $this->closeColumnModal();
    }

    public function removeColumn(int $index): void
    {
        if (! array_key_exists($index, $this->columns)) {
            return;
        }

        unset($this->columns[$index]);
        $this->columns = array_values($this->columns);
        $this->resetValidation();
    }

    public function reorderColumns(int $from, int $to): void
    {
        if (
            $from === $to
            || ! array_key_exists($from, $this->columns)
            || ! array_key_exists($to, $this->columns)
        ) {
            return;
        }

        $column = $this->columns[$from];
        unset($this->columns[$from]);
        $remaining = array_values($this->columns);
        array_splice($remaining, $to, 0, [$column]);
        $this->columns = $remaining;
    }

    public function saveReport(FieldReportService $service): void
    {
        $project = $this->selectedProject();

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return;
        }

        $target = null;

        if ($this->editingReportId !== null) {
            $target = FieldReport::query()
                ->where('project_id', $project->id)
                ->with('project')
                ->find($this->editingReportId);

            if ($target === null) {
                $this->showFeedback('error', 'El reporte que intentas editar ya no está disponible.');
                $this->cancelEditor();

                return;
            }

            $this->authorize('update', $target);
        } else {
            $this->authorize('create', [FieldReport::class, $project]);
        }

        $this->reportName = trim($this->reportName);
        $this->reportDescription = trim($this->reportDescription);
        $this->columns = array_values(array_map(fn (mixed $column): array => is_array($column)
            ? [
                'label' => trim(is_scalar($column['label'] ?? null) ? (string) $column['label'] : ''),
                'screen_ids' => is_array($column['screen_ids'] ?? null)
                    ? array_values($column['screen_ids'])
                    : [],
            ]
            : [
                'label' => '',
                'screen_ids' => [],
            ], $this->columns));

        $allowedSourceIds = array_merge(
            array_map('strval', array_keys($service->screensForProject($project))),
            array_keys(FieldReportService::RECORD_SOURCES),
        );

        $validated = $this->validate([
            'reportName' => [
                'required',
                'string',
                'max:120',
                Rule::unique('field_reports', 'name')
                    ->where('project_id', $project->id)
                    ->ignore($this->editingReportId),
            ],
            'reportDescription' => ['nullable', 'string', 'max:1000'],
            'columns' => ['required', 'array', 'min:1', 'max:50'],
            'columns.*.label' => ['required', 'string', 'max:120', 'distinct'],
            'columns.*.screen_ids' => ['required', 'array', 'min:1'],
            'columns.*.screen_ids.*' => ['required', 'string', Rule::in($allowedSourceIds)],
        ], [
            'reportName.unique' => 'Este proyecto ya tiene un reporte con ese nombre.',
            'columns.min' => 'Agrega al menos una columna al reporte.',
            'columns.*.label.distinct' => 'Los títulos de las columnas deben ser diferentes.',
            'columns.*.screen_ids.required' => 'Selecciona al menos una fuente de información para esta columna.',
            'columns.*.screen_ids.min' => 'Selecciona al menos una fuente de información para esta columna.',
            'columns.*.screen_ids.*.in' => 'La fuente seleccionada ya no está disponible para este proyecto.',
        ]);

        $report = DB::transaction(function () use ($project, $target, $validated): FieldReport {
            $report = $target ?? new FieldReport;
            $report->project_id = $project->id;
            $report->name = $validated['reportName'];
            $report->description = ($validated['reportDescription'] ?? null) ?: null;

            if (! $report->exists) {
                $report->created_by = auth()->id();
            }

            $report->save();
            $report->columns()->delete();

            foreach ($validated['columns'] as $index => $column) {
                $report->columns()->create([
                    'label' => $column['label'],
                    'screen_ids' => array_map('strval', $column['screen_ids']),
                    'sort_order' => $index,
                ]);
            }

            return $report;
        });

        $wasEditing = $target !== null;
        $this->editing = false;
        $this->editingReportId = null;
        $this->selectedReportId = (string) $report->id;
        $this->resetReportFilters();
        $this->resetPage();
        $this->showFeedback(
            'success',
            $wasEditing ? 'Reporte actualizado correctamente.' : 'Reporte creado correctamente.',
        );
    }

    public function cancelEditor(bool $clearFeedback = true): void
    {
        $this->dispatch('close-modal', 'field-report-column-modal');
        $this->editing = false;
        $this->editingReportId = null;
        $this->reportName = '';
        $this->reportDescription = '';
        $this->columns = [];
        $this->editingColumnIndex = null;
        $this->columnLabel = '';
        $this->columnSourceIds = [];
        $this->resetValidation();

        if ($clearFeedback) {
            $this->feedbackMessage = '';
        }
    }

    public function deleteReport(): void
    {
        $report = $this->selectedReport();

        if ($report === null) {
            $this->showFeedback('error', 'El reporte seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('delete', $report);
        $report->delete();
        $this->selectedReportId = '';
        $this->resetReportFilters();
        $this->cancelEditor(false);
        $this->showFeedback('success', 'Reporte eliminado correctamente.');
    }

    public function clearFilters(): void
    {
        $this->resetReportFilters(false);
        $this->resetPage();
    }

    public function render(FieldReportService $reportService, ProjectRecordQueryService $recordService): View
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $projects = Project::visibleTo($user)
            ->orderBy('name')
            ->get(['id', 'name', 'status']);

        $project = $this->selectedProject();
        $reports = collect();
        $selectedReport = null;
        $screens = [];
        $recordSources = FieldReportService::RECORD_SOURCES;
        $sourceLabels = array_map(
            fn (array $source): string => $source['label'],
            $recordSources,
        );
        $records = null;
        $reportRows = collect();
        $canCreate = false;
        $canUpdate = false;
        $canDelete = false;
        $canExport = false;
        $collectors = [];
        $workers = [];
        $devices = [];
        $choiceScreenOptions = [];
        $selectedScreenChoices = [];
        $dynamicFilterColumns = [];
        $dynamicFilterValues = [];
        $mapPoints = [];
        $exportQuery = [];
        $hasFilters = false;
        $locatedRecordsCount = 0;

        if ($project !== null) {
            $reports = $project->fieldReports()
                ->withCount('columns')
                ->get();

            if ($this->editing) {
                $screens = $reportService->screensForProject($project);

                foreach ($screens as $screen) {
                    $sourceLabels[(string) $screen['id']] = $screen['title'];
                }
            }

            $canCreate = $user->can('create', [FieldReport::class, $project]);
            $selectedReport = $this->selectedReport();

            if ($selectedReport !== null && ! $this->editing) {
                $canUpdate = $user->can('update', $selectedReport);
                $canDelete = $user->can('delete', $selectedReport);
                $canExport = $user->can('exportRecords', $project);
                $filters = $this->recordFilters();

                $allRows = $reportService->formatRecords(
                    $recordService->buildQuery($project, $filters)->get(),
                    $selectedReport,
                );
                $dynamicFilterColumns = $reportService->columnFilterOptions($allRows, $selectedReport);
                $dynamicFilterColumnOptions = collect($dynamicFilterColumns)
                    ->mapWithKeys(fn (array $filter, $columnId): array => [
                        (string) $columnId => $filter['label'],
                    ])
                    ->all();
                $dynamicFilterValues = $this->dynamicFilterColumnId !== ''
                    ? ($dynamicFilterColumns[$this->dynamicFilterColumnId]['options'] ?? [])
                    : [];
                $filteredRows = $reportService->filterRows(
                    $allRows,
                    $selectedReport,
                    $this->columnFilters,
                );

                $perPage = in_array((int) $this->perPage, $this->pageSizeOptions(), true)
                    ? (int) $this->perPage
                    : 25;
                $lastPage = max(1, (int) ceil($filteredRows->count() / $perPage));
                $currentPage = min(max(1, $this->getPage()), $lastPage);

                if ($currentPage !== $this->getPage()) {
                    $this->setPage($currentPage);
                }

                $reportRows = $filteredRows->forPage($currentPage, $perPage)->values();
                $records = new LengthAwarePaginator(
                    $reportRows,
                    $filteredRows->count(),
                    $perPage,
                    $currentPage,
                    ['path' => request()->url()],
                );
                $records->withQueryString();

                $mapPoints = $filteredRows
                    ->pluck('map_point')
                    ->filter()
                    ->values();
                $locatedRecordsCount = $mapPoints->count();
                $mapPoints = $mapPoints->all();
                $this->dispatch('project-records-map-updated', points: $mapPoints);

                $collectorIds = Record::query()
                    ->where('project_id', $project->id)
                    ->distinct()
                    ->pluck('user_id');
                $collectors = User::withTrashed()
                    ->whereIn('id', $collectorIds)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->mapWithKeys(fn (User $collector): array => [$collector->id => $collector->name])
                    ->all();

                $workerRows = Record::query()
                    ->where('project_id', $project->id)
                    ->whereNotNull('worker_document')
                    ->selectRaw('worker_document, MAX(worker_name) as worker_name')
                    ->groupBy('worker_document')
                    ->orderBy('worker_name')
                    ->get();
                $workers = $workerRows->mapWithKeys(fn (Record $record): array => [
                    $record->worker_document => trim($record->worker_name.' — '.$record->worker_document),
                ])->all();

                $devices = $project->devices()
                    ->orderBy('devices.name')
                    ->get()
                    ->mapWithKeys(fn ($device): array => [$device->pivot->id => $device->name])
                    ->all();

                $choiceScreens = $recordService->getChoiceScreensForProject($project);
                $choiceScreenOptions = collect($choiceScreens)
                    ->mapWithKeys(fn (array $screen): array => [$screen['id'] => $screen['title']])
                    ->all();
                $selectedScreenChoices = $this->choiceScreenId !== ''
                    ? ($choiceScreens[$this->choiceScreenId]['options'] ?? [])
                    : [];

                $exportQuery = array_filter($filters, fn ($value): bool => $value !== '');

                if ($this->choiceOptionKey === '') {
                    unset($exportQuery['choice_screen_id']);
                }

                if ($this->columnFilters !== []) {
                    $exportQuery['column_filters'] = $this->columnFilters;
                }

                $today = now()->toDateString();
                $hasFilters = $this->dateFrom !== $today
                    || $this->dateTo !== $today
                    || $this->collectorId !== ''
                    || $this->workerDocument !== ''
                    || $this->deviceId !== ''
                    || ($this->choiceScreenId !== '' && $this->choiceOptionKey !== '')
                    || $this->columnFilters !== [];
            }
        }

        return view('livewire.field-records.index', [
            'projects' => $projects,
            'project' => $project,
            'reports' => $reports,
            'selectedReport' => $selectedReport,
            'screens' => $screens,
            'recordSources' => $recordSources,
            'sourceLabels' => $sourceLabels,
            'records' => $records,
            'reportRows' => $reportRows,
            'canCreate' => $canCreate,
            'canUpdate' => $canUpdate,
            'canDelete' => $canDelete,
            'canExport' => $canExport,
            'collectors' => $collectors,
            'workers' => $workers,
            'devices' => $devices,
            'choiceScreenOptions' => $choiceScreenOptions,
            'selectedScreenChoices' => $selectedScreenChoices,
            'dynamicFilterColumns' => $dynamicFilterColumns,
            'dynamicFilterColumnOptions' => $dynamicFilterColumnOptions ?? [],
            'dynamicFilterValues' => $dynamicFilterValues,
            'mapPoints' => $mapPoints,
            'locatedRecordsCount' => $locatedRecordsCount,
            'exportQuery' => $exportQuery,
            'hasFilters' => $hasFilters,
            'pageSizeOptions' => $this->pageSizeOptions(),
        ]);
    }

    private function selectedProject(): ?Project
    {
        $user = auth()->user();
        $projectId = (int) $this->selectedProjectId;

        if (! $user instanceof User || $projectId <= 0) {
            return null;
        }

        return Project::visibleTo($user)->find($projectId);
    }

    private function selectedReport(): ?FieldReport
    {
        $report = $this->findSelectedProjectReport((int) $this->selectedReportId);
        $user = auth()->user();

        if ($report === null || ! $user instanceof User || ! $user->can('view', $report)) {
            return null;
        }

        return $report;
    }

    private function findSelectedProjectReport(int $reportId): ?FieldReport
    {
        $project = $this->selectedProject();

        if ($project === null || $reportId <= 0) {
            return null;
        }

        return $project->fieldReports()
            ->with(['columns', 'project'])
            ->find($reportId);
    }

    private function resetReportFilters(bool $resetView = true): void
    {
        $today = now()->toDateString();
        $this->dateFrom = $today;
        $this->dateTo = $today;
        $this->collectorId = '';
        $this->workerDocument = '';
        $this->deviceId = '';
        $this->choiceScreenId = '';
        $this->choiceOptionKey = '';
        $this->dynamicFilterColumnId = '';
        $this->dynamicFilterValue = '';
        $this->columnFilters = [];
        if ($resetView) {
            $this->activeView = 'table';
        }
    }

    /**
     * @return array<string, string>
     */
    private function recordFilters(): array
    {
        return [
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'collector_id' => $this->collectorId,
            'worker_document' => $this->workerDocument,
            'device_id' => $this->deviceId,
            'choice_screen_id' => $this->choiceScreenId,
            'choice_option_key' => $this->choiceOptionKey,
        ];
    }

    /**
     * @return list<int>
     */
    private function pageSizeOptions(): array
    {
        return [10, 25, 50, 100, 200];
    }

    /**
     * @return array{label: string, screen_ids: list<never>}
     */
    private function emptyColumn(): array
    {
        return [
            'label' => '',
            'screen_ids' => [],
        ];
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
