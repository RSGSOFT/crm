<div class="space-y-4">
    @php
        $howToAdd = __('To add a file, our employee sends it to the bot in a private Telegram chat with the caption "/file Name". The file itself is not stored here, only its Telegram id.');
    @endphp

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ $howToAdd }}</x-ui.notice>

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by name') }}" aria-label="{{ __('Search by name') }}" />
    </x-ui.toolbar>

    <x-ui.table :label="__('Files')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('When to send it') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Bot') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Edited') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($files as $file)
            @php($canChange = \App\Panel\WorkspaceScope::canTeach($file->workspace_id))
            <x-ui.table.row wire:key="file-{{ $file->id }}">
                <x-ui.table.td class="font-medium break-words">{{ $file->name }}</x-ui.table.td>
                <x-ui.table.td class="max-w-md break-words">{{ filled($file->description) ? $file->description : '—' }}</x-ui.table.td>
                <x-ui.table.td>{{ $file->bot?->name ?? '—' }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $file->updated_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" wire:click="edit({{ $file->id }})">{{ __('Edit') }}</x-ui.button>
                        <x-ui.button size="sm" variant="danger" wire:click="remove({{ $file->id }})"
                                     :confirm="__('The bot will no longer be able to send this file. The file stays in Telegram.')">{{ __('Remove') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>

            @if ($editing === $file->id)
                <x-ui.table.row sub wire:key="file-edit-{{ $file->id }}">
                    <td colspan="5" class="px-4 py-4">
                        <div class="grid max-w-3xl grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.field :label="__('Name')" for="file-name-{{ $file->id }}" error="editName" required>
                                <x-ui.input id="file-name-{{ $file->id }}" wire:model="editName" maxlength="255" error="editName" />
                            </x-ui.field>

                            <x-ui.field :label="__('When to send it')" for="file-description-{{ $file->id }}" error="editDescription"
                                        :hint="__('The bot reads this line to decide which file fits the question.')">
                                <x-ui.textarea id="file-description-{{ $file->id }}" rows="2" wire:model="editDescription" maxlength="1000" error="editDescription" />
                            </x-ui.field>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <x-ui.button variant="primary" wire:click="save">{{ __('Save') }}</x-ui.button>
                            <x-ui.button wire:click="cancel">{{ __('Cancel') }}</x-ui.button>
                        </div>
                    </td>
                </x-ui.table.row>
            @endif
        @empty
            <x-ui.table.empty colspan="5">{{ trim($search) === '' ? __('No files yet.') : __('No files match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$files" />
</div>
