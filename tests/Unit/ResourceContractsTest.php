<?php

namespace Monta\PartnerApi\Tests\Unit;

use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Contracts\Resources\Creatable;
use Monta\PartnerApi\Contracts\Resources\CrudResource;
use Monta\PartnerApi\Contracts\Resources\Deletable;
use Monta\PartnerApi\Contracts\Resources\Findable;
use Monta\PartnerApi\Contracts\Resources\Listable;
use Monta\PartnerApi\Contracts\Resources\Updatable;
use Monta\PartnerApi\Http\Resources\ChargePointsResource;
use Monta\PartnerApi\Http\Resources\ChargesResource;
use Monta\PartnerApi\Http\Resources\PriceGroupsResource;
use Monta\PartnerApi\Http\Resources\SitesResource;
use Monta\PartnerApi\Http\Resources\TeamMemberProfilesResource;
use Monta\PartnerApi\Http\Resources\TeamMembersResource;
use Monta\PartnerApi\Http\Resources\TeamsResource;
use Monta\PartnerApi\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ResourceContractsTest extends TestCase
{
    private const ALL = [Listable::class, Findable::class, Creatable::class, Updatable::class, Deletable::class];

    /** @return array<string, array{class-string, list<class-string>}> */
    public static function resources(): array
    {
        return [
            'price groups'         => [PriceGroupsResource::class, self::ALL],
            'team member profiles' => [TeamMemberProfilesResource::class, self::ALL],
            'team members'         => [TeamMembersResource::class, self::ALL],
            'teams'                => [TeamsResource::class, self::ALL],
            'sites'                => [SitesResource::class, self::ALL],
            'charge points'        => [ChargePointsResource::class, [Listable::class, Findable::class, Updatable::class, Deletable::class]],
            'charges'              => [ChargesResource::class, [Listable::class, Findable::class]],
        ];
    }

    #[DataProvider('resources')]
    public function test_resource_implements_exactly_its_contracts(string $class, array $expected): void
    {
        $resource = app($class);

        foreach (self::ALL as $contract) {
            $this->assertSame(
                in_array($contract, $expected, true),
                $resource instanceof $contract,
                "{$class} / {$contract}",
            );
        }

        $this->assertSame(count($expected) === 5, $resource instanceof CrudResource);
    }

    // -------------------------------------------------------------------------
    // Empty response bodies
    // -------------------------------------------------------------------------

    public function test_empty_response_bodies_return_an_empty_array(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
            '*'                                                => Http::response(null, 204),
        ]);

        $this->assertSame([], app(ChargesResource::class)->stop(9));
        $this->assertSame([], app(PriceGroupsResource::class)->setDefault(5));
        $this->assertSame([], app(PriceGroupsResource::class)->apply(5, ['selectedSiteIds' => [1]]));
        $this->assertSame([], app(TeamMembersResource::class)->delete(5));
        $this->assertSame([], app(TeamMembersResource::class)->transferOwnership(5));
    }
}
