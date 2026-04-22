<?php

namespace Monta\PartnerApi\Tests\Unit;

use Carbon\Carbon;
use Monta\PartnerApi\Support\MontaToken;
use Monta\PartnerApi\Tests\TestCase;

class MontaTokenTest extends TestCase
{
    public function test_it_builds_from_camel_case_response(): void
    {
        $token = MontaToken::fromResponse([
            'accessToken' => 'abc123',
            'expiresIn'   => 3600,
        ]);

        $this->assertSame('abc123', $token->accessToken);
        $this->assertInstanceOf(Carbon::class, $token->expiresAt);
        $this->assertEqualsWithDelta(3600, Carbon::now()->diffInSeconds($token->expiresAt), 5);
    }

    public function test_it_builds_from_snake_case_response(): void
    {
        $token = MontaToken::fromResponse([
            'access_token' => 'xyz789',
            'expires_in'   => 1800,
        ]);

        $this->assertSame('xyz789', $token->accessToken);
        $this->assertEqualsWithDelta(1800, Carbon::now()->diffInSeconds($token->expiresAt), 5);
    }

    public function test_it_defaults_expires_in_to_3600_when_missing(): void
    {
        $token = MontaToken::fromResponse(['accessToken' => 'tok']);

        $this->assertEqualsWithDelta(3600, Carbon::now()->diffInSeconds($token->expiresAt), 5);
    }

    public function test_is_not_expired_for_fresh_token(): void
    {
        $token = MontaToken::fromResponse(['accessToken' => 'tok', 'expiresIn' => 3600]);

        $this->assertFalse($token->isExpired());
    }

    public function test_is_expired_for_past_token(): void
    {
        $token = new MontaToken('tok', Carbon::now()->subSecond());

        $this->assertTrue($token->isExpired());
    }

    public function test_is_expired_when_within_buffer(): void
    {
        // Token expires in 20 seconds; buffer is 30 → should be considered expired
        $token = new MontaToken('tok', Carbon::now()->addSeconds(20));

        $this->assertTrue($token->isExpired(bufferSeconds: 30));
    }

    public function test_is_not_expired_when_outside_buffer(): void
    {
        // Token expires in 60 seconds; buffer is 30 → still valid
        $token = new MontaToken('tok', Carbon::now()->addSeconds(60));

        $this->assertFalse($token->isExpired(bufferSeconds: 30));
    }
}
