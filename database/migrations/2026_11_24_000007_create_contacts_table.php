<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('language_code', 16)->nullable();
            $table->string('phone', 32)->nullable();
            // staff = our employee, client = the client's employee, unknown = not classified yet
            $table->string('kind', 16)->default('unknown');
            // One Telegram user belongs to one company (clients only; empty for our staff).
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
