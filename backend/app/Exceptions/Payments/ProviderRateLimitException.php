<?php

namespace App\Exceptions\Payments;

/** 429 Too Many Requests — back off and respect Retry-After. Do not retry immediately. */
class ProviderRateLimitException extends ProviderException
{
    public function __construct(string $message, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($message);
    }
}
