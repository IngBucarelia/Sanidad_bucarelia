<?php

namespace App\Livewire\Catalogs;

use App\Actions\DeleteFormFlowScreens;
use App\Models\Catalog;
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

#[Layout('layouts.app', ['title' => 'Catálogo'])]
class Show extends Component
{
    use WithFileUploads;

    private const MAX_IMPORT_ROWS = 1000;

    #[Locked]
    public int $catalogId = 0;

    public string $newItemLabel = '';

    #[Locked]
    public ?int $editingItemId = null;

    public string $editingItemLabel = '';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[Locked]
    public bool $showImport = false;

    public $csvFile = null;

    /**
     * @var list<array{line: int, label: string, valid: bool, error: string}>
     */
    #[Locked]
    public array $importRows = [];

    public function mount(Catalog $catalog): void
    {
        $this->authorize('view', $catalog);

        $this->catalogId = $catalog->id;
    }

    public function addItem(): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $this->newItemLabel = trim($this->newItemLabel);
        $this->resetValidation('newItemLabel');

        $validated = $this->validate([
            'newItemLabel' => [
                'required',
                'string',
                'max:255',
                Rule::unique('catalog_items', 'label')->where('catalog_id', $catalog->id),
            ],
        ]);

        $nextOrder = ((int) $catalog->items()->max('sort_order')) + 1;

        $catalog->items()->create([
            'label' => $validated['newItemLabel'],
            'sort_order' => $nextOrder,
        ]);

