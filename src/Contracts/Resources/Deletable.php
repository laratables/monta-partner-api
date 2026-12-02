<?php

namespace Monta\PartnerApi\Contracts\Resources;

interface Deletable
{
    /**
     * Delete a resource. Returns an empty array when the API sends no body.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array;
}
