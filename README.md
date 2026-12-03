# laratables/monta-partner-api

A Laravel 11/12/13 SDK for the [Monta Partner API](https://docs.partner-api.monta.com).
Handles OAuth token exchange, automatic caching & refresh, and exposes a clean
fluent client for every HTTP verb.

---

## Installation

```bash
composer require laratables/monta-partner-api
```

The service provider and `Monta` facade are auto-discovered via Laravel's
package discovery. No manual registration needed.

Publish the config (optional):

```bash
php artisan vendor:publish --tag=monta-config
```

---

## Configuration

Add to your `.env`:

```env
MONTA_CLIENT_ID=your-client-id
MONTA_CLIENT_SECRET=your-client-secret

# Optional — these are the defaults:
MONTA_BASE_URL=https://partner-api.monta.com/api/v1
MONTA_API_VERSION=v1
MONTA_CACHE_STORE=             # any Laravel cache store; empty = app default
MONTA_HTTP_TIMEOUT=30
MONTA_HTTP_CONNECT_TIMEOUT=10
```

---

## Usage

### Dependency Injection (recommended)

```php
use Monta\PartnerApi\Contracts\MontaClientInterface;

class ChargeController extends Controller
{
    public function __construct(private MontaClientInterface $monta) {}

    public function index(): JsonResponse
    {
        $data = $this->monta->get('/charge-points', ['perPage' => 25])->json();
        return response()->json($data);
    }

    public function start(int $id): JsonResponse
    {
        $result = $this->monta->post('/charges', ['payingTeamId' => 10, 'chargePointId' => $id])->json();
        return response()->json($result);
    }
}
```

### Facade

```php
use Monta\PartnerApi\Facades\Monta;

$chargePoints = Monta::get('/charge-points', ['perPage' => 50])->json();
$charge       = Monta::post('/charges', ['payingTeamId' => 10, 'chargePointId' => 123])->json();
$updated      = Monta::patch('/charge-points/456', ['name' => 'Bay 1'])->json();
Monta::delete('/sites/789');
```

### Accessing any Monta API endpoint

The client works with any endpoint from the [Monta API docs](https://docs.partner-api.monta.com/reference)
— just pass the path and any parameters:

```php
// Charges — start with POST /charges, stop with GET /charges/{id}/stop
$charges = $this->monta->get('/charges', ['perPage' => 25, 'page' => 0])->json();
$charge  = $this->monta->post('/charges', ['payingTeamId' => 10, 'chargePointId' => 123])->json();
$this->monta->get("/charges/{$charge['id']}/stop");

// Teams
$teams = $this->monta->get('/teams')->json();
$team  = $this->monta->get('/teams/456')->json();

// Sites
$sites = $this->monta->get('/sites', ['teamId' => 456, 'perPage' => 50])->json();

// Map view (bounding box)
$map = $this->monta->get('/charge-points/map', [
    'topLatitude' => 53.81, 'bottomLatitude' => 53.78,
    'leftLongitude' => -1.57, 'rightLongitude' => -1.52,
    'centerLatitude' => 53.795, 'centerLongitude' => -1.545,
    'zoom' => 14, 'includeBusy' => true, 'includeAllOperators' => false,
])->json();

// Any other endpoint — same pattern. Check the path, verb and body in Monta's docs first.
$this->monta->patch('/charge-points/456', ['name' => 'Bay 1']);
```

### Ad-hoc routes the package doesn't wrap

Any Monta route can be called directly, even with no resource class for it. The
client still handles the token, version header, 401 refresh and GET retries.

```php
// Routes referenced in Monta's docs that have no resource method yet
$profiles = $this->monta->get('/onboarding-profiles')->json();
$settings = $this->monta->get('/operator-team-settings')->json();
$this->monta->patch('/teams/456/operator-team', [/* see Monta's docs */]);

// Illustrative only: check the exact path and body in Monta's docs first
$webhook = $this->monta->post('/webhooks', [
    'url'    => 'https://yourapp.com/webhooks/monta',
    'events' => ['charge.started', 'charge.stopped'],
])->json();
$this->monta->delete("/webhooks/{$webhook['id']}");
```

Writes (`post`, `patch`, `put`, `delete`) are never retried automatically, so check
the state before repeating one that failed with a 5xx.

### Working with responses

Every method returns a standard Laravel `Illuminate\Http\Client\Response` object:

```php
$response = $this->monta->get('/charges');

$response->json();            // full decoded array
$response->json('data');      // single key from the response
$response->json('data.0.id'); // nested key using dot notation
$response->collect('data');   // returns a Laravel Collection
$response->status();          // HTTP status code e.g. 200
$response->successful();      // true if 2xx
```

### Domain resource classes

Typed resource classes wrap the most common flows. They resolve from the
container automatically. Type-hint them wherever you need them:

| Class | Endpoints |
|---|---|
| `ChargePointsResource` | `list`, `find`, `update`, `delete` on `/charge-points`, `map` (`GET /charge-points/map`) |
| `ChargesResource` | `list`, `find`, `start` (`POST /charges`), `stop` (`GET /charges/{id}/stop`), `deleteOdometerReading` |
| `PriceGroupsResource` | `list`, `find`, `create` (`POST`), `update` (`PUT`), `delete`, `apply` (`PUT /price-groups/{id}/apply`), `setDefault` (`PUT /price-groups/{id}/default`) |
| `TeamMemberProfilesResource` | `list`, `find`, `create`, `update` (`PATCH`), `delete`, `updateMembers` (`POST /team-member-profiles/{id}/members`, add/remove members) on `/team-member-profiles` |
| `TeamsResource` | `list`, `find`, `create`, `update` (`PATCH`), `delete` on `/teams` |
| `SitesResource` | `list`, `find`, `create`, `update` (`PATCH`), `delete` on `/sites` |
| `TeamMembersResource` | `list`, `find`, `create`, `update`, `delete`, `accept`, `resendInvite`, `bulkInvite`, `transferOwnership`, `reject` on `/team-members`, `spending` (`GET /teams/{teamId}/member-spending`) |

#### Resource contracts

Each resource implements small interfaces from `Monta\PartnerApi\Contracts\Resources`
for the basic operations it supports. Resource-specific methods (`apply`, `start`,
`accept`, …) are not part of any contract.

| Contract | Method |
|---|---|
| `Listable` | `list(array $filters = []): array` |
| `Findable` | `find(int\|string $id): array` |
| `Creatable` | `create(array $data): array` |
| `Updatable` | `update(int\|string $id, array $data): array` |
| `Deletable` | `delete(int\|string $id): array` |
| `CrudResource` | all five |

Teams, Sites, PriceGroups, TeamMemberProfiles and TeamMembers implement `CrudResource`.
ChargePoints implements `Listable`, `Findable`, `Updatable` and `Deletable`. Charges
implements `Listable` and `Findable`.

Every resource method returns an array. When Monta replies with no body (e.g. a 204),
you get `[]`.

#### Example: pricing and members

```php
use Monta\PartnerApi\Http\Resources\PriceGroupsResource;
use Monta\PartnerApi\Http\Resources\TeamsResource;
use Monta\PartnerApi\Http\Resources\TeamMemberProfilesResource;
use Monta\PartnerApi\Http\Resources\TeamMembersResource;

// 0. Create the team. name, contactEmail, type and address (countryId) are required.
$team = $teams->create([
    'name'         => 'Acme Car Park',
    'contactEmail' => 'ops@acme.test',
    'type'         => 'professional',
    'address'      => ['countryId' => 1],
]);

// 1. Create a price group. The kWh rate is set on the group itself
//    (masterPrice + type of 'public' or 'member'). No separate tariff step is needed.
//    Required: name, type, masterPrice. Optional: teamId, fees.
$group = $priceGroups->create([
    'name'        => 'Members rate',
    'type'        => 'member',
    'masterPrice' => [/* see Monta docs for the price shape */],
    'teamId'      => 123, // optional
]);

// 2. Apply it to charge points, sites or team members
$priceGroups->apply($group['id'], [
    'selectedChargePointIds' => [101, 102],
    'selectedSiteIds'        => [55],
    'teamId'                 => 123, // apply to the team's members
]);

// 3. Create a member profile, then invite members by email.
//    teamId goes in the body. No need to create the user first.
$profile = $profiles->create([
    'teamId'                      => 123,
    'name'                        => 'Staff',
    'description'                 => 'Staff charging',
    'role'                        => 'user',
    'teamWalletChargePaymentType' => 'team',
    'canPayForChargesCountryIds'  => [1],
    'priceGroupId'                => $group['id'], // optional: defaults to the team's default price group
]);
$members->create([
    'teamId'              => 123,
    'role'                => 'user',                // required
    'email'               => 'driver@example.com',  // or userId, or phone (only one)
    'teamMemberProfileId' => $profile['id'],
    'notifyUser'          => true,                  // defaults to false: no invite is sent
]);

// Public drivers don't need adding to the team at all.
```

#### Example: charges

```php
use Monta\PartnerApi\Http\Resources\ChargesResource;

$charge = $charges->start([
    'payingTeamId'  => 10,   // required
    'chargePointId' => 123,  // required
    'userId'        => 456,  // optional: the driver the charge is for
    'priceGroupId'  => 790,  // optional: force a price group for this session
]);
$charges->stop($charge['id']); // charge ID, not charge point ID
```

---

## Error Handling

```php
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;

try {
    $result = $this->monta->post('/charges', $payload)->json();
} catch (MontaAuthenticationException $e) {
    // Bad credentials, or the API still returned 401 after the package
    // refreshed the token and resent the request once
    Log::critical('Monta auth failed', ['error' => $e->getMessage()]);
} catch (MontaApiException $e) {
    // Any other non-2xx response
    Log::error('Monta API error', [
        'status' => $e->getStatusCode(),
        'body'   => $e->getResponse()->json(),
    ]);
}
```

---

## Token Caching

Access tokens are cached in the Laravel cache store defined by `MONTA_CACHE_STORE`.
They are proactively refreshed 30 seconds before expiry to avoid clock-skew issues.
On a 401 the package clears the cached token, fetches a new one and resends the
request **once**. When several workers need a new token at the same moment, a cache
lock makes sure only one fetches it and the others reuse it (on cache stores that support
locks). This is safe for every verb, because Monta rejects a 401 before
doing anything. If the retry is also a 401, `MontaAuthenticationException` is thrown.

---

## Retries

Only `GET` requests are retried, using `http.retry` in the config. A GET is retried on
5xx responses, on 429 (waiting for `Retry-After`, capped at 5 seconds) and on connection
errors. `POST`, `PATCH`, `PUT` and `DELETE` are never retried automatically.
Retrying a `POST /charges` after a server error could otherwise start the same
charge twice.

---

## Testing

### Running the test suite

```bash
composer test
# or directly:
./vendor/bin/phpunit
```

### Mocking in your application tests

Because everything is bound against `MontaClientInterface`, swapping in a mock
is straightforward:

```php
use Monta\PartnerApi\Contracts\MontaClientInterface;

// Using Laravel's built-in mock helper (Mockery under the hood):
$this->mock(MontaClientInterface::class, function ($mock) {
    $mock->shouldReceive('get')
         ->with('/charge-points', \Mockery::any())
         ->andReturn(new \Illuminate\Http\Client\Response(
             new \GuzzleHttp\Psr7\Response(200, [], json_encode(['data' => []]))
         ));
});

// Or use Http::fake() to intercept at the HTTP layer:
Http::fake([
    'https://partner-api.monta.com/api/v1/auth/token'    => Http::response(['accessToken' => 'tok', 'expiresIn' => 3600]),
    'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['data' => []]),
]);
```

---

## Package Structure

```
src/
├── Contracts/
│   ├── MontaClientInterface.php      Type-hint this in your code
│   └── Resources/                    Listable, Findable, Creatable, Updatable, Deletable, CrudResource
├── Exceptions/
│   ├── MontaApiException.php         Non-2xx API responses
│   └── MontaAuthenticationException.php  Auth / token failures
├── Facades/
│   └── Monta.php                     Monta:: facade
├── Http/
│   ├── MontaClient.php               Core client (auth + all verbs)
│   └── Resources/
│       ├── ChargePointsResource.php
│       ├── ChargesResource.php
│       ├── PriceGroupsResource.php
│       ├── SitesResource.php
│       ├── TeamMemberProfilesResource.php
│       ├── TeamMembersResource.php
│       └── TeamsResource.php
├── Support/
│   └── MontaToken.php                Token value object with expiry
└── MontaServiceProvider.php          Auto-discovered service provider

config/
└── monta.php

tests/
├── TestCase.php                      Orchestra Testbench base
├── Unit/
│   ├── MontaTokenTest.php            Token parsing & expiry logic
│   ├── ExceptionsTest.php            Exception message / code derivation
│   ├── MontaClientAuthTest.php       Token fetch, caching, refresh
│   ├── MontaClientHttpTest.php       HTTP verbs, headers, error handling
│   ├── *ResourceTest.php             Resource method → client delegation
│   └── ResourceContractsTest.php     Contracts per resource, empty-body handling
└── Feature/
    ├── AuthenticationFlowTest.php    Full auth + API call flows
    └── ServiceProviderTest.php       DI bindings, singleton, facade, config
```
