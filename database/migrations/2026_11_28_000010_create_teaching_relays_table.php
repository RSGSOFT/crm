<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The first run of this migration on MySQL stopped at an index name longer than 64 characters and left
        // the empty table behind. It is removed here so the migration can run again from the start.
        Schema::dropIfExists('teaching_relays');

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

            // Named by hand: the generated name is 65 characters, MySQL allows 64.
            $table->index(['bot_id', 'teaching_chat_id', 'teaching_message_id'], 'teaching_relays_question_index');
            $table->index(['conversation_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_relays');
    }
};
