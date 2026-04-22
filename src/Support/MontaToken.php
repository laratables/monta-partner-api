<?php

namespace Monta\PartnerApi\Support;

use Carbon\Carbon;

final class MontaToken
{
    public function __construct(
        public readonly string $accessToken,
        public readonly Carbon $expiresAt,
    ) {}

    /**
     * Build a token from the raw /auth/token response payload.
     *
     * Handles both camelCase (accessToken / expiresIn) and snake_case
     * (access_token / expires_in) key variants.
     *
     * @param  array<string, mixed> $data
     */
    public static function fromResponse(array $data): self
    {
        $expiresIn = $data['expiresIn'] ?? $data['expires_in'] ?? 3600;

        return new self(
            accessToken: $data['accessToken'] ?? $data['access_token'],
            expiresAt:   Carbon::now()->addSeconds((int) $expiresIn),
        );
    }

    /**
     * Returns true if the token is expired (or will be within $bufferSeconds).
     */
    public function isExpired(int $bufferSeconds = 30): bool
    {
        return Carbon::now()->addSeconds($bufferSeconds)->gte($this->expiresAt);
    }
}
