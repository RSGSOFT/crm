<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client of the workspace: one company, with its shops or branches.
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // Used in page addresses instead of the number.
            $table->uuid('uuid')->unique();
            $table->string('name');
            // Filled in by an admin later: the registered name, the tax number (INN) and what the company is.
            $table->string('legal_name')->nullable();
            $table->string('inn', 20)->nullable();
            $table->text('description')->nullable();
            $table->string('phone', 32)->nullable();
            // Created by itself from the name of a Telegram group; an admin has not looked at it yet.
            $table->boolean('auto_created')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
