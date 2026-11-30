<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            // Our employee's login to the panel, when they have one. The person in Telegram and the login are one human.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('profiles', function (Blueprint $table): void {
            // When the model last wrote the note, and the last message of the subject it has read.
            $table->timestamp('portrait_at')->nullable();
            $table->unsignedBigInteger('portrait_message_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn(['portrait_at', 'portrait_message_id']);
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
