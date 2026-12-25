<?php

namespace FlareWeber\Stripe;

class StripeApiException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status, public readonly string $stripeCode = '')
    {
        parent::__construct($message);
    }

    /** A restricted key was used for something it may not do. */
    public function isPermissionError(): bool
    {
        return $this->status === 403 || $this->status === 401;
    }
}
