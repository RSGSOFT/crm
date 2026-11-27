<div class="max-w-4xl space-y-6">
    @php
        $promptHint = __('Who the bot is, how it talks, what it must and must not do. Customers see changes only after "Make live".');
        $publishConfirm = __('The draft instructions and every edited knowledge document go live together. You can undo this with "Undo release".');
    @endphp

    <x-ui.page-header :title="__('Teach').': '.$bot->name" :back="route('panel.bots.index')" :back-label="__('All bots')">
        <x-slot:actions>
            <x-ui.button :href="route('panel.bots.test', ['bot' => $bot->uuid])">{{ __('Test chat') }}</x-ui.button>
            <x-ui.button wire:click="runCheck"
                         :confirm="__('Every test question is answered by the live bot and by your draft, and a checker model judges the answers. It takes a few minutes and uses the Claude API (costs money).')">
                {{ __('Run the check') }}
            </x-ui.button>
            <x-ui.button :href="route('panel.bots.edit', ['bot' => $bot->uuid])">{{ __('Settings') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.notice :kind="$notice['kind']" :title="$notice['reasons'] === [] ? null : $notice['text']" :reasons="$notice['reasons']">{{ $notice['reasons'] === [] ? $notice['text'] : '' }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Instructions for the bot (draft)')"
               :description="$promptHint">
        <x-ui.field error="systemPrompt">
            <x-ui.textarea size="lg" wire:model="systemPrompt" maxlength="60000" required error="systemPrompt"
                           aria-label="{{ __('Instructions for the bot (draft)') }}" />
        </x-ui.field>
    </x-ui.card>

    <x-ui.card :title="__('Examples of good answers')"
               :description="__('A few short examples of tone. Never put prices or other facts here: facts belong in the knowledge base.')">
        <x-ui.repeater add="addExample" :add-label="__('Add an example')" :empty="__('No examples yet.')">
            @foreach ($examples as $index => $example)
                <x-ui.repeater.row wire:key="example-{{ $index }}" remove="removeExample({{ $index }})" :remove-label="__('Remove')">
                    <x-ui.field :label="__('The customer writes')" for="example-{{ $index }}-user" error="examples.{{ $index }}.user" required>
                        <x-ui.textarea id="example-{{ $index }}-user" rows="3" wire:model="examples.{{ $index }}.user" maxlength="1000" error="examples.{{ $index }}.user" />
                    </x-ui.field>

                    <x-ui.field :label="__('A good answer')" for="example-{{ $index }}-assistant" error="examples.{{ $index }}.assistant" required>
                        <x-ui.textarea id="example-{{ $index }}-assistant" rows="3" wire:model="examples.{{ $index }}.assistant" maxlength="2000" error="examples.{{ $index }}.assistant" />
                    </x-ui.field>
                </x-ui.repeater.row>
            @endforeach
        </x-ui.repeater>
        @error('examples')
            <x-ui.notice kind="danger" class="mt-3">{{ $message }}</x-ui.notice>
        @enderror
    </x-ui.card>

    <x-ui.card :title="__('Waiting to go live')">
        <div class="space-y-4">
            @if ($pending === [])
                <x-ui.empty>{{ __('Nothing is waiting. The live bot has every change.') }}</x-ui.empty>
            @else
                <x-ui.notice kind="info" :reasons="$pending" />

                <x-ui.notice :kind="$gateBlocks ? 'danger' : 'success'" :title="__('Test questions')" :reasons="$gateLines" />
            @endif

            @if ($canPublish)
                <x-ui.field :label="__('What changed and why')" for="release-note" error="note">
                    <x-ui.textarea id="release-note" rows="2" wire:model="note" maxlength="500" error="note" />
                </x-ui.field>

                @if ($gateBlocks || $errors->has('overrideReason'))
                    <x-ui.field :label="__('The test questions block these changes. To publish anyway, write why')" for="release-override"
                                error="overrideReason" :hint="__('Your reason is saved with the release.')" required>
                        <x-ui.textarea id="release-override" rows="2" wire:model="overrideReason" maxlength="500" error="overrideReason" />
                    </x-ui.field>
                @endif
            @endif
        </div>

        <x-slot:footer>
            @if ($canPublish)
                <x-ui.button variant="primary" wire:click="publish"
                             :confirm="$publishConfirm">
                    {{ __('Make live') }}
                </x-ui.button>
            @endif
            <x-ui.button wire:click="save">{{ __('Save draft') }}</x-ui.button>
            <x-ui.loading wire:loading.inline-flex wire:target="save, publish, runCheck, rollback">{{ __('Saving…') }}</x-ui.loading>
        </x-slot:footer>
    </x-ui.card>

    <x-ui.card :title="__('Releases')" :padded="false">
        @if ($releases->isEmpty())
            <x-ui.empty>{{ __('Nothing has been made live yet.') }}</x-ui.empty>
        @else
            <x-ui.table :label="__('Releases')" flush>
                <x-slot:head>
                    <x-ui.table.th>{{ __('Release') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Made live') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('By') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('What changed and why') }}</x-ui.table.th>
                </x-slot:head>

                @foreach ($releases as $release)
                    <x-ui.table.row wire:key="release-{{ $release->id }}">
                        <x-ui.table.td>
                            <div class="font-medium">{{ __('Release :number', ['number' => $release->number]) }}</div>
                            @if ($release->restoredRelease)
                                <div class="text-xs text-muted">{{ __('return to release :number', ['number' => $release->restoredRelease->number]) }}</div>
                            @endif
                            @if ($release->id === $bot->current_release_id)
                                <div class="mt-1"><x-ui.badge color="success">{{ __('live now') }}</x-ui.badge></div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td muted>{{ $release->created_at?->timezone($timezone)->format('Y-m-d H:i') }}</x-ui.table.td>
                        <x-ui.table.td>{{ $release->publisher?->name ?? '—' }}</x-ui.table.td>
                        <x-ui.table.td class="max-w-md break-words">
                            {{ filled($release->note) ? $release->note : '—' }}
                            @if (filled($release->gate_override))
                                <div class="mt-1 text-xs text-danger">{{ __('published against the test questions:') }} {{ $release->gate_override }}</div>
                            @endif
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif

        @if ($canPublish && $earlier !== [])
            <x-slot:footer>
                <div class="w-full space-y-4">
                    <p class="text-sm text-muted">{{ __('The bot goes back to the instructions and knowledge of that release. Your drafts are kept, so you can correct them and publish again.') }}</p>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.field :label="__('Return to')" for="rollback-to" error="rollbackTo" required>
                            <x-ui.select id="rollback-to" wire:model="rollbackTo" error="rollbackTo">
                                @foreach ($earlier as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field :label="__('Why')" for="rollback-note" error="rollbackNote">
                            <x-ui.textarea id="rollback-note" rows="2" wire:model="rollbackNote" maxlength="500" error="rollbackNote" />
                        </x-ui.field>
                    </div>

                    <x-ui.button variant="danger" wire:click="rollback" :confirm="__('Return to an earlier release?')">{{ __('Undo release') }}</x-ui.button>
                </div>
            </x-slot:footer>
        @endif
    </x-ui.card>
</div>
