<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The catalogue: what we sell and service. Kept by an admin.
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // scale, scanner, cash_register, printer, software, other.
            $table->string('category', 32)->default('other');
            $table->string('model')->nullable();
            $table->text('description')->nullable();
            // A product no longer sold stays for the clients who have it; it is only hidden from new choices.
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['workspace_id', 'is_active', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
