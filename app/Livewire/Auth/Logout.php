<?php

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Logout extends Component
{
    public function logout(): void
    {
        Auth::logout();

        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', 'Sesión cerrada correctamente.');

        $this->redirectRoute('login');
    }

    public function render(): View
    {
        return view('livewire.auth.logout');
    }
}
