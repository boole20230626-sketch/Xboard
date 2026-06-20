<?php

namespace App\Exceptions;

use Exception;

class ClientApiException extends Exception
{
    public function __construct(
        private readonly string $clientCode,
        string $message,
        private readonly int $httpStatus = 400,
        private readonly array $payload = []
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function clientCode(): string
    {
        return $this->clientCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
