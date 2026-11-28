<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // For our own groups: the name we call the group and the employee who answers for it.
            $table->string('display_name')->nullable();
            $table->foreignId('responsible_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('responsible_contact_id');
            $table->dropColumn('display_name');
        });
    }
};
