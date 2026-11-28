<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What we tell the model about a client, about our own company or about one of our groups.
        Schema::create('profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // company, workspace (our own company) or conversation (one of our groups).
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            // Written by a person: the explanation for the model.
            $table->text('brief')->nullable();
            // Kept by the model from conversations and accepted by an admin. Filled by a later step.
            $table->text('portrait')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
