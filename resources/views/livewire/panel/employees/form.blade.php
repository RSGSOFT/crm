<div class="space-y-6">
    <x-ui.page-header :title="$employee->displayName()" :subtitle="$employee->username ? '@'.$employee->username : null"
                      :back="route('panel.employees.index')" :back-label="__('All employees')" />

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <form wire:submit="save">
        <x-ui.card :title="__('Person and responsibilities')"
                   :description="__('Written by you. Explain who this person is and what they answer for, as you would to a new colleague. The AI reads this text when it writes its note.')">
            @if ($canManage && trim($brief) === '')
                <x-slot:actions>
                    <x-ui.button size="sm" wire:click="insertOutline">{{ __('Insert the headings') }}</x-ui.button>
                </x-slot:actions>
            @endif

            <x-ui.field :label="__('Role')" for="employee-position" error="position" class="mb-4 max-w-sm"
                        :hint="__('What this person does in our company and what they may open in the CRM. The list is on the Roles page.')">
                <x-ui.select id="employee-position" wire:model="position" error="position" :disabled="! $canManage">
                    <option value="">{{ __('not chosen') }}</option>
                    @foreach ($positions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field for="employee-brief" error="brief">
                <x-ui.textarea id="employee-brief" size="lg" rows="12" wire:model="brief" maxlength="6000" error="brief" :disabled="! $canManage" />
            </x-ui.field>

            @if ($canManage)
                <x-ui.form-footer>
                    <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
                    <x-ui.loading wire:loading.inline-flex wire:target="save">{{ __('Saving…') }}</x-ui.loading>
                </x-ui.form-footer>
            @endif
        </x-ui.card>
    </form>

    @unless ($employee->isManagement())
    <x-ui.card :title="__('AI note')"
               :description="__('Written by the AI every day at :time from the conversations this person took part in: it reads its previous note and the new messages and writes the note again. It shows only what is visible in the chats; calls and visits to clients are not in it. Nobody edits this text.', ['time' => $noteTime])">
        @if (filled($profile?->portrait))
            <p class="whitespace-pre-line break-words text-sm">{{ $profile->portrait }}</p>
            <p class="mt-3 text-xs text-muted">{{ __('Written :when', ['when' => $profile->portrait_at?->diffForHumans() ?? '—']) }}</p>
        @else
            <x-ui.empty>{{ __('No note yet. The first one appears after :time on a day when this person wrote in a chat.', ['time' => $noteTime]) }}</x-ui.empty>
        @endif
    </x-ui.card>
    @endunless

    <x-ui.card :title="__('Access to the CRM')"
               :description="__('A login to this panel. What it opens is said by the role of the employee, chosen above.')">
        @if ($newPassword)
            <x-ui.notice kind="warning" :title="__('Password: :password', ['password' => $newPassword])">
                {{ __('Shown only once. Pass it to the employee now; it cannot be seen again.') }}
            </x-ui.notice>
        @endif

        @if ($canGiveAccess)
            <form wire:submit="saveAccess" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.field :label="__('Email')" for="employee-email" error="email" required>
                    <x-ui.input id="employee-email" type="email" wire:model="email" maxlength="255" error="email" :disabled="$employee->user !== null" />
                </x-ui.field>

                <x-ui.field :label="__('Access to the CRM')">
                    <p class="text-sm">
                        @if ($employee->position?->access)
                            <x-ui.badge color="accent">{{ $employee->position->access->accessLabel() }}</x-ui.badge>
                        @else
                            <x-ui.badge color="warning">{{ __('no access') }}</x-ui.badge>
                        @endif
                    </p>
                </x-ui.field>

                <div class="flex flex-wrap items-end gap-2">
                    @unless ($employee->user)
                        <x-ui.button type="submit" variant="primary">{{ __('Give access') }}</x-ui.button>
                    @endunless
                    @if ($employee->user)
                        <x-ui.button wire:click="resetPassword" :confirm="__('Make a new password? The old one stops working.')">{{ __('New password') }}</x-ui.button>
                        <x-ui.button variant="danger" wire:click="removeAccess" :confirm="__('Switch off this person\'s access to the CRM?')">{{ __('Switch off access') }}</x-ui.button>
                    @endif
                </div>
            </form>
        @elseif ($currentRole)
            <p class="text-sm">{{ $employee->user->email }} · <x-ui.badge color="accent">{{ $currentRole->accessLabel() }}</x-ui.badge></p>
        @else
            <p class="text-sm text-muted">{{ __('no access') }}</p>
        @endif
    </x-ui.card>
</div>
