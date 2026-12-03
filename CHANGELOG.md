# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.1.2] - 2026-12-03

### Fixed
- The default `MONTA_CACHE_STORE` no longer throws `Cache store [default] is not defined`. An empty value or `default` now uses the application's default cache store

### Changed
- Technical documentation v1.7: `monta.cache.store` default updated

## [2.1.1] - 2026-12-02

### Changed
- `ChargesResource::start()` documents the optional `priceGroupId`, which forces a price group for that charging session
- Technical documentation v1.6: pricing behaviour confirmed by Monta. Members pay their member price on the team's own charge points, everyone else pays the public price, and default price groups are applied in advance to new charge points and members rather than used as a fallback

## [2.1.0] - 2026-12-02

### Added
- Resource contracts in `Monta\PartnerApi\Contracts\Resources`: `Listable`, `Findable`, `Creatable`, `Updatable`, `Deletable`, and `CrudResource` (all five). Each resource implements the ones it supports
- `SitesResource`: `list()`, `find()`, `create()`, `update()` (`PATCH /sites/{siteId}`) and `delete()` on `/sites`
- `TeamsResource`: `list()`, `find()`, `create()`, `update()` (`PATCH /teams/{id}`) and `delete()` on `/teams`
- `ChargePointsResource::delete()` → `DELETE /charge-points/{chargePointId}`
- `ChargePointsResource::map()` → `GET /charge-points/map` (bounding box, zoom, `includeBusy`, `includeAllOperators`)
- `ChargesResource::deleteOdometerReading()` → `DELETE /charges/{chargeId}/odometer-readings/{readingId}`
- `TeamMembersResource::accept()` → `POST /team-members/{id}/accept`
- `TeamMembersResource::resendInvite()` → `POST /team-members/{id}/resend-invite`
- `TeamMembersResource::bulkInvite()` → `POST /team-members/bulk` (up to 50 members; failures are reported per member in the response, not thrown)
- `TeamMembersResource::transferOwnership()` → `PATCH /team-members/{id}/transfer-ownership`
- `TeamMembersResource::reject()` → `POST /team-members/{id}/reject`
- `TeamMembersResource::spending()` → `GET /teams/{teamId}/member-spending` (each accepted member's spend caps and usage this period)

### Changed
- On a 401, the client now refreshes the token and resends the request once, instead of throwing straight away. `MontaAuthenticationException` is only thrown if the retry also returns 401
- Resource methods return `[]` instead of `null` (or a `TypeError`) when Monta sends an empty body
- GET requests are now also retried on 429 (waiting for `Retry-After`, capped at 5 seconds) and on connection errors, as well as 5xx. Writes are still never retried
- Fetching a new token is guarded by a cache lock, so concurrent workers don't all request one at once. It falls back to an unlocked fetch on stores without lock support
- **Possibly breaking:** `delete()` methods return `array` (`[]` for an empty body) instead of `?array`. Code that checks for `null` must check for an empty array instead
- README: the examples use confirmed routes, and a new section shows how to call routes the package doesn't wrap

### Fixed
- `composer.json` author no longer uses placeholder details

## [2.0.1] - 2026-12-02

### Fixed
- `PriceGroupsResource::update()` now uses `PUT /price-groups/{id}` (was `PATCH`)
- `PriceGroupsResource::apply()` now uses `PUT /price-groups/{id}/apply` (was `POST`)

### Added
- `PriceGroupsResource::setDefault()` → `PUT /price-groups/{id}/default`
- `TeamMemberProfilesResource::updateMembers()` → `POST /team-member-profiles/{id}/members` to add or remove members (`action`, `team_member_ids`)
- Technical documentation: `docs/Monta-API-Technical-Documentation.md`

### Changed
- Docblocks and README now list the required and optional fields from Monta's docs for creating a price group, creating a member profile, inviting a team member (`role`, one of `email`/`userId`/`phone`, `notifyUser`) and starting a charge (`payingTeamId`, `chargePointId`, `userId`)
- `apply()` documents `teamId` for applying a price group to team members
- Pagination examples use `perPage` and a zero-based `page` (was `pageSize`)

## [2.0.0] - 2026-12-01

### Changed
- **BREAKING:** Default base URL is now `https://partner-api.monta.com/api/v1` (was `https://api.monta.com`)
- **BREAKING:** Default API version is now `v1`, sent as the `Monta-Version` header. The date-based versions are being retired
- Only `GET` requests are retried on 5xx. Writes are never retried, so a server error can't start the same charge twice
- Exhausted retries now raise `MontaApiException` instead of a raw `RequestException`

### Added
- `ChargesResource`: `start()` (`POST /charges`) and `stop()` (`GET /charges/{id}/stop`)
- `PriceGroupsResource`: create with `masterPrice` and `type`, and `apply()` with `selectedChargePointIds` / `selectedSiteIds`
- `TeamMemberProfilesResource` (`/team-member-profiles`) and `TeamMembersResource` (`/team-members`), with `teamId` in the body

### Removed
- **BREAKING:** `ChargePointsResource::startCharge()` and `stopCharge()`, which called non-existent endpoints. Use `ChargesResource` instead

## [1.0.0] - 2026-04-22

### Added
- Initial release
- `MontaClient` — core HTTP client with automatic token authentication and caching
- `MontaToken` — value object for access token storage and expiry management
- `MontaClientInterface` — contract for type-hinting and mocking in consuming applications
- `MontaServiceProvider` — Laravel service provider with auto-discovery support for Laravel 11 12 and 13
- `Monta` facade for static access to the client
- `ChargePointsResource` — example domain resource class demonstrating the recommended usage pattern
- `MontaApiException` — exception for non-2xx API responses, exposes status code and response body
- `MontaAuthenticationException` — exception for authentication and token failures
- Automatic token refresh with configurable buffer window before expiry
- Token caching using any configured Laravel cache store
- Automatic cache eviction and re-authentication on 401 responses
- Support for `GET`, `POST`, `PATCH`, `PUT`, and `DELETE` HTTP verbs
- Configurable HTTP timeout, connect timeout, and retry settings
- `monta-version` header sent on all requests
- 57 PHPUnit tests covering unit and feature scenarios
- Full README with installation, usage, error handling, and testing documentation
