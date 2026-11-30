<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a colleague asked of the accountant in the accounting group: an agreement, an invoice.
        // Not a ticket: tickets are for clients and count how fast we answer them.
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // The message the request was found in; one message is one task at most.
            $table->foreignId('message_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('requested_by_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 32)->default('other');
            $table->string('title', 200);
            $table->text('details')->nullable();
            // The client as the request names it, when no client of ours matched.
            $table->string('client_name', 200)->nullable();
            $table->string('status', 16)->default('open');
            // The bot's message with the buttons, in the channel.
            $table->string('announcement_message_id', 64)->nullable();
            // The accountant pressed "Not yet".
            $table->timestamp('not_yet_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->timestamps();

            $table->index(['conversation_id', 'status']);
            $table->index(['workspace_id', 'status', 'created_at']);
        });

        Schema::table('positions', function (Blueprint $table): void {
            // People with this role do the tasks of the accounting group: only they may answer "Done" or "Not yet".
            $table->boolean('does_accounting')->default(false);
        });

        DB::table('positions')->where('name', 'Accountant')->update(['does_accounting' => true]);

        Schema::table('conversations', function (Blueprint $table): void {
            // The accounting group: up to which message it was read for requests, and the last reminder sent there.
            $table->unsignedBigInteger('tasks_read_until_message_id')->nullable();
            $table->timestamp('tasks_reminded_at')->nullable();
            $table->string('tasks_reminder_message_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropColumn(['tasks_read_until_message_id', 'tasks_reminded_at', 'tasks_reminder_message_id']);
        });

        Schema::table('positions', function (Blueprint $table): void {
            $table->dropColumn('does_accounting');
        });

        Schema::dropIfExists('tasks');
    }
};
