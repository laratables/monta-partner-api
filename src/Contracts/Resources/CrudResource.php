<?php

namespace Monta\PartnerApi\Contracts\Resources;

/**
 * A resource that supports all five basic operations. Resource-specific
 * methods (e.g. apply, start, accept) are not part of any contract.
 */
interface CrudResource extends Listable, Findable, Creatable, Updatable, Deletable
{
}
