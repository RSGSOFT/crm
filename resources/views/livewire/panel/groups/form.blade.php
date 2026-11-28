<form wire:submit="save" class="space-y-6">
    <x-ui.page-header :title="$group->display_name ?? \App\Crm\TicketPresenter::chatName($group)" :back="route('panel.groups.index')" :back-label="__('All groups')" />

    <x-ui.card :title="__('Group')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-ui.field :label="__('Our name for the group')" for="group-name" error="displayName"
                        :hint="__('In Telegram it is called: :title', ['title' => $group->title ?? '—'])">
                <x-ui.input id="group-name" wire:model="displayName" maxlength="255" error="displayName" />
            </x-ui.field>

            <x-ui.field :label="__('What this chat is for')" for="group-purpose" error="purpose" required>
                <x-ui.select id="group-purpose" wire:model="purpose" error="purpose">
                    @foreach ($purposes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field :label="__('Responsible')" for="group-responsible" error="responsible" :hint="__('Our employee who answers for this group.')">
                <x-ui.select id="group-responsible" wire:model="responsible" error="responsible">
                    <option value="">{{ __('nobody yet') }}</option>
                    @foreach ($employees as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Description for the AI')"
               :description="__('Explain the group as you would to a new employee: its aim, who is responsible for what, what is discussed, what tasks come up, what the bot may and must not do there. The AI reads this text when it works with the messages of this group.')">
        @if (trim($brief) === '')
            <x-slot:actions>
                <x-ui.button size="sm" wire:click="insertOutline">{{ __('Insert the headings') }}</x-ui.button>
            </x-slot:actions>
        @endif

        <x-ui.field for="group-brief" error="brief">
            <x-ui.textarea id="group-brief" size="lg" rows="16" wire:model="brief" maxlength="6000" error="brief" />
        </x-ui.field>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.button :href="route('panel.groups.index')">{{ __('Cancel') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
