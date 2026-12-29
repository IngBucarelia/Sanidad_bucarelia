<?php

namespace App\Livewire\Projects;

use App\Actions\DeleteFormFlowScreens;
use App\Actions\PublishProject;
use App\Exceptions\PublicationImageException;
use App\Models\Catalog;
use App\Models\CatalogItem;
use App\Models\FormScreen;
use App\Models\FormScreenOption;
use App\Models\Project;
use App\Models\ProjectForm;
use App\Models\User;
use App\Support\FormFlow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class FormBuilder extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $projectId = 0;

    #[Locked]
    public int $selectedScreenId = 0;

    #[Locked]
    public ?int $branchOwnerScreenId = null;

    #[Locked]
    public ?int $branchOptionId = null;

    #[Locked]
    public ?int $branchCatalogItemId = null;

    public string $title = '';

    public string $helpText = '';

    public bool $isRequired = false;

    public bool $isReturnPoint = false;

    public string $optionsDisplay = FormScreen::DISPLAY_TEXT_ONLY;

    public string $catalogId = '';

    public string $minValue = '';

    public string $maxValue = '';

    public string $maxPhotos = '1';

    public string $nextScreenId = '';

    /**
     * @var list<array{id: ?int, label: string, icon: string, image_path: ?string}>
     */
    public array $options = [];

    /**
     * @var list<array{id: ?int, label: string, color: string, target_screen_id: string, source_guid: ?string, source_type: ?string}>
     */
    public array $saveButtons = [];

    /**
     * @var array<int|string, mixed>
     */
    public array $optionImageUploads = [];

    public string $lastSavedAt = '';

    public string $saveError = '';

    public string $publicationMessage = '';

    public function publish(): void
    {
        $this->publicationMessage = '';
        $project = $this->loadProject();
        if (! $this->persistEditor()) {
            if ($this->saveError === '') {
                $this->addError('publication', 'La pantalla seleccionada ya no está disponible. Actualiza el formulario antes de publicar.');
            }

            return;
        }

        $user = auth()->user();
        abort_unless($user instanceof User, 401);

        try {
            $version = app(PublishProject::class)->execute($project, $user);
        } catch (PublicationImageException $exception) {
            report($exception);
            $this->addError('publication', 'No se pudo conservar una imagen del formulario. Revisa las imágenes e inténtalo de nuevo.');

            return;
        }

        $this->publicationMessage = 'Versión '.$version->number.' publicada correctamente.';
        $this->dispatch('project-published');
    }

    public function mount(Project $project): void
    {
        $this->authorize('manageForm', $project);

        $this->projectId = $project->id;
        $form = $this->loadFormFor($project);
        $start = $form->ensureStartScreen();
        $start->load('options');

        $this->fillEditor($start);
    }

    public function updatedTitle(): void
    {
        $this->persistEditor();
    }

    public function updatedHelpText(): void
    {
        $this->persistEditor();
    }

    public function updatedIsRequired(): void
    {
        $this->persistEditor();
    }

    public function updatedIsReturnPoint(): void
    {
        $this->persistEditor();
    }

    public function updatedOptionsDisplay(): void
    {
        $this->persistEditor();
    }

    public function updatedCatalogId(): void
    {
        if (trim($this->catalogId) !== '') {
            $this->optionsDisplay = FormScreen::DISPLAY_TEXT_ONLY;
        }

        $this->persistEditor();
    }

    public function updatedMinValue(): void
    {
        $this->persistEditor();
    }

    public function updatedMaxValue(): void
    {
        $this->persistEditor();
    }

    public function updatedMaxPhotos(): void
    {
        $this->persistEditor();
    }

    public function updatedNextScreenId(): void
    {
        $this->persistEditor();
    }

    public function updatedSaveButtons(): void
    {
        $this->persistEditor();
    }

    public function updatedOptions($value = null, $key = null): void
    {
        if (is_string($key) && preg_match('/^(\d+)\.icon$/', $key, $matches) === 1) {
            $index = (int) $matches[1];

            if (filled($value) && isset($this->options[$index])) {
                $this->options[$index]['image_path'] = null;
            }
        }

        $this->persistEditor();
    }

    public function updatedOptionImageUploads($value = null, $key = null): void
    {
        $this->loadProject();

        $index = is_int($key) || is_string($key) ? (int) $key : -1;

        if ($index < 0 || ! isset($this->options[$index])) {
            $this->optionImageUploads = [];

            return;
        }

        $this->resetValidation('optionImageUploads.'.$index);

        $upload = $this->optionImageUploads[$index] ?? $value;

        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        $validator = Validator::make(
            ['file' => $upload],
            ['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            [
                'file.image' => 'Selecciona una imagen válida.',
                'file.mimes' => 'La imagen debe ser JPG, PNG o WEBP.',
                'file.max' => 'La imagen no debe superar 2 MB.',
            ],
        );

        if ($validator->fails()) {
            $this->addError('optionImageUploads.'.$index, $validator->errors()->first('file'));
            unset($this->optionImageUploads[$index]);

            return;
        }

        $path = $upload->store('form-options', 'public');

        if (! is_string($path) || $path === '') {
            $this->addError('optionImageUploads.'.$index, 'No se pudo guardar la imagen. Intenta de nuevo.');
            unset($this->optionImageUploads[$index]);

            return;
        }

        $this->options[$index]['image_path'] = $path;
        $this->options[$index]['icon'] = '';
        unset($this->optionImageUploads[$index]);
        $this->resetValidation('optionImageUploads.'.$index);

        $this->persistEditor();
    }

    public function selectScreen(int $screenId): void
    {
        if ($screenId === $this->selectedScreenId) {
            return;
        }

        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->with('options')->whereKey($screenId)->first();

        if ($screen === null) {
            return;
        }

        if (! $this->persistEditor()) {
            return;
        }

        $screen = $form->screens()->with('options')->whereKey($screenId)->first();

        if ($screen !== null) {
            $this->fillEditor($screen);
        }
    }

    public function setOptionsDisplay(string $display): void
    {
        if (! array_key_exists($display, FormScreen::DISPLAY_OPTIONS)) {
            return;
        }

        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->whereKey($this->selectedScreenId)->first();

        if ($screen === null || ! $screen->isChoice() || $screen->isListWithQuantities()) {
            return;
        }

        if (trim($this->catalogId) !== '') {
            return;
        }

        $this->optionsDisplay = $display;
        $this->persistEditor();
    }

    public function startAddScreen(): void
    {
        $this->loadProject();
        $this->resetBranchTarget();
        $this->dispatch('open-add-screen-modal');
    }

    public function startAddBranchScreen(string $targetType, int $targetId): void
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);

        if (! $this->persistEditor()) {
            return;
        }

        $screen = $form->screens()
            ->with(['options', 'catalog.items'])
            ->whereKey($this->selectedScreenId)
            ->first();

        if ($screen === null || ! $screen->isSingleChoice()) {
            return;
        }

        $this->resetBranchTarget();

        if ($targetType === 'option' && $screen->catalog_id === null) {
            $option = $screen->options->firstWhere('id', $targetId);

            if ($option === null) {
                return;
            }

            $this->branchOwnerScreenId = (int) $screen->id;
            $this->branchOptionId = (int) $option->id;
            $this->dispatch('open-add-screen-modal');

            return;
        }

        if ($targetType === 'catalog_item' && $screen->catalog_id !== null && $screen->catalog !== null) {
            $item = $screen->catalog->items->firstWhere('id', $targetId);

            if ($item === null) {
                return;
            }

            $this->branchOwnerScreenId = (int) $screen->id;
            $this->branchCatalogItemId = (int) $item->id;
            $this->dispatch('open-add-screen-modal');
        }
    }

    public function cancelAddScreen(): void
    {
        $this->resetBranchTarget();
        $this->dispatch('close-add-screen-modal');
    }

    public function addScreen(string $type): void
    {
        if (! array_key_exists($type, FormScreen::ADDABLE_TYPE_OPTIONS)) {
            return;
        }

        $project = $this->loadProject();
        $form = $this->loadFormFor($project);

        if (! $this->persistEditor()) {
            $this->dispatch('close-add-screen-modal');

            return;
        }

        $branchOwnerId = null;
        $branchOptionId = null;
        $branchCatalogItemId = null;
        $hasBranchTarget = $this->branchOwnerScreenId !== null
            || $this->branchOptionId !== null
            || $this->branchCatalogItemId !== null;

        if ($hasBranchTarget) {
            $owner = null;

            if ($this->branchOwnerScreenId !== null) {
                $owner = $form->screens()
                    ->with(['options', 'catalog.items'])
                    ->whereKey($this->branchOwnerScreenId)
                    ->first();
            }

            if ($owner !== null && $owner->isSingleChoice()) {
                if ($this->branchOptionId !== null && $owner->catalog_id === null) {
                    $option = $owner->options->firstWhere('id', $this->branchOptionId);

                    if ($option !== null) {
                        $branchOwnerId = (int) $owner->id;
                        $branchOptionId = (int) $option->id;
                    }
                } elseif (
                    $this->branchCatalogItemId !== null
                    && $owner->catalog_id !== null
                    && $owner->catalog !== null
                    && $owner->catalog->items->contains(fn (CatalogItem $item): bool => (int) $item->id === (int) $this->branchCatalogItemId)
                ) {
                    $branchOwnerId = (int) $owner->id;
                    $branchCatalogItemId = (int) $this->branchCatalogItemId;
                }
            }

            if ($branchOwnerId === null) {
                $this->resetBranchTarget();
                $this->dispatch('close-add-screen-modal');
                $this->saveError = 'La rama seleccionada ya no está disponible.';

                return;
            }
        }

        $screen = DB::transaction(function () use ($form, $type, $branchOwnerId, $branchOptionId, $branchCatalogItemId): FormScreen {
            $nextOrderQuery = FormScreen::query()
                ->where('project_form_id', $form->id);

            if ($branchOwnerId !== null) {
                $nextOrderQuery
                    ->where('branch_owner_screen_id', $branchOwnerId);

                if ($branchOptionId !== null) {
                    $nextOrderQuery->where('branch_option_id', $branchOptionId);
                } else {
                    $nextOrderQuery->where('branch_catalog_item_id', $branchCatalogItemId);
                }
            } else {
                $nextOrderQuery
                    ->whereNull('branch_owner_screen_id')
                    ->whereNull('branch_option_id')
                    ->whereNull('branch_catalog_item_id');
            }

            $nextOrder = ((int) $nextOrderQuery->max('sort_order')) + 1;

            $title = match ($type) {
                FormScreen::TYPE_SINGLE_CHOICE => 'Elige una opción',
                FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER => 'Elige una opción y escribe el valor',
                FormScreen::TYPE_MULTIPLE_CHOICE => 'Selecciona las opciones',
                FormScreen::TYPE_LIST_WITH_QUANTITIES => 'Escribe las cantidades',
                FormScreen::TYPE_NUMBER => 'Escribe un número',
                FormScreen::TYPE_TEXT => 'Escribe tu respuesta',
                FormScreen::TYPE_DATE => 'Selecciona una fecha',
                FormScreen::TYPE_PHOTO => 'Toma una foto',
                default => FormScreen::TYPE_OPTIONS[$type] ?? 'Nueva pantalla',
            };

            $screen = FormScreen::create([
                'project_form_id' => $form->id,
                'branch_owner_screen_id' => $branchOwnerId,
                'branch_option_id' => $branchOptionId,
                'branch_catalog_item_id' => $branchCatalogItemId,
                'type' => $type,
                'title' => $title,
                'help_text' => null,
                'is_required' => false,
                'is_return_point' => false,
                'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                'catalog_id' => null,
                'min_value' => null,
                'max_value' => null,
                'max_photos' => $type === FormScreen::TYPE_PHOTO ? 1 : null,
                'sort_order' => $nextOrder,
            ]);

            if (in_array($type, [
                FormScreen::TYPE_SINGLE_CHOICE,
                FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                FormScreen::TYPE_MULTIPLE_CHOICE,
                FormScreen::TYPE_LIST_WITH_QUANTITIES,
            ], true)) {
                foreach (['Opción 1', 'Opción 2'] as $index => $label) {
                    $screen->options()->create([
                        'label' => $label,
                        'sort_order' => $index,
                    ]);
                }
            }

            return $screen;
        });

        $screen->load('options');
        $this->fillEditor($screen);
        $this->resetBranchTarget();
        $this->lastSavedAt = now()->format('H:i');
        $this->resetValidation();
        $this->dispatch('close-add-screen-modal');
    }

    public function duplicateScreen(int $screenId): void
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);

        if (! $this->persistEditor()) {
            return;
        }

        $original = $form->screens()->with('options')->whereKey($screenId)->first();

        if ($original === null || $original->isFixed()) {
            return;
        }

        $copy = DB::transaction(function () use ($form, $original): FormScreen {
            $nextOrderQuery = FormScreen::query()
                ->where('project_form_id', $form->id)
                ->where('sort_order', '>', $original->sort_order);
            $this->applyFlowScope($nextOrderQuery, $original->flowKey());
            $nextOrderQuery->increment('sort_order');

            $copy = FormScreen::create([
                'project_form_id' => $form->id,
                'branch_owner_screen_id' => $original->branch_owner_screen_id,
                'branch_option_id' => $original->branch_option_id,
                'branch_catalog_item_id' => $original->branch_catalog_item_id,
                'type' => $original->type,
                'title' => Str::limit($original->title.' (copia)', 255, ''),
                'help_text' => $original->help_text,
                'is_required' => $original->is_required,
                'is_return_point' => $original->is_return_point,
                'options_display' => $original->options_display,
                'catalog_id' => $original->catalog_id,
                'min_value' => $original->min_value,
                'max_value' => $original->max_value,
                'max_photos' => $original->max_photos,
                'sort_order' => $original->sort_order + 1,
                'next_screen_id' => $original->next_screen_id,
                'source_guid' => null,
                'source_type' => $original->source_type,
                'source_metadata' => $original->source_metadata,
            ]);

            foreach ($original->options as $option) {
                $copy->options()->create([
                    'label' => $option->label,
                    'icon' => $option->icon,
                    'image_path' => $option->image_path,
                    'sort_order' => $option->sort_order,
                    'target_screen_id' => $option->target_screen_id,
                    'source_guid' => $option->source_guid,
                    'source_type' => $option->source_type,
                ]);
            }

            foreach ($original->buttons as $button) {
                $copy->buttons()->create([
                    'label' => $button->label,
                    'color' => $button->color,
                    'target_screen_id' => $button->target_screen_id,
                    'sort_order' => $button->sort_order,
                ]);
            }

            return $copy;
        });

        $copy->load('options');
        $this->fillEditor($copy);
        $this->lastSavedAt = now()->format('H:i');
        $this->resetValidation();
    }

    public function deleteScreen(int $screenId): void
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->with('options')->whereKey($screenId)->first();

        if ($screen === null || $screen->isFixed()) {
            return;
        }

        if ($screenId !== $this->selectedScreenId && ! $this->persistEditor()) {
            return;
        }

        app(DeleteFormFlowScreens::class)->deleteScreenAndBranches($screen);

        if ($screenId === $this->selectedScreenId) {
            $start = $form->ensureStartScreen();
            $start->load('options');
            $this->fillEditor($start);
            $this->resetValidation();
        }

        $this->saveError = '';
        $this->lastSavedAt = now()->format('H:i');
    }

    public function moveScreen(int $screenId, int $direction): void
    {
        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->whereKey($screenId)->first();

        if ($screen === null || $screen->isFixed()) {
            return;
        }

        $flowKey = $screen->flowKey();
        $ids = $this->flowScreens($form, $flowKey)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
        $index = array_search((int) $screenId, $ids, true);

        if ($index === false) {
            return;
        }

        $targetIndex = $index + $direction;
        $minimumIndex = $flowKey === 'main' ? 2 : 0;

        if ($targetIndex < $minimumIndex || $targetIndex >= count($ids)) {
            return;
        }

        if (! $this->persistEditor()) {
            return;
        }

        [$ids[$index], $ids[$targetIndex]] = [$ids[$targetIndex], $ids[$index]];
        $this->applyScreenOrder($form, $ids);
        $this->lastSavedAt = now()->format('H:i');
        $this->saveError = '';
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorderScreens(array $orderedIds, string $flowKey = 'main'): void
    {
        if ($flowKey !== 'main'
            && preg_match('/^option:\d+$/', $flowKey) !== 1
            && preg_match('/^item:\d+:\d+$/', $flowKey) !== 1
        ) {
            return;
        }

        $project = $this->loadProject();
        $form = $this->loadFormFor($project);

        if (! $this->persistEditor()) {
            return;
        }

        $screens = $this->flowScreens($form, $flowKey);

        if ($screens->isEmpty()) {
            return;
        }

        $validIds = $screens
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
        $finalIds = [];

        if ($flowKey === 'main') {
            $startId = (int) ($screens->firstWhere('type', FormScreen::TYPE_START)?->id ?? 0);
            $workerId = (int) ($screens->firstWhere('type', FormScreen::TYPE_WORKER_DOCUMENT)?->id ?? 0);

            if ($startId !== 0 && in_array($startId, $validIds, true)) {
                $finalIds[] = $startId;
            }
            if ($workerId !== 0 && in_array($workerId, $validIds, true)) {
                $finalIds[] = $workerId;
            }
        }

        foreach ($orderedIds as $orderedId) {
            $id = (int) $orderedId;

            if (in_array($id, $validIds, true) && ! in_array($id, $finalIds, true)) {
                $finalIds[] = $id;
            }
        }

        foreach ($validIds as $id) {
            if (! in_array($id, $finalIds, true)) {
                $finalIds[] = $id;
            }
        }

        $this->applyScreenOrder($form, $finalIds);
        $this->lastSavedAt = now()->format('H:i');
        $this->saveError = '';
    }

    public function addOption(): void
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->whereKey($this->selectedScreenId)->first();

        if ($screen === null || ! $screen->isChoice() || trim($this->catalogId) !== '') {
            return;
        }

        if (count($this->options) >= 50) {
            $this->addError('options', 'Puedes agregar hasta 50 opciones por pantalla.');

            return;
        }

        $this->options[] = [
            'id' => null,
            'label' => 'Opción '.(count($this->options) + 1),
            'icon' => '',
            'image_path' => null,
        ];

        $this->persistEditor();
    }

    public function removeOption(int $index): void
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->whereKey($this->selectedScreenId)->first();

        if ($screen === null || ! isset($this->options[$index])) {
            return;
        }

        if (count($this->options) <= 1) {
            $this->addError('options', 'La pantalla debe tener al menos una opción.');

            return;
        }

        array_splice($this->options, $index, 1);
        $this->options = array_values($this->options);
        $this->optionImageUploads = [];

        $this->persistEditor();
    }

    public function moveOption(int $index, int $direction): void
    {
        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $targetIndex = $index + $direction;

        if (! isset($this->options[$index], $this->options[$targetIndex])) {
            return;
        }

        [$this->options[$index], $this->options[$targetIndex]] = [$this->options[$targetIndex], $this->options[$index]];
        $this->optionImageUploads = [];

        $this->persistEditor();
    }

    public function removeOptionImage(int $index): void
    {
        if (! isset($this->options[$index])) {
            return;
        }

        $this->options[$index]['image_path'] = null;
        $this->optionImageUploads = [];

        $this->persistEditor();
    }

    public function render(): View
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screens = $this->loadScreens($form);
        $selectedScreen = $screens->firstWhere('id', $this->selectedScreenId);

        if ($selectedScreen === null) {
            $form->ensureStartScreen();
            $screens = $this->loadScreens($form);
            $selectedScreen = $screens->firstWhere('type', FormScreen::TYPE_START) ?? $screens->first();

            if ($selectedScreen instanceof FormScreen) {
                $this->fillEditor($selectedScreen);
            }
        }

        $flowData = app(FormFlow::class)->build($form);
        $screenRows = $flowData['screen_rows'];
        $rowScreenIds = [];

        foreach ($screenRows as $row) {
            $rowScreenIds[(int) $row['screen']->id] = true;
        }

        foreach ($screens as $screen) {
            if (! isset($rowScreenIds[(int) $screen->id])) {
                $screenRows[] = [
                    'screen' => $screen,
                    'depth' => 0,
                    'flow_key' => $screen->flowKey(),
                    'branch_label' => 'Fuera del flujo',
                    'can_move_up' => false,
                    'can_move_down' => false,
                ];
            }
        }

        $selectedIndex = 0;

        foreach ($screenRows as $index => $row) {
            if ((int) $row['screen']->id === (int) $this->selectedScreenId) {
                $selectedIndex = $index;
                break;
            }
        }

        $startScreen = $screens->firstWhere('type', FormScreen::TYPE_START);
        $startScreenId = (int) ($startScreen?->id ?? 0);
        $isChoice = $selectedScreen instanceof FormScreen && $selectedScreen->isChoice();
        $isStartScreen = $selectedScreen instanceof FormScreen && $selectedScreen->isStart();
        $isFixedScreen = $selectedScreen instanceof FormScreen && $selectedScreen->isFixed();
        $isSingleChoice = $selectedScreen instanceof FormScreen && $selectedScreen->isSingleChoice();
        $isSaveScreen = $selectedScreen instanceof FormScreen && $selectedScreen->isSave();
        $catalogId = $isChoice && trim($this->catalogId) !== '' ? (int) $this->catalogId : null;
        $catalogs = collect();
        $selectedCatalog = null;
        $catalogPreviewOptions = [];

        if ($isChoice) {
            $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name']);

            if ($catalogId !== null) {
                $selectedCatalog = Catalog::query()
                    ->with(['items' => function ($query): void {
                        $query->orderBy('sort_order')->orderBy('id');
                    }])
                    ->find($catalogId);

                if ($selectedCatalog !== null) {
                    $catalogPreviewOptions = $selectedCatalog->items
                        ->map(static fn (CatalogItem $item): array => [
                            'id' => (int) $item->id,
                            'label' => $item->label,
                            'icon' => null,
                            'image_path' => null,
                        ])
                        ->all();
                }
            }
        }

        $previewOptions = [];
        $previewDisplay = FormScreen::DISPLAY_TEXT_ONLY;

        if ($selectedScreen instanceof FormScreen && $selectedScreen->isChoice()) {
            $previewDisplay = $catalogId !== null || $selectedScreen->isListWithQuantities()
                ? FormScreen::DISPLAY_TEXT_ONLY
                : (array_key_exists($this->optionsDisplay, FormScreen::DISPLAY_OPTIONS)
                    ? $this->optionsDisplay
                    : FormScreen::DISPLAY_TEXT_ONLY);

            $sourceOptions = $catalogId !== null
                ? $catalogPreviewOptions
                : array_map(static function ($option): array {
                    $option = is_array($option) ? $option : [];

                    return [
                        'id' => isset($option['id']) && $option['id'] !== null ? (int) $option['id'] : null,
                        'label' => trim((string) ($option['label'] ?? '')),
                        'icon' => filled($option['icon'] ?? null) ? (string) $option['icon'] : null,
                        'image_path' => filled($option['image_path'] ?? null) ? (string) $option['image_path'] : null,
                        'target_screen_id' => isset($option['target_screen_id']) && $option['target_screen_id'] !== ''
                            ? (int) $option['target_screen_id']
                            : null,
                    ];
                }, array_values($this->options));

            foreach ($sourceOptions as $index => $option) {
                $label = $option['label'] !== '' ? $option['label'] : 'Opción '.($index + 1);
                $imagePath = $option['image_path'] ?? null;
                $icon = $option['icon'] ?? null;
                $optionId = $option['id'] ?? null;
                $branchCount = 0;

                if ($isSingleChoice && $selectedScreen instanceof FormScreen && $optionId !== null) {
                    if ($catalogId !== null) {
                        $branchCount = count($flowData['catalog_item_branches'][(int) $selectedScreen->id][(int) $optionId] ?? []);
                    } else {
                        $branchCount = count($flowData['option_branches'][(int) $optionId] ?? []);
                    }
                }

                $previewOptions[] = [
                    'id' => $optionId,
                    'label' => $label,
                    'icon' => $icon,
                    'image_url' => $imagePath ? Storage::disk('public')->url($imagePath) : null,
                    'has_media' => $icon !== null || $imagePath !== null,
                    'branch_count' => $branchCount,
                    'target_screen_id' => $option['target_screen_id'] ?? null,
                ];
            }
        }

        $preview = [
            'type' => $selectedScreen?->type ?? FormScreen::TYPE_START,
            'title' => trim($this->title) !== '' ? trim($this->title) : 'Título de la pantalla',
            'help' => trim($this->helpText),
            'is_required' => $isStartScreen ? false : ($isFixedScreen ? true : $this->isRequired),
            'is_return_point' => $isFixedScreen ? false : $this->isReturnPoint,
            'display' => $previewDisplay,
            'options' => $previewOptions,
            'min' => trim($this->minValue),
            'max' => trim($this->maxValue),
            'max_photos' => max(1, (int) ($this->maxPhotos !== '' ? $this->maxPhotos : 1)),
            'using_catalog' => $catalogId !== null,
            'catalog_name' => $selectedCatalog?->name,
            'next_screen_id' => $this->nextScreenId !== '' ? (int) $this->nextScreenId : null,
            'source_type' => $selectedScreen?->source_type,
            'source_name' => $selectedScreen?->source_metadata['source_name'] ?? $selectedScreen?->title,
            'save_buttons' => array_values($this->saveButtons),
        ];

        $branchTargetLabel = '';

        if ($this->branchOwnerScreenId !== null) {
            $owner = $screens->firstWhere('id', $this->branchOwnerScreenId);

            if ($owner instanceof FormScreen) {
                if ($this->branchOptionId !== null) {
                    $branchTargetLabel = (string) ($owner->options->firstWhere('id', $this->branchOptionId)?->label ?? '');
                } elseif ($this->branchCatalogItemId !== null && $owner->catalog !== null) {
                    $branchTargetLabel = (string) ($owner->catalog->items->firstWhere('id', $this->branchCatalogItemId)?->label ?? '');
                }
            }
        }

        $canViewCatalogs = auth()->user()?->can('viewAny', Catalog::class) ?? false;

        return view('livewire.projects.form-builder', [
            'projectName' => $project->name,
            'screens' => $screens,
            'screenRows' => $screenRows,
            'selectedScreen' => $selectedScreen,
            'selectedIndex' => $selectedIndex,
            'totalScreens' => $screens->count(),
            'startScreenId' => $startScreenId,
            'catalogs' => $catalogs,
            'selectedCatalog' => $selectedCatalog,
            'preview' => $preview,
            'isStart' => $isStartScreen,
            'isFixed' => $isFixedScreen,
            'isNumber' => in_array($selectedScreen?->type, [
                FormScreen::TYPE_NUMBER,
                FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
            ], true),
            'isPhoto' => $selectedScreen?->type === FormScreen::TYPE_PHOTO,
            'isChoice' => $isChoice,
            'isSingleChoice' => $isSingleChoice,
            'isSave' => $isSaveScreen,
            'targetScreenOptions' => $screens
                ->mapWithKeys(fn (FormScreen $screen): array => [
                    $screen->id => $screen->title !== '' ? $screen->title : 'Pantalla '.$screen->id,
                ])
                ->all(),
            'canViewCatalogs' => $canViewCatalogs,
            'addableTypeOptions' => FormScreen::ADDABLE_TYPE_OPTIONS,
            'flowTree' => $flowData['tree'],
            'flowIssues' => $flowData['issues'],
            'flowDefinition' => $flowData['definition'],
            'optionBranches' => $flowData['option_branches'],
            'catalogItemBranches' => $flowData['catalog_item_branches'],
            'branchTargetLabel' => $branchTargetLabel,
        ]);
    }

    private function persistEditor(): bool
    {
        $project = $this->loadProject();
        $form = $this->loadFormFor($project);
        $screen = $form->screens()->with(['options', 'buttons'])->whereKey($this->selectedScreenId)->first();

        if ($screen === null) {
            return false;
        }

        $isChoice = $screen->isChoice();
        $isNumber = in_array($screen->type, [
            FormScreen::TYPE_NUMBER,
            FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
        ], true);
        $isPhoto = $screen->type === FormScreen::TYPE_PHOTO;
        $catalogId = trim($this->catalogId) !== '' ? (int) $this->catalogId : null;
        $nextScreenId = trim($this->nextScreenId) !== '' ? (int) $this->nextScreenId : null;
        $optionsDisplay = $isChoice ? trim($this->optionsDisplay) : FormScreen::DISPLAY_TEXT_ONLY;

        if (! array_key_exists($optionsDisplay, FormScreen::DISPLAY_OPTIONS)) {
            $optionsDisplay = FormScreen::DISPLAY_TEXT_ONLY;
        }

        if ($catalogId !== null || $screen->isListWithQuantities()) {
            $optionsDisplay = FormScreen::DISPLAY_TEXT_ONLY;
        }

        $usesManualOptions = $isChoice && $catalogId === null;
        $isStartScreen = $screen->isStart();
        $isFixedScreen = $screen->isFixed();
        $minValue = $isNumber && trim($this->minValue) !== '' ? trim($this->minValue) : null;
        $maxValue = $isNumber && trim($this->maxValue) !== '' ? trim($this->maxValue) : null;
        $maxPhotos = $isPhoto ? trim($this->maxPhotos) : null;
        $normalizedOptions = [];
        $normalizedButtons = [];

        if ($usesManualOptions) {
            foreach (array_values($this->options) as $option) {
                $option = is_array($option) ? $option : [];
                $icon = trim((string) ($option['icon'] ?? ''));
                $imagePath = trim((string) ($option['image_path'] ?? ''));

                $normalizedOptions[] = [
                    'id' => isset($option['id']) && $option['id'] !== null ? (int) $option['id'] : null,
                    'label' => trim((string) ($option['label'] ?? '')),
                    'icon' => $icon === '' ? null : $icon,
                    'image_path' => $imagePath === '' ? null : $imagePath,
                    'target_screen_id' => isset($option['target_screen_id']) && $option['target_screen_id'] !== ''
                        ? (int) $option['target_screen_id']
                        : null,
                ];
            }
        }

        foreach (array_values($this->saveButtons) as $button) {
            $button = is_array($button) ? $button : [];
            $normalizedButtons[] = [
                'id' => isset($button['id']) && $button['id'] !== null ? (int) $button['id'] : null,
                'label' => trim((string) ($button['label'] ?? '')),
                'color' => trim((string) ($button['color'] ?? '')),
                'target_screen_id' => isset($button['target_screen_id']) && $button['target_screen_id'] !== ''
                    ? (int) $button['target_screen_id']
                    : null,
                'source_guid' => filled($button['source_guid'] ?? null) ? (string) $button['source_guid'] : null,
                'source_type' => filled($button['source_type'] ?? null) ? (string) $button['source_type'] : null,
            ];
        }

        $payload = [
            'title' => trim($this->title),
            'helpText' => trim($this->helpText) === '' ? null : trim($this->helpText),
            'isRequired' => $isStartScreen ? false : ($isFixedScreen ? true : $this->isRequired),
            'isReturnPoint' => $isFixedScreen ? false : $this->isReturnPoint,
            'optionsDisplay' => $optionsDisplay,
            'catalogId' => $isChoice ? $catalogId : null,
            'minValue' => $minValue,
            'maxValue' => $maxValue,
            'maxPhotos' => $maxPhotos,
            'nextScreenId' => $isStartScreen ? $form->ensureWorkerDocumentScreen()->id : $nextScreenId,
            'saveButtons' => $normalizedButtons,
        ];

        if ($usesManualOptions) {
            $payload['options'] = $normalizedOptions;
        }

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'helpText' => ['nullable', 'string', 'max:5000'],
            'nextScreenId' => ['nullable', 'integer', Rule::exists('form_screens', 'id')->where('project_form_id', $form->id)],
            'saveButtons' => ['array', 'max:20'],
            'saveButtons.*.id' => ['nullable', 'integer', 'distinct'],
            'saveButtons.*.label' => ['required', 'string', 'max:255'],
            'saveButtons.*.color' => ['nullable', 'string', 'max:100'],
            'saveButtons.*.target_screen_id' => ['nullable', 'integer', Rule::exists('form_screens', 'id')->where('project_form_id', $form->id)],
        ];

        if ($isChoice) {
            $rules['catalogId'] = ['nullable', 'integer', Rule::exists('catalogs', 'id')];
        }

        if ($isNumber) {
            $rules['minValue'] = ['nullable', 'numeric', 'between:-9999999999,9999999999'];
            $rules['maxValue'] = ['nullable', 'numeric', 'between:-9999999999,9999999999'];
        }

        if ($isPhoto) {
            $rules['maxPhotos'] = ['required', 'integer', 'min:1', 'max:50'];
        }

        if ($usesManualOptions) {
            $rules['options'] = ['required', 'array', 'min:1', 'max:50'];
            $rules['options.*.id'] = ['nullable', 'integer', 'distinct'];
            $rules['options.*.label'] = ['required', 'string', 'max:255'];
            $rules['options.*.icon'] = ['nullable', 'string', Rule::in(array_keys(FormScreen::OPTION_ICON_OPTIONS))];
            $rules['options.*.image_path'] = [
                'nullable',
                'string',
                'max:255',
                'regex:/^form-options\/[A-Za-z0-9._-]+$/',
            ];
            $rules['options.*.target_screen_id'] = [
                'nullable',
                'integer',
                Rule::exists('form_screens', 'id')->where('project_form_id', $form->id),
            ];
        }

        $validator = Validator::make($payload, $rules);

        $validator->after(function ($validator) use ($payload, $isNumber, $usesManualOptions, $optionsDisplay): void {
            if ($isNumber && ! $validator->errors()->has('minValue') && ! $validator->errors()->has('maxValue')) {
                $minValue = $payload['minValue'];
                $maxValue = $payload['maxValue'];

                if ($minValue !== null && $maxValue !== null && (float) $minValue > (float) $maxValue) {
                    $validator->errors()->add('maxValue', 'El valor máximo debe ser mayor o igual al valor mínimo.');
                }
            }

            if ($usesManualOptions && $optionsDisplay !== FormScreen::DISPLAY_TEXT_ONLY && ! $validator->errors()->has('options')) {
                foreach ($payload['options'] as $index => $option) {
                    if (($option['icon'] ?? null) === null && ($option['image_path'] ?? null) === null) {
                        $validator->errors()->add(
                            'options.'.$index.'.media',
                            'Elige un icono o sube una imagen para esta opción.',
                        );
                    }
                }
            }
        });

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->saveError = 'Revisa los campos marcados antes de continuar.';

            return false;
        }

        $oldImagePaths = $screen->options
            ->pluck('image_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $flowDeleter = app(DeleteFormFlowScreens::class);

        DB::transaction(function () use ($screen, $payload, $optionsDisplay, $catalogId, $isChoice, $isNumber, $isPhoto, $usesManualOptions, $flowDeleter): void {
            $screen->fill([
                'title' => $payload['title'],
                'help_text' => $payload['helpText'],
                'is_required' => (bool) $payload['isRequired'],
                'is_return_point' => (bool) $payload['isReturnPoint'],
                'options_display' => $optionsDisplay,
                'catalog_id' => $isChoice ? $catalogId : null,
                'min_value' => $isNumber ? $payload['minValue'] : null,
                'max_value' => $isNumber ? $payload['maxValue'] : null,
                'max_photos' => $isPhoto ? (int) $payload['maxPhotos'] : null,
                'next_screen_id' => $payload['nextScreenId'],
            ]);
            $screen->save();

            if ($usesManualOptions) {
                $existingOptions = $screen->options()->get()->keyBy('id');
                $keptIds = [];

                foreach ($payload['options'] as $index => $optionData) {
                    $existingOption = $optionData['id'] !== null
                        ? $existingOptions->get($optionData['id'])
                        : null;
                    $data = [
                        'label' => $optionData['label'],
                        'icon' => $optionData['icon'],
                        'image_path' => $optionData['image_path'],
                        'sort_order' => $index,
                        'target_screen_id' => $optionData['target_screen_id'],
                    ];

                    if ($existingOption instanceof FormScreenOption) {
                        $existingOption->fill($data);
                        $existingOption->save();
                        $keptIds[] = $existingOption->id;
                    } else {
                        $createdOption = $screen->options()->create($data);
                        $keptIds[] = $createdOption->id;
                    }
                }

                $removedOptionIds = $existingOptions
                    ->keys()
                    ->diff($keptIds)
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                $flowDeleter->deleteBranchesForOptions($removedOptionIds);

                FormScreenOption::query()
                    ->where('form_screen_id', $screen->id)
                    ->whereNotIn('id', $keptIds)
                    ->delete();
            }

            $screen->buttons()->delete();
            foreach ($payload['saveButtons'] as $index => $buttonData) {
                $screen->buttons()->create([
                    'label' => $buttonData['label'],
                    'color' => $buttonData['color'] !== '' ? $buttonData['color'] : null,
                    'target_screen_id' => $buttonData['target_screen_id'],
                    'source_guid' => $buttonData['source_guid'],
                    'source_type' => $buttonData['source_type'],
                    'sort_order' => $index,
                ]);
            }
        });

        $screen->unsetRelation('options');

        if ($usesManualOptions) {
            $this->syncPersistedOptionIds($screen->id);
        }

        $this->cleanupImages($oldImagePaths);

        $this->optionsDisplay = $optionsDisplay;
        $this->nextScreenId = $payload['nextScreenId'] !== null ? (string) $payload['nextScreenId'] : '';
        $this->saveError = '';
        $this->lastSavedAt = now()->format('H:i');
        $this->resetValidation();

        return true;
    }

    private function loadProject(): Project
    {
        $project = Project::find($this->projectId);

        if ($project === null) {
            abort(404);
        }

        $this->authorize('manageForm', $project);

        return $project;
    }

    private function loadFormFor(Project $project): ProjectForm
    {
        $form = ProjectForm::firstOrCreate(['project_id' => $project->id]);
        $form->ensureStartScreen();

        return $form;
    }

    private function resetBranchTarget(): void
    {
        $this->branchOwnerScreenId = null;
        $this->branchOptionId = null;
        $this->branchCatalogItemId = null;
    }

    /**
     * @return Collection<int, FormScreen>
     */
    private function loadScreens(ProjectForm $form): Collection
    {
        return FormScreen::query()
            ->where('project_form_id', $form->id)
            ->with(['options', 'buttons', 'catalog.items'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, FormScreen>
     */
    private function flowScreens(ProjectForm $form, string $flowKey): Collection
    {
        $query = FormScreen::query()
            ->where('project_form_id', $form->id);
        $this->applyFlowScope($query, $flowKey);

        return $query
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function applyFlowScope(Builder $query, string $flowKey): Builder
    {
        if ($flowKey === 'main') {
            return $query
                ->whereNull('branch_owner_screen_id')
                ->whereNull('branch_option_id')
                ->whereNull('branch_catalog_item_id');
        }

        if (str_starts_with($flowKey, 'option:')) {
            return $query->where('branch_option_id', (int) substr($flowKey, 7));
        }

        if (preg_match('/^item:(\d+):(\d+)$/', $flowKey, $matches) === 1) {
            return $query
                ->where('branch_owner_screen_id', (int) $matches[1])
                ->where('branch_catalog_item_id', (int) $matches[2]);
        }

        return $query->whereRaw('1 = 0');
    }

    private function fillEditor(FormScreen $screen): void
    {
        $screen->loadMissing(['options', 'buttons']);

        $this->selectedScreenId = $screen->id;
        $this->title = (string) $screen->title;
        $this->helpText = (string) ($screen->help_text ?? '');
        $this->isRequired = ! $screen->isStart() && (bool) $screen->is_required;
        $this->isReturnPoint = ! $screen->isFixed() && (bool) $screen->is_return_point;
        $this->optionsDisplay = array_key_exists((string) $screen->options_display, FormScreen::DISPLAY_OPTIONS)
            ? (string) $screen->options_display
            : FormScreen::DISPLAY_TEXT_ONLY;
        $this->catalogId = $screen->catalog_id !== null ? (string) $screen->catalog_id : '';
        $this->minValue = $this->decimalToInput($screen->min_value);
        $this->maxValue = $this->decimalToInput($screen->max_value);
        $this->maxPhotos = $screen->max_photos !== null ? (string) $screen->max_photos : '1';
        $this->nextScreenId = $screen->next_screen_id !== null ? (string) $screen->next_screen_id : '';
        $this->options = $screen->options
            ->map(static fn (FormScreenOption $option): array => [
                'id' => $option->id,
                'label' => $option->label,
                'icon' => (string) ($option->icon ?? ''),
                'image_path' => $option->image_path,
                'target_screen_id' => $option->target_screen_id !== null ? (string) $option->target_screen_id : '',
            ])
            ->values()
            ->all();
        $this->saveButtons = $screen->buttons
            ->map(static fn ($button): array => [
                'id' => $button->id,
                'label' => $button->label,
                'color' => (string) ($button->color ?? ''),
                'target_screen_id' => $button->target_screen_id !== null ? (string) $button->target_screen_id : '',
                'source_guid' => $button->source_guid,
                'source_type' => $button->source_type,
            ])
            ->values()
            ->all();
        $this->optionImageUploads = [];
        $this->saveError = '';
    }

    private function decimalToInput($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $string = (string) $value;

        if (str_contains($string, '.')) {
            $string = rtrim(rtrim($string, '0'), '.');
        }

        return $string === '-0' ? '0' : $string;
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyScreenOrder(ProjectForm $form, array $orderedIds): void
    {
        DB::transaction(function () use ($form, $orderedIds): void {
            foreach ($orderedIds as $index => $screenId) {
                FormScreen::query()
                    ->where('project_form_id', $form->id)
                    ->whereKey($screenId)
                    ->update([
                        'sort_order' => $index,
                        'updated_at' => now(),
                    ]);
            }

            $form->touch();
        });
    }

    private function syncPersistedOptionIds(int $screenId): void
    {
        $persistedIds = FormScreenOption::query()
            ->where('form_screen_id', $screenId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        foreach (array_keys($this->options) as $index) {
            if (isset($persistedIds[$index])) {
                $this->options[$index]['id'] = (int) $persistedIds[$index];
            }
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function cleanupImages(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            $stillUsed = FormScreenOption::query()
                ->where('image_path', $path)
                ->exists();

            if (! $stillUsed) {
                Storage::disk('public')->delete($path);
            }
        }
    }
}
