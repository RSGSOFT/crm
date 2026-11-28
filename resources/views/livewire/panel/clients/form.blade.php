<form wire:submit="save" class="space-y-6">
    <x-ui.page-header :title="$company?->name ?? __('New client')" :back="route('panel.clients.index')" :back-label="__('All clients')" />

    {{-- Company: more fields about the company itself (tax number, legal name, description) are added to this section. --}}
    <x-ui.card :title="__('Company')">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @if (count($workspaces) > 1)
                <x-ui.field :label="__('Workspace')" for="client-workspace" class="sm:col-span-2">
                    <x-ui.select id="client-workspace" wire:model="workspace">
                        @foreach ($workspaces as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif

            <x-ui.field :label="__('Name')" for="client-name" error="name" required>
                <x-ui.input id="client-name" wire:model="name" maxlength="255" required error="name" />
            </x-ui.field>

            <x-ui.field :label="__('Type')" for="client-type" error="type" required
                        :hint="__('Tickets open by themselves only for clients. With partners, suppliers and distributors a ticket is made by hand.')">
                <x-ui.select id="client-type" wire:model.live="type" error="type">
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field :label="__('Registered company name')" for="client-legal-name" error="legalName" :hint="__('As in the contract, for example the name of the LLC.')">
                <x-ui.input id="client-legal-name" wire:model="legalName" maxlength="255" error="legalName" />
            </x-ui.field>

            <x-ui.field :label="__('INN')" for="client-inn" error="inn">
                <x-ui.input id="client-inn" wire:model="inn" inputmode="numeric" maxlength="14" error="inn" />
            </x-ui.field>

            <x-ui.field :label="__('Phone')" for="client-phone" error="phone">
                <x-ui.input id="client-phone" type="tel" wire:model="phone" maxlength="32" error="phone" />
            </x-ui.field>

            <x-ui.field :label="__('Description')" for="client-description" error="description" class="sm:col-span-2" :hint="__('What the company does, how many shops, what it bought from us.')">
                <x-ui.textarea id="client-description" wire:model="description" maxlength="5000" error="description" />
            </x-ui.field>

            <x-ui.field :label="__('Notes')" for="client-notes" error="notes" class="sm:col-span-2">
                <x-ui.textarea id="client-notes" wire:model="notes" maxlength="5000" error="notes" />
            </x-ui.field>

            <div class="sm:col-span-2">
                <x-ui.checkbox wire:model="readImages" :label="__('Read the pictures they send')"
                               :description="__('On: Claude looks at every picture sent in this company\'s chats. For a picture of an AnyDesk window the bot writes the AnyDesk ID under it, so our engineer can copy it. Each picture is one paid call. The picture itself is not stored.')" />
            </div>

            @if ($type === 'client')
            <div class="sm:col-span-2">
                <x-ui.checkbox wire:model="autoTickets" :label="__('Create tickets automatically')"
                               :description="__('On: Claude sorts the messages of this client\'s chats into tickets every minute and the bot tells the chat about each new ticket. Off: messages are only recorded, and a ticket appears when a person presses Start ticket or Create ticket.')" />
            </div>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Description for the AI')"
               :description="__('Explain the client as you would to a new employee: what they do, what equipment matters most, who writes to us, what was agreed. The ticket agent reads this text together with the client\'s messages.')">
        @if (trim($brief) === '')
            <x-slot:actions>
                <x-ui.button size="sm" wire:click="insertOutline">{{ __('Insert the headings') }}</x-ui.button>
            </x-slot:actions>
        @endif

        <x-ui.field for="client-brief" error="brief">
            <x-ui.textarea id="client-brief" size="lg" rows="12" wire:model="brief" maxlength="6000" error="brief" />
        </x-ui.field>
    </x-ui.card>

    <x-ui.card :title="__('Locations')" :description="__('Shops or branches of the company. A group chat can be linked to one of them.')">
        <x-ui.repeater add="addLocation" :add-label="__('Add a location')" :empty="__('No locations yet.')">
            @foreach ($locations as $index => $location)
                <x-ui.repeater.row wire:key="location-{{ $index }}" remove="removeLocation({{ $index }})" :remove-label="__('Remove')">
                    <x-ui.field :label="__('Name')" for="location-{{ $index }}-name" error="locations.{{ $index }}.name" required>
                        <x-ui.input id="location-{{ $index }}-name" wire:model="locations.{{ $index }}.name" maxlength="255" error="locations.{{ $index }}.name" />
                    </x-ui.field>

                    <x-ui.field :label="__('Address')" for="location-{{ $index }}-address" error="locations.{{ $index }}.address">
                        <x-ui.input id="location-{{ $index }}-address" wire:model="locations.{{ $index }}.address" maxlength="255" error="locations.{{ $index }}.address" />
                    </x-ui.field>
                </x-ui.repeater.row>
            @endforeach
        </x-ui.repeater>
    </x-ui.card>

    <x-ui.card :title="__('Products the client has')"
               :description="__('Chosen from the Products catalogue. The ticket agent reads this list to name the device a message is about.')">
        @if ($catalogue === [])
            <x-ui.empty>{{ __('The catalogue is empty. Add products on the Products page first.') }}</x-ui.empty>
        @else
            <x-ui.repeater add="addProduct" :add-label="__('Add a product')" :empty="__('No products yet.')">
                @foreach ($products as $index => $row)
                    <x-ui.repeater.row wire:key="product-{{ $index }}" remove="removeProduct({{ $index }})" :remove-label="__('Remove')">
                        <x-ui.field :label="__('Product')" for="product-{{ $index }}-product" error="products.{{ $index }}.product" required>
                            <x-ui.select id="product-{{ $index }}-product" wire:model="products.{{ $index }}.product" error="products.{{ $index }}.product">
                                <option value="">{{ __('Choose a product') }}</option>
                                @foreach ($catalogue as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.field :label="__('Quantity')" for="product-{{ $index }}-quantity" error="products.{{ $index }}.quantity" required>
                                <x-ui.input id="product-{{ $index }}-quantity" type="number" min="1" wire:model="products.{{ $index }}.quantity" error="products.{{ $index }}.quantity" />
                            </x-ui.field>

                            <x-ui.field :label="__('Location')" for="product-{{ $index }}-location" error="products.{{ $index }}.location">
                                <x-ui.select id="product-{{ $index }}-location" wire:model="products.{{ $index }}.location" error="products.{{ $index }}.location">
                                    <option value="">{{ __('The client as a whole') }}</option>
                                    @foreach ($locations as $position => $location)
                                        <option value="{{ $position }}">{{ filled($location['name'] ?? '') ? $location['name'] : __('Location :n', ['n' => $position + 1]) }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>
                        </div>
                    </x-ui.repeater.row>
                @endforeach
            </x-ui.repeater>
        @endif
    </x-ui.card>

    @if ($company)
        <x-ui.card :title="__('Chats')" :padded="false"
                   :description="__('Telegram chats linked to this client. One client can have several groups. A chat is linked on the Chats screen.')">
            @forelse ($chats as $chat)
                <div wire:key="client-chat-{{ $chat->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3 text-sm last:border-b-0">
                    <span class="min-w-0 flex-1 truncate font-medium">{{ \App\Crm\TicketPresenter::chatName($chat) }}</span>
                    <span class="font-mono text-xs text-muted">chat_id {{ $chat->external_chat_id }}</span>
                </div>
            @empty
                <x-ui.empty>{{ __('No chats are linked to this client yet.') }}</x-ui.empty>
            @endforelse
        </x-ui.card>
    @endif

    <x-ui.form-footer>
        <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
        <x-ui.button :href="route('panel.clients.index')">{{ __('Cancel') }}</x-ui.button>
        <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
    </x-ui.form-footer>
</form>
