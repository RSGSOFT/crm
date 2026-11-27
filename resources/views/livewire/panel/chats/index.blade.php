<div class="space-y-6">
    @if ($notice)
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $notice }}</div>
    @endif

    <section class="rounded-xl border border-line bg-white">
        <header class="border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ __('Voice messages into text') }}</h2>
            <p class="mt-1 text-sm text-muted">
                {{ __('Each recording is sent to NeuronAI and costs 1 so\'m per second. The audio itself is never stored, only the text. The setting below is for all chats; every chat in the table can have its own.') }}
            </p>
        </header>

        <div class="space-y-4 px-5 py-5">
            @unless ($speechReady)
                <p class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    {{ __('Nothing is turned into text now: NEURONAI_API_KEY is empty in .env.') }}
                </p>
            @endunless

            @foreach ($bots as $bot)
                <div wire:key="bot-voice-{{ $bot->id }}" class="flex flex-wrap items-center gap-3 text-sm">
                    <span class="font-medium">{{ $bot->name }} · {{ '@'.$bot->username }}</span>
                    <span class="text-muted">{{ __('All chats:') }}</span>
                    @if (\App\Filament\Support\WorkspaceScope::canTeach($bot->workspace_id))
                        <select wire:change="setBotVoice({{ $bot->id }}, $event.target.value)" aria-label="{{ __('All chats:') }}"
                                class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm">
                            <option value="default" @selected($bot->listen_voice === null)>{{ __('Platform default') }} ({{ $platformListens ? __('Listen') : __('Do not listen') }})</option>
                            <option value="1" @selected($bot->listen_voice === true)>{{ __('Listen') }}</option>
                            <option value="0" @selected($bot->listen_voice === false)>{{ __('Do not listen') }}</option>
                        </select>
                    @else
                        <span class="font-medium">{{ $bot->listensToVoice() ? __('Listen') : __('Do not listen') }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    <section class="rounded-xl border border-line bg-white">
        <header class="border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ __('Tags') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Labels for chats, for example: client, supplier, distributor, orders, technical support. One chat can have several. Put them on a chat with the "Client and purpose" button.') }}</p>
        </header>

        <div class="space-y-4 px-5 py-5">
            <div class="flex flex-wrap gap-2">
                @forelse ($tags as $item)
                    <span wire:key="tag-{{ $item->id }}" class="inline-flex items-center gap-2 rounded-full bg-ground px-3 py-1 text-sm font-medium">
                        {{ $item->name }}
                        <span class="text-xs text-muted">{{ $item->conversations_count }}</span>
                        @if ($canManageTags)
                            <button type="button" wire:click="removeTag({{ $item->id }})"
                                    wire:confirm="{{ __('Delete this tag? It will be taken off every chat.') }}"
                                    class="text-muted hover:text-red-600" title="{{ __('Remove') }}">×</button>
                        @endif
                    </span>
                @empty
                    <span class="text-sm text-muted">{{ __('No tags yet.') }}</span>
                @endforelse
            </div>

            @if ($canManageTags)
                <form wire:submit="addTag" class="flex flex-wrap items-start gap-3">
                    <div>
                        <input type="text" wire:model="newTag" maxlength="64" placeholder="{{ __('New tag') }}" aria-label="{{ __('New tag') }}"
                               class="w-64 rounded-lg border border-line bg-white px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30">
                        @error('newTag') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="rounded-lg border border-line bg-white px-4 py-2 text-sm font-semibold hover:bg-ground">{{ __('Add a tag') }}</button>
                </form>
            @endif
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by chat name') }}"
               class="w-64 rounded-lg border border-line bg-white px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30">

        <select wire:model.live="kind" aria-label="{{ __('Kind') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Groups and private chats') }}</option>
            <option value="group">{{ __('Group') }}</option>
            <option value="private">{{ __('Private') }}</option>
        </select>

        <select wire:model.live="purpose" aria-label="{{ __('Purpose') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any purpose') }}</option>
            @foreach ($purposes as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <select wire:model.live="tag" aria-label="{{ __('Tags') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any tag') }}</option>
            @foreach ($tags as $item)
                <option value="{{ $item->id }}">{{ $item->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-ground text-xs uppercase tracking-wide text-muted">
                <tr>
                    <th class="px-4 py-3 font-semibold">{{ __('Chat') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Kind') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Purpose') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Client') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Voice messages') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Last message') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($chats as $chat)
                    @php($canChange = \App\Filament\Support\WorkspaceScope::canTeach($chat->workspace_id))
                    <tr wire:key="chat-{{ $chat->id }}" class="align-top">
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ \App\Crm\TicketPresenter::chatName($chat) }}</div>
                            <div class="font-mono text-xs text-muted">chat_id {{ $chat->external_chat_id }}</div>
                            @if ($chat->tags->isNotEmpty())
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($chat->tags as $item)
                                        <span class="rounded-full bg-accent/10 px-2 py-0.5 text-xs font-semibold text-accent">{{ $item->name }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $chat->isGroup() ? __('Group') : __('Private') }}</td>
                        <td class="px-4 py-3">{{ $chat->purpose->label() }}</td>
                        <td class="px-4 py-3">
                            {{ $chat->company?->name ?? __('not linked') }}
                            @if ($chat->location)
                                <div class="text-xs text-muted">{{ $chat->location->name }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($canChange)
                                <select wire:change="setVoice({{ $chat->id }}, $event.target.value)" aria-label="{{ __('Voice messages') }}"
                                        class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm">
                                    <option value="bot" @selected($chat->listen_voice === null)>{{ __('As set for all chats') }}</option>
                                    <option value="1" @selected($chat->listen_voice === true)>{{ __('Listen') }}</option>
                                    <option value="0" @selected($chat->listen_voice === false)>{{ __('Do not listen') }}</option>
                                </select>
                            @endif
                            <div @class(['mt-1 text-xs font-medium', 'text-emerald-700' => $chat->listensToVoice() && $speechReady, 'text-muted' => ! ($chat->listensToVoice() && $speechReady)])>
                                {{ $chat->listensToVoice() && $speechReady ? __('Now: turned into text') : __('Now: not turned into text') }}
                            </div>
                        </td>
                        <td class="px-4 py-3 text-muted">{{ $chat->last_message_at?->diffForHumans() ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($canChange)
                                <button type="button" wire:click="edit({{ $chat->id }})" class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm font-semibold hover:bg-ground">
                                    {{ __('Client and purpose') }}
                                </button>
                            @endif
                        </td>
                    </tr>

                    @if ($editing === $chat->id)
                        <tr wire:key="chat-edit-{{ $chat->id }}" class="bg-ground">
                            <td colspan="7" class="px-4 py-4">
                                <div class="flex flex-wrap items-end gap-4">
                                    <label class="block text-sm">
                                        <span class="mb-1 block font-medium">{{ __('What this chat is for') }}</span>
                                        <select wire:model.live="editPurpose" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
                                            @foreach ($purposes as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>

                                    @if ($editPurpose === 'client')
                                        <label class="block text-sm">
                                            <span class="mb-1 block font-medium">{{ __('Client') }}</span>
                                            <select wire:model.live="editCompany" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
                                                <option value="">{{ __('not linked') }}</option>
                                                @foreach ($companies as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>

                                        @if ($locations !== [])
                                            <label class="block text-sm">
                                                <span class="mb-1 block font-medium">{{ __('Location') }}</span>
                                                <select wire:model="editLocation" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
                                                    <option value="">—</option>
                                                    @foreach ($locations as $value => $label)
                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        @endif
                                    @endif

                                    @if ($tags->isNotEmpty())
                                        <fieldset class="text-sm">
                                            <legend class="mb-1 font-medium">{{ __('Tags') }}</legend>
                                            <div class="flex flex-wrap gap-x-4 gap-y-1">
                                                @foreach ($tags->where('workspace_id', $chat->workspace_id) as $item)
                                                    <label class="flex items-center gap-2">
                                                        <input type="checkbox" wire:model="editTags" value="{{ $item->id }}" class="size-4 rounded border-line text-accent">
                                                        {{ $item->name }}
                                                    </label>
                                                @endforeach
                                            </div>
                                        </fieldset>
                                    @endif

                                    <button type="button" wire:click="save" class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-white hover:bg-accent/90">{{ __('Save') }}</button>
                                    <button type="button" wire:click="cancel" class="rounded-lg border border-line bg-white px-4 py-2 text-sm font-semibold hover:bg-white/60">{{ __('Cancel') }}</button>
                                </div>
                                <p class="mt-3 text-xs text-muted">{{ __('Tickets open only in client chats.') }} {{ __('One chat belongs to one company. People who write in it are counted as its employees.') }}</p>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-muted">{{ __('No chats yet. A chat appears here after the first message in it.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $chats->links() }}</div>
</div>
