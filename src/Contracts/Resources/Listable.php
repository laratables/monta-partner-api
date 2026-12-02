<?php

namespace Monta\PartnerApi\Contracts\Resources;

interface Listable
{
    /**
     * List resources with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array;
}
