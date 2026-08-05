<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new
#[Layout('layouts::guest')]
#[Title('Log in')]
class extends Component {
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required')]
    public string $password = '';

    public bool $remember = false;

    public function login(): mixed
    {
        $this->validate();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            throw ValidationException::withMessages([
                'email' => __('These credentials do not match our records.'),
            ]);
        }

        if (! Auth::user()->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => __('Your account is disabled. Please contact an administrator.'),
            ]);
        }

        request()->session()->regenerate();

        return $this->redirect(route('dashboard'), navigate: true);
    }
};
?>

<div class="flex flex-col gap-6 p-6">
    <div class="flex flex-col gap-1">
        <flux:heading size="lg">Sign in</flux:heading>
        <flux:subheading>Enter your credentials to access your account.</flux:subheading>
    </div>

    <form wire:submit="login" class="flex flex-col gap-4">
        <flux:field>
            <flux:label>Email</flux:label>
            <flux:input type="email" wire:model="email" autocomplete="username" autofocus inputmode="email" />
            <flux:error name="email" />
        </flux:field>

        <flux:field>
            <flux:label>Password</flux:label>
            <flux:input type="password" wire:model="password" autocomplete="current-password" viewable />
            <flux:error name="password" />
        </flux:field>

        <flux:checkbox wire:model="remember" label="Remember me" />

        <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">
            Log in
        </flux:button>
    </form>
</div>
