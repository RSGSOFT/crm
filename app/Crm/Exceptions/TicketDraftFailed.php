<?php

declare(strict_types=1);

namespace App\Crm\Exceptions;

use RuntimeException;

/**
 * The model answered, but not with a usable title for a ticket.
 */
final class TicketDraftFailed extends RuntimeException {}
