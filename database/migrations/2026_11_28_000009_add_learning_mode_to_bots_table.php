<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            // answering: the bot answers people. learning: it records everything, answers no client by itself
            // and passes private questions to the teaching group.
            $table->string('mode', 16)->default('answering');
            // The Telegram group of the teachers: private questions are sent there and answered by a reply.
            $table->string('teaching_chat_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->dropColumn(['mode', 'teaching_chat_id']);
        });
    }
};
