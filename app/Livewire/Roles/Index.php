<?php

namespace App\Livewire\Roles;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Roles y permisos'])]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 9;

    public string $search = '';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[Locked]
    public ?int $editingRoleId = null;

    public string $name = '';

    public string $label = '';

    /**
     * @var list<string>
     */
    public array $permissionNames = [];

    #[Locked]
    public ?int $deleteTargetId = null;

    #[Locked]
    public string $deleteTargetLabel = '';

    public function boot(): void
    {
        $this->authorize('viewAny', Role::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLabel(string $value): void
    {
        if ($this->editingRoleId === null) {
            $this->name = Str::slug($value);
        }
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Role::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-role-form');
    }

    public function openEditModal(int $roleId): void
    {
        $role = Role::with('permissions')->find($roleId);

        if ($role === null) {
            $this->showFeedback('error', 'El rol seleccionado ya no está disponible para editar.');

            return;
        }

        $this->authorize('update', $role);
        $this->resetValidation();

        $this->editingRoleId = $role->id;
        $this->name = $role->name;
        $this->label = $role->label;
        $this->permissionNames = $role->permissions
            ->pluck('name')
            ->filter(fn (string $name): bool => array_key_exists($name, PermissionCatalog::all()))
            ->values()
            ->all();

        $this->dispatch('open-role-form');
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('close-role-form');
    }

    public function save(): void
    {
        $target = null;

        if ($this->editingRoleId !== null) {
            $target = Role::find($this->editingRoleId);

            if ($target === null) {
                $this->resetForm();
                $this->resetValidation();
                $this->dispatch('close-role-form');
                $this->showFeedback('error', 'El rol que intentas editar ya no está disponible.');

                return;
            }

            $this->authorize('update', $target);
        } else {
            $this->authorize('create', Role::class);
        }

        $this->label = trim($this->label);

        if ($target !== null) {
            $this->name = $target->name;
        } elseif ($this->name === '') {
            $this->name = Str::slug($this->label);
        }

        $this->name = Str::slug(trim($this->name));
        $this->permissionNames = array_values(array_unique($this->permissionNames));
        $this->resetValidation();

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('roles', 'name')->ignore($this->editingRoleId),
            ],
            'label' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'label')->ignore($this->editingRoleId),
            ],
            'permissionNames' => ['array'],
            'permissionNames.*' => [
                'string',
                Rule::exists('permissions', 'name'),
                Rule::in(array_keys(PermissionCatalog::all())),
            ],
        ], [
            'name.regex' => 'El identificador solo puede contener letras minúsculas, números y guiones.',
        ]);

        $permissionIds = Permission::query()
            ->whereIn('name', $validated['permissionNames'])
            ->pluck('id')
            ->all();

        DB::transaction(function () use ($target, $validated, $permissionIds): void {
            $role = $target ?? new Role();
            $role->name = $validated['name'];
            $role->label = $validated['label'];
            $role->save();
            $role->permissions()->sync($permissionIds);
        });

        $wasEditing = $target !== null;
        $this->resetForm();
        $this->dispatch('close-role-form');
        $this->resetPage();
        $this->showFeedback(
            'success',
            $wasEditing ? 'Rol actualizado correctamente.' : 'Rol creado correctamente.'
        );
    }

    public function confirmDelete(int $roleId): void
    {
        $role = Role::withCount('users')->find($roleId);

        if ($role === null) {
            $this->showFeedback('error', 'El rol seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('delete', $role);

        if ($role->users_count > 0) {
            $this->showFeedback(
                'error',
                'No puedes eliminar este rol porque tiene usuarios asignados. Reasígnalos antes de continuar.'
            );

            return;
        }

        $this->deleteTargetId = $role->id;
        $this->deleteTargetLabel = $role->label;
        $this->dispatch('open-delete-role-modal');
    }

    public function deleteRole(): void
    {
        $role = $this->deleteTargetId !== null
            ? Role::withCount('users')->find($this->deleteTargetId)
            : null;

        if ($role === null) {
            $this->dispatch('close-delete-role-modal');
            $this->showFeedback('error', 'El rol seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('delete', $role);

        if ($role->users_count > 0) {
            $this->dispatch('close-delete-role-modal');
            $this->showFeedback(
                'error',
                'El rol ya tiene usuarios asignados y no se puede eliminar.'
            );

            return;
        }

        $role->delete();
        $this->deleteTargetId = null;
        $this->deleteTargetLabel = '';
        $this->dispatch('close-delete-role-modal');
        $this->resetPage();
        $this->showFeedback('success', 'Rol eliminado correctamente.');
    }

    public function render(): View
    {
        $search = trim($this->search);

        $roles = Role::query()
            ->with('permissions')
            ->withCount(['permissions', 'users'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('label', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->orderBy('label')
            ->paginate(self::PER_PAGE);

        return view('livewire.roles.index', [
            'roles' => $roles,
            'permissionGroups' => PermissionCatalog::groups(),
            'hasSearch' => $search !== '',
        ]);
    }

    private function resetForm(): void
    {
        $this->editingRoleId = null;
        $this->name = '';
        $this->label = '';
        $this->permissionNames = [];
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
