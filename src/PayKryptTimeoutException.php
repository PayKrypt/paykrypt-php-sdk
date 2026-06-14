<?php

declare(strict_types=1);

namespace PayKrypt;

class PayKryptTimeoutException extends PayKryptApiException
{
    public function __construct(string $message = 'Request timed out')
    {
        parent::__construct($message, 408, 'request_timeout');
    }
}
