<form wire:submit="save" class="space-y-6">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Voice messages and audio')"
               :description="__('A recording shorter than the shortest or longer than the longest is not turned into text: it stays in the chat as a recording. Each transcription is paid by its length.')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('Shortest, seconds')" for="voice-min" error="voiceMin" :hint="__('0: no lower limit.')">
                <x-ui.input id="voice-min" wire:model="voiceMin" inputmode="numeric" maxlength="4" error="voiceMin" />
            </x-ui.field>

            <x-ui.field :label="__('Longest, seconds')" for="voice-max" error="voiceMax" :hint="__('Not more than :max seconds.', ['max' => $ceiling])">
                <x-ui.input id="voice-max" wire:model="voiceMax" inputmode="numeric" maxlength="4" error="voiceMax" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Video and round video messages')"
               :description="__('A video is also limited by its size: a file over 20 MB cannot be taken from Telegram, whatever its length.')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('Shortest, seconds')" for="video-min" error="videoMin" :hint="__('0: no lower limit.')">
                <x-ui.input id="video-min" wire:model="videoMin" inputmode="numeric" maxlength="4" error="videoMin" />
            </x-ui.field>

            <x-ui.field :label="__('Longest, seconds')" for="video-max" error="videoMax" :hint="__('Not more than :max seconds.', ['max' => $ceiling])">
                <x-ui.input id="video-max" wire:model="videoMax" inputmode="numeric" maxlength="4" error="videoMax" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
