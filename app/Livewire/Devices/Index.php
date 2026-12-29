<?php

namespace App\Livewire\Devices;

use App\Models\Device;
use App\Models\Project;
use App\Models\ProjectDevice;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Celulares'])]
class Index extends Component
{
    public string $search = '';

    #[Locked]
    public ?int $editingDeviceId = null;

    public string $deviceName = '';

    public array $projectIds = [];

    public string $feedbackMessage = '';

    public string $feedbackType = 'success';

    public int $feedbackKey = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Device::class);
    }

    public function editDevice(int $deviceId): void
    {
        $device = Device::query()->findOrFail($deviceId);
        $this->authorize('update', $device);

        $this->editingDeviceId = $device->id;
        $this->deviceName = $device->name;
        $this->projectIds = $device->projectAssignments()
            ->active()
            ->pluck('project_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->resetValidation();
    }

    public function saveDevice(): void
    {
        abort_if($this->editingDeviceId === null, 422, 'Selecciona un celular.');

        $device = Device::query()->findOrFail($this->editingDeviceId);
        $this->authorize('update', $device);
        $this->deviceName = trim($this->deviceName);

        $validated = $this->validate([
            'deviceName' => ['required', 'string', 'min:2', 'max:120'],
        ], [], ['deviceName' => 'nombre del celular']);

        $allowedProjectIds = Project::visibleTo(auth()->user())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $selected = collect($this->projectIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => in_array($id, $allowedProjectIds, true))
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($device, $selected, $validated): void {
            $device->update(['name' => $validated['deviceName']]);

            $device->projectAssignments()
                ->active()
                ->whereNotIn('project_id', $selected)
                ->update(['deactivated_at' => now(), 'deactivated_by' => auth()->id()]);

            foreach (Project::query()->whereIn('id', $selected)->get() as $project) {
                $assignment = $device->projectAssignments()->firstOrNew(['project_id' => $project->id]);
                $assignment->fill([
                    'installation_id' => $device->installation_id,
                    'name' => $device->name,
                    'token_hash' => $assignment->token_hash ?: hash('sha256', (string) Str::uuid()),
                    'app_version' => $device->app_version,
                    'activated_at' => now(),
                    'last_seen_at' => $device->last_seen_at,
                    'deactivated_at' => null,
                    'deactivated_by' => null,
                ]);
                $assignment->uuid = $assignment->exists ? $assignment->uuid : (string) Str::uuid();
                $assignment->save();
            }

            ProjectDevice::query()
                ->where('device_id', $device->id)
                ->whereIn('project_id', $selected)
                ->update(['name' => $device->name]);
        });

        $this->editingDeviceId = null;
        $this->deviceName = '';
        $this->projectIds = [];
        $this->showFeedback('Celular y proyectos actualizados correctamente.');
    }

    public function cancelEdit(): void
    {
        $this->editingDeviceId = null;
        $this->deviceName = '';
        $this->projectIds = [];
        $this->resetValidation();
    }

    public function toggleDevice(int $deviceId): void
    {
        $device = Device::query()->findOrFail($deviceId);
        $this->authorize('update', $device);

        $device->update($device->isActive()
            ? ['deactivated_at' => now(), 'deactivated_by' => auth()->id()]
            : ['deactivated_at' => null, 'deactivated_by' => null]);

        $this->showFeedback($device->isActive()
            ? 'Celular activado nuevamente.'
            : 'Celular desactivado. Sus asignaciones y cola local se conservarán.');
    }

    public function render(): View
    {
        $devices = Device::query()
            ->with(['projectAssignments.project'])
            ->withCount([
                'projectAssignments as active_projects_count' => fn ($query) => $query->active(),
            ])
            ->when(trim($this->search) !== '', fn ($query) => $query
                ->where(function ($search) {
                    $term = trim($this->search);
                    $search->where('name', 'like', "%{$term}%")
                        ->orWhere('installation_id', 'like', "%{$term}%");
                }))
            ->orderByRaw('deactivated_at IS NULL DESC')
            ->orderBy('name')
            ->get();

        return view('livewire.devices.index', [
            'devices' => $devices,
            'projects' => Project::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'status']),
            'canManage' => auth()->user()?->hasPermission('devices.manage') ?? false,
            'editingDevice' => $this->editingDeviceId !== null
                ? Device::query()->find($this->editingDeviceId)
                : null,
        ]);
    }

    private function showFeedback(string $message, string $type = 'success'): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
