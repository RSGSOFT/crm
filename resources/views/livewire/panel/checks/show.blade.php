<div class="space-y-6" @if (! $over) wire:poll.5s @endif>
    <x-ui.page-header :title="__('Check #:id: :bot', ['id' => $run->id, 'bot' => (string) $run->bot?->name])"
                      :back="route('panel.checks.index')" :back-label="__('All checks')">
        <x-slot:actions>
            <x-ui.badge :color="\App\Panel\CheckPresenter::statusColor($run->status)">{{ $run->status->label() }}</x-ui.badge>
            @if ($canTeach)
                <x-ui.button :href="route('panel.bots.teach', ['bot' => $run->bot->uuid])">{{ __('Back to Teach') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :title="__('Result')">
        <div class="space-y-4">
            <p class="text-sm font-medium">{{ $headline }}</p>

            @if ($blockers !== [])
                <x-ui.notice kind="danger" :title="__('Why these changes cannot go live')" :reasons="$blockers" />
            @endif

            @if ($fixed !== [])
                <x-ui.notice kind="success" :title="__('Fixed by the draft')" :reasons="$fixed" />
            @endif

            @if ($stale)
                <x-ui.notice kind="warning">{{ __('The bot, its knowledge or the questions were edited after this check. Run a new check before publishing.') }}</x-ui.notice>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card :title="__('Details')">
        <x-ui.details>
            <x-ui.details.item :label="__('Bot')">{{ $run->bot?->name ?? '—' }}</x-ui.details.item>
            <x-ui.details.item :label="__('Bot model')" class="font-mono">{{ $run->bot_model ?? '—' }}</x-ui.details.item>
            <x-ui.details.item :label="__('Checker model')" class="font-mono">{{ $run->judge_model ?? '—' }}</x-ui.details.item>
            <x-ui.details.item :label="__('Started by')">{{ $run->starter?->name ?? __('console') }}</x-ui.details.item>
            <x-ui.details.item :label="__('Started')">{{ $run->created_at?->timezone($timezone)->format('Y-m-d H:i') }}</x-ui.details.item>
            <x-ui.details.item :label="__('Tokens used')">{{ __(':in in, :out out', ['in' => number_format((int) $run->tokens_in), 'out' => number_format((int) $run->tokens_out)]) }}</x-ui.details.item>
        </x-ui.details>

        <x-slot:footer>
            <x-ui.details rows class="w-full">
                <x-ui.details.item :label="__('How often the checker agrees with the teacher')">{{ $agreement }}</x-ui.details.item>
            </x-ui.details>
        </x-slot:footer>
    </x-ui.card>

    <x-ui.card :title="__('Answers')" :padded="false">
        <x-slot:actions>
            <x-ui.select :block="false" size="sm" wire:model.live="variant" aria-label="{{ __('Who answered') }}">
                <option value="">{{ __('Who answered') }}: {{ __('all') }}</option>
                @foreach ($variants as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.select :block="false" size="sm" wire:model.live="verdict" aria-label="{{ __('Verdict') }}">
                <option value="">{{ __('Verdict') }}: {{ __('all') }}</option>
                @foreach ($verdicts as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-ui.select>
        </x-slot:actions>

        <x-ui.table :label="__('Answers')" flush>
            <x-slot:head>
                <x-ui.table.th>{{ __('Question') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Who answered') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Verdict') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Answer') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Why') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Your view') }}</x-ui.table.th>
                <x-ui.table.th></x-ui.table.th>
            </x-slot:head>

            @forelse ($results as $result)
                @php
                    $judged = in_array($result->verdict, [\App\Enums\EvalVerdict::Pass, \App\Enums\EvalVerdict::Fail], true);
                    $agrees = $result->teacher_verdict === $result->verdict;
                @endphp
                <x-ui.table.row wire:key="result-{{ $result->id }}">
                    <x-ui.table.td class="max-w-xs break-words">
                        <div class="font-medium">{{ $result->case?->title ?? '—' }}</div>
                        <div class="text-xs text-muted">{{ $result->case?->question }}</div>
                    </x-ui.table.td>
                    <x-ui.table.td>
                        <x-ui.badge :color="$result->variant === \App\Enums\BotVariant::Draft ? 'info' : 'neutral'">{{ $result->variant->label() }}</x-ui.badge>
                    </x-ui.table.td>
                    <x-ui.table.td>
                        <x-ui.badge :color="$result->verdict->color()">{{ $result->verdict->label() }}</x-ui.badge>
                    </x-ui.table.td>
                    <x-ui.table.td class="max-w-md break-words whitespace-pre-wrap">{{ filled($result->answer) ? \Illuminate\Support\Str::limit((string) $result->answer, 600) : '—' }}</x-ui.table.td>
                    <x-ui.table.td class="max-w-xs break-words">{{ filled($result->reason) ? $result->reason : '—' }}</x-ui.table.td>
                    <x-ui.table.td>
                        @if ($result->teacher_verdict === null)
                            <span class="text-muted">{{ __('not looked at') }}</span>
                        @else
                            <x-ui.badge :color="$agrees ? 'success' : 'danger'">{{ $agrees ? __('Verdict is right') : __('Verdict is wrong') }}</x-ui.badge>
                        @endif
                    </x-ui.table.td>
                    <x-ui.table.td actions>
                        @if ($canMark && $judged)
                            <x-ui.button size="sm" wire:click="markRight({{ $result->id }})">{{ __('Verdict is right') }}</x-ui.button>
                            <x-ui.button size="sm" wire:click="markWrong({{ $result->id }})">{{ __('Verdict is wrong') }}</x-ui.button>
                        @endif
                    </x-ui.table.td>
                </x-ui.table.row>
            @empty
                <x-ui.table.empty colspan="7">{{ __('No answers match.') }}</x-ui.table.empty>
            @endforelse
        </x-ui.table>
    </x-ui.card>

    <x-ui.pagination :paginator="$results" />
</div>
