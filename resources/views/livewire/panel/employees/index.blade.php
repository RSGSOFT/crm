<div class="space-y-4">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ __('Our employees are the people marked as "our employee" or "our management" on the Contacts page. Open a card to describe the person and their responsibilities and to give access to the CRM.') }}</x-ui.notice>

    <x-ui.table :label="__('Employees')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Employee') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Role') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Access to the CRM') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Description') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('AI note') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($employees as $employee)
            @php
                $profile = $profiles[$employee->id] ?? null;
                $role = $employee->user?->role($employee->workspace_id);
            @endphp
            <x-ui.table.row wire:key="employee-{{ $employee->id }}">
                <x-ui.table.td class="font-medium">
                    <x-ui.link href="{{ route('panel.employees.edit', ['contact' => $employee->id]) }}">{{ $employee->displayName() }}</x-ui.link>
                    @if ($employee->isManagement())
                        <x-ui.badge color="accent">{{ __('Our management') }}</x-ui.badge>
                    @endif
                    @if ($employee->username)
                        <div class="text-xs font-normal text-muted">{{ '@'.$employee->username }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    @if (in_array($employee->id, $changeable, true))
                        <x-ui.select :block="false" aria-label="{{ __('Role') }}" wire:key="employee-position-{{ $employee->id }}-{{ $employee->position_id }}"
                                     wire:change="setPosition({{ $employee->id }}, $event.target.value)">
                            <option value="" @selected($employee->position_id === null)>{{ __('not chosen') }}</option>
                            @foreach ($positions[$employee->workspace_id] ?? [] as $position)
                                @if ($position->is_active || $position->id === $employee->position_id)
                                    <option value="{{ $position->id }}" @selected($position->id === $employee->position_id) @disabled(! $position->is_active)>{{ $position->name }}</option>
                                @endif
                            @endforeach
                        </x-ui.select>
                    @else
                        {{ $employee->position?->name ?? '—' }}
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    @if ($role)
                        <x-ui.badge color="accent">{{ $role->accessLabel() }}</x-ui.badge>
                    @elseif ($employee->position?->access)
                        <span class="text-muted">{{ __('no login yet') }}</span>
                    @else
                        <span class="text-muted">{{ __('no access') }}</span>
                    @endif
                    @if (in_array($employee->id, $givesAccess, true))
                        <x-ui.button size="sm" variant="ghost" wire:click="openAccess({{ $employee->id }})">{{ $employee->user ? __('Change') : __('Give access') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td class="max-w-md break-words">
                    @if (filled($profile?->brief))
                        <span class="text-muted">{{ \Illuminate\Support\Str::limit($profile->brief, 140) }}</span>
                    @else
                        <x-ui.badge color="warning">{{ __('Not described yet') }}</x-ui.badge>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $employee->isManagement() ? __('not written') : ($profile?->portrait_at?->diffForHumans() ?? '—') }}</x-ui.table.td>
                <x-ui.table.td actions>
                    <x-ui.button size="sm" :href="route('panel.employees.edit', ['contact' => $employee->id])">{{ __('Open the card') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ __('No employees yet. Mark a person as our employee on the Contacts page.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    @if ($accessEmployee)
        <x-ui.modal :title="__('Access to the CRM: :name', ['name' => $accessEmployee->displayName()])" close="closeAccess" class="max-w-xl"
                    :description="__('A login to this panel: the email and the password. You choose the password and pass it to the employee yourself. What the login opens is said by the role of the employee.')">
            <form wire:submit="saveAccess" id="employee-access-form" class="grid grid-cols-1 gap-4">
                <x-ui.field :label="__('Email')" for="access-email" error="accessEmail" required>
                    <x-ui.input id="access-email" type="email" wire:model="accessEmail" maxlength="255" error="accessEmail" autocomplete="off" :disabled="$accessEmployee->user !== null" />
                </x-ui.field>

                <x-ui.field :label="__('Role')">
                    <p class="text-sm">
                        {{ $accessEmployee->position?->name ?? __('not chosen') }}
                        @if ($accessEmployee->position?->access)
                            <x-ui.badge color="accent">{{ $accessEmployee->position->access->accessLabel() }}</x-ui.badge>
                        @else
                            <x-ui.badge color="warning">{{ __('no access') }}</x-ui.badge>
                        @endif
                    </p>
                </x-ui.field>

                <x-ui.field :label="__('Password')" for="access-password" error="accessPassword" :required="$accessEmployee->user === null"
                            :hint="$accessEmployee->user ? __('Leave empty to keep the current password. At least 8 characters.') : __('At least 8 characters.')">
                    <x-ui.input id="access-password" type="password" wire:model="accessPassword" maxlength="72" error="accessPassword" autocomplete="new-password" />
                </x-ui.field>
            </form>

            <x-slot:footer>
                <x-ui.button type="submit" form="employee-access-form" variant="primary">{{ __('Save') }}</x-ui.button>
                <x-ui.button wire:click="closeAccess">{{ __('Cancel') }}</x-ui.button>
                <x-ui.loading wire:loading.inline-flex wire:target="saveAccess">{{ __('Saving…') }}</x-ui.loading>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
