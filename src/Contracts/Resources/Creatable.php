<?php

namespace Monta\PartnerApi\Contracts\Resources;

interface Creatable
{
    /**
     * Create a resource.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array;
}
