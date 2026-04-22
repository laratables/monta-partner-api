<?php

namespace Monta\PartnerApi\Exceptions;

use RuntimeException;

class MontaAuthenticationException extends RuntimeException
{
    public function __construct(
        string $message = 'Failed to authenticate with the Monta API.',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
