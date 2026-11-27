<?php

declare(strict_types=1);

namespace App\Llm;

use App\Llm\Data\LlmRequest;
use App\Llm\Data\LlmResponse;
use App\Llm\Exceptions\LlmRequestException;
use App\Llm\Exceptions\LlmUnavailableException;

interface LlmDriver
{
    /**
     * @throws LlmUnavailableException the provider is overloaded, rate limited or timed out; try again later
     * @throws LlmRequestException the request itself was refused; retrying will not help
     */
    public function chat(LlmRequest $request): LlmResponse;
}
