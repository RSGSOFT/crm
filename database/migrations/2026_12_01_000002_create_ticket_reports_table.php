<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per ticket: the AI's own solution (when the ticket opens) and the report (when it closes).
        Schema::create('ticket_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->unique()->constrained('conversation_cases')->cascadeOnDelete();

            $table->text('solution')->nullable();
            // low, medium or high: how sure the AI is of its solution.
            $table->string('confidence', 16)->nullable();
            // Whether the knowledge base had something on this problem.
            $table->boolean('used_knowledge')->nullable();
            $table->json('chunk_ids')->nullable();
            $table->timestamp('solution_at')->nullable();

            // matched, partly, different, no_knowledge, not_in_chat (App\Models\TicketReport::VERDICTS).
            $table->string('verdict', 16)->nullable();
            $table->text('how_solved')->nullable();
            $table->text('missing_knowledge')->nullable();
            $table->text('knowledge_draft')->nullable();
            $table->timestamp('report_at')->nullable();
            // The draft an admin turned into a knowledge document.
            $table->foreignId('knowledge_document_id')->nullable()->constrained('knowledge_documents')->nullOnDelete();

            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 300)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'verdict']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_reports');
    }
};
