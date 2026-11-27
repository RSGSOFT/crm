<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processed_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('update_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['bot_id', 'update_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_updates');
    }
};
