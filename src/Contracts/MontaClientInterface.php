<?php

namespace Monta\PartnerApi\Contracts;

use Illuminate\Http\Client\Response;

interface MontaClientInterface
{
    /**
     * Issue a GET request to the Monta API.
     *
     * @param  string               $endpoint  e.g. '/charge-points'
     * @param  array<string, mixed> $query
     */
    public function get(string $endpoint, array $query = []): Response;

    /**
     * Issue a POST request to the Monta API.
     *
     * @param  string               $endpoint
     * @param  array<string, mixed> $data
     */
    public function post(string $endpoint, array $data = []): Response;

    /**
     * Issue a PATCH request to the Monta API.
     *
     * @param  string               $endpoint
     * @param  array<string, mixed> $data
     */
    public function patch(string $endpoint, array $data = []): Response;

    /**
     * Issue a PUT request to the Monta API.
     *
     * @param  string               $endpoint
     * @param  array<string, mixed> $data
     */
    public function put(string $endpoint, array $data = []): Response;

    /**
     * Issue a DELETE request to the Monta API.
     *
     * @param  string               $endpoint
     * @param  array<string, mixed> $data
     */
    public function delete(string $endpoint, array $data = []): Response;

    /**
     * Force-refresh the cached access token and return it.
     */
    public function refreshToken(): string;

    /**
     * Return the current access token, fetching one from the API if the cache is empty or stale.
     */
    public function getAccessToken(): string;
}
