<div class="space-y-4">
    @if (session('notice'))
        <x-ui.notice>{{ session('notice') }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ __('Our own Telegram groups. A new group first appears on the Conversations page; when you mark it as an operators\', management or internal group, it comes here. Describe each one so the AI understands what it reads there.') }}</x-ui.notice>

    <x-ui.table :label="__('RSG groups')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Group') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Purpose') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Responsible') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Description for the AI') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Last message') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($groups as $group)
            <x-ui.table.row wire:key="group-{{ $group->id }}">
                <x-ui.table.td class="font-medium">
                    <x-ui.link href="{{ route('panel.chats.show', ['chat' => $group->id]) }}">{{ $group->display_name ?? \App\Crm\TicketPresenter::chatName($group) }}</x-ui.link>
                    @if ($group->display_name)
                        <div class="text-xs font-normal text-muted">{{ $group->title }}</div>
                    @endif
                    <div class="font-mono text-xs font-normal text-muted">chat_id {{ $group->external_chat_id }}</div>
                    @if ($group->tags->isNotEmpty())
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach ($group->tags as $item)
                                <x-ui.badge color="accent">{{ $item->name }}</x-ui.badge>
                            @endforeach
                        </div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $group->purpose->label() }}</x-ui.table.td>
                <x-ui.table.td>{{ $group->responsible?->displayName() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td class="max-w-md break-words">
                    @if (filled($briefs[$group->id] ?? null))
                        <span class="text-muted">{{ \Illuminate\Support\Str::limit($briefs[$group->id], 140) }}</span>
                    @else
                        <x-ui.badge color="warning">{{ __('Not described yet') }}</x-ui.badge>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $group->last_message_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if (\App\Panel\WorkspaceScope::canManageService($group->workspace_id))
                        <x-ui.button size="sm" :href="route('panel.groups.edit', ['chat' => $group->id])">{{ __('Edit') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ __('No groups of ours yet. Add the bot to a group, then mark the group as ours on the Conversations page.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>
</div>
