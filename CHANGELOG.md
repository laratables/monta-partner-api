# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.1] - 2026-12-02

### Fixed
- `PriceGroupsResource::update()` now uses `PUT /price-groups/{id}` (was `PATCH`)
- `PriceGroupsResource::apply()` now uses `PUT /price-groups/{id}/apply` (was `POST`)

### Added
- `PriceGroupsResource::setDefault()` → `PUT /price-groups/{id}/default`
- `TeamMemberProfilesResource::updateMembers()` → `POST /team-member-profiles/{id}/members` to add or remove members (`action`, `team_member_ids`)
- Technical documentation: `docs/Monta-API-Technical-Documentation.md` and `docs/Monta-API-Technical-Documentation-v1.4.docx`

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
