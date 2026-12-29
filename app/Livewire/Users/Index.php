<?php

namespace App\Livewire\Users;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Usuarios'])]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 10;

    private const SORTABLE = ['name', 'email', 'document', 'is_active'];

    private const STATUSES = ['all', 'active', 'inactive', 'trashed'];

    public string $search = '';

    public string $status = 'all';

    public string $sort = 'name';

    public string $direction = 'asc';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[Locked]
    public ?int $editingUserId = null;

    public string $name = '';

    public string $email = '';

    public ?string $document = null;

    public ?string $phone = null;

    public ?string $role = null;

    public string $password = '';

    public bool $is_active = true;

    #[Locked]
    public ?int $statusTargetId = null;

    #[Locked]
    public string $statusTargetName = '';

    #[Locked]
    public bool $statusTargetActive = true;

    #[Locked]
    public ?int $deleteTargetId = null;

    #[Locked]
    public string $deleteTargetName = '';

    public function boot(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function toggleDirection(): void
    {
        $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->sort = 'name';
        $this->direction = 'asc';
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', User::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-user-form');
    }

    public function openEditModal(int $userId): void
    {
        $target = User::find($userId);

        if ($target === null) {
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible para editar.');

            return;
        }

        $this->authorize('update', $target);
        $this->resetValidation();

        $this->editingUserId = $target->id;
        $this->name = $target->name;
        $this->email = $target->email;
        $this->document = $target->document;
        $this->phone = $target->phone;
        $this->role = $target->roles()->value('name');
        $this->password = '';
        $this->is_active = (bool) $target->is_active;

        $this->dispatch('open-user-form');
    }

    public function closeForm(): void
    {
        $this->password = '';
        $this->resetValidation();
        $this->dispatch('close-user-form');
    }

    public function save(): void
    {
        $actor = auth()->user();
        $target = null;
        $currentRole = null;
        $currentActive = true;

        if ($this->editingUserId !== null) {
            $target = User::find($this->editingUserId);

            if ($target === null) {
                $this->password = '';
                $this->resetValidation();
                $this->dispatch('close-user-form');
                $this->showFeedback('error', 'El usuario que intentas editar ya no está disponible.');

                return;
            }

            $this->authorize('update', $target);
            $currentRole = $target->roles()->value('name');
            $currentActive = (bool) $target->is_active;
        } else {
            $this->authorize('create', User::class);
        }

        $this->prepareFormFields();
        $this->resetValidation();

        $validated = $this->validate($this->rulesFor($target));
        $roleName = $validated['role'] ?? null;

        if ($target !== null && $actor !== null && $target->is($actor) && ! $this->is_active) {
            $this->is_active = (bool) $target->is_active;
            $this->addError('is_active', 'No puedes desactivar tu propia cuenta.');

            return;
        }

        if ($target !== null && (bool) $this->is_active !== $currentActive) {
            $this->authorize('toggleActive', $target);
        }

        if ($roleName !== $currentRole) {
            $this->authorize('assignRole', User::class);
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'document' => $validated['document'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'is_active' => (bool) $this->is_active,
        ];

        if ($target !== null) {
            $target->fill($data);

            if ($this->password !== '') {
                $target->password = $this->password;
                $target->remember_token = Str::random(60);
            }

            if (! $target->is_active) {
                $target->remember_token = Str::random(60);
            }

            $target->save();

            if (! $target->is_active) {
                $target->tokens()->delete();
            }

            $target->syncRoles(filled($roleName) ? [$roleName] : []);

            $this->password = '';
            $this->dispatch('close-user-form');
            $this->showFeedback('success', 'Usuario actualizado correctamente.');

            return;
        }

        $data['password'] = $validated['password'];
        $createdUser = User::create($data);

        $createdUser->syncRoles(filled($roleName) ? [$roleName] : []);

        $this->resetForm();
        $this->dispatch('close-user-form');
        $this->resetPage();
        $this->showFeedback('success', 'Usuario creado correctamente.');
    }

    public function confirmToggleStatus(int $userId): void
    {
        $actor = auth()->user();
        $target = User::find($userId);

        if ($target === null) {
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible.');

            return;
        }

        if ($actor !== null && $target->is($actor)) {
            $this->showFeedback('error', 'No puedes desactivar tu propia cuenta.');

            return;
        }

        $this->authorize('toggleActive', $target);

        $this->statusTargetId = $target->id;
        $this->statusTargetName = $target->name;
        $this->statusTargetActive = (bool) $target->is_active;

        $this->dispatch('open-status-modal');
    }

    public function toggleStatus(): void
    {
        $actor = auth()->user();
        $target = $this->statusTargetId !== null
            ? User::find($this->statusTargetId)
            : null;

        if ($target === null) {
            $this->dispatch('close-status-modal');
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible.');

            return;
        }

        if ($actor !== null && $target->is($actor)) {
            $this->dispatch('close-status-modal');
            $this->showFeedback('error', 'No puedes desactivar tu propia cuenta.');

            return;
        }

        $this->authorize('toggleActive', $target);

        $target->is_active = ! $target->is_active;

        if (! $target->is_active) {
            $target->remember_token = Str::random(60);
        }

        $target->save();

        if (! $target->is_active) {
            $target->tokens()->delete();
        }

        $this->dispatch('close-status-modal');
        $this->statusTargetId = null;
        $this->statusTargetName = '';

        if (! in_array($this->status, ['all', 'trashed'], true)) {
            $this->resetPage();
        }

        $this->showFeedback(
            'success',
            $target->is_active
                ? 'Usuario activado correctamente. Ya puede iniciar sesión.'
                : 'Usuario desactivado correctamente. Sus sesiones activas serán cerradas.'
        );
    }

    public function confirmDelete(int $userId): void
    {
        $actor = auth()->user();
        $target = User::find($userId);

        if ($target === null) {
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible.');

            return;
        }

        if ($actor !== null && $target->is($actor)) {
            $this->showFeedback('error', 'No puedes eliminar tu propia cuenta.');

            return;
        }

        $this->authorize('delete', $target);

        $this->deleteTargetId = $target->id;
        $this->deleteTargetName = $target->name;

        $this->dispatch('open-delete-modal');
    }

    public function deleteUser(): void
    {
        $actor = auth()->user();
        $target = $this->deleteTargetId !== null
            ? User::find($this->deleteTargetId)
            : null;

        if ($target === null) {
            $this->dispatch('close-delete-modal');
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible.');

            return;
        }

        if ($actor !== null && $target->is($actor)) {
            $this->dispatch('close-delete-modal');
            $this->showFeedback('error', 'No puedes eliminar tu propia cuenta.');

            return;
        }

        $this->authorize('delete', $target);

        $target->remember_token = Str::random(60);
        $target->save();
        $target->tokens()->delete();
        $target->delete();

        $this->dispatch('close-delete-modal');
        $this->deleteTargetId = null;
        $this->deleteTargetName = '';
        $this->resetPage();

        $this->showFeedback(
            'success',
            'Usuario eliminado correctamente. Puedes restaurarlo desde el filtro «Eliminados».'
        );
    }

    public function restoreUser(int $userId): void
    {
        $target = User::onlyTrashed()->find($userId);

        if ($target === null) {
            $this->showFeedback('error', 'El usuario seleccionado ya no está disponible para restaurar.');

            return;
        }

        $this->authorize('restore', $target);

        $target->restore();

        $this->resetPage();
        $this->showFeedback('success', 'Usuario restaurado correctamente.');
    }

    public function render(): View
    {
        $status = in_array($this->status, self::STATUSES, true) ? $this->status : 'all';
        $sort = in_array($this->sort, self::SORTABLE, true) ? $this->sort : 'name';
        $direction = $this->direction === 'desc' ? 'desc' : 'asc';
        $search = trim($this->search);

        $query = $status === 'trashed' ? User::onlyTrashed() : User::query();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $query->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('document', 'like', "%{$search}%");
            });
        }

        $users = $query
            ->with('roles')
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->paginate(self::PER_PAGE);
        $editingTarget = $this->editingUserId !== null
            ? User::find($this->editingUserId)
            : null;

        return view('livewire.users.index', [
            'users' => $users,
            'status' => $status,
            'sort' => $sort,
            'direction' => $direction,
            'hasSearch' => $search !== '',
            'hasFilters' => $search !== '' || $status !== 'all',
            'hasSort' => $sort !== 'name' || $direction !== 'asc',
            'editingSelf' => $this->editingUserId !== null && $this->editingUserId === (int) auth()->id(),
            'roleOptions' => Role::query()->orderBy('label')->pluck('label', 'name')->all(),
            'canAssignRoles' => auth()->user()?->can('assignRole', User::class) ?? false,
            'canToggleEditedUser' => $editingTarget !== null
                && (auth()->user()?->can('toggleActive', $editingTarget) ?? false),
        ]);
    }

    private function rulesFor(?User $target): array
    {
        $emailRule = Rule::unique('users', 'email');
        $documentRule = Rule::unique('users', 'document');

        if ($target !== null) {
            $emailRule->ignore($target);
            $documentRule->ignore($target);
        }

        $passwordRules = $target === null || $this->password !== ''
            ? ['required', 'string', 'min:8', 'max:255']
            : ['nullable'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $emailRule],
            'document' => ['nullable', 'string', 'max:50', $documentRule],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')],
            'password' => $passwordRules,
            'is_active' => ['boolean'],
        ];
    }

    private function prepareFormFields(): void
    {
        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));
        $this->document = $this->blankToNull($this->document);
        $this->phone = $this->blankToNull($this->phone);
        $this->role = $this->blankToNull($this->role);
    }

    private function blankToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function resetForm(): void
    {
        $this->editingUserId = null;
        $this->name = '';
        $this->email = '';
        $this->document = null;
        $this->phone = null;
        $this->role = null;
        $this->password = '';
        $this->is_active = true;
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
