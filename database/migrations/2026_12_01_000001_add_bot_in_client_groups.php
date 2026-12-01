<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // The bot sorts this group into tickets and talks to the client: true on, false off,
            // empty as set for the client (companies.auto_tickets).
            $table->boolean('auto_tickets')->nullable();
            // Clarifying questions the bot asked about the messages that still wait for a ticket.
            $table->unsignedTinyInteger('clarifications_asked')->default(0);
        });

        Schema::table('conversation_cases', function (Blueprint $table): void {
            // problem or order (App\Enums\TicketKind); empty when nobody said.
            $table->string('kind', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropColumn(['auto_tickets', 'clarifications_asked']);
        });

        Schema::table('conversation_cases', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
