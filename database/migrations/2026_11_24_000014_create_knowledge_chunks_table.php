<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            $table->text('keywords')->nullable();
            // Passages of an unpublished draft: only the test chat and the checks search them, never the live bot.
            $table->boolean('is_draft')->default(false);
            $table->timestamps();

            $table->index(['knowledge_document_id', 'is_draft', 'position']);

            // FULLTEXT exists only on MySQL/MariaDB; App\Knowledge\Retriever falls back to a word search elsewhere.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['content', 'keywords']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
    }
};
