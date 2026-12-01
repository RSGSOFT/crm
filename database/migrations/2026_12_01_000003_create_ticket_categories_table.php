<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string PAY_AND_DELIVERY = "- payment method: cash, card or bank transfer\n"
        ."- how the client takes the goods: we do not deliver. Either a Yandex taxi that the client pays for, or the client sends their own car to our office.\n"
        .'- if Yandex taxi: the delivery address or location, and the name and phone of the person who receives it, for the taxi order (say in brackets: the taxi is paid by the client)';

    /**
     * The starting list; an admin changes it in Settings → Request categories.
     *
     * @var list<array{name: string, kind: string, recognise: string, clarify: string}>
     */
    private const array DEFAULTS = [
        ['name' => 'Barcode scanners', 'kind' => 'order',
            'recognise' => 'The client wants to buy a barcode scanner (skaner, сканер).',
            'clarify' => "- brand: Newland, Mindeo or RSG (our own brand)\n- type: desktop (stationary) or hand-held; wired or wireless\n- quantity"],
        ['name' => 'Receipt printers', 'kind' => 'order',
            'recognise' => 'The client wants to buy a receipt (cheque) printer.',
            'clarify' => "- paper width: 58 mm or 80 mm\n- connection: USB, LAN (network) or Wi-Fi / Bluetooth\n- quantity"],
        ['name' => 'Label printers', 'kind' => 'order',
            'recognise' => 'The client wants to buy a label or barcode printer.',
            'clarify' => "- what the labels are for: price tags, scales, warehouse, shipping\n- label width\n- connection: USB, LAN or Wi-Fi\n- quantity"],
        ['name' => 'Labels and paper rolls', 'kind' => 'order',
            'recognise' => 'The client wants labels, receipt paper rolls or printer ribbons.',
            'clarify' => "- what exactly: labels, receipt rolls or ribbons\n- size: label width × height, or roll width\n- thermal or thermal transfer (with ribbon)\n- quantity (rolls or boxes)"],
        ['name' => 'POS terminals', 'kind' => 'order',
            'recognise' => 'The client wants a POS terminal, a POS computer or a cash register station.',
            'clarify' => "- type: all-in-one POS (monoblock) or separate computer and monitor\n- customer display needed or not\n- which cash register program will run on it\n- quantity"],
        ['name' => 'Data collection terminals', 'kind' => 'order',
            'recognise' => 'The client wants a mobile data collection terminal (TSD, ТСД) for inventory or warehouse work.',
            'clarify' => "- what it is for: inventory, receiving goods, warehouse\n- which program or 1C it must work with\n- quantity"],
        ['name' => 'Scales', 'kind' => 'order',
            'recognise' => 'The client wants to buy scales.',
            'clarify' => "- type: with label printing, simple counter scales, or platform scales\n- maximum weight\n- quantity"],
        ['name' => 'Other order', 'kind' => 'order',
            'recognise' => 'The client wants to buy goods or a service that no other order category covers.',
            'clarify' => "- what exactly is needed (name or model)\n- quantity"],
        ['name' => 'Equipment fault', 'kind' => 'problem',
            'recognise' => 'A device does not work: scanner, printer, scales, POS terminal, cash drawer, customer display.',
            'clarify' => "- which device: type and, if known, brand or model\n- what exactly happens (does not turn on, does not print, does not scan, error on the screen)\n- at which store and cash desk\n- a photo or a short video of the problem helps"],
        ['name' => 'Program problem', 'kind' => 'problem',
            'recognise' => 'A program does not work right: the cash register program, 1C, a driver, an error message.',
            'clarify' => "- which program\n- the error text or a screenshot\n- at which store and on which computer or cash desk\n- the AnyDesk ID of that computer, so our specialist can connect"],
        ['name' => 'Setup and installation', 'kind' => 'problem',
            'recognise' => 'The client asks to install, connect or set up equipment or a program.',
            'clarify' => "- what to install or set up\n- at which store\n- remotely (AnyDesk ID) or on site"],
    ];

    public function up(): void
    {
        // Kinds of requests the AI recognises, and what must be known before work on such a request starts.
        // Instructions for the model only: not linked to products.
        Schema::create('ticket_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // problem or order (App\Enums\TicketKind).
            $table->string('kind', 16)->nullable();
            // How to recognise such a request.
            $table->text('recognise')->nullable();
            // What the bot asks the client until it is known.
            $table->text('clarify')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'name']);
        });

        Schema::table('conversation_cases', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
        });

        $now = now();

        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            foreach (self::DEFAULTS as $sort => $category) {
                DB::table('ticket_categories')->insert([
                    'workspace_id' => $workspaceId,
                    'name' => $category['name'],
                    'kind' => $category['kind'],
                    'recognise' => $category['recognise'],
                    'clarify' => $category['kind'] === 'order' ? $category['clarify']."\n".self::PAY_AND_DELIVERY : $category['clarify'],
                    'is_active' => true,
                    'sort' => ($sort + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('conversation_cases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
        });

        Schema::dropIfExists('ticket_categories');
    }
};
