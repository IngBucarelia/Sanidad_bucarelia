<?php

namespace App\Livewire\Devices;

use App\Models\Device;
use App\Models\DeviceActivation;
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
    private const ACTIVATION_MINUTES = 15;

    public string $search = '';

    public string $activationProjectId = '';

    public ?int $activationId = null;

    public string $activationCode = '';

    public string $activationUrl = '';

    public ?string $activationExpiresAt = null;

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

    public function connectDevice(): void
    {
        $this->authorizeDeviceManagement();

        $project = Project::visibleTo(auth()->user())->find((int) $this->activationProjectId);
        abort_if($project === null, 422, 'Selecciona un proyecto válido para conectar el celular.');
        $this->authorize('manageDevices', $project);
        abort_unless($project->versions()->exists(), 422, 'Publica el proyecto antes de conectar un celular.');
        abort_if($project->isArchived(), 422, 'Restaura el proyecto antes de conectar un celular.');

        $actor = auth()->user();
        abort_unless($actor !== null, 401);

        DB::transaction(function () use ($project, $actor): void {
            $project->deviceActivations()
                ->whereNull('consumed_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            do {
                $code = $this->generateActivationCode();
            } while (DeviceActivation::query()->where('code', $code)->exists());

            $activation = $project->deviceActivations()->create([
                'created_by' => $actor->id,
                'code' => $code,
                'attempts' => 0,
                'max_attempts' => 10,
                'expires_at' => now()->addMinutes(self::ACTIVATION_MINUTES),
                'created_at' => now(),
            ]);

            $this->setActivation($activation);
        });

        $this->dispatch('open-modal', 'global-device-activation-modal');
        $this->showFeedback('Código de conexión generado. Vence en 15 minutos.');
    }

    public function revokeActivation(): void
    {
        $this->authorizeDeviceManagement();
        abort_if($this->activationId === null, 422, 'No hay un código de conexión vigente.');

        $activation = DeviceActivation::query()->findOrFail($this->activationId);
        $project = $activation->project;
        abort_if($project === null || ! Project::visibleTo(auth()->user())->whereKey($project->id)->exists(), 403);
        $this->authorize('manageDevices', $project);

        if ($activation->consumed_at === null && $activation->revoked_at === null) {
            $activation->update(['revoked_at' => now()]);
        }

        $this->activationId = null;
        $this->activationCode = '';
        $this->activationUrl = '';
        $this->activationExpiresAt = null;
        $this->dispatch('close-modal', 'global-device-activation-modal');
        $this->showFeedback('Código revocado correctamente.');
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

        $connectableProjects = Project::visibleTo(auth()->user())
            ->where('status', '!=', Project::STATUS_ARCHIVED)
            ->has('versions')
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.devices.index', [
            'devices' => $devices,
            'projects' => Project::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'status']),
            'connectableProjectOptions' => $connectableProjects->pluck('name', 'id')->all(),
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

    private function authorizeDeviceManagement(): void
    {
        abort_unless(
            auth()->user()?->hasPermission('devices.manage'),
            403,
            'No tienes permiso para administrar celulares.'
        );
    }

    private function setActivation(DeviceActivation $activation): void
    {
        $this->activationId = $activation->id;
        $this->activationCode = $activation->code;
        $activationUrl = route('pwa.index').'?activation='.urlencode($activation->code);
        $this->activationUrl = app()->environment('production')
            ? preg_replace('/^http:/i', 'https:', $activationUrl) ?? $activationUrl
            : $activationUrl;
        $this->activationExpiresAt = $activation->expires_at->toISOString();
    }

    private function generateActivationCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($index = 0; $index < 8; $index++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
