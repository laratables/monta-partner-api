<?php

namespace Monta\PartnerApi\Contracts\Resources;

interface Updatable
{
    /**
     * Update a resource.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array;
}
