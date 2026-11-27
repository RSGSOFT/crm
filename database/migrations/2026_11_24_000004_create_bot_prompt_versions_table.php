<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_prompt_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('system_prompt');
            $table->json('examples')->nullable();
            // Null while the version is a draft. Once set, the version is never edited again.
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('based_on_version_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_prompt_versions');
    }
};
