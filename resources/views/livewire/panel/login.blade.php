<form wire:submit="login" class="space-y-5">
    <h1 class="text-lg font-semibold">{{ __('Log in') }}</h1>

    <div>
        <label for="email" class="mb-1 block text-sm font-medium">{{ __('Email') }}</label>
        <input id="email" type="email" wire:model="email" autocomplete="username" autofocus required
               class="block w-full rounded-lg border border-line px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30">
        @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="password" class="mb-1 block text-sm font-medium">{{ __('Password') }}</label>
        <input id="password" type="password" wire:model="password" autocomplete="current-password" required
               class="block w-full rounded-lg border border-line px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30">
        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>

    <label class="flex items-center gap-2 text-sm text-muted">
        <input type="checkbox" wire:model="remember" class="size-4 rounded border-line text-accent">
        {{ __('Remember me') }}
    </label>

    <button type="submit" wire:loading.attr="disabled"
            class="block w-full rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-white hover:bg-accent/90 disabled:opacity-60">
        {{ __('Log in') }}
    </button>
</form>
