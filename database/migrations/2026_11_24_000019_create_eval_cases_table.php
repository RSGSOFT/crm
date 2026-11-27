<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            // What the customer writes.
            $table->text('question');
            // What a good answer must and must not contain; the checker model judges by this.
            $table->text('criteria');
            // A model answer, optional.
            $table->text('expected')->nullable();
            // Tools the bot must call for this question; checked by code, not by the checker model.
            $table->json('expected_tools')->nullable();
            // A failed critical question blocks publishing even if the live bot fails it too.
            $table->boolean('is_critical')->default(false);
            $table->boolean('is_active')->default(true);
            // manual, or correction (made from a corrected answer)
            $table->string('source', 16)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bot_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_cases');
    }
};
