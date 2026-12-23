<?php

namespace App\Livewire\Account;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Tokens de API'])]
class Tokens extends Component
{
    public function revoke(int $id): void
    {
        $token = auth()->user()->tokens()->findOrFail($id);
        $token->delete();
        session()->flash('success', 'Token revocado correctamente.');
    }

    public function render(): View
    {
        return view('livewire.account.tokens', [
            'tokens' => auth()->user()->tokens()->latest()->get(),
        ]);
    }
}
