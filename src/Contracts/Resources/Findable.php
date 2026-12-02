<?php

namespace Monta\PartnerApi\Contracts\Resources;

interface Findable
{
    /**
     * Retrieve a single resource by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array;
}
