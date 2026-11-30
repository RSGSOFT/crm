<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What we tell the model about a client, about our own company, about one of our groups or about an employee.
 * "brief" is written by a person. "portrait" is kept by the model: for an employee it is the note
 * written every evening (EmployeeNotes); for the other subjects it is not filled yet.
 */
class Profile extends Model
{
    public const string COMPANY = 'company';

    public const string OUR_COMPANY = 'workspace';

    public const string GROUP = 'conversation';

    /** One of our employees (a contact marked as staff). */
    public const string EMPLOYEE = 'contact';

    public const int BRIEF_LENGTH = 6000;

    public const int PORTRAIT_LENGTH = 6000;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['portrait_at' => 'datetime'];
    }

    public static function briefOf(string $type, ?int $id): string
    {
        return $id === null ? '' : (string) self::where('subject_type', $type)->where('subject_id', $id)->value('brief');
    }

    /**
     * Saves the text a person wrote; an empty text clears it.
     */
    public static function writeBrief(string $type, int $id, int $workspaceId, string $brief): void
    {
        $brief = trim($brief);

        self::updateOrCreate(
            ['subject_type' => $type, 'subject_id' => $id],
            ['workspace_id' => $workspaceId, 'brief' => $brief === '' ? null : mb_substr($brief, 0, self::BRIEF_LENGTH)],
        );
    }
}
