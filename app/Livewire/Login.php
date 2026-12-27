<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layout')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function save()
    {
        $data = $this->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);
        $data['email'] = Str::lower($data['email']);
        $key = 'login|'.$data['email'].'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle')]);
        }
        if (! Auth::attempt($data, remember: true)) {
            RateLimiter::hit($key);
            $this->reset('password');
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return $this->redirectRoute(Auth::user()->setup_completed_at ? 'home' : 'setup');
    }

    public function render()
    {
        return view('livewire.login')->title(__('auth.login.title'));
    }
}
