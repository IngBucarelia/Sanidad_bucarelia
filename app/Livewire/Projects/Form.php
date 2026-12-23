<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Proyecto'])]
class Form extends Component
{
    #[Locked]
    public ?int $projectId = null;

    public string $name = '';

    public string $description = '';

    public string $icon = 'folder';

    public string $color = '#1F5C33';

    public string $status = Project::STATUS_DRAFT;

    public ?string $start_date = null;

    public ?string $end_date = null;

    public function mount(Project $project): void
    {
        $this->authorize('update', $project);

        $this->projectId = $project->id;
        $this->name = $project->name;
        $this->description = (string) ($project->description ?? '');
        $this->icon = $project->icon ?: 'folder';
        $this->color = $project->colorHex();
        $this->status = $project->status;
        $this->start_date = $project->start_date?->format('Y-m-d');
        $this->end_date = $project->end_date?->format('Y-m-d');
    }

    public function save(): void
    {
        $target = $this->projectId !== null
            ? Project::find($this->projectId)
            : null;

        if ($target === null) {
            session()->flash('error', 'El proyecto que intentas editar ya no está disponible.');
            $this->redirectRoute('projects.index', navigate: true);

            return;
        }

        $this->authorize('update', $target);

        $this->prepareFormFields();
        $this->resetValidation();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['required', 'string', Rule::in(array_keys(Project::ICON_OPTIONS))],
            'color' => ['required', 'string', 'regex:/^#[0-9A-F]{6}$/'],
            'status' => ['required', 'string', Rule::in(array_keys(Project::STATUS_OPTIONS))],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ];

        if (filled($this->start_date)) {
            $rules['end_date'][] = 'after_or_equal:start_date';
        }

        $validated = $this->validate($rules, [
            'color.regex' => 'Selecciona un color válido en formato hexadecimal.',
        ]);

        $data = [
            'name' => $validated['name'],
            'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            'icon' => $validated['icon'],
            'color' => $validated['color'],
            'status' => $validated['status'],
            'start_date' => filled($validated['start_date'] ?? null) ? $validated['start_date'] : null,
            'end_date' => filled($validated['end_date'] ?? null) ? $validated['end_date'] : null,
        ];

        if (
            $target->status !== $data['status']
            && ($target->isArchived() || $data['status'] === Project::STATUS_ARCHIVED)
        ) {
            $this->authorize('archive', $target);
        }

        $target->fill($data);
        $target->save();

        session()->flash('success', 'Proyecto actualizado correctamente.');
        $this->redirectRoute('projects.show', ['project' => $target->id], navigate: true);
    }

    public function cancel(): void
    {
        if ($this->projectId !== null) {
            $this->redirectRoute('projects.show', ['project' => $this->projectId], navigate: true);

            return;
        }

        $this->redirectRoute('projects.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.projects.form', [
            'iconOptions' => Project::ICON_OPTIONS,
            'statusOptions' => Project::STATUS_OPTIONS,
        ]);
    }

    private function prepareFormFields(): void
    {
        $this->name = trim($this->name);
        $this->description = trim($this->description);
        $this->icon = trim($this->icon);
        $this->color = strtoupper(trim($this->color));
        $this->status = trim($this->status);
        $this->start_date = $this->blankToNull($this->start_date);
        $this->end_date = $this->blankToNull($this->end_date);
    }

    private function blankToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
