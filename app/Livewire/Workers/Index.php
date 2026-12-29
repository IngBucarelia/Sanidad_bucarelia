<?php

namespace App\Livewire\Workers;

use App\Models\Project;
use App\Models\Worker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Trabajadores'])]
class Index extends Component
{
    public string $search = '';

    public string $documentNumber = '';

    public string $name = '';

    #[Locked]
    public ?int $editingWorkerId = null;

    public array $projectIds = [];

    public string $feedbackMessage = '';

    public string $feedbackType = 'success';

    public int $feedbackKey = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Worker::class);
    }

    public function createWorker(): void
    {
        $this->authorize('create', Worker::class);
        $this->documentNumber = $this->normalizeDocument($this->documentNumber);
        $this->name = trim($this->name);

        $validated = $this->validate([
            'documentNumber' => ['required', 'regex:/^[0-9]{4,20}$/', 'unique:workers,document_number'],
            'name' => ['required', 'string', 'max:255'],
        ], [
            'documentNumber.regex' => 'La cédula debe contener entre 4 y 20 números.',
            'documentNumber.unique' => 'Esta cédula ya existe en el catálogo global.',
        ], [
            'documentNumber' => 'cédula',
            'name' => 'nombre',
        ]);

        $worker = Worker::query()->create([
            'document_number' => $validated['documentNumber'],
            'name' => $validated['name'],
            'is_active' => true,
        ]);

        $this->documentNumber = '';
        $this->name = '';
        $this->editProjects($worker->id);
        $this->showFeedback('Trabajador creado. Selecciona los proyectos donde estará activo.');
    }

    public function editProjects(int $workerId): void
    {
        $worker = Worker::query()->findOrFail($workerId);
        $this->authorize('update', $worker);

        $this->editingWorkerId = $worker->id;
        $this->projectIds = $worker->projectAssignments()
            ->where('is_active', true)
            ->pluck('project_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->resetValidation('projectIds');
    }

    public function saveProjects(): void
    {
        abort_if($this->editingWorkerId === null, 422, 'Selecciona un trabajador.');

        $worker = Worker::query()->findOrFail($this->editingWorkerId);
        $this->authorize('update', $worker);

        $allowedProjectIds = Project::visibleTo(auth()->user())->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selected = collect($this->projectIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => in_array($id, $allowedProjectIds, true))
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($worker, $selected): void {
            $worker->projectAssignments()
                ->where('is_active', true)
                ->whereNotIn('project_id', $selected)
                ->update(['is_active' => false]);

            foreach (Project::query()->whereIn('id', $selected)->get() as $project) {
                $project->workerAssignments()->updateOrCreate(
                    ['worker_id' => $worker->id],
                    [
                        'document_number' => $worker->document_number,
                        'name' => $worker->name,
                        'is_active' => true,
                    ]
                );
            }
        });

        $this->editingWorkerId = null;
        $this->projectIds = [];
        $this->showFeedback('Proyectos del trabajador actualizados correctamente.');
    }

    public function cancelProjects(): void
    {
        $this->editingWorkerId = null;
        $this->projectIds = [];
        $this->resetValidation('projectIds');
    }

    public function toggleWorker(int $workerId): void
    {
        $worker = Worker::query()->findOrFail($workerId);
        $this->authorize('update', $worker);
        $nextState = ! $worker->is_active;

        DB::transaction(function () use ($worker, $nextState): void {
            $worker->update(['is_active' => $nextState]);

            if (! $nextState) {
                $worker->projectAssignments()->update(['is_active' => false]);
            }
        });

        $this->showFeedback(
            $worker->is_active
                ? 'Trabajador activado globalmente.'
                : 'Trabajador desactivado. Se conservará en los proyectos, pero no podrá seleccionarse.'
        );
    }

    public function render(): View
    {
        $workers = Worker::query()
            ->withCount([
                'projectAssignments as active_projects_count' => fn ($query) => $query->where('is_active', true),
            ])
            ->when(trim($this->search) !== '', fn ($query) => $query
                ->where(function ($search) {
                    $term = trim($this->search);
                    $search->where('name', 'like', "%{$term}%")
                        ->orWhere('document_number', 'like', "%{$term}%");
                }))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('livewire.workers.index', [
            'workers' => $workers,
            'projects' => Project::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'status']),
            'canManage' => auth()->user()?->can('create', Worker::class) ?? false,
            'editingWorker' => $this->editingWorkerId !== null
                ? Worker::query()->find($this->editingWorkerId)
                : null,
        ]);
    }

    private function normalizeDocument(string $value): string
    {
        return preg_replace('/[^0-9]/', '', trim($value)) ?? '';
    }

    private function showFeedback(string $message, string $type = 'success'): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
