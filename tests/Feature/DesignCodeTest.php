<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * The parts every screen of the panel is built from (resources/views/components/ui,
 * described in docs/DESIGN.md). Each one must render, also those no screen uses yet.
 */
class DesignCodeTest extends TestCase
{
    public function test_every_part_of_the_design_code_renders(): void
    {
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['prompt' => ['Too long.']])));

        $html = Blade::render(<<<'BLADE'
            <x-ui.page-header title="Teach the bot" subtitle="Draft and live" back="/panel" back-label="All bots">
                <x-slot:actions><x-ui.button variant="primary">Make live</x-ui.button></x-slot:actions>
            </x-ui.page-header>

            <x-ui.tabs label="Version">
                <x-ui.tabs.tab active>Draft</x-ui.tabs.tab>
                <x-ui.tabs.tab href="/live">Live</x-ui.tabs.tab>
            </x-ui.tabs>

            <x-ui.notice kind="warning" title="Publishing is blocked" :reasons="['A critical question failed', 'The check is out of date']" />
            <x-ui.notice kind="info">Plain notice</x-ui.notice>

            <x-ui.stats>
                <x-ui.stat label="Passed" value="12">of 14</x-ui.stat>
                <x-ui.stat label="Cron"><x-slot:figure><x-ui.dot color="success" /> Working</x-slot:figure></x-ui.stat>
            </x-ui.stats>

            <x-ui.card title="Prompt" description="What the bot is told">
                <x-ui.field label="Instructions" for="prompt" error="prompt" hint="Plain text" required>
                    <x-ui.textarea id="prompt" size="lg" mono error="prompt" />
                </x-ui.field>
                <x-ui.toggle label="Listen to voice" description="Costs money" />
                <x-ui.check-list legend="Tools" hint="What the bot may do">
                    <x-ui.checkbox value="create_lead" label="create_lead" description="Saves a request" />
                </x-ui.check-list>
                <x-ui.repeater add="addRow" add-label="Add a row" empty="No rows yet."></x-ui.repeater>
                <x-ui.repeater add="addRow" add-label="Add a row">
                    <x-ui.repeater.row remove="removeRow(0)" remove-label="Remove"><x-ui.input aria-label="Name" /></x-ui.repeater.row>
                </x-ui.repeater>
                <x-ui.form-footer>
                    <x-ui.button type="submit" variant="primary">Save</x-ui.button>
                    <x-ui.button variant="danger" confirm="Really delete?">Delete</x-ui.button>
                    <x-ui.loading />
                </x-ui.form-footer>
                <x-slot:footer><x-ui.link href="/more">More</x-ui.link></x-slot:footer>
            </x-ui.card>

            <x-ui.toolbar>
                <x-ui.select :block="false" aria-label="Status"><option>Any</option></x-ui.select>
                <x-slot:actions><x-ui.button href="/new" size="sm">Add</x-ui.button></x-slot:actions>
            </x-ui.toolbar>

            <x-ui.table label="Results" flush>
                <x-slot:head><x-ui.table.th>Question</x-ui.table.th><x-ui.table.th></x-ui.table.th></x-slot:head>
                <x-ui.table.row hover>
                    <x-ui.table.td numeric>1</x-ui.table.td>
                    <x-ui.table.td actions><x-ui.badge color="danger">Failed</x-ui.badge></x-ui.table.td>
                </x-ui.table.row>
                <x-ui.table.row sub><x-ui.table.td muted>Details</x-ui.table.td></x-ui.table.row>
                <x-ui.table.empty colspan="2">Nothing here</x-ui.table.empty>
            </x-ui.table>

            <x-ui.details rows><x-ui.details.item label="Address" class="font-mono">https://example.uz</x-ui.details.item></x-ui.details>
            <x-ui.details><x-ui.details.item label="Opened">today</x-ui.details.item></x-ui.details>

            <x-ui.chat>
                <x-ui.chat.message who="customer" name="Ali" from-id="777" time="10:00" ticket="Ticket #5">The till is stuck</x-ui.chat.message>
                <x-ui.chat.note>search_knowledge("till")</x-ui.chat.note>
                <x-ui.chat.message who="bot" name="Helper">Restart it</x-ui.chat.message>
                <x-ui.chat.message who="staff" name="Bob" dimmed>On my way</x-ui.chat.message>
            </x-ui.chat>
            <x-ui.chat.composer wire:submit="send" model="prompt" label="Your message" send-label="Send" />

            <x-ui.empty title="No documents">
                <x-slot:actions><x-ui.button>Add one</x-ui.button></x-slot:actions>
                Add the first one.
            </x-ui.empty>
            <x-ui.locale-switch tone="dark" />
            <x-ui.nav-item href="/panel" icon="inbox-stack" active badge="3">Tickets</x-ui.nav-item>
            BLADE);

        foreach ([
            'Teach the bot', 'All bots', 'Make live', 'role="tablist"', 'aria-selected="true"',
            'Publishing is blocked', 'A critical question failed', 'role="alert"', 'Plain notice',
            'of 14', 'Working', 'for="prompt"', 'Plain text', 'Too long.', 'aria-invalid="true"', 'rows="18"',
            'role="switch"', 'Saves a request', 'No rows yet.', 'wire:click="addRow"', 'wire:click="removeRow(0)"',
            'wire:confirm="Really delete?"', 'Loading…', 'aria-label="Results"', 'Actions', 'Nothing here',
            'https://example.uz', 'from_id 777', 'Ticket #5', 'search_knowledge', 'Our employee', 'role="log"',
            'wire:submit="send"', 'wire:model="prompt"', 'Send', 'No documents', 'aria-current="page"',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->assertSame(1, substr_count($html, 'from_id'), 'The bot and a message without an id show no from_id.');
    }

    public function test_the_design_code_is_described_and_every_part_is_listed(): void
    {
        $doc = (string) file_get_contents(base_path('docs/DESIGN.md'));

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/components/ui'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(resource_path('views/components/ui')) + 1));
            $name = 'x-ui.'.str_replace('/', '.', preg_replace('/(\/index)?\.blade\.php$/', '', $relative));

            $this->assertStringContainsString('<'.$name, $doc, "docs/DESIGN.md does not describe {$name}");
        }
    }
}
