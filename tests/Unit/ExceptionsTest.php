<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;
use Monta\PartnerApi\Tests\TestCase;

class ExceptionsTest extends TestCase
{
    // -------------------------------------------------------------------------
    // MontaAuthenticationException
    // -------------------------------------------------------------------------

    public function test_authentication_exception_has_default_message(): void
    {
        $e = new MontaAuthenticationException();

        $this->assertSame('Failed to authenticate with the Monta API.', $e->getMessage());
    }

    public function test_authentication_exception_accepts_custom_message(): void
    {
        $e = new MontaAuthenticationException('Custom auth error', 401);

        $this->assertSame('Custom auth error', $e->getMessage());
        $this->assertSame(401, $e->getCode());
    }

    // -------------------------------------------------------------------------
    // MontaApiException
    // -------------------------------------------------------------------------

    public function test_api_exception_derives_message_from_response_body(): void
    {
        $response = $this->fakeResponse(422, ['message' => 'Validation failed']);
        $e        = new MontaApiException($response);

        $this->assertSame('Validation failed', $e->getMessage());
        $this->assertSame(422, $e->getCode());
    }

    public function test_api_exception_falls_back_to_error_key(): void
    {
        $response = $this->fakeResponse(400, ['error' => 'bad_request']);
        $e        = new MontaApiException($response);

        $this->assertSame('bad_request', $e->getMessage());
    }

    public function test_api_exception_uses_generic_message_when_body_has_no_key(): void
    {
        $response = $this->fakeResponse(500, []);
        $e        = new MontaApiException($response);

        $this->assertSame('Monta API error.', $e->getMessage());
    }

    public function test_api_exception_custom_message_overrides_body(): void
    {
        $response = $this->fakeResponse(422, ['message' => 'from body']);
        $e        = new MontaApiException($response, 'custom override');

        $this->assertSame('custom override', $e->getMessage());
    }

    public function test_api_exception_exposes_response_and_status(): void
    {
        $response = $this->fakeResponse(404, ['message' => 'Not found']);
        $e        = new MontaApiException($response);

        $this->assertSame(404, $e->getStatusCode());
        $this->assertSame($response, $e->getResponse());
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed> $body
     */
    private function fakeResponse(int $status, array $body): Response
    {
        return new Response(
            new GuzzleResponse($status, ['Content-Type' => 'application/json'], json_encode($body))
        );
    }
}
