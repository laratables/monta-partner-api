<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\Findable;
use Monta\PartnerApi\Contracts\Resources\Listable;

/**
 * Resource class for the Charges API domain.
 */
class ChargesResource implements Listable, Findable
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List charges with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/charges', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single charge by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/charges/{$id}")->json() ?? [];
    }

    /**
     * Start a charge. This is never retried automatically, so a server error
     * can't start the same charge twice.
     *
     * Required: payingTeamId and chargePointId. Optional: userId, the driver
     * the charge is started on behalf of, and priceGroupId, which forces that
     * price group for this session instead of the normal pricing rules.
     *
     * @param  array<string, mixed> $payload  e.g. ['payingTeamId' => 10, 'chargePointId' => 123, 'userId' => 456]
     * @return array<string, mixed>
     */
    public function start(array $payload): array
    {
        return $this->client->post('/charges', $payload)->json() ?? [];
    }

    /**
     * Stop a charge by its charge ID (not the charge point ID).
     *
     * @return array<string, mixed>
     */
    public function stop(int|string $chargeId): array
    {
        return $this->client->get("/charges/{$chargeId}/stop")->json() ?? [];
    }

    /**
     * Withdraw an odometer reading recorded against a charge. Requires the
     * charge-odometer:delete scope. Only readings with source partner_api can be
     * withdrawn; any other source is rejected with a 403.
     *
     * @return array<string, mixed>
     */
    public function deleteOdometerReading(int|string $chargeId, int|string $readingId): array
    {
        return $this->client->delete("/charges/{$chargeId}/odometer-readings/{$readingId}")->json() ?? [];
    }
}
