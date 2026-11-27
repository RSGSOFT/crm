<div class="space-y-4">
    @php
        $archiveConfirm = __('The bot stops finding this document after the next "Make live". The text is kept.');
    @endphp

    @if ($notice ?? session('notice'))
        <x-ui.notice>{{ $notice ?? session('notice') }}</x-ui.notice>
    @endif

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by title') }}" aria-label="{{ __('Search by title') }}" />

        <x-ui.select :block="false" wire:model.live="bot" aria-label="{{ __('Bot') }}">
            <option value="">{{ __('Any bot') }}</option>
            @foreach ($bots as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button variant="primary" :href="route('panel.knowledge.create')">
                    <x-heroicon-m-plus class="size-4" aria-hidden="true" />
                    {{ __('Add a document') }}
                </x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.toolbar>

    <x-ui.table :label="__('Knowledge')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Title') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Bot') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('State') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Edited') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($documents as $document)
            @php
                $canChange = \App\Panel\WorkspaceScope::canTeach($document->workspace_id);
                $published = $document->status === \App\Enums\KnowledgeStatus::Published;
                $archived = $document->status === \App\Enums\KnowledgeStatus::Archived;
            @endphp
            <x-ui.table.row hover wire:key="document-{{ $document->id }}">
                <x-ui.table.td class="max-w-md font-medium break-words">
                    @if ($canChange)
                        <x-ui.link href="{{ route('panel.knowledge.edit', ['document' => $document->id]) }}">{{ $document->title }}</x-ui.link>
                    @else
                        {{ $document->title }}
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $document->bot?->name ?? '—' }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="\App\Panel\KnowledgePresenter::stateColor($document)">{{ \App\Panel\KnowledgePresenter::state($document) }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $document->updated_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" :href="route('panel.knowledge.edit', ['document' => $document->id])">{{ __('Edit') }}</x-ui.button>

                        @if ($published && ! $document->archive_requested)
                            <x-ui.button size="sm" variant="danger" wire:click="archive({{ $document->id }})"
                                         :confirm="$archiveConfirm">{{ __('Remove from search') }}</x-ui.button>
                        @endif

                        @if ($document->archive_requested || $archived)
                            <x-ui.button size="sm" wire:click="restore({{ $document->id }})">{{ __('Keep in search') }}</x-ui.button>
                        @endif

                        @if (\App\Panel\KnowledgePresenter::canDelete($document))
                            <x-ui.button size="sm" variant="danger" wire:click="delete({{ $document->id }})"
                                         :confirm="__('Delete this draft? It was never live, so nothing changes for the bot.')">{{ __('Delete') }}</x-ui.button>
                        @endif
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="5">{{ trim($search) === '' && $bot === '' ? __('No knowledge documents yet.') : __('No documents match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$documents" />
</div>
