<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('channel', 32)->default('telegram');
            $table->string('username')->nullable();
            $table->text('token');
            $table->text('webhook_secret');
            $table->string('model', 64)->nullable();
            $table->json('enabled_tools')->nullable();
            $table->unsignedSmallInteger('max_history')->nullable();
            $table->string('handoff_chat_id', 64)->nullable();
            $table->string('group_reply_mode', 32)->nullable();
            // Turn voice messages into text. Null = platform default (bots.voice.listen).
            $table->boolean('listen_voice')->nullable();
            // What is live. One column each, so there is exactly one live prompt and one live release per bot.
            // Their foreign keys are added by the add_bot_live_foreign_keys migration (the tables they point to come later).
            $table->unsignedBigInteger('published_prompt_version_id')->nullable();
            $table->unsignedBigInteger('current_release_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bots');
    }
};
