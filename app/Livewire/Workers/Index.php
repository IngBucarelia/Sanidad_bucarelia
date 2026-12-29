<?php

namespace App\Livewire\Workers;

use App\Models\Project;
use App\Models\Worker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app', ['title' => 'Trabajadores'])]
class Index extends Component
{
    use WithFileUploads;

    private const MAX_IMPORT_ROWS = 5000;

    public string $search = '';

    public string $workerStatus = 'all';

    public string $projectFilter = '';

    public string $documentNumber = '';

    public string $name = '';

    public array $projectIds = [];

    public array $selectedWorkerIds = [];

    #[Locked]
    public array $assignmentWorkerIds = [];

    public string $assignmentMode = 'replace';

    public string $assignmentTitle = '';

    public $csvFile = null;

    /**
     * @var list<array{line: int, document_number: string, name: string, projects: string, project_ids: list<int>, valid: bool, error: string}>
     */
    #[Locked]
    public array $importRows = [];

    public string $feedbackMessage = '';

    public string $feedbackType = 'success';

    public int $feedbackKey = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Worker::class);
    }

    public function updatedSearch(): void
    {
        $this->selectedWorkerIds = [];
    }

    public function updatedWorkerStatus(): void
    {
        $this->selectedWorkerIds = [];
    }

    public function updatedProjectFilter(): void
    {
        $this->selectedWorkerIds = [];
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->workerStatus = 'all';
        $this->projectFilter = '';
        $this->selectedWorkerIds = [];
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

        $this->assignmentWorkerIds = [$worker->id];
        $this->assignmentTitle = $worker->name;
        $this->assignmentMode = 'replace';
        $this->projectIds = $worker->projectAssignments()
            ->where('is_active', true)
            ->pluck('project_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->resetValidation('projectIds');
        $this->dispatch('open-modal', 'worker-projects-modal');
    }

    public function openBulkAssignment(): void
    {
        $workerIds = collect($this->selectedWorkerIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($workerIds === []) {
            $this->showFeedback('Selecciona al menos un trabajador.', 'error');

            return;
        }

        $workers = Worker::query()->whereIn('id', $workerIds)->get();
        abort_if($workers->count() !== count($workerIds), 422, 'Uno de los trabajadores seleccionados ya no existe.');
        foreach ($workers as $worker) {
            $this->authorize('update', $worker);
        }

        $this->assignmentWorkerIds = $workers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assignmentTitle = $workers->count().' trabajador(es) seleccionado(s)';
        $this->assignmentMode = 'add';
        $this->projectIds = [];
        $this->resetValidation('projectIds');
        $this->dispatch('open-modal', 'worker-projects-modal');
    }

    public function selectAllVisible(): void
    {
        $this->selectedWorkerIds = $this->workersQuery()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    public function clearSelection(): void
    {
        $this->selectedWorkerIds = [];
    }

    public function saveProjects(): void
    {
        abort_if($this->assignmentWorkerIds === [], 422, 'Selecciona un trabajador.');

        $workers = Worker::query()->whereIn('id', $this->assignmentWorkerIds)->get();
        abort_if($workers->count() !== count($this->assignmentWorkerIds), 422, 'Uno de los trabajadores seleccionados ya no existe.');
        foreach ($workers as $worker) {
            $this->authorize('update', $worker);
        }

        $allowedProjectIds = Project::visibleTo(auth()->user())->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->validate([
            'assignmentMode' => ['required', Rule::in(['add', 'replace'])],
            'projectIds' => ['array', $this->assignmentMode === 'add' ? 'min:1' : 'nullable'],
            'projectIds.*' => ['integer', Rule::in($allowedProjectIds)],
        ], [
            'projectIds.min' => 'Selecciona al menos un proyecto.',
            'projectIds.*.in' => 'Uno de los proyectos seleccionados no está disponible.',
        ]);

        $selected = collect($this->projectIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mode = $this->assignmentMode;

        DB::transaction(function () use ($workers, $selected, $mode): void {
            foreach ($workers as $worker) {
                if ($mode === 'replace') {
                    $worker->projectAssignments()
                        ->where('is_active', true)
                        ->whereNotIn('project_id', $selected)
                        ->update(['is_active' => false]);
                }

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
            }
        });

        $count = $workers->count();
        $this->closeProjectsModal();
        $this->selectedWorkerIds = [];
        $this->showFeedback(
            $mode === 'replace'
                ? "Asignaciones reemplazadas para {$count} trabajador(es)."
                : "Proyectos agregados a {$count} trabajador(es)."
        );
    }

    public function cancelProjects(): void
    {
        $this->closeProjectsModal();
    }

    public function updatedCsvFile(): void
    {
        $this->authorize('create', Worker::class);
        $this->importRows = [];
        $this->resetValidation('csvFile');

        if ($this->csvFile === null) {
            return;
        }

        if (! $this->csvFile instanceof TemporaryUploadedFile) {
            $this->csvFile = null;
            $this->addError('csvFile', 'Selecciona un archivo CSV válido.');

            return;
        }

        $validator = Validator::make(
            ['csvFile' => $this->csvFile],
            ['csvFile' => ['required', 'file', 'max:2048']]
        );

        if (
            $validator->fails()
            || ! in_array(strtolower((string) $this->csvFile->getClientOriginalExtension()), ['csv', 'txt'], true)
        ) {
            $this->addError('csvFile', $validator->errors()->first('csvFile') ?: 'No se pudo leer el archivo CSV.');

            return;
        }

        $path = $this->csvFile->getRealPath();
        $content = $path !== false ? file_get_contents($path) : false;

        if ($content === false || trim($content) === '') {
            $this->addError('csvFile', 'El archivo está vacío o no se pudo leer.');

            return;
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $this->importRows = $this->parseCsv(
            preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content
        );

        if (count($this->importRows) > self::MAX_IMPORT_ROWS) {
            $this->addError('csvFile', 'El archivo supera las '.self::MAX_IMPORT_ROWS.' filas permitidas.');
            $this->importRows = [];
        }
    }

    public function confirmImport(): void
    {
        $this->authorize('create', Worker::class);
        $validRows = collect($this->importRows)->filter(fn (array $row): bool => $row['valid'])->values();

        if ($validRows->isEmpty()) {
            $this->addError('csvFile', 'No hay filas válidas para importar.');

            return;
        }

        DB::transaction(function () use ($validRows): void {
            foreach ($validRows as $row) {
                $worker = Worker::query()->updateOrCreate(
                    ['document_number' => $row['document_number']],
                    ['name' => $row['name'], 'is_active' => true]
                );

                foreach (Project::query()->whereIn('id', $row['project_ids'])->get() as $project) {
                    $project->workerAssignments()->updateOrCreate(
                        ['worker_id' => $worker->id],
                        [
                            'document_number' => $worker->document_number,
                            'name' => $worker->name,
                            'is_active' => true,
                        ]
                    );
                }
            }
        });

        $validCount = $validRows->count();
        $invalidCount = count($this->importRows) - $validCount;
        $this->csvFile = null;
        $this->importRows = [];
        $this->resetValidation('csvFile');
        $this->showFeedback(
            "CSV importado: {$validCount} trabajador(es) procesado(s)."
            .($invalidCount > 0 ? " Se omitieron {$invalidCount} fila(s) inválidas." : '')
        );
    }

    public function clearImport(): void
    {
        $this->csvFile = null;
        $this->importRows = [];
        $this->resetValidation('csvFile');
    }

    public function closeProjectsModal(): void
    {
        $this->assignmentWorkerIds = [];
        $this->assignmentTitle = '';
        $this->assignmentMode = 'replace';
        $this->projectIds = [];
        $this->resetValidation('projectIds');
        $this->dispatch('close-modal', 'worker-projects-modal');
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
        $workers = $this->workersQuery()->get();

        return view('livewire.workers.index', [
            'workers' => $workers,
            'projects' => Project::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'status']),
            'canManage' => auth()->user()?->can('create', Worker::class) ?? false,
            'validImportCount' => collect($this->importRows)->where('valid', true)->count(),
            'invalidImportCount' => collect($this->importRows)->where('valid', false)->count(),
            'selectedWorkerCount' => count($this->selectedWorkerIds),
        ]);
    }

    private function normalizeDocument(string $value): string
    {
        return preg_replace('/[^0-9]/', '', trim($value)) ?? '';
    }

    private function workersQuery()
    {
        return Worker::query()
            ->withCount([
                'projectAssignments as active_projects_count' => fn ($query) => $query->where('is_active', true),
            ])
            ->when(trim($this->search) !== '', fn ($query) => $query
                ->where(function ($search) {
                    $term = trim($this->search);
                    $search->where('name', 'like', "%{$term}%")
                        ->orWhere('document_number', 'like', "%{$term}%");
                }))
            ->when($this->workerStatus === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->workerStatus === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(
                $this->projectFilter !== '',
                fn ($query) => $query->whereHas(
                    'projectAssignments',
                    fn ($assignmentQuery) => $assignmentQuery->where('project_id', (int) $this->projectFilter)
                )
            )
            ->orderByDesc('is_active')
            ->orderBy('name');
    }

    /**
     * @return list<array{line: int, document_number: string, name: string, projects: string, project_ids: list<int>, valid: bool, error: string}>
     */
    private function parseCsv(string $content): array
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }

        $content = str_replace(["\r\n", "\r"], "\n", $content);
        fwrite($stream, $content);
        rewind($stream);
        $delimiter = str_contains($content, ';') ? ';' : (str_contains($content, "\t") ? "\t" : ',');
        $rows = [];
        $seen = [];
        $line = 0;
        $projectIndex = Project::visibleTo(auth()->user())
            ->get(['id', 'name'])
            ->flatMap(function (Project $project): array {
                $name = Str::lower(Str::ascii(trim($project->name)));

                return [$name => (int) $project->id, (string) $project->id => (int) $project->id];
            })
            ->all();

        while (($record = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $line++;
            $rawDocument = trim((string) ($record[0] ?? ''));
            $document = $this->normalizeDocument($rawDocument);
            $name = trim((string) ($record[1] ?? ''));
            $projectsRaw = trim((string) ($record[2] ?? ''));

            if ($line === 1 && in_array(Str::lower(Str::ascii($rawDocument)), ['cedula', 'documento'], true)) {
                continue;
            }

            $projectIds = [];
            $unknownProjects = [];
            foreach (preg_split('/\s*\|\s*/', $projectsRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $projectName) {
                $key = Str::lower(Str::ascii(trim($projectName)));
                if (isset($projectIndex[$key])) {
                    $projectIds[] = $projectIndex[$key];
                } else {
                    $unknownProjects[] = trim($projectName);
                }
            }

            $error = '';
            if ($document === '' || preg_match('/^[0-9]{4,20}$/', $document) !== 1) {
                $error = 'La cédula debe contener entre 4 y 20 números.';
            } elseif ($name === '' || mb_strlen($name) > 255) {
                $error = 'El nombre es obligatorio y máximo 255 caracteres.';
            } elseif (isset($seen[$document])) {
                $error = 'La cédula está repetida dentro del archivo.';
            } elseif ($unknownProjects !== []) {
                $error = 'Proyecto(s) no encontrado(s): '.implode(', ', $unknownProjects).'.';
            }

            $seen[$document] = true;
            $rows[] = [
                'line' => $line,
                'document_number' => $document,
                'name' => $name,
                'projects' => $projectsRaw,
                'project_ids' => array_values(array_unique($projectIds)),
                'valid' => $error === '',
                'error' => $error,
            ];
        }

        fclose($stream);

        return $rows;
    }

    private function showFeedback(string $message, string $type = 'success'): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
