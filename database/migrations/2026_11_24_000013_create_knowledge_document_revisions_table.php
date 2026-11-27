<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every published text of a document. Rows are only inserted, never changed.
        Schema::create('knowledge_document_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('title');
            $table->longText('body');
            $table->string('checksum', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            // Named by hand: the default name is 66 characters, over the 64 MySQL/MariaDB allow.
            $table->unique(['knowledge_document_id', 'revision'], 'knowledge_document_revisions_document_revision_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_document_revisions');
    }
};
