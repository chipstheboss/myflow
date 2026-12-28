<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layout', ['split' => 'admin'])]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function save()
    {
        $data = $this->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);
        $data['email'] = Str::lower($data['email']);
        $key = 'admin-login|'.$data['email'].'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle')]);
        }
        // Not remembered: an admin logs in again on each visit.
        if (! Auth::guard('admin')->attempt($data)) {
            RateLimiter::hit($key);
            $this->reset('password');
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return $this->redirectRoute('admin.clients');
    }

    public function render()
    {
        return view('livewire.admin.login')->title(__('admin.login.title'));
    }
}
