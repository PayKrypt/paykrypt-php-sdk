<?php

declare(strict_types=1);

namespace PayKrypt;

class PayKryptApiException extends PayKryptException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly ?string $errorCode = null,
        private readonly ?string $type = null,
        private readonly ?string $param = null,
        private readonly ?string $docUrl = null,
        private readonly mixed $response = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getStatus(): int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getParam(): ?string
    {
        return $this->param;
    }

    public function getDocUrl(): ?string
    {
        return $this->docUrl;
    }

    public function getResponse(): mixed
    {
        return $this->response;
    }
}
