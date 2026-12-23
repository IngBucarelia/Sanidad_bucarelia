<?php

namespace App\Livewire\Catalogs;

use App\Actions\DeleteFormFlowScreens;
use App\Models\Catalog;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Catálogos'])]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 9;

    public string $search = '';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[Locked]
    public ?int $editingCatalogId = null;

    public string $name = '';

    public function boot(): void
    {
        $this->authorize('viewAny', Catalog::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Catalog::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-catalog-form');
    }

    public function openEditModal(int $catalogId): void
    {
        $catalog = Catalog::find($catalogId);

        if ($catalog === null) {
            $this->showFeedback('error', 'La lista seleccionada ya no está disponible para editar.');

            return;
        }

        $this->authorize('update', $catalog);
        $this->resetValidation();

        $this->editingCatalogId = $catalog->id;
        $this->name = $catalog->name;

        $this->dispatch('open-catalog-form');
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('close-catalog-form');
    }

    public function save(): void
    {
        $target = null;

        if ($this->editingCatalogId !== null) {
            $target = Catalog::find($this->editingCatalogId);

            if ($target === null) {
                $this->resetForm();
                $this->resetValidation();
                $this->dispatch('close-catalog-form');
                $this->showFeedback('error', 'La lista que intentas editar ya no está disponible.');

                return;
            }

            $this->authorize('update', $target);
        } else {
            $this->authorize('create', Catalog::class);
        }

        $this->name = trim($this->name);
        $this->resetValidation();

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('catalogs', 'name')->ignore($this->editingCatalogId),
            ],
        ]);

        if ($target !== null) {
            $target->name = $validated['name'];
            $target->save();

            $this->resetForm();
            $this->dispatch('close-catalog-form');
            $this->showFeedback('success', 'Lista actualizada correctamente.');

            return;
        }

        Catalog::create(['name' => $validated['name']]);

        $this->resetForm();
        $this->dispatch('close-catalog-form');
        $this->resetPage();
        $this->showFeedback('success', 'Lista creada correctamente.');
    }

    public function deleteCatalog(int $catalogId): void
    {
        $catalog = Catalog::find($catalogId);

        if ($catalog === null) {
            $this->showFeedback('error', 'La lista seleccionada ya no está disponible.');

            return;
        }

        $this->authorize('delete', $catalog);

        $itemIds = $catalog->items()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
        app(DeleteFormFlowScreens::class)->deleteBranchesForCatalogItems($itemIds);

        $catalog->delete();

        $this->resetPage();
        $this->showFeedback('success', 'Lista eliminada correctamente. Las pantallas que la usaban quedarán sin opciones y las ramas ligadas a sus elementos se eliminarán.');
    }

    public function render(): View
    {
        $search = trim($this->search);

        $catalogs = Catalog::query()
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->paginate(self::PER_PAGE);

        return view('livewire.catalogs.index', [
            'catalogs' => $catalogs,
            'hasSearch' => $search !== '',
        ]);
    }

    private function resetForm(): void
    {
        $this->editingCatalogId = null;
        $this->name = '';
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
