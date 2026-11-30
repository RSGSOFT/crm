<div class="space-y-6">
    <x-ui.page-header :title="$position?->name ?? __('New role')" :back="route('panel.positions.index')" :back-label="__('All roles')" />

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <form wire:submit="save" class="space-y-6">
        <x-ui.card :title="__('Role')">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('Name')" for="position-name" error="name" required>
                    <x-ui.input id="position-name" wire:model="name" maxlength="80" error="name" :disabled="! $canManage" />
                </x-ui.field>

                <x-ui.field :label="__('Access to the CRM')" for="position-access" error="access"
                            :hint="__('What a person with this role opens once they have a login. Full access: everything. View only: sees everything, changes nothing. Service manager: manages the Service menu. Tickets only: works with tickets.')">
                    <x-ui.select id="position-access" wire:model="access" error="access" :disabled="! $canSetAccess">
                        <option value="">{{ __('No access') }}</option>
                        @foreach ($levels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.checkbox wire:model="takesTickets" :label="__('Tickets can be assigned to people with this role')" :disabled="! $canManage"
                               :description="__('On: such a person is in the list on the ticket page and becomes the owner of a ticket by answering the client first.')" />

                <x-ui.checkbox wire:model="doesAccounting" :label="__('People with this role do the tasks of the accounting group')" :disabled="! $canManage"
                               :description="__('On: only such a person may press Done or Not yet under a task in the accounting group, and their own messages there are not taken for requests.')" />

                <x-ui.checkbox wire:model="isActive" :label="__('The role is in use')" :disabled="! $canManage"
                               :description="__('Switched off: it stays with the people who have it, but cannot be chosen for others, and tickets are no longer assigned by it. Their access to the CRM does not change.')" />
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Description for the AI')"
                   :description="__('Explain the role as you would to a new colleague: what such a person answers for, what they are asked about, what is not their work. The AI reads this text.')">
            @if ($canManage && trim($description) === '')
                <x-slot:actions>
                    <x-ui.button size="sm" wire:click="insertOutline">{{ __('Insert the headings') }}</x-ui.button>
                </x-slot:actions>
            @endif

            <x-ui.field for="position-description" error="description">
                <x-ui.textarea id="position-description" size="lg" rows="16" wire:model="description" maxlength="4000" error="description" :disabled="! $canManage" />
            </x-ui.field>
        </x-ui.card>

        @if ($canManage)
            <x-ui.form-footer>
                <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
                <x-ui.button :href="route('panel.positions.index')">{{ __('Cancel') }}</x-ui.button>
                <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
            </x-ui.form-footer>
        @endif
    </form>

    <x-ui.card :title="__('What Claude proposes')"
               :description="__('Claude reads the name, your description, the description of our company and what is written about the people with this role, and proposes a text. Nothing changes until you take the text and press Save. Each request is one paid call.')">
        @if ($position === null)
            <x-ui.empty>{{ __('Save the role first; then Claude can propose a description.') }}</x-ui.empty>
        @else
            @if ($canManage)
                <x-slot:actions>
                    <x-ui.button size="sm" wire:click="askClaude">{{ __('Ask Claude to propose') }}</x-ui.button>
                    <x-ui.loading wire:loading.inline-flex wire:target="askClaude">{{ __('Claude is writing…') }}</x-ui.loading>
                </x-slot:actions>
            @endif

            @if (filled($position->proposal))
                <p class="whitespace-pre-line break-words text-sm">{{ $position->proposal }}</p>
                <p class="mt-3 text-xs text-muted">{{ __('Proposed :when', ['when' => $position->proposal_at?->diffForHumans() ?? '—']) }}</p>

                @if ($canManage)
                    <x-slot:footer>
                        <x-ui.button wire:click="useProposal">{{ __('Use this text') }}</x-ui.button>
                    </x-slot:footer>
                @endif
            @else
                <x-ui.empty>{{ __('No proposal yet.') }}</x-ui.empty>
            @endif
        @endif
    </x-ui.card>
</div>
