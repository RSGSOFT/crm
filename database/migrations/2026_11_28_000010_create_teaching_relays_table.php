<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A question the bot passed to the teachers, and the answer a teacher gave. Later this is what the bot learns from.
        Schema::create('teaching_relays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            // The chat of the person who asked, and their message.
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            // Where the bot put the question: a teacher answers by replying to that message.
            $table->string('teaching_chat_id', 64);
            $table->string('teaching_message_id', 64);
            $table->foreignId('answered_by_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('answer_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'teaching_chat_id', 'teaching_message_id']);
            $table->index(['conversation_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_relays');
    }
};
