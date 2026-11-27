<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| bots points at its live prompt version and its current release, and both of
| those tables point back at bots. The cycle cannot be declared when bots is
| created, so these two keys are added here, after every table exists, and
| dropped first on rollback.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->foreign('published_prompt_version_id')->references('id')->on('bot_prompt_versions')->nullOnDelete();
            $table->foreign('current_release_id')->references('id')->on('bot_releases')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table): void {
            $table->dropForeign(['published_prompt_version_id']);
            $table->dropForeign(['current_release_id']);
        });
    }
};
