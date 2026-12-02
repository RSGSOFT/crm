<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Part C: a ticket solved outside the chat (a call, AnyDesk, a visit). The bot asks the
        // ticket's owner in private Telegram how it was solved and writes the report from the answer.
        Schema::table('ticket_reports', function (Blueprint $table): void {
            $table->foreignId('staff_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            // App\Models\TicketReport::STAFF_* : not_connected, asked, done, no_answer, skipped.
            $table->string('staff_status', 16)->nullable();
            $table->timestamp('staff_asked_at')->nullable();
            // Our last question in the private chat (messages.id); the employee's answer comes after it.
            $table->unsignedBigInteger('staff_request_id')->nullable();
            $table->unsignedTinyInteger('staff_reminders')->default(0);
            $table->timestamp('staff_reminded_at')->nullable();
            $table->unsignedTinyInteger('staff_follow_ups')->default(0);
            $table->text('staff_answer')->nullable();
            $table->timestamp('staff_report_at')->nullable();
            $table->timestamp('admin_asked_at')->nullable();

            $table->index(['staff_status', 'staff_contact_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ticket_reports', function (Blueprint $table): void {
            $table->dropIndex(['staff_status', 'staff_contact_id']);
            $table->dropConstrainedForeignId('staff_contact_id');
            $table->dropColumn([
                'staff_status', 'staff_asked_at', 'staff_request_id', 'staff_reminders', 'staff_reminded_at',
                'staff_follow_ups', 'staff_answer', 'staff_report_at', 'admin_asked_at',
            ]);
        });
    }
};
