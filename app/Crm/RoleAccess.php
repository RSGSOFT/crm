<?php

declare(strict_types=1);

namespace App\Crm;

use App\Models\Contact;
use App\Models\Position;
use App\Panel\WorkspaceScope;

/**
 * A role of an employee says both what they do and what their login may open in the panel.
 * This is the one place where the access of a login follows the role.
 */
final class RoleAccess
{
    /**
     * Why the logged-in person may not give this role to this employee; null when they may.
     * A role that changes what a login opens is given by an admin only, and never to oneself.
     */
    public static function refusal(Contact $employee, ?Position $role): ?string
    {
        $user = $employee->user;

        if ($user === null || $user->role((int) $employee->workspace_id) === $role?->access) {
            return null;
        }

        if (! WorkspaceScope::canTeach($employee->workspace_id)) {
            return __('This person has a login. Only an admin gives them a role with another access to the CRM.');
        }

        return $user->is(WorkspaceScope::user()) ? __('You cannot change your own access.') : null;
    }

    /**
     * Makes the login of the employee open what their role says: nothing when the role gives no access.
     */
    public static function apply(Contact $employee): void
    {
        $employee->unsetRelation('position');
        $user = $employee->user;

        if ($user === null) {
            return;
        }

        $access = $employee->position?->access;

        $access === null
            ? $user->workspaces()->detach($employee->workspace_id)
            : $user->workspaces()->syncWithoutDetaching([$employee->workspace_id => ['role' => $access->value]]);

        $user->unsetRelation('workspaces');
    }
}