        $catalog->touch();
        $this->newItemLabel = '';
        $this->showFeedback('success', 'Elemento agregado correctamente.');
    }

    public function startEditItem(int $itemId): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $item = $catalog->items()->find($itemId);

        if ($item === null) {
            $this->showFeedback('error', 'El elemento seleccionado ya no está disponible.');

            return;
        }

        $this->editingItemId = $item->id;
        $this->editingItemLabel = $item->label;
        $this->resetValidation();
    }

    public function cancelEditItem(): void
    {
        $this->editingItemId = null;
        $this->editingItemLabel = '';
        $this->resetValidation('editingItemLabel');
    }

    public function updateItem(): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        if ($this->editingItemId === null) {
            return;
        }

        $item = $catalog->items()->find($this->editingItemId);

        if ($item === null) {
            $this->cancelEditItem();
            $this->showFeedback('error', 'El elemento que intentas editar ya no está disponible.');

            return;
        }

        $this->editingItemLabel = trim($this->editingItemLabel);
        $this->resetValidation('editingItemLabel');

        $validated = $this->validate([
            'editingItemLabel' => [
                'required',
                'string',
                'max:255',
                Rule::unique('catalog_items', 'label')
                    ->where('catalog_id', $catalog->id)
                    ->ignore($item->id),
            ],
        ]);

        $item->label = $validated['editingItemLabel'];
        $item->save();
        $catalog->touch();

        $this->cancelEditItem();
        $this->showFeedback('success', 'Elemento actualizado correctamente.');
    }

    public function deleteItem(int $itemId): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $item = $catalog->items()->find($itemId);

        if ($item === null) {
            $this->showFeedback('error', 'El elemento seleccionado ya no está disponible.');

            return;
        }

        app(DeleteFormFlowScreens::class)->deleteBranchesForCatalogItems([(int) $item->id]);
        $item->delete();
        $catalog->touch();

        if ($this->editingItemId === $itemId) {
            $this->cancelEditItem();
        }

        $this->showFeedback('success', 'Elemento eliminado correctamente.');
    }

    public function openImport(): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $this->resetImport();
        $this->resetValidation('csvFile');
        $this->showImport = true;
    }

    public function closeImport(): void
    {
        $this->showImport = false;
        $this->resetImport();
        $this->resetValidation('csvFile');
    }

    public function updatedCsvFile(): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $this->resetValidation('csvFile');
        $this->importRows = [];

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
            ['csvFile' => ['required', 'file', 'max:1024']],
        );

        if ($validator->fails()) {
            $this->addError('csvFile', $validator->errors()->first('csvFile'));

            return;
        }

        if (strtolower((string) $this->csvFile->getClientOriginalExtension()) !== 'csv') {
            $this->addError('csvFile', 'El archivo debe tener la extensión .csv.');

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
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        $rows = $this->parseCsv($content, $this->existingLabels($catalog));

        if (count($rows) > self::MAX_IMPORT_ROWS) {
            $this->addError('csvFile', 'El archivo supera el máximo de '.self::MAX_IMPORT_ROWS.' filas permitidas.');

            return;
        }

        if ($rows === []) {
            $this->addError('csvFile', 'El archivo no contiene filas para importar.');

            return;
        }

        $this->importRows = $rows;
    }

    public function confirmImport(): void
    {
        $catalog = $this->loadCatalog();
        $this->authorize('update', $catalog);

        $validRows = [];

        foreach ($this->importRows as $row) {
            if (! is_array($row) || ! ($row['valid'] ?? false)) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '' || mb_strlen($label) > 255) {
                continue;
            }

            $validRows[] = [
                'line' => (int) ($row['line'] ?? 0),
                'label' => $label,
            ];
        }

        if ($validRows === []) {
            $this->addError('csvFile', 'No hay filas válidas para importar.');

            return;
        }

        $existingLabels = $this->existingLabels($catalog);
        $nextOrder = ((int) $catalog->items()->max('sort_order')) + 1;
        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($validRows, $catalog, &$existingLabels, &$nextOrder, &$imported, &$skipped): void {
            foreach ($validRows as $row) {
                $label = (string) $row['label'];
                $key = $this->normalizeLabelKey($label);

                if (isset($existingLabels[$key])) {
                    $skipped++;

                    continue;
                }

                $catalog->items()->create([
                    'label' => $label,
                    'sort_order' => $nextOrder,
                ]);

                $existingLabels[$key] = true;
                $nextOrder++;
                $imported++;
            }

            if ($imported > 0) {
                $catalog->touch();
            }
        });

        $errorRows = count($this->importRows) - count($validRows);
        $this->closeImport();

        $message = match (true) {
            $imported === 0 => 'No se importaron elementos nuevos.',
            $imported === 1 => 'Se importó 1 elemento correctamente.',
            default => "Se importaron {$imported} elementos correctamente.",
        };

        if ($skipped > 0 || $errorRows > 0) {
            $message .= ' Se omitieron '.($skipped + $errorRows).' filas con errores o repetidas.';
        }

        $this->showFeedback('success', $message);
    }

    public function render(): View
    {
        $catalog = $this->loadCatalog();
        $items = $catalog->items()->get();

        $validImportCount = 0;
        $invalidImportCount = 0;

        foreach ($this->importRows as $row) {
            if (is_array($row) && ($row['valid'] ?? false)) {
                $validImportCount++;
            } else {
                $invalidImportCount++;
            }
        }

        return view('livewire.catalogs.show', [
            'catalog' => $catalog,
            'items' => $items,
            'validImportCount' => $validImportCount,
            'invalidImportCount' => $invalidImportCount,
            'canManage' => auth()->user()?->can('update', $catalog) ?? false,
        ]);
    }

    private function loadCatalog(): Catalog
    {
        $catalog = Catalog::find($this->catalogId);

        if ($catalog === null) {
            abort(404);
        }

        $this->authorize('view', $catalog);

        return $catalog;
    }

    /**
     * @return array<string, bool>
     */
    private function existingLabels(Catalog $catalog): array
    {
        $labels = [];

        foreach ($catalog->items()->pluck('label') as $label) {
            $labels[$this->normalizeLabelKey((string) $label)] = true;
        }

        return $labels;
    }

    private function normalizeLabelKey(string $label): string
    {
        return mb_strtolower(Str::ascii(trim($label)));
    }

    /**
     * @param  array<string, bool>  $existingLabels
     * @return list<array{line: int, label: string, valid: bool, error: string}>
     */
    private function parseCsv(string $content, array $existingLabels): array
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        fwrite($stream, $content);
        rewind($stream);

        $delimiter = $this->detectDelimiter($content);
        $seen = [];
        $rows = [];
        $lineNumber = 0;
        $isFirstContentRow = true;
        $headerNames = ['nombre', 'texto', 'elemento', 'opcion', 'opción', 'item', 'lista'];

        while (($record = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $lineNumber++;
            $cells = array_map(
                static fn ($cell): string => trim(str_replace("\0", '', (string) $cell)),
                $record,
            );
            $nonEmpty = array_values(array_filter(
                $cells,
                static fn (string $cell): bool => $cell !== '',
            ));

            if ($nonEmpty === []) {
                continue;
            }

            if ($isFirstContentRow) {
                $isFirstContentRow = false;

                if (count($nonEmpty) === 1 && in_array(mb_strtolower($nonEmpty[0]), $headerNames, true)) {
                    continue;
                }
            }

            $label = $nonEmpty[0];
            $error = '';

            if (count($nonEmpty) > 1) {
                $error = 'Usa una sola columna por fila (el nombre del elemento).';
            } elseif (mb_strlen($label) > 255) {
                $error = 'El texto supera los 255 caracteres permitidos.';
            } else {
                $key = $this->normalizeLabelKey($label);

                if (isset($existingLabels[$key])) {
                    $error = 'Ya existe un elemento con este texto en la lista.';
                } elseif (isset($seen[$key])) {
                    $error = 'Este texto está repetido en el archivo.';
                } else {
                    $seen[$key] = true;
                }
            }

            $rows[] = [
                'line' => $lineNumber,
                'label' => $label,
                'valid' => $error === '',
                'error' => $error,
            ];

            if (count($rows) > self::MAX_IMPORT_ROWS) {
                break;
            }
        }

        fclose($stream);

        return $rows;
    }

    private function detectDelimiter(string $content): string
    {
        foreach (explode("\n", $content) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $lineWithoutQuoted = preg_replace('/"(?:[^"]|"")*"/', '', $line) ?? $line;

            $counts = [
                ';' => substr_count($lineWithoutQuoted, ';'),
                ',' => substr_count($lineWithoutQuoted, ','),
                "\t" => substr_count($lineWithoutQuoted, "\t"),
            ];

            arsort($counts);
            $delimiter = (string) array_key_first($counts);

            return $counts[$delimiter] > 0 ? $delimiter : ',';
        }

        return ',';
    }

    private function resetImport(): void
    {
        $this->csvFile = null;
        $this->importRows = [];
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
