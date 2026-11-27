<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What went live, when and by whom. One release = prompt + knowledge. Rows are only inserted.
        Schema::create('bot_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            // publish or rollback
            $table->string('kind', 16);
            $table->foreignId('prompt_version_id')->nullable()->constrained('bot_prompt_versions')->nullOnDelete();
            // Live knowledge at this release: {document id: revision id}. Undo restores exactly this.
            $table->json('knowledge');
            // For a rollback: the release whose state was restored.
            $table->unsignedBigInteger('restored_release_id')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            // The check of the test questions this release went live on, and the written reason when it was published against the check.
            $table->unsignedBigInteger('eval_run_id')->nullable();
            $table->text('gate_override')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['bot_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_releases');
    }
};
