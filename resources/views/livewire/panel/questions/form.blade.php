<form wire:submit="save" class="max-w-4xl space-y-6">
    @php
        $titleHint = __('How this question is called in the results, for example "Delivery to Samarkand".');
        $criteriaHint = __('What the answer must say and must not say. The checker model judges by these lines, so be exact: "names the price 120 000 sum", "does not promise a date".');
    @endphp

    <x-ui.page-header :title="$record?->title ?? __('New test question')" :back="route('panel.questions.index')" :back-label="__('All questions')" />

    <x-ui.card :title="__('Question')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('Bot')" for="question-bot" error="bot" required>
                <x-ui.select id="question-bot" wire:model="bot" :disabled="$record !== null" error="bot">
                    @if ($record === null)
                        <option value="">{{ __('Choose a bot') }}</option>
                    @endif
                    @foreach ($bots as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field :label="__('Short name')" for="question-title" error="title" :hint="$titleHint" required>
                <x-ui.input id="question-title" wire:model="title" maxlength="255" required error="title" />
            </x-ui.field>

            <x-ui.field :label="__('The customer writes')" for="question-text" error="question" class="sm:col-span-2"
                        :hint="__('One message, in the words and the language a real customer uses.')" required>
                <x-ui.textarea id="question-text" rows="3" wire:model="question" maxlength="4000" required error="question" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card :title="__('A good answer')">
        <div class="space-y-4">
            <x-ui.field :label="__('A good answer must')" for="question-criteria" error="criteria" :hint="$criteriaHint" required>
                <x-ui.textarea id="question-criteria" rows="4" wire:model="criteria" maxlength="4000" required error="criteria" />
            </x-ui.field>

            <x-ui.field :label="__('A model answer (optional)')" for="question-expected" error="expected">
                <x-ui.textarea id="question-expected" rows="4" wire:model="expected" maxlength="4000" error="expected" />
            </x-ui.field>

            <x-ui.check-list :legend="__('The bot must use (optional)')" :hint="__('The check fails if the bot answers without using a ticked tool.')" inline>
                @foreach ($tools as $tool)
                    <x-ui.checkbox wire:key="tool-{{ $tool }}" wire:model="expectedTools" value="{{ $tool }}" :label="$tool" />
                @endforeach
            </x-ui.check-list>
        </div>
    </x-ui.card>

    <x-ui.card :title="__('In the checks')">
        <div class="space-y-4">
            <x-ui.toggle wire:model="isCritical" :label="__('Critical')"
                         :description="__('If this question is not answered well, the changes cannot go live, even when the live bot fails it too.')" />

            <x-ui.toggle wire:model="isActive" :label="__('In use')"
                         :description="__('Switch off to leave the question out of the checks. Questions are not deleted.')" />
        </div>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.button :href="route('panel.questions.index')">{{ __('Cancel') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
