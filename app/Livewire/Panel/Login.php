<?php

declare(strict_types=1);

namespace App\Livewire\Panel;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts.panel-guest')]
class Login extends Component
{
    private const int ATTEMPTS = 5;

    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        if (Auth::user() instanceof User && Auth::user()->canOpenPanel()) {
            $this->redirectRoute('panel.dashboard');
        }
    }

    public function login(): void
    {
        $this->validate();

        $key = 'panel-login:'.Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $ok = Auth::attempt(['email' => Str::lower(trim($this->email)), 'password' => $this->password], $this->remember);

        // A person with a right password but no role is refused with the same words: the form must not tell which emails exist.
        if (! $ok || ! Auth::user()?->canOpenPanel()) {
            Auth::logout();
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => __('The email or the password is wrong.')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $this->redirectIntended(route('panel.dashboard'));
    }

    public function render(): View
    {
        return view('livewire.panel.login')->title(__('Log in'));
    }
}
