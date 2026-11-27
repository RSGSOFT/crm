<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool_use_id', 128);
            $table->string('name', 64);
            $table->json('input');
            $table->longText('output')->nullable();
            // Structured facts about the call, e.g. the ids of the knowledge chunks a search returned.
            $table->json('meta')->nullable();
            $table->boolean('is_error')->default(false);
            $table->boolean('is_sandbox')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_calls');
    }
};
