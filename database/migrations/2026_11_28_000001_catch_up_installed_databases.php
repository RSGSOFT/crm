<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Brings a database that was installed from an earlier version up to date.
     *
     * Until 2026-11-28 new columns were written into the original migrations, on the
     * assumption that no server was installed yet. One was. This migration adds every
     * column an installed database may be missing; each step is skipped when the column
     * is already there, so it is also safe on a fresh install. From now on every change
     * of the schema is a new migration file.
     */
    public function up(): void
    {
        // Sorting chats into tickets (2026-11-28).
        $this->addColumn('conversations', 'tickets_from_message_id', fn (Blueprint $table) => $table->unsignedBigInteger('tickets_from_message_id')->nullable());
        $this->addColumn('conversations', 'sorted_until_message_id', fn (Blueprint $table) => $table->unsignedBigInteger('sorted_until_message_id')->nullable());

        // What an admin fills in about a client (2026-11-27).
        $this->addColumn('companies', 'legal_name', fn (Blueprint $table) => $table->string('legal_name')->nullable());
        $this->addColumn('companies', 'inn', fn (Blueprint $table) => $table->string('inn', 20)->nullable());
        $this->addColumn('companies', 'description', fn (Blueprint $table) => $table->text('description')->nullable());
        $this->addColumn('companies', 'auto_created', fn (Blueprint $table) => $table->boolean('auto_created')->default(false));

        // Page addresses by uuid (2026-11-27). Existing rows get one before the column becomes unique.
        $this->addUuid('companies');
        $this->addUuid('conversation_cases');

        // contacts.company_id was taken out of the original migration on 2026-11-27. Where it still
        // exists it is left alone: nothing reads it, and dropping a column with a foreign key is not worth the risk.
    }

    public function down(): void
    {
        // Nothing: on a fresh install these columns belong to the original tables.
    }

    private function addColumn(string $table, string $column, Closure $definition): void
    {
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
            Schema::table($table, function (Blueprint $blueprint) use ($definition): void {
                $definition($blueprint);
            });
        }
    }

    private function addUuid(string $table): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, 'uuid')) {
            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->uuid('uuid')->nullable());

        DB::table($table)->whereNull('uuid')->orderBy('id')->pluck('id')
            ->each(fn (int $id) => DB::table($table)->where('id', $id)->update(['uuid' => (string) Str::uuid()]));

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unique('uuid'));
    }
};
