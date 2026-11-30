<?php

declare(strict_types=1);

use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The role a login gets for each access level, by the name the role was created with. */
    private const array BY_ACCESS = ['admin' => 'Administrator', 'ceo' => 'Management', 'head' => 'Head of service', 'operator' => 'Operator'];

    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            // What a person with this role may open in the panel once they have a login:
            // admin, ceo, head, operator, or nothing. One role now says both the job and the access.
            $table->string('access', 16)->nullable();
        });

        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            $ids = [];

            foreach (self::BY_ACCESS as $access => $name) {
                $id = DB::table('positions')->where('workspace_id', $workspaceId)->where('name', $name)->value('id');

                if ($id === null) {
                    $id = DB::table('positions')->insertGetId([
                        'workspace_id' => $workspaceId, 'name' => $name, 'takes_tickets' => in_array($access, ['head', 'operator'], true),
                        'description' => $name === 'Administrator' ? Position::ADMINISTRATOR : null,
                        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                DB::table('positions')->where('id', $id)->update(['access' => $access]);
                $ids[$access] = $id;
            }

            // Nobody's access changes by this update: a person who has a login gets the role that
            // gives exactly the access the login has today.
            $logins = DB::table('workspace_user')->where('workspace_id', $workspaceId)->pluck('role', 'user_id');

            foreach (DB::table('contacts')->where('workspace_id', $workspaceId)->whereNotNull('user_id')->get(['id', 'user_id', 'position_id']) as $contact) {
                $access = $logins[$contact->user_id] ?? null;

                if ($access === null || ! isset($ids[$access])) {
                    continue;
                }

                $current = $contact->position_id === null ? null : DB::table('positions')->where('id', $contact->position_id)->value('access');

                if ($current !== $access) {
                    DB::table('contacts')->where('id', $contact->id)->update(['position_id' => $ids[$access]]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            $table->dropColumn('access');
        });
    }
};
