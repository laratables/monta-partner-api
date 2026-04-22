# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
