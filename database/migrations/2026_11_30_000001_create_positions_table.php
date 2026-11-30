<?php

declare(strict_types=1);

use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // Written by a person: what somebody in this position does. The model reads it.
            $table->text('description')->nullable();
            // What the model proposed for the description; a person takes it or not.
            $table->text('proposal')->nullable();
            $table->timestamp('proposal_at')->nullable();
            // A ticket may be given to a person in this position.
            $table->boolean('takes_tickets')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'name']);
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
        });

        // The positions we already have, for every workspace, and the people whose position is known
        // from their role or their mark: so tickets keep going to the same people as before.
        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            $ids = [];

            foreach (Position::DEFAULTS as $position) {
                $ids[$position['name']] = DB::table('positions')->insertGetId($position + [
                    'workspace_id' => $workspaceId, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            foreach (['head' => 'Head of service', 'operator' => 'Operator'] as $role => $name) {
                $users = DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('role', $role)->pluck('user_id');

                DB::table('contacts')->where('workspace_id', $workspaceId)->whereIn('user_id', $users)->update(['position_id' => $ids[$name]]);
            }

            DB::table('contacts')->where('workspace_id', $workspaceId)->where('kind', 'management')->whereNull('position_id')
                ->update(['position_id' => $ids['Management']]);
        }
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('position_id');
        });

        Schema::dropIfExists('positions');
    }
};
