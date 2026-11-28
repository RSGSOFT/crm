<?php

declare(strict_types=1);

namespace App\Crm\Exceptions;

use RuntimeException;

/**
 * A ticket was asked for where none may exist: not a client chat, or no
 * message of the client among the chosen ones.
 */
final class TicketNeedsClientMessage extends RuntimeException {}
