<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One question answered by one variant of the bot (live or draft) in one run.
        Schema::create('eval_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('eval_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('eval_case_id')->constrained()->cascadeOnDelete();
            // live or draft
            $table->string('variant', 8);
            // pending, pass, fail or error (the bot or the checker did not answer)
            $table->string('verdict', 8)->default('pending');
            $table->text('answer')->nullable();
            $table->text('reason')->nullable();
            $table->json('tools')->nullable();
            // The teacher's own verdict, when they looked: shows how often the checker model is right.
            $table->string('teacher_verdict', 8)->nullable();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamps();

            $table->unique(['eval_run_id', 'eval_case_id', 'variant']);
            $table->index(['bot_id', 'teacher_verdict']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_results');
    }
};
