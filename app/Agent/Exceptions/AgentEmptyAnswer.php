<?php

declare(strict_types=1);

namespace App\Agent\Exceptions;

use RuntimeException;

/**
 * The model finished without any text to send (for example, the output limit was spent before the answer).
 */
final class AgentEmptyAnswer extends RuntimeException {}
