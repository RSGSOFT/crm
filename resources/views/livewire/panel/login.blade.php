<form wire:submit="login" class="space-y-5">
    <h1 class="text-lg font-semibold">{{ __('Log in') }}</h1>

    <x-ui.field :label="__('Email')" for="email" error="email">
        <x-ui.input id="email" type="email" wire:model="email" autocomplete="username" autofocus required error="email" />
    </x-ui.field>

    <x-ui.field :label="__('Password')" for="password" error="password">
        <x-ui.input id="password" type="password" wire:model="password" autocomplete="current-password" required error="password" />
    </x-ui.field>

    <x-ui.checkbox wire:model="remember" :label="__('Remember me')" />

    <x-ui.button type="submit" variant="primary" class="w-full">{{ __('Log in') }}</x-ui.button>
</form>
