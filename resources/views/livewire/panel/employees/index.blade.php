<div class="space-y-4">
    <x-ui.notice kind="info">{{ __('Our employees are the people marked as "our employee" or "our management" on the Contacts page. Open a card to describe the person and their responsibilities and to give access to the CRM.') }}</x-ui.notice>

    <x-ui.table :label="__('Employees')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Employee') }}</x-ui.table.th>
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
                    @if ($role)
                        <x-ui.badge color="accent">{{ $role->label() }}</x-ui.badge>
                    @else
                        <span class="text-muted">{{ __('no access') }}</span>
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
            <x-ui.table.empty colspan="5">{{ __('No employees yet. Mark a person as our employee on the Contacts page.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>
</div>
