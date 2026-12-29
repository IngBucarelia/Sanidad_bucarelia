<?php

namespace App\Livewire\Projects;

use App\Models\DeviceActivation;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class DevicesTab extends Component
{
    private const ACTIVATION_MINUTES = 15;

    #[Locked]
    public int $projectId;

    public ?int $activationId = null;

    public string $activationCode = '';

    public string $activationUrl = '';

    public ?string $activationExpiresAt = null;

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    public ?int $editingDeviceId = null;

    public string $editingDeviceName = '';

    public function mount(Project $project): void
    {
        $this->authorize('manageDevices', $project);
        $this->projectId = $project->id;
        $this->loadCurrentActivation($project);
    }

    public function connectDevice(): void
    {
        $project = $this->loadProject();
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
                $code = $this->generateCode();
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

        $this->dispatch('open-modal', 'device-activation-modal');
        $this->showFeedback('success', 'Código de conexión generado. Vence en 15 minutos.');
    }

    public function reopenActivation(): void
    {
        $project = $this->loadProject();
        $this->loadCurrentActivation($project);

        if ($this->activationId !== null) {
            $this->dispatch('open-modal', 'device-activation-modal');
        }
    }

    public function revokeActivation(int $activationId): void
    {
        $project = $this->loadProject();
        $activation = $project->deviceActivations()->findOrFail($activationId);

        if ($activation->consumed_at === null && $activation->revoked_at === null) {
            $activation->update(['revoked_at' => now()]);
        }

        if ($this->activationId === $activationId) {
            $this->clearActivation();
        }

        $this->dispatch('close-modal', 'device-activation-modal');
        $this->showFeedback('success', 'Código revocado correctamente.');
    }

    public function deactivateDevice(int $assignmentId): void
    {
        $project = $this->loadProject();
        $assignment = $project->deviceAssignments()->findOrFail($assignmentId);

        if ($assignment->deactivated_at === null) {
            $assignment->update([
                'deactivated_at' => now(),
                'deactivated_by' => auth()->id(),
            ]);
        }

        $this->showFeedback('success', 'Proyecto desasignado del celular. Su cola local permanecerá guardada.');
    }

    public function editDeviceName(int $deviceId): void
    {
        $project = $this->loadProject();
        $device = $project->devices()->findOrFail($deviceId);

        $this->resetValidation('editingDeviceName');
        $this->editingDeviceId = $device->id;
        $this->editingDeviceName = $device->name;
    }

    public function updateDeviceName(): void
    {
        $project = $this->loadProject();
        abort_if($this->editingDeviceId === null, 422, 'Selecciona un celular para cambiar su nombre.');

        $this->editingDeviceName = trim($this->editingDeviceName);
        $validated = $this->validate(
            ['editingDeviceName' => ['required', 'string', 'min:2', 'max:120']],
            [
                'editingDeviceName.required' => 'Escribe un nombre para el celular.',
                'editingDeviceName.min' => 'El nombre debe tener al menos 2 caracteres.',
                'editingDeviceName.max' => 'El nombre no puede superar los 120 caracteres.',
            ],
            ['editingDeviceName' => 'nombre del celular']
        );

        $device = $project->devices()->findOrFail($this->editingDeviceId);
        $device->update(['name' => $validated['editingDeviceName']]);
        $device->projectAssignments()->update(['name' => $validated['editingDeviceName']]);

        $this->cancelDeviceNameEdit();
        $this->showFeedback('success', 'Nombre del celular actualizado correctamente.');
    }

    public function cancelDeviceNameEdit(): void
    {
        $this->editingDeviceId = null;
        $this->editingDeviceName = '';
        $this->resetValidation('editingDeviceName');
    }

    public function render(): View
    {
        $project = $this->loadProject();
        $devices = $project->devices()
            ->with('deactivatedBy')
            ->withPivot(['id', 'activated_at', 'last_seen_at', 'deactivated_at'])
            ->get();

        return view('livewire.projects.devices-tab', [
            'project' => $project,
            'devices' => $devices,
            'canConnect' => ! $project->isArchived() && $project->versions()->exists(),
            'activeDeviceCount' => $devices->filter(
                fn ($device) => $device->deactivated_at === null && $device->pivot->deactivated_at === null
            )->count(),
        ]);
    }

    private function loadProject(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('manageDevices', $project);

        return $project;
    }

    private function loadCurrentActivation(Project $project): void
    {
        $activation = $project->deviceActivations()
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->whereColumn('attempts', '<', 'max_attempts')
            ->first();

        if ($activation === null) {
            $this->clearActivation();

            return;
        }

        $this->setActivation($activation);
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

    private function clearActivation(): void
    {
        $this->activationId = null;
        $this->activationCode = '';
        $this->activationUrl = '';
        $this->activationExpiresAt = null;
    }

    private function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($index = 0; $index < 8; $index++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
