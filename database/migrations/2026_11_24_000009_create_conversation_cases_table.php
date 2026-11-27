<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One issue inside a chat, with a start and an end. A chat holds many over time.
        Schema::create('conversation_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // Used in page addresses and in the public link for the client; the number stays for people.
            $table->uuid('uuid')->unique();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            // Copied from the chat or the person when the ticket opens, so reports do not change when a chat is re-linked.
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_location_id')->nullable()->constrained()->nullOnDelete();
            // Our employee who owns the ticket: the first one who answered, or the one set by hand.
            $table->foreignId('assigned_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // First answer by anyone (the bot included) and first answer by our employee.
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamp('first_staff_reply_at')->nullable();
            // When the bot asked the client "is it solved?", and what the client pressed: solved or not_solved.
            $table->timestamp('solved_asked_at')->nullable();
            $table->string('client_verdict', 16)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->string('status', 16)->default('open');
            $table->string('topic')->nullable();
            $table->text('summary')->nullable();
            $table->string('closed_reason', 32)->nullable();
            // Always set by the code. The default only keeps MySQL 5.7 / MariaDB < 10.10 (explicit_defaults_for_timestamp=OFF,
            // strict mode) from giving it an implicit zero date, which they reject ("Invalid default value").
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'status']);
            $table->index(['bot_id', 'started_at']);
            $table->index(['workspace_id', 'status', 'last_message_at']);
            // The scheduler's sweeps across all workspaces: TicketTracker::closeSilent() and SolvedQuestion::askWhereQuiet()
            // (status = open and last_message_at before a moment). The index above starts with workspace_id, so it cannot serve them.
            $table->index(['status', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_cases');
    }
};
