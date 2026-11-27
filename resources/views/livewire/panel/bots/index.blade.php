<div class="space-y-4">
    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by name') }}" aria-label="{{ __('Search by name') }}" />
    </x-ui.toolbar>

    <x-ui.table :label="__('Bots')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Telegram') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Workspace') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Model') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Live release') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Answers messages') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($bots as $bot)
            @php($canChange = \App\Panel\WorkspaceScope::canTeach($bot->workspace_id))
            <x-ui.table.row hover wire:key="bot-{{ $bot->id }}">
                <x-ui.table.td class="font-medium">
                    @if ($canChange)
                        <x-ui.link href="{{ route('panel.bots.teach', ['bot' => $bot->uuid]) }}">{{ $bot->name }}</x-ui.link>
                    @else
                        {{ $bot->name }}
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $bot->username ? '@'.$bot->username : '—' }}</x-ui.table.td>
                <x-ui.table.td>{{ $bot->workspace?->name ?? '—' }}</x-ui.table.td>
                <x-ui.table.td :class="$bot->model ? 'font-mono text-xs' : ''">{{ $bot->model ?: __('default') }}</x-ui.table.td>
                <x-ui.table.td numeric>{{ $bot->currentRelease?->number ?? __('none') }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="$bot->is_active ? 'success' : 'danger'">{{ $bot->is_active ? __('Yes') : __('No') }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" :href="route('panel.bots.teach', ['bot' => $bot->uuid])">{{ __('Teach') }}</x-ui.button>
                        <x-ui.button size="sm" :href="route('panel.bots.test', ['bot' => $bot->uuid])">{{ __('Test chat') }}</x-ui.button>
                        <x-ui.button size="sm" :href="route('panel.bots.edit', ['bot' => $bot->uuid])">{{ __('Settings') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="7">{{ trim($search) === '' ? __('There is no bot yet. Put the token from @BotFather into TELEGRAM_BOT_TOKEN in .env and run: php artisan db:seed --force') : __('No bots match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$bots" />
</div>
