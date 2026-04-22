<?php

namespace Monta\PartnerApi\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class MontaApiException extends RuntimeException
{
    public function __construct(
        private readonly Response $response,
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        $body    = $response->json() ?? [];
        $derived = $message ?: ($body['message'] ?? $body['error'] ?? 'Monta API error.');

        parent::__construct($derived, $code ?: $response->status(), $previous);
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public function getStatusCode(): int
    {
        return $this->response->status();
    }
}
