<form wire:submit="save" class="space-y-6">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Our company, described for the AI')"
               :description="__('Explain our company as you would to a new employee: what we do, what we sell and service, who is responsible for what, how we work with clients. The AI will read this text when it thinks about our company, its groups and ideas for the bot.')">
        @if (trim($brief) === '')
            <x-slot:actions>
                <x-ui.button size="sm" wire:click="insertOutline">{{ __('Insert the headings') }}</x-ui.button>
            </x-slot:actions>
        @endif

        <x-ui.field for="company-brief" error="brief">
            <x-ui.textarea id="company-brief" size="lg" rows="18" wire:model="brief" maxlength="6000" error="brief" />
        </x-ui.field>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
