<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

use RuntimeException;

abstract class LlmException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
