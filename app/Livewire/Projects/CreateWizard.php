<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Nuevo proyecto'])]
class CreateWizard extends Component
{
    private const DEFAULT_COLOR = '#1F5C33';

    private const DEFAULT_ICON = 'folder';

    private const BLANK_TEMPLATE = 'blank';

    #[Locked]
    public string $projectUuid = '';

    #[Locked]
    public int $step = 1;

    public string $templateKey = self::BLANK_TEMPLATE;

    public string $name = '';

    public string $description = '';

    public string $icon = self::DEFAULT_ICON;

    public string $color = self::DEFAULT_COLOR;

    public string $memberSearch = '';

    public array $selectedMemberIds = [];

    #[Locked]
    public ?int $createdProjectId = null;

    #[Locked]
    public bool $createdAsDraft = false;

    public function boot(): void
    {
        $this->authorize('create', Project::class);
    }

    public function mount(): void
    {
        $this->projectUuid = (string) Str::uuid();
    }

    public function selectTemplate(string $key): void
    {
        if (! in_array($key, $this->templateKeys(), true) || $this->templateKey === $key) {
            return;
        }

        $this->templateKey = $key;
        $this->resetValidation();

        if ($key === self::BLANK_TEMPLATE) {
            $this->resetProjectFields();

            return;
        }

        $template = config('project_templates.'.$key);

        if (! is_array($template)) {
            $this->resetProjectFields();

            return;
        }

        $icon = (string) ($template['icon'] ?? self::DEFAULT_ICON);
        $color = strtoupper((string) ($template['color'] ?? self::DEFAULT_COLOR));

        $this->name = (string) ($template['name'] ?? '');
        $this->description = (string) ($template['description'] ?? '');
        $this->icon = array_key_exists($icon, Project::ICON_OPTIONS) ? $icon : self::DEFAULT_ICON;
        $this->color = array_key_exists($color, Project::COLOR_OPTIONS) ? $color : self::DEFAULT_COLOR;
    }

    public function selectIcon(string $icon): void
    {
        if (! array_key_exists($icon, Project::ICON_OPTIONS)) {
            return;
        }

        $this->icon = $icon;
        $this->resetValidation();
    }

    public function selectColor(string $color): void
    {
        $color = strtoupper(trim($color));

        if (! array_key_exists($color, Project::COLOR_OPTIONS)) {
            return;
        }

        $this->color = $color;
        $this->resetValidation();
    }

    public function nextStep(): void
    {
        if ($this->step >= 4) {
            return;
        }

        $this->prepareFieldsForStep($this->step);
        $this->validate($this->rulesForStep($this->step));
        $this->resetValidation();
        $this->step++;
    }

    public function previousStep(): void
    {
        if ($this->step <= 1) {
            return;
        }

        $this->resetValidation();
        $this->step--;
    }

    public function updatedMemberSearch(): void
    {
        $this->resetValidation('memberSearch');
    }

    public function addMember(int $userId): void
    {
        $actorId = (int) auth()->id();
        $member = User::query()
            ->where('is_active', true)
            ->where('id', '!=', $actorId)
            ->find($userId);

        if ($member === null) {
            $this->addError('memberSearch', 'Esa persona ya no está disponible para agregar.');

            return;
        }

        $selectedIds = $this->sanitizeSelectedIds();

        if (in_array((int) $member->id, $selectedIds, true)) {
            return;
        }

        $selectedIds[] = (int) $member->id;
        $this->selectedMemberIds = $selectedIds;
        $this->memberSearch = '';
        $this->resetValidation();
    }

    public function removeMember(int $userId): void
    {
        $this->selectedMemberIds = array_values(array_filter(
            $this->sanitizeSelectedIds(),
            static fn (int $id): bool => $id !== $userId,
        ));
        $this->resetValidation();
    }

    public function createProject(): void
    {
        $this->finishProject(Project::STATUS_ACTIVE);
    }

    public function saveDraft(): void
    {
        $this->finishProject(Project::STATUS_DRAFT);
    }

