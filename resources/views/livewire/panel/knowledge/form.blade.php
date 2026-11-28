<form wire:submit="save" class="space-y-6">
    @php
        $textHint = __('Plain text. Separate topics with an empty line. Do not put prices or stock here if they change often. The bot uses this text only after "Make live" on the bot\'s Teach page.');
        $titleHint = __('A short name of the topic, for example "Delivery" or "Warranty". The bot also searches by it.');
    @endphp

    <x-ui.page-header :title="$document?->title ?? __('New knowledge document')" :back="route('panel.knowledge.index')" :back-label="__('All documents')">
        @if ($document)
            <x-slot:actions>
                <x-ui.badge :color="\App\Panel\KnowledgePresenter::stateColor($document)">{{ \App\Panel\KnowledgePresenter::state($document) }}</x-ui.badge>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Knowledge document')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('Bot')" for="document-bot" error="bot" required>
                <x-ui.select id="document-bot" wire:model="bot" :disabled="$document !== null" error="bot">
                    @if ($document === null)
                        <option value="">{{ __('Choose a bot') }}</option>
                    @endif
                    @foreach ($bots as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field :label="__('Title')" for="document-title" error="title" :hint="$titleHint" required>
                <x-ui.input id="document-title" wire:model="title" maxlength="255" required error="title" />
            </x-ui.field>

            <x-ui.field :label="__('What the document is')" for="document-kind" error="kind" required>
                <x-ui.select id="document-kind" wire:model.live="kind" error="kind">
                    @foreach ($kinds as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            @if ($kind !== 'general')
                <x-ui.field :label="__('Product')" for="document-product" error="product" required
                            :hint="$kind === 'solution' ? __('Write the solution as: the signs, the cause, what to do. Name the product in the title too: the bot searches by the title.') : __('Name the product in the title too: the bot searches by the title.')">
                    <x-ui.select id="document-product" wire:model="product" error="product">
                        <option value="">{{ __('Choose a product') }}</option>
                        @foreach ($products as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif

            <x-ui.field :label="__('Text')" for="document-content" error="content" class="sm:col-span-2" :hint="$textHint" required>
                <x-ui.textarea id="document-content" size="lg" rows="20" wire:model="content" maxlength="200000" required error="content" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.button :href="route('panel.knowledge.index')">{{ __('Cancel') }}</x-ui.button>
        @if ($canDelete)
            <x-ui.button variant="danger" wire:click="delete"
                         :confirm="__('Delete this draft? It was never live, so nothing changes for the bot.')">{{ __('Delete') }}</x-ui.button>
        @endif
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
