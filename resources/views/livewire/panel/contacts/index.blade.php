<div class="space-y-4">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by name') }}" aria-label="{{ __('Search by name') }}" />

        <x-ui.select :block="false" wire:model.live="kind" aria-label="{{ __('Who this is') }}">
            <option value="">{{ __('Everyone') }}</option>
            @foreach ($kinds as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('Contacts')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Telegram') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Who this is') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Chats') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Last seen') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($contacts as $contact)
            @php
                $canChange = \App\Panel\WorkspaceScope::canManageService($contact->workspace_id);
                $names = $chats[$contact->id] ?? [];
            @endphp
            <x-ui.table.row wire:key="contact-{{ $contact->id }}">
                <x-ui.table.td>
                    <div class="font-medium">{{ $contact->displayName() }}</div>
                    <div class="font-mono text-xs text-muted">from_id {{ $contact->external_id }}</div>
                </x-ui.table.td>
                <x-ui.table.td>{{ $contact->username ? '@'.$contact->username : '—' }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="match ($contact->kind) {
                        \App\Enums\ContactKind::Staff => 'success',
                        \App\Enums\ContactKind::Client => 'info',
                        \App\Enums\ContactKind::Management => 'accent',
                        default => 'neutral',
                    }">{{ $contact->kind->label() }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td class="max-w-sm">
                    @forelse (array_slice($names, 0, $chatsShown) as $name)
                        <div class="truncate">{{ $name }}</div>
                    @empty
                        <span class="text-muted">—</span>
                    @endforelse
                    @if (count($names) > $chatsShown)
                        <div class="text-xs text-muted">+{{ count($names) - $chatsShown }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $contact->updated_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" wire:click="edit({{ $contact->id }})">{{ __('Set who this is') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>

            @if ($editing === $contact->id)
                <x-ui.table.row sub wire:key="contact-edit-{{ $contact->id }}">
                    <td colspan="6" class="px-4 py-4">
                        <div class="flex flex-wrap items-end gap-4">
                            <x-ui.field :label="__('Who this is')" for="contact-kind-{{ $contact->id }}">
                                <x-ui.select id="contact-kind-{{ $contact->id }}" :block="false" wire:model="editKind">
                                    @foreach ($kinds as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>

                            <x-ui.button variant="primary" wire:click="save">{{ __('Save') }}</x-ui.button>
                            <x-ui.button wire:click="cancel">{{ __('Cancel') }}</x-ui.button>
                        </div>
                        <p class="mt-3 text-xs text-muted">{{ __('Messages of our employees count as answers in a ticket. Messages of everyone else open tickets.') }}</p>
                    </td>
                </x-ui.table.row>
            @endif
        @empty
            <x-ui.table.empty colspan="6">{{ __('No contacts match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$contacts" />
</div>
