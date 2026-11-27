{{-- The message box under a conversation. Put wire:submit on it; model is the Livewire property of the text. --}}
@props(['model', 'label', 'sendLabel'])
<form {{ $attributes->class('flex items-end gap-3 border-t border-line p-4') }}>
    <div class="min-w-0 flex-1">
        <x-ui.textarea rows="2" wire:model="{{ $model }}" aria-label="{{ $label }}" placeholder="{{ $label }}" :error="$model" />
        @error($model)
            <p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror
    </div>
    <x-ui.button type="submit" variant="primary">{{ $sendLabel }}</x-ui.button>
</form>
