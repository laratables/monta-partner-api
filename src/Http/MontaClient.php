<?php

namespace Monta\PartnerApi\Http;

use Illuminate\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;
use Monta\PartnerApi\Support\MontaToken;

class MontaClient implements MontaClientInterface
{
    private readonly string $baseUrl;
    private readonly string $version;
    private readonly string $clientId;
    private readonly string $clientSecret;
    private readonly int    $ttlBuffer;
    private readonly string $cacheKey;
    private readonly int    $timeout;
    private readonly int    $connectTimeout;
    private readonly int    $retryTimes;
    private readonly int    $retrySleep;

    /**
     * @param  array<string, mixed> $config  The full 'monta' config array.
     */
    public function __construct(private readonly Cache $cache, array $config)
    {
        $this->baseUrl        = rtrim($config['base_url']    ?? 'https://partner-api.monta.com/api/v1', '/');
        $this->version        = $config['version']           ?? 'v1';
        $this->clientId       = $config['client_id']         ?? '';
        $this->clientSecret   = $config['client_secret']     ?? '';
        $this->ttlBuffer      = (int) ($config['cache']['ttl_buffer_seconds'] ?? 30);
        $this->cacheKey       = $config['cache']['key']      ?? 'monta_access_token';
        $this->timeout        = (int) ($config['http']['timeout']         ?? 30);
        $this->connectTimeout = (int) ($config['http']['connect_timeout'] ?? 10);
        $this->retryTimes     = (int) ($config['http']['retry']['times']  ?? 2);
        $this->retrySleep     = (int) ($config['http']['retry']['sleep']  ?? 100);
    }

    // -------------------------------------------------------------------------
    // MontaClientInterface — HTTP verbs
    // -------------------------------------------------------------------------

    public function get(string $endpoint, array $query = []): Response
    {
        return $this->handleResponse(
            $this->authorizedRequest(retry: true)->get($this->url($endpoint), $query)
        );
    }

    public function post(string $endpoint, array $data = []): Response
    {
        return $this->handleResponse(
            $this->authorizedRequest()->post($this->url($endpoint), $data)
        );
    }

    public function patch(string $endpoint, array $data = []): Response
    {
        return $this->handleResponse(
            $this->authorizedRequest()->patch($this->url($endpoint), $data)
        );
    }

    public function put(string $endpoint, array $data = []): Response
    {
        return $this->handleResponse(
            $this->authorizedRequest()->put($this->url($endpoint), $data)
        );
    }

    public function delete(string $endpoint, array $data = []): Response
    {
        return $this->handleResponse(
            $this->authorizedRequest()->delete($this->url($endpoint), $data)
        );
    }

    // -------------------------------------------------------------------------
    // Token management
    // -------------------------------------------------------------------------

    public function getAccessToken(): string
    {
        /** @var MontaToken|null $cached */
        $cached = $this->cache->get($this->cacheKey);

        if ($cached instanceof MontaToken && ! $cached->isExpired($this->ttlBuffer)) {
            return $cached->accessToken;
        }

        return $this->refreshToken();
    }

    public function refreshToken(): string
    {
        $response = Http::timeout(15)
            ->withHeader('Monta-Version', $this->version)
            ->post($this->baseUrl . '/auth/token', [
                'clientId'     => $this->clientId,
                'clientSecret' => $this->clientSecret,
            ]);

        if (! $response->successful()) {
            throw new MontaAuthenticationException(
                sprintf(
                    'Monta token request failed (HTTP %d): %s',
                    $response->status(),
                    $response->body(),
                )
            );
        }

        $token = MontaToken::fromResponse($response->json());

        $ttlSeconds = max(1, $token->expiresAt->diffInSeconds(now()) - $this->ttlBuffer);
        $this->cache->put($this->cacheKey, $token, $ttlSeconds);

        return $token->accessToken;
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    /**
     * Only safe (idempotent) requests should be retried — retrying a POST after
     * a server error could, for example, start the same charge twice.
     */
    private function authorizedRequest(bool $retry = false): PendingRequest
    {
        $request = Http::withToken($this->getAccessToken())
            ->withHeader('Monta-Version', $this->version)
            ->withHeader('Accept', 'application/json')
            ->contentType('application/json')
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);

        if (! $retry) {
            return $request;
        }

        return $request->retry(
            $this->retryTimes,
            $this->retrySleep,
            fn (\Exception $e) => $e instanceof RequestException && $e->response->status() >= 500,
            throw: false,
        );
    }

    private function url(string $endpoint): string
    {
        return $this->baseUrl . '/' . ltrim($endpoint, '/');
    }

    private function handleResponse(Response $response): Response
    {
        if ($response->failed()) {
            if ($response->status() === 401) {
                $this->cache->forget($this->cacheKey);
                throw new MontaAuthenticationException(
                    'Monta API returned 401. Cached token has been cleared — retry the request.'
                );
            }

            throw new MontaApiException($response);
        }

        return $response;
    }
}
