<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('conversation_cases')->nullOnDelete();
            // The prompt version that produced this answer (assistant rows only).
            $table->foreignId('prompt_version_id')->nullable()->constrained('bot_prompt_versions')->nullOnDelete();
            // The release that was live: it fixes both the prompt and the knowledge the answer could use.
            $table->unsignedBigInteger('release_id')->nullable();
            $table->unsignedBigInteger('reply_to_message_id')->nullable();
            $table->string('role', 16);
            $table->json('content');
            $table->string('external_message_id', 64)->nullable();
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('model', 64)->nullable();
            $table->unsignedInteger('tokens_in')->nullable();
            $table->unsignedInteger('tokens_out')->nullable();
            $table->unsignedInteger('cache_read_tokens')->nullable();
            $table->unsignedInteger('cache_write_tokens')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->tinyInteger('rating')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('busy_notified_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index(['status', 'role', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
