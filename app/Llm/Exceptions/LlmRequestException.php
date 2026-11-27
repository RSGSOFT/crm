<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

/**
 * The provider refused the request itself (bad request, bad key, unknown model).
 */
final class LlmRequestException extends LlmException {}
