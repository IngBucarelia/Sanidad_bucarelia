<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Models\Record;
use App\Models\User;
use App\Services\ProjectRecordQueryService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class DataTab extends Component
{
    use WithPagination;

    #[Locked]
    public int $projectId;

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $collectorId = '';

    public string $workerDocument = '';

    public string $deviceId = '';

    public string $choiceScreenId = '';

    public string $choiceOptionKey = '';

    public ?int $selectedRecordId = null;

    public function mount(Project $project): void
    {
        $this->authorize('viewRecords', $project);
        $this->projectId = $project->id;
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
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

    public function clearFilters(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->collectorId = '';
        $this->workerDocument = '';
        $this->deviceId = '';
        $this->choiceScreenId = '';
        $this->choiceOptionKey = '';
        $this->resetPage();
    }

    public function openRecordDetail(int $recordId): void
    {
        $project = $this->loadProject();
        $record = Record::query()->where('project_id', $project->id)->find($recordId);

        if ($record === null) {
            return;
        }

        $this->authorize('view', $record);
        $this->selectedRecordId = $record->id;
        $this->dispatch('open-modal', 'record-detail-modal');
    }

    public function closeRecordDetail(): void
    {
        $this->selectedRecordId = null;
        $this->dispatch('close-modal', 'record-detail-modal');
    }

    public function render(ProjectRecordQueryService $service): View
    {
        $project = $this->loadProject();
        $filters = [
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'collector_id' => $this->collectorId,
            'worker_document' => $this->workerDocument,
            'device_id' => $this->deviceId,
            'choice_screen_id' => $this->choiceScreenId,
            'choice_option_key' => $this->choiceOptionKey,
        ];

        $query = $service->buildQuery($project, $filters);

        $mapPoints = (clone $query)
            ->whereNotNull('gps_latitude')
            ->whereNotNull('gps_longitude')
            ->whereBetween('gps_latitude', [-90, 90])
            ->whereBetween('gps_longitude', [-180, 180])
            ->limit(1500)
            ->get()
            ->map(fn (Record $r): array => [
                'id' => $r->id,
                'uuid' => substr($r->uuid, 0, 8),
                'lat' => (float) $r->gps_latitude,
                'lng' => (float) $r->gps_longitude,
                'accuracy' => $r->gps_accuracy,
                'flag' => $r->gps_flag,
                'collector' => $r->worker_name ?: ($r->user?->name ?? 'Usuario no disponible'),
                'worker_document' => $r->worker_document,
                'device' => $r->device?->name,
                'date' => $r->captured_at?->format('d/m/Y H:i') ?? '—',
                'version' => $r->version_number,
                'photos' => (int) ($r->photos_count ?? 0),
            ])
            ->values()
            ->all();

        $this->dispatch('project-records-map-updated', points: $mapPoints);

        $records = $query->paginate(15);

        $collectorIds = Record::query()
            ->where('project_id', $project->id)
            ->distinct()
            ->pluck('user_id');

        $collectors = User::withTrashed()
            ->whereIn('id', $collectorIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (User $u): array => [$u->id => $u->name])
            ->all();

        $workerRows = Record::query()
            ->where('project_id', $project->id)
            ->whereNotNull('worker_document')
            ->selectRaw('worker_document, MAX(worker_name) as worker_name')
            ->groupBy('worker_document')
            ->orderBy('worker_name')
            ->get();
        $workers = $workerRows->mapWithKeys(fn (Record $record): array => [
            $record->worker_document => $record->worker_document.' — '.$record->worker_name,
        ])->all();

        $devices = $project->devices()
            ->orderBy('devices.name')
            ->get()
            ->mapWithKeys(fn ($device): array => [$device->pivot->id => $device->name])
            ->all();

        $choiceScreens = $service->getChoiceScreensForProject($project);
        $choiceScreenOptions = collect($choiceScreens)
            ->mapWithKeys(fn (array $s): array => [$s['id'] => $s['title']])
            ->all();
        $selectedScreenChoices = $this->choiceScreenId !== ''
            ? ($choiceScreens[$this->choiceScreenId]['options'] ?? [])
            : [];

        $selectedRecord = null;
        $selectedAnswers = [];
        $selectedPhotos = collect();

        if ($this->selectedRecordId !== null) {
            $selectedRecord = Record::query()
                ->where('project_id', $project->id)
                ->with(['user', 'device', 'projectVersion', 'photos'])
                ->find($this->selectedRecordId);

            if ($selectedRecord !== null) {
                $this->authorize('view', $selectedRecord);
                $selectedAnswers = $service->formatReadableAnswers($selectedRecord);
                $selectedPhotos = $selectedRecord->photos;
            }
        }

        $exportQuery = array_filter($filters, fn ($v): bool => $v !== '' && $v !== null);
        $canExport = auth()->user()?->can('exportRecords', $project) ?? false;

        $hasFilters = $this->dateFrom !== ''
            || $this->dateTo !== ''
            || $this->collectorId !== ''
            || $this->workerDocument !== ''
            || $this->deviceId !== ''
            || ($this->choiceScreenId !== '' && $this->choiceOptionKey !== '');

        return view('livewire.projects.data-tab', [
            'project' => $project,
            'records' => $records,
            'mapPoints' => $mapPoints,
            'collectors' => $collectors,
            'workers' => $workers,
            'devices' => $devices,
            'choiceScreenOptions' => $choiceScreenOptions,
            'selectedScreenChoices' => $selectedScreenChoices,
            'selectedRecord' => $selectedRecord,
            'selectedAnswers' => $selectedAnswers,
            'selectedPhotos' => $selectedPhotos,
            'exportQuery' => $exportQuery,
            'canExport' => $canExport,
            'hasFilters' => $hasFilters,
        ]);
    }

    private function loadProject(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('viewRecords', $project);

        return $project;
    }
}
