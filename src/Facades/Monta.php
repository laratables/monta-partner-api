<?php

namespace Monta\PartnerApi\Facades;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Facade;
use Monta\PartnerApi\Contracts\MontaClientInterface;

/**
 * @method static Response get(string $endpoint, array $query = [])
 * @method static Response post(string $endpoint, array $data = [])
 * @method static Response patch(string $endpoint, array $data = [])
 * @method static Response put(string $endpoint, array $data = [])
 * @method static Response delete(string $endpoint, array $data = [])
 * @method static string   getAccessToken()
 * @method static string   refreshToken()
 *
 * @see \Monta\PartnerApi\Http\MontaClient
 */
class Monta extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MontaClientInterface::class;
    }
}
