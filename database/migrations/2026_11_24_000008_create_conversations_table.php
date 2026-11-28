<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_chat_id', 64);
            $table->string('chat_type', 16)->default('private');
            $table->string('title')->nullable();
            $table->string('status', 16)->default('bot');
            // live = real people; test and eval conversations never cause real actions or count in reports
            $table->string('source', 8)->default('live');
            // client, operators, management or internal. Tickets open only in client chats.
            $table->string('purpose', 16)->default('client');
            // One Telegram group belongs to one company, optionally to one of its locations.
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_location_id')->nullable()->constrained()->nullOnDelete();
            // Turn voice messages of this chat into text. Null = the bot's setting.
            $table->boolean('listen_voice')->nullable();
            // "Start ticket" was pressed on this message: everything before it is already sorted into tickets by a person.
            $table->unsignedBigInteger('tickets_from_message_id')->nullable();
            // The sorting agent has decided on every message up to this one; later ones without a ticket are waiting for it.
            $table->unsignedBigInteger('sorted_until_message_id')->nullable();
            $table->text('summary')->nullable();
            $table->unsignedBigInteger('summarized_until_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'external_chat_id']);
            $table->index(['workspace_id', 'status']);
            $table->index(['bot_id', 'source', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
