<?php

namespace App\Livewire\Projects;

use App\Actions\ImportCyberTrackerProject;
use App\Models\Project;
use App\Models\User;
use App\Services\CyberTracker\CabMszipExtractor;
use App\Services\CyberTracker\CyberTrackerParser;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

#[Layout('layouts.app', ['title' => 'Importar de CyberTracker'])]
class ImportCyberTracker extends Component
{
    use WithFileUploads;

    /**
     * @var TemporaryUploadedFile|null
     */
    public $ctxFile = null;

    public string $sourceFormat = '';

    public string $sourceName = '';

    public string $projectName = '';

    public string $projectDescription = '';

    public string $errorMessage = '';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $preview = null;

    public function boot(): void
    {
        $this->authorize('create', Project::class);
    }

    public function updatedCtxFile(): void
    {
        $this->errorMessage = '';
        $this->preview = null;

        if (! $this->ctxFile instanceof TemporaryUploadedFile) {
            return;
        }

        $extension = strtolower($this->ctxFile->getClientOriginalExtension());
        if ($extension !== 'ctx') {
            $this->errorMessage = 'Para archivos .mdb usa el selector de archivo principal (se leen en el navegador). Aquí solo se procesan archivos .ctx.';
            $this->ctxFile = null;

            return;
        }

        $size = (int) $this->ctxFile->getSize();
        if ($size > CabMszipExtractor::MAX_ARCHIVE_BYTES) {
            $this->errorMessage = 'El archivo .ctx supera el tamaño máximo permitido (50 MB).';
            $this->ctxFile = null;

            return;
        }

        $realPath = $this->ctxFile->getRealPath();
        if ($realPath === false || ! is_readable($realPath)) {
            $this->errorMessage = 'No se pudo leer el archivo .ctx temporal en el servidor.';

            return;
        }

        $binary = file_get_contents($realPath);
        if ($binary === false) {
            $this->errorMessage = 'No se pudo leer el contenido binario del archivo .ctx.';

            return;
        }

        $clientName = (string) $this->ctxFile->getClientOriginalName();

        try {
            $extracted = app(CabMszipExtractor::class)->extractStructure($binary);
            $parsed = app(CyberTrackerParser::class)->parse(
                $extracted['screens_xml'],
                $extracted['elements_xml'],
                $clientName
            );

            $this->sourceFormat = 'ctx';
            $this->sourceName = $clientName;
            $this->projectName = $parsed['project_name'];
            $this->projectDescription = 'Importado desde CyberTracker Classic ('.$clientName.').';
            $this->preview = $parsed;
        } catch (RuntimeException $e) {
            $this->errorMessage = $e->getMessage();
        } finally {
            $this->ctxFile = null;
        }
    }

    public function previewFromXml(string $screensXml, string $elementsXml, string $sourceName = 'cybertracker.mdb'): void
    {
        $this->errorMessage = '';
        $this->preview = null;

        if (strlen($screensXml) > CyberTrackerParser::MAX_XML_BYTES || strlen($elementsXml) > CyberTrackerParser::MAX_XML_BYTES) {
            $this->errorMessage = 'El XML extraído del archivo .mdb supera el tamaño máximo permitido (16 MB).';

            return;
        }

        try {
            $parsed = app(CyberTrackerParser::class)->parse($screensXml, $elementsXml, $sourceName);

            $this->sourceFormat = 'mdb';
            $this->sourceName = $sourceName;
            $this->projectName = $parsed['project_name'];
            $this->projectDescription = 'Importado desde CyberTracker Classic ('.$sourceName.').';
            $this->preview = $parsed;
        } catch (RuntimeException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function setClientError(string $message): void
    {
        $this->preview = null;
        $this->errorMessage = trim($message) !== ''
            ? trim($message)
            : 'No se pudo leer el archivo seleccionado.';
    }

    public function resetImport(): void
    {
        $this->reset(['ctxFile', 'sourceFormat', 'sourceName', 'projectName', 'projectDescription', 'errorMessage', 'preview']);
        $this->resetValidation();
    }

    public function confirmImport(): void
    {
        $this->authorize('create', Project::class);

        if ($this->preview === null) {
            $this->errorMessage = 'Primero carga y analiza un archivo .mdb o .ctx de CyberTracker Classic.';

            return;
        }

        $validated = $this->validate([
            'projectName' => ['required', 'string', 'min:2', 'max:120'],
            'projectDescription' => ['nullable', 'string', 'max:1000'],
        ], [
            'projectName.required' => 'Escribe un nombre para el nuevo proyecto.',
            'projectName.min' => 'El nombre debe tener al menos 2 caracteres.',
            'projectName.max' => 'El nombre no puede superar los 120 caracteres.',
        ]);

        $user = auth()->user();
        if (! $user instanceof User) {
            abort(403);
        }

        $project = app(ImportCyberTrackerProject::class)->execute(
            $this->preview,
            $user,
            $validated['projectName'],
            (string) ($validated['projectDescription'] ?? '')
        );

        session()->flash('success', 'Proyecto importado como borrador. Revisa el flujo y publícalo manualmente cuando estés listo.');
        $this->redirectRoute('projects.show', ['project' => $project->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.projects.import-cybertracker');
    }
}
