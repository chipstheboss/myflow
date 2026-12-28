<?php

namespace App\Livewire;

use App\Models\Seller;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layout', ['split' => 'seller'])]
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public function save()
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:sellers'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ]);

        Auth::login(Seller::create($data), remember: true);
        session()->regenerate();

        return $this->redirectRoute('home');
    }

    public function render()
    {
        return view('livewire.register')->title(__('auth.register.title'));
    }
}