    public function render(): View
    {
        if ($this->createdProjectId !== null) {
            $createdProject = Project::find($this->createdProjectId);

            if ($createdProject !== null) {
                return view('livewire.projects.wizard-success', [
                    'createdProject' => $createdProject,
                    'createdAsDraft' => $this->createdAsDraft,
                ]);
            }
        }

        $templates = config('project_templates', []);
        $selectedUsers = collect();
        $availableUsers = collect();
        $hasMemberSearch = trim($this->memberSearch) !== '';
        $selectedIds = $this->sanitizeSelectedIds();
        $actorId = (int) auth()->id();

        if ($selectedIds !== []) {
            $selectedUsers = User::query()
                ->where('is_active', true)
                ->where('id', '!=', $actorId)
                ->whereIn('id', $selectedIds)
                ->orderBy('name')
                ->get(['id', 'name', 'email']);
        }

        if ($this->step === 4) {
            $availableQuery = User::query()
                ->where('is_active', true)
                ->where('id', '!=', $actorId);

            if ($selectedIds !== []) {
                $availableQuery->whereNotIn('id', $selectedIds);
            }

            $search = trim($this->memberSearch);

            if ($search !== '') {
                $availableQuery->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $availableUsers = $availableQuery
                ->orderBy('name')
                ->limit(8)
                ->get(['id', 'name', 'email']);
        }

        return view('livewire.projects.wizard', [
            'templates' => is_array($templates) ? $templates : [],
            'iconOptions' => Project::ICON_OPTIONS,
            'colorOptions' => Project::COLOR_OPTIONS,
            'selectedUsers' => $selectedUsers,
            'memberCount' => $selectedUsers->count() + 1,
            'availableUsers' => $availableUsers,
            'hasMemberSearch' => $hasMemberSearch,
            'previewColor' => array_key_exists($this->color, Project::COLOR_OPTIONS) ? $this->color : self::DEFAULT_COLOR,
            'previewIcon' => array_key_exists($this->icon, Project::ICON_OPTIONS) ? $this->icon : self::DEFAULT_ICON,
        ]);
    }

    private function finishProject(string $status): void
    {
        if ($this->createdProjectId !== null) {
            return;
        }

        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $this->prepareFieldsForStep(1);
        $this->prepareFieldsForStep(2);
        $this->prepareFieldsForStep(3);
        $this->resetValidation();

        $rules = array_merge(
            $this->rulesForStep(1),
            $this->rulesForStep(2),
            $this->rulesForStep(3),
        );

        $validator = Validator::make([
            'templateKey' => $this->templateKey,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'color' => $this->color,
        ], $rules);

        if ($validator->fails()) {
            $errors = $validator->errors();
            $this->setErrorBag($errors);

            foreach ([1, 2, 3] as $stepNumber) {
                if ($errors->hasAny(array_keys($this->rulesForStep($stepNumber)))) {
                    $this->step = $stepNumber;
                    break;
                }
            }

            return;
        }

        $validated = $validator->validated();
        $description = filled($validated['description'] ?? null) ? $validated['description'] : null;
        $projectUuid = $this->projectUuid;
        $memberIds = $this->validSelectedMemberIds();

        try {
            $project = DB::transaction(function () use ($status, $user, $validated, $description, $projectUuid, $memberIds): Project {
                $existing = Project::query()->where('uuid', $projectUuid)->first();

                if ($existing !== null) {
                    return $existing;
                }

                $project = Project::create([
                    'uuid' => $projectUuid,
                    'name' => $validated['name'],
                    'description' => $description,
                    'icon' => $validated['icon'],
                    'color' => $validated['color'],
                    'status' => $status,
                    'created_by' => $user->id,
                ]);

                $memberships = [
                    $user->id => ['role' => Project::ROLE_COORDINATOR],
                ];

                foreach ($memberIds as $memberId) {
                    if ($memberId !== (int) $user->id) {
                        $memberships[$memberId] = ['role' => Project::ROLE_COLLECTOR];
                    }
                }

                $project->members()->sync($memberships);

                return $project;
            });
        } catch (QueryException $exception) {
            $project = Project::query()->where('uuid', $projectUuid)->first();

            if ($project === null) {
                throw $exception;
            }
        }

        $this->createdProjectId = $project->id;
        $this->createdAsDraft = $project->status === Project::STATUS_DRAFT;
    }

    /**
     * @return array<string, mixed>
     */
    private function rulesForStep(int $step): array
    {
        return match ($step) {
            1 => [
                'templateKey' => ['required', 'string', Rule::in($this->templateKeys())],
            ],
            2 => [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:2000'],
            ],
            3 => [
                'icon' => ['required', 'string', Rule::in(array_keys(Project::ICON_OPTIONS))],
                'color' => ['required', 'string', Rule::in(array_keys(Project::COLOR_OPTIONS))],
            ],
            default => [],
        };
    }

    private function prepareFieldsForStep(int $step): void
    {
        if ($step === 1) {
            $this->templateKey = trim($this->templateKey);

            return;
        }

        if ($step === 2) {
            $this->name = trim($this->name);
            $this->description = trim($this->description);

            return;
        }

        if ($step === 3) {
            $this->icon = trim($this->icon);
            $this->color = strtoupper(trim($this->color));
        }
    }

    /**
     * @return list<string>
     */
    private function templateKeys(): array
    {
        $templates = config('project_templates', []);
        $keys = is_array($templates) ? array_keys($templates) : [];

        return array_merge([self::BLANK_TEMPLATE], $keys);
    }

    /**
     * @return list<int>
     */
    private function sanitizeSelectedIds(): array
    {
        $ids = array_map(static fn ($id): int => (int) $id, $this->selectedMemberIds);

        return array_values(array_unique(array_filter(
            $ids,
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @return list<int>
     */
    private function validSelectedMemberIds(): array
    {
        $ids = $this->sanitizeSelectedIds();

        if ($ids === []) {
            return [];
        }

        $actorId = (int) auth()->id();

        return User::query()
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->where('id', '!=', $actorId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function resetProjectFields(): void
    {
        $this->name = '';
        $this->description = '';
        $this->icon = self::DEFAULT_ICON;
        $this->color = self::DEFAULT_COLOR;
    }
}
