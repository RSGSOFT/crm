<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_cases', function (Blueprint $table): void {
            // The working day and hour the ticket is counted from: its start, or the next opening
            // when it started at night or on a day off. Empty for tickets made before this column.
            $table->timestamp('work_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_cases', function (Blueprint $table): void {
            $table->dropColumn('work_started_at');
        });
    }
};
