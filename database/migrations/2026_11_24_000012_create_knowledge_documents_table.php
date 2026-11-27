<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('source_type', 32)->default('text');
            $table->string('source_path')->nullable();
            // The text being edited (the draft). The live text is the published revision.
            $table->longText('content')->nullable();
            // draft = never published, published = searchable, archived = taken out of search
            $table->string('status', 16)->default('draft');
            $table->unsignedBigInteger('published_revision_id')->nullable();
            // Set by a teacher to take the document out of search at the next release.
            $table->boolean('archive_requested')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('checksum', 64)->nullable();
            // Checksum of the draft text the draft passages were built from (test chat and checks search them).
            $table->string('draft_checksum', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_documents');
    }
};
