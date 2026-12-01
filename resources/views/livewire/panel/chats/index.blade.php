<div class="space-y-6">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    @if ($newGroups > 0)
        <x-ui.notice kind="warning">
            {{ trans_choice('{1} :count new group waits for you: say what it is for. Until then no tickets open in it.|[2,*] :count new groups wait for you: say what each is for. Until then no tickets open in them.', $newGroups, ['count' => $newGroups]) }}
            <x-ui.button size="sm" class="ml-2" wire:click="$set('purpose', 'new')">{{ __('Show them') }}</x-ui.button>
        </x-ui.notice>
    @endif

    <x-ui.card :title="__('Voice messages into text')"
               :description="__('Each recording is sent to NeuronAI and costs 1 so\'m per second. The audio itself is never stored, only the text. The setting below is for all chats; every chat in the table can have its own.')">
        <div class="space-y-4">
            @unless ($speechReady)
                <x-ui.notice kind="danger">{{ __('Nothing is turned into text now: NEURONAI_API_KEY is empty in .env.') }}</x-ui.notice>
            @endunless

            @foreach ($bots as $bot)
                <div wire:key="bot-voice-{{ $bot->id }}" class="flex flex-wrap items-center gap-3 text-sm">
                    <span class="font-medium">{{ $bot->name }} · {{ '@'.$bot->username }}</span>
                    <span class="text-muted">{{ __('All chats:') }}</span>
                    @if (\App\Panel\WorkspaceScope::canTeach($bot->workspace_id))
                        <x-ui.select :block="false" size="sm" wire:change="setBotVoice({{ $bot->id }}, $event.target.value)" aria-label="{{ __('All chats:') }}">
                            <option value="default" @selected($bot->listen_voice === null)>{{ __('Platform default') }} ({{ $platformListens ? __('Listen') : __('Do not listen') }})</option>
                            <option value="1" @selected($bot->listen_voice === true)>{{ __('Listen') }}</option>
                            <option value="0" @selected($bot->listen_voice === false)>{{ __('Do not listen') }}</option>
                        </x-ui.select>
                    @else
                        <span class="font-medium">{{ $bot->listensToVoice() ? __('Listen') : __('Do not listen') }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Tags')">
        <x-slot:description>{{ __('Labels for chats, for example: client, supplier, distributor, orders, technical support. One chat can have several. Put them on a chat with the "Client and purpose" button.') }}</x-slot:description>

        <div class="space-y-4">
            <div class="flex flex-wrap gap-2">
                @forelse ($tags as $item)
                    <span wire:key="tag-{{ $item->id }}" class="inline-flex items-center gap-2 rounded-full bg-ground px-3 py-1 text-sm font-medium">
                        {{ $item->name }}
                        <span class="text-xs text-muted">{{ $item->conversations_count }}</span>
                        @if ($canManageTags)
                            <button type="button" wire:click="removeTag({{ $item->id }})"
                                    wire:confirm="{{ __('Delete this tag? It will be taken off every chat.') }}"
                                    class="rounded-full text-muted hover:text-danger" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}: {{ $item->name }}">
                                <x-heroicon-m-x-mark class="size-4" aria-hidden="true" />
                            </button>
                        @endif
                    </span>
                @empty
                    <span class="text-sm text-muted">{{ __('No tags yet.') }}</span>
                @endforelse
            </div>

            @if ($canManageTags)
                <form wire:submit="addTag" class="flex flex-wrap items-start gap-3">
                    <x-ui.field error="newTag" class="w-full sm:w-64">
                        <x-ui.input wire:model="newTag" maxlength="64" placeholder="{{ __('New tag') }}" aria-label="{{ __('New tag') }}" error="newTag" />
                    </x-ui.field>
                    <x-ui.button type="submit">{{ __('Add a tag') }}</x-ui.button>
                </form>
            @endif
        </div>
    </x-ui.card>

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by chat name') }}" aria-label="{{ __('Search by chat name') }}" />

        <x-ui.select :block="false" wire:model.live="kind" aria-label="{{ __('Kind') }}">
            <option value="">{{ __('Groups and private chats') }}</option>
            <option value="group">{{ __('Group') }}</option>
            <option value="private">{{ __('Private') }}</option>
        </x-ui.select>

        <x-ui.select :block="false" wire:model.live="purpose" aria-label="{{ __('Purpose') }}">
            <option value="">{{ __('Any purpose') }}</option>
            @foreach ($purposes as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select :block="false" wire:model.live="tag" aria-label="{{ __('Tags') }}">
            <option value="">{{ __('Any tag') }}</option>
            @foreach ($tags as $item)
                <option value="{{ $item->id }}">{{ $item->name }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('Chats')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Chat') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Kind') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Purpose') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Voice messages') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Last message') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($chats as $chat)
            @php($canChange = \App\Panel\WorkspaceScope::canManageService($chat->workspace_id))
            <x-ui.table.row wire:key="chat-{{ $chat->id }}">
                <x-ui.table.td>
                    <x-ui.link href="{{ route('panel.chats.show', ['chat' => $chat->id]) }}">{{ \App\Crm\TicketPresenter::chatName($chat) }}</x-ui.link>
                    <div class="font-mono text-xs text-muted">chat_id {{ $chat->external_chat_id }}</div>
                    @if ($chat->tags->isNotEmpty())
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach ($chat->tags as $item)
                                <x-ui.badge color="accent">{{ $item->name }}</x-ui.badge>
                            @endforeach
                        </div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $chat->isGroup() ? __('Group') : __('Private') }}</x-ui.table.td>
                <x-ui.table.td>
                    @if ($chat->purpose === \App\Enums\ChatPurpose::New)
                        <x-ui.badge color="warning">{{ $chat->purpose->label() }}</x-ui.badge>
                    @else
                        {{ $chat->purpose->label() }}
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    {{ $chat->company?->name ?? __('not linked') }}
                    @if ($chat->location)
                        <div class="text-xs text-muted">{{ $chat->location->name }}</div>
                    @endif
                    @if ($chat->purpose === \App\Enums\ChatPurpose::Client && $chat->isWithClient())
                        @if ($canChange)
                            <x-ui.select :block="false" size="sm" class="mt-2" wire:change="setTickets({{ $chat->id }}, $event.target.value)" aria-label="{{ __('Bot in this group') }}">
                                <option value="client" @selected($chat->auto_tickets === null)>{{ __('Bot: as set for the client') }}</option>
                                <option value="1" @selected($chat->auto_tickets === true)>{{ __('Bot: on') }}</option>
                                <option value="0" @selected($chat->auto_tickets === false)>{{ __('Bot: off') }}</option>
                            </x-ui.select>
                        @endif
                        <div @class(['mt-1 text-xs font-medium', 'text-success' => $chat->createsTicketsAutomatically(), 'text-muted' => ! $chat->createsTicketsAutomatically()])>
                            {{ $chat->createsTicketsAutomatically() ? __('Now: the bot makes tickets') : __('Now: tickets only by hand') }}
                        </div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    @if ($canChange)
                        <x-ui.select :block="false" size="sm" wire:change="setVoice({{ $chat->id }}, $event.target.value)" aria-label="{{ __('Voice messages') }}">
                            <option value="bot" @selected($chat->listen_voice === null)>{{ __('As set for all chats') }}</option>
                            <option value="1" @selected($chat->listen_voice === true)>{{ __('Listen') }}</option>
                            <option value="0" @selected($chat->listen_voice === false)>{{ __('Do not listen') }}</option>
                        </x-ui.select>
                    @endif
                    <div @class(['mt-1 text-xs font-medium', 'text-success' => $chat->listensToVoice() && $speechReady, 'text-muted' => ! ($chat->listensToVoice() && $speechReady)])>
                        {{ $chat->listensToVoice() && $speechReady ? __('Now: turned into text') : __('Now: not turned into text') }}
                    </div>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $chat->last_message_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" wire:click="edit({{ $chat->id }})">{{ __('Client and purpose') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>

            @if ($editing === $chat->id)
                <x-ui.table.row sub wire:key="chat-edit-{{ $chat->id }}">
                    <td colspan="7" class="px-4 py-4">
                        <div class="flex flex-wrap items-end gap-4">
                            <x-ui.field :label="__('What this chat is for')" for="chat-purpose-{{ $chat->id }}">
                                <x-ui.select id="chat-purpose-{{ $chat->id }}" :block="false" wire:model.live="editPurpose">
                                    @foreach ($purposes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>

                            @if ($editPurpose === 'client')
                                <x-ui.field :label="__('Client')" for="chat-company-{{ $chat->id }}">
                                    <x-ui.select id="chat-company-{{ $chat->id }}" :block="false" wire:model.live="editCompany">
                                        <option value="">{{ __('not linked') }}</option>
                                        @foreach ($companies as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </x-ui.select>
                                </x-ui.field>

                                @if ($editCompany === '')
                                    <x-ui.field :label="__('Not in the list? New client name')" for="chat-new-client-{{ $chat->id }}" :error="$errors->first('editClientName')">
                                        <x-ui.input id="chat-new-client-{{ $chat->id }}" :block="false" class="w-64" wire:model="editClientName" wire:keydown.enter="createClient" />
                                    </x-ui.field>
                                    <x-ui.button wire:click="createClient">{{ __('Create client') }}</x-ui.button>
                                @endif

                                @if ($locations !== [])
                                    <x-ui.field :label="__('Location')" for="chat-location-{{ $chat->id }}">
                                        <x-ui.select id="chat-location-{{ $chat->id }}" :block="false" wire:model="editLocation">
                                            <option value="">—</option>
                                            @foreach ($locations as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </x-ui.select>
                                    </x-ui.field>
                                @endif
                            @endif

                            @if ($tags->isNotEmpty())
                                <x-ui.check-list :legend="__('Tags')" inline>
                                    @foreach ($tags->where('workspace_id', $chat->workspace_id) as $item)
                                        <x-ui.checkbox wire:model="editTags" value="{{ $item->id }}" :label="$item->name" />
                                    @endforeach
                                </x-ui.check-list>
                            @endif

                            <x-ui.button variant="primary" wire:click="save">{{ __('Save') }}</x-ui.button>
                            <x-ui.button wire:click="cancel">{{ __('Cancel') }}</x-ui.button>
                        </div>
                        @if ($suggested !== '')
                            <x-ui.notice kind="info" class="mt-3">{{ __('The client ":name" is suggested from the name of the group. Check it and press Save, or choose another.', ['name' => $suggested]) }}</x-ui.notice>
                        @endif
                        <p class="mt-3 text-xs text-muted">{{ __('Tickets open only in client chats.') }} {{ __('One chat belongs to one client. INN, legal name and description of a new client are filled in on the Clients page.') }}</p>
                    </td>
                </x-ui.table.row>
            @endif
        @empty
            <x-ui.table.empty colspan="7">{{ __('No chats yet. A chat appears here after the first message in it.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$chats" />
</div>
