<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Models\Worker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class WorkersTab extends Component
{
    use WithFileUploads;

    private const MAX_IMPORT_ROWS = 5000;

    #[Locked]
    public int $projectId;

    public string $documentNumber = '';

    public string $workerName = '';

    public $csvFile = null;

    /**
     * @var list<array{line: int, document_number: string, name: string, valid: bool, error: string}>
     */
    #[Locked]
    public array $importRows = [];

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    public function mount(Project $project): void
    {
        $this->authorize('manageWorkers', $project);
        $this->projectId = $project->id;
    }

    public function addWorker(): void
    {
        $project = $this->loadProject();
        $document = $this->normalizeDocument($this->documentNumber);
        $name = trim($this->workerName);

        $this->documentNumber = $document;
        $this->workerName = $name;

        $validated = $this->validate([
            'documentNumber' => [
                'required',
                'regex:/^[0-9]{4,20}$/',
            ],
            'workerName' => ['required', 'string', 'max:255'],
        ], [
            'documentNumber.regex' => 'La cédula debe contener entre 4 y 20 números.',
        ]);

        $worker = Worker::query()->updateOrCreate(
            ['document_number' => $validated['documentNumber']],
            ['name' => $validated['workerName'], 'is_active' => true]
        );

        $project->workerAssignments()->updateOrCreate([
            'worker_id' => $worker->id,
        ], [
            'document_number' => $validated['documentNumber'],
            'name' => $validated['workerName'],
            'is_active' => true,
        ]);

        $this->documentNumber = '';
        $this->workerName = '';
        $this->resetValidation();
        $this->showFeedback('success', 'Trabajador agregado al catálogo.');
    }

    public function toggleWorker(int $workerId): void
    {
        $project = $this->loadProject();
        $worker = $project->workers()->findOrFail($workerId);
        $assignment = $project->workerAssignments()->where('worker_id', $worker->id)->firstOrFail();
        $assignment->update(['is_active' => ! $assignment->is_active]);

        $this->showFeedback(
            'success',
            $assignment->is_active
                ? 'Trabajador activado en este proyecto.'
                : 'Trabajador desactivado en este proyecto. Se conservarán los registros nuevos como «por revisar».'
        );
    }

    public function updatedCsvFile(): void
    {
        $this->loadProject();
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

        if ($validator->fails() || strtolower((string) $this->csvFile->getClientOriginalExtension()) !== 'csv') {
            $this->addError('csvFile', $validator->errors()->first('csvFile') ?: 'El archivo debe tener extensión .csv.');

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

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $this->importRows = $this->parseCsv($content);

        if (count($this->importRows) > self::MAX_IMPORT_ROWS) {
            $this->addError('csvFile', 'El archivo supera las '.self::MAX_IMPORT_ROWS.' filas permitidas.');
            $this->importRows = [];
        }
    }

    public function confirmImport(): void
    {
        $project = $this->loadProject();
        $validRows = collect($this->importRows)->filter(fn (array $row): bool => $row['valid'])->values();

        if ($validRows->isEmpty()) {
            $this->addError('csvFile', 'No hay filas válidas para importar.');

            return;
        }

        DB::transaction(function () use ($project, $validRows): void {
            $project->workerAssignments()->update(['is_active' => false]);

            foreach ($validRows as $row) {
                $worker = Worker::query()->updateOrCreate(
                    ['document_number' => $row['document_number']],
                    ['name' => $row['name'], 'is_active' => true]
                );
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

        $count = $validRows->count();
        $invalid = count($this->importRows) - $count;
        $this->csvFile = null;
        $this->importRows = [];
        $this->resetValidation('csvFile');
        $this->showFeedback(
            'success',
            "Catálogo importado: {$count} trabajador(es) activo(s).".($invalid > 0 ? " Se omitieron {$invalid} fila(s) inválidas." : '')
        );
    }

    public function render(): View
    {
        $project = $this->loadProject();
        $workers = $project->workers()
            ->withPivot(['id', 'is_active'])
            ->get()
            ->sortByDesc(fn (Worker $worker) => $worker->is_active && (bool) $worker->pivot->is_active)
            ->sortBy(fn (Worker $worker) => $worker->name)
            ->values();

        return view('livewire.projects.workers-tab', [
            'project' => $project,
            'workers' => $workers,
            'activeCount' => $workers->filter(
                fn (Worker $worker) => $worker->is_active && (bool) $worker->pivot->is_active
            )->count(),
            'validImportCount' => collect($this->importRows)->where('valid', true)->count(),
            'invalidImportCount' => collect($this->importRows)->where('valid', false)->count(),
        ]);
    }

    private function loadProject(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('manageWorkers', $project);

        return $project;
    }

    /**
     * @return list<array{line: int, document_number: string, name: string, valid: bool, error: string}>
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

        while (($record = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $line++;
            $rawDocument = trim((string) ($record[0] ?? ''));
            $document = $this->normalizeDocument($rawDocument);
            $name = trim((string) ($record[1] ?? ''));

            if ($line === 1 && in_array(mb_strtolower($rawDocument), ['cedula', 'cédula', 'documento'], true)) {
                continue;
            }

            $error = '';
            if ($document === '' || preg_match('/^[0-9]{4,20}$/', $document) !== 1) {
                $error = 'La cédula debe contener entre 4 y 20 números.';
            } elseif ($name === '' || mb_strlen($name) > 255) {
                $error = 'El nombre es obligatorio y máximo 255 caracteres.';
            } elseif (isset($seen[$document])) {
                $error = 'La cédula está repetida dentro del archivo.';
            }

            $seen[$document] = true;
            $rows[] = [
                'line' => $line,
                'document_number' => $document,
                'name' => $name,
                'valid' => $error === '',
                'error' => $error,
            ];
        }

        fclose($stream);

        return $rows;
    }

    private function normalizeDocument(string $value): string
    {
        return preg_replace('/[^0-9]/', '', trim($value)) ?? '';
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
