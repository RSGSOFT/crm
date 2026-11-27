<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            // The file itself is never stored here: only the channel's id of it (owner's rule, 2026-11-27).
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('telegram_file_id')->nullable();
            $table->string('telegram_file_unique_id', 64)->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'telegram_file_unique_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
