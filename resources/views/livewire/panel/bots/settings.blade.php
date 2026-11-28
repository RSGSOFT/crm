<form wire:submit="save" class="space-y-6">
    @php
        $groupHint = __('"Every message" also needs privacy mode switched off for the bot in @BotFather.');
    @endphp

    <x-ui.page-header :title="$bot->name" :subtitle="$bot->username ? '@'.$bot->username : null"
                      :back="route('panel.bots.index')" :back-label="__('All bots')">
        <x-slot:actions>
            <x-ui.button :href="route('panel.bots.teach', ['bot' => $bot->uuid])">{{ __('Teach') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Bot')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('Name')" for="bot-name" error="name" required>
                <x-ui.input id="bot-name" wire:model="name" maxlength="255" required error="name" />
            </x-ui.field>

            <div class="sm:pt-6">
                <x-ui.toggle wire:model="isActive" :label="__('Answers messages')"
                             :description="__('When off, the bot ignores everything it receives.')" />
            </div>

            <x-ui.field :label="__('Claude model')" for="bot-model" error="model" :hint="__('Leave empty to use the platform default.')">
                <x-ui.input id="bot-model" wire:model="model" maxlength="64" class="font-mono" placeholder="{{ $defaultModel }}" error="model" />
            </x-ui.field>

            <x-ui.field :label="__('Messages the bot remembers')" for="bot-history" error="maxHistory" :hint="__('Leave empty to use the platform default.')">
                <x-ui.input id="bot-history" wire:model="maxHistory" inputmode="numeric" maxlength="3" placeholder="{{ $defaultHistory }}" error="maxHistory" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Group chats')">
        <x-ui.field :label="__('In a group, answer')" for="bot-group-reply" error="groupReplyMode"
                    :hint="$groupHint">
            <x-ui.select id="bot-group-reply" wire:model="groupReplyMode" error="groupReplyMode">
                <option value="">{{ __('Platform default') }}</option>
                <option value="{{ \App\Enums\GroupReplyMode::MentionOrReply->value }}">{{ __('Only when mentioned or replied to') }}</option>
                <option value="{{ \App\Enums\GroupReplyMode::Always->value }}">{{ __('Every message') }}</option>
            </x-ui.select>
        </x-ui.field>
    </x-ui.card>

    <x-ui.card :title="__('Voice messages')">
        <x-ui.field :label="__('Voice messages')" for="bot-voice" error="listenVoice"
                    :hint="__('Each recording is sent to NeuronAI and costs 1 so\'m per second. One chat can be set differently on the Chats page.')">
            <x-ui.select id="bot-voice" wire:model="listenVoice" error="listenVoice">
                <option value="">{{ __('Platform default') }}</option>
                <option value="1">{{ __('Listen: turn them into text') }}</option>
                <option value="0">{{ __('Do not listen') }}</option>
            </x-ui.select>
        </x-ui.field>
    </x-ui.card>

    <x-ui.card :title="__('What the bot can do')">
        <div class="space-y-5">
            <x-ui.check-list :legend="__('Tools')">
                @foreach ($tools as $tool => $description)
                    <x-ui.checkbox wire:key="tool-{{ $tool }}" wire:model="enabledTools" value="{{ $tool }}" :label="$tool" :description="$description" />
                @endforeach
            </x-ui.check-list>
            @error('enabledTools.*')
                <x-ui.notice kind="danger">{{ $message }}</x-ui.notice>
            @enderror

            <x-ui.field :label="__('What the bot does')" for="bot-mode" error="mode" required
                        :hint="__('Learning: the bot answers no client by itself. A private question goes to the teaching group, the client is told a specialist will answer, and the bot passes on the reply a teacher writes there. In groups it only records.')">
                <x-ui.select id="bot-mode" wire:model="mode" error="mode">
                    @foreach (\App\Enums\BotMode::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field :label="__('Teaching group chat id')" for="bot-teaching" error="teachingChatId"
                        :hint="__('Telegram group of the teachers. Empty: questions go to the operators\' chat. A number; negative for groups.')">
                <x-ui.input id="bot-teaching" wire:model="teachingChatId" maxlength="64" class="font-mono" error="teachingChatId" />
            </x-ui.field>

            <x-ui.field :label="__('Operators\' chat id')" for="bot-handoff" error="handoffChatId"
                        :hint="__('Telegram chat that is told when the bot passes a conversation to a person. A number; negative for groups.')">
                <x-ui.input id="bot-handoff" wire:model="handoffChatId" maxlength="64" class="font-mono" error="handoffChatId" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.button :href="route('panel.bots.index')">{{ __('Cancel') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
