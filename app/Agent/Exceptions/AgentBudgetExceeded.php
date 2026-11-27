<?php

declare(strict_types=1);

namespace App\Agent\Exceptions;

use RuntimeException;

/**
 * The time allowed for one answer ran out before the model finished.
 */
final class AgentBudgetExceeded extends RuntimeException {}
