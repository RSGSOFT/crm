<div class="space-y-6">
    <x-ui.page-header :title="$category?->name ?? __('New category')" :back="route('panel.settings.categories')" :back-label="__('All categories')" />

    <form wire:submit="save" class="space-y-6">
        <x-ui.card :title="__('Category')">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('Name')" for="category-name" error="name" required>
                    <x-ui.input id="category-name" wire:model="name" maxlength="80" error="name" />
                </x-ui.field>

                <x-ui.field :label="__('Kind')" for="category-kind" error="kind">
                    <x-ui.select id="category-kind" wire:model="kind" error="kind">
                        <option value="">—</option>
                        @foreach ($kinds as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field :label="__('Order in the list')" for="category-sort" error="sort">
                    <x-ui.input id="category-sort" type="number" min="0" wire:model="sort" error="sort" />
                </x-ui.field>

                <x-ui.checkbox wire:model="isActive" :label="__('The AI uses this category')"
                               :description="__('Switched off: the AI no longer sees it; tickets that have it keep it.')" />
            </div>
        </x-ui.card>

        <x-ui.card :title="__('How to recognise it')" :description="__('One or two sentences for the AI: what the client wants when this category fits.')">
            <x-ui.field for="category-recognise" error="recognise">
                <x-ui.textarea id="category-recognise" rows="3" wire:model="recognise" maxlength="3000" error="recognise" />
            </x-ui.field>
        </x-ui.card>

        <x-ui.card :title="__('What the bot asks the client')"
                   :description="__('One point per line. The bot asks only what the client has not said yet, all in one message, and makes the ticket when everything is known. Give the choices, for example the brands, and rules the bot may tell, for example who pays for the taxi.')">
            <x-ui.field for="category-clarify" error="clarify">
                <x-ui.textarea id="category-clarify" size="lg" rows="12" wire:model="clarify" maxlength="3000" error="clarify" />
            </x-ui.field>
        </x-ui.card>

        <x-ui.form-footer>
            <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
            <x-ui.button :href="route('panel.settings.categories')">{{ __('Cancel') }}</x-ui.button>
            <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
        </x-ui.form-footer>
    </form>
</div>
