<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgeStatus: string
{
    /** Never published: the bot cannot find it. */
    case Draft = 'draft';

    /** Live: the bot searches its published revision. */
    case Published = 'published';

    /** Taken out of search; kept for history. */
    case Archived = 'archived';
}
