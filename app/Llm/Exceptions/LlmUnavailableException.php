<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

/**
 * Rate limit, overload, server error or timeout: the same request may work later.
 */
final class LlmUnavailableException extends LlmException {}
