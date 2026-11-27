<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One run of a bot's test questions: on the live bot and, when there are unpublished changes, on the draft.
        Schema::create('eval_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            // pending, running, finished or failed
            $table->string('status', 16)->default('pending');
            // Hash of everything that was checked (draft prompt, draft knowledge, model, tools, questions).
            // Publishing is allowed only on a run whose fingerprint still matches the draft.
            $table->string('fingerprint', 64);
            $table->string('bot_model', 64);
            $table->string('judge_model', 64);
            $table->unsignedBigInteger('release_id')->nullable();
            $table->unsignedBigInteger('draft_prompt_version_id')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'id']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_runs');
    }
};
