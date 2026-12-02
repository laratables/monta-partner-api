# Monta Partner API — Technical Documentation

*EV Charging Integration — Internal Reference*

| Item | Detail |
|---|---|
| **Version** | 1.4 (aligned with `laratables/monta-partner-api` v2.0.0) |
| **Date** | 2 December 2026 |
| **Audience** | Internal technical staff only |
| **API version** | v1 |

> **Internal document.** It contains integration details and must not be shared externally.

---

## Contents

1. [Overview](#1-overview)
2. [Authentication](#2-authentication)
3. [Key Concepts](#3-key-concepts)
4. [Expected Pricing Behaviour](#4-expected-pricing-behaviour)
5. [Use Case: Public vs Staff Tariffs](#5-use-case-public-vs-staff-tariffs)
6. [Step-by-Step Setup Flow](#6-step-by-step-setup-flow)
7. [Managing Members After Setup](#7-managing-members-after-setup)
8. [Starting and Stopping Charges](#8-starting-and-stopping-charges)
9. [Route Reference](#9-route-reference)
10. [Laravel Package Usage](#10-laravel-package-usage)
11. [Multiple Car Parks](#11-multiple-car-parks)
12. [Operational Notes](#12-operational-notes)
13. [Open Questions](#13-open-questions)
14. [Change History](#14-change-history)

---

## 1. Overview

This document describes how we integrate with the Monta Partner API to manage charge points, price groups (tariffs), team member profiles, team members and charges. It covers:

- authentication and token handling
- the key Monta concepts and how they relate
- the end-to-end setup flow for tiered pricing (public vs staff rates)
- every route we use, with request bodies and status
- how to do all of this with our Laravel package, `laratables/monta-partner-api`

### Base URL and version header

| Setting | Value |
|---|---|
| Base URL | `https://partner-api.monta.com/api/v1` |
| Version header | `Monta-Version: v1` (optional, as v1 is the default) |
| Content type | `application/json` |

The older date-based version values (for example `v2024-01-18`) are being retired. Do not use them.

### Status labels

Each route in this document carries one of these labels:

| Label | Meaning |
|---|---|
| **Confirmed** | Confirmed by Monta, or taken from Monta's own documentation pages, including the request body. |
| **Confirm fields** | The route exists, but its request body has not been checked against Monta's docs. |
| **Assumed** | Our working assumption. Not yet checked. See [section 13](#13-open-questions). |

---

## 2. Authentication

The API uses a client-credentials flow. Exchange a `clientId` and `clientSecret` for a short-lived access token, then send it as a Bearer token on every request.

### 2.1 Obtaining an access token

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/auth/token` | Exchange credentials for an access token | **Confirmed** |

```http
POST https://partner-api.monta.com/api/v1/auth/token
Content-Type: application/json
Monta-Version: v1

{
  "clientId": "your-client-id",
  "clientSecret": "your-client-secret"
}
```

The response contains the access token and its lifetime in seconds. The package expects `accessToken` and `expiresIn`, and also accepts `access_token` and `expires_in`. The exact response shape hasn't been checked against Monta's docs (Q12):

```json
{
  "accessToken": "eyJhbGciOi...",
  "expiresIn": 3600
}
```

Send the token on every subsequent call:

```http
Authorization: Bearer YOUR_ACCESS_TOKEN
Monta-Version: v1
Accept: application/json
```

### 2.2 Token caching (package behaviour)

The Laravel package handles tokens for you:

- The token is cached in the Laravel cache store set by `MONTA_CACHE_STORE`.
- It is refreshed **30 seconds before expiry** (`cache.ttl_buffer_seconds`) to avoid clock-skew races.
- A **401** from any endpoint clears the cached token and throws `MontaAuthenticationException`. The package does **not** retry the call. The next request fetches a fresh token automatically.
- The token response is parsed in both camelCase (`accessToken`/`expiresIn`) and snake_case (`access_token`/`expires_in`). If no expiry is returned, it defaults to 3600 seconds.

### 2.3 Getting credentials

1. Sign in to **Monta Hub** as an Operator Admin.
2. Go to **Account Settings → Integrations → Partner API**.
3. Create credentials. Each set of credentials has its own permission scopes and optional team restrictions.

Scopes we need:

| Scope | Needed for |
|---|---|
| `team-members:read` | Listing and retrieving team members and member profiles |
| `team-members:write` | Creating, updating and deleting team members and member profiles |
| Charge, charge point and price group scopes | The routes in sections 6 and 8. Check the exact scope names in Monta Hub. |

> **Server-to-server only.** `clientId` and `clientSecret` must never reach a browser or mobile app. All calls must come from the backend.

---

## 3. Key Concepts

| Concept | Description |
|---|---|
| **Team** | The organisational unit that owns charge points, price groups, member profiles and members. |
| **Charge Point** | A physical charging unit. Belongs to a team and can be grouped into a site. |
| **Site** | A physical location, such as a car park. A price group can be applied to a whole site. |
| **Price Group** | Monta's tariff. The kWh rate is set on the price group itself (`masterPrice`) and its `type` is `public` or `member`. There is **no separate tariff step**. |
| **Default Price Group** | The team's fallback price group, set with `PUT /price-groups/{id}/default`. |
| **Team Member Profile** | Monta's "member group". A template of settings (role, permissions, wallet rules and an optional `priceGroupId`) that applies to every member on the profile. If no `priceGroupId` is given, the team's default price group applies. |
| **Team Member** | A person invited into a team by email, user ID **or** phone, with a `role` and an optional `teamMemberProfileId`. |
| **Public driver** | Anyone charging who is not a team member. Public drivers do **not** need adding to the team. |
| **Charge** | A single charging session, started and stopped by its charge ID. |

### How the concepts relate

```
Team
 ├── Sites
 │    └── Charge Points ◄──── Price Group (public)  ← applied via /apply
 ├── Price Groups (public / member)
 ├── Team Member Profiles ──► priceGroupId (member price group)
 │    └── Team Members (invited by email / userId / phone)
 └── Charges (started on a Charge Point, paid by payingTeamId)
```

---

## 4. Expected Pricing Behaviour

> **To be confirmed with Monta.** The order below is our working understanding. Monta has **not** confirmed it. Treat it as a design assumption until they do (see [section 13](#13-open-questions), Q11).

| Order | Expected rule |
|---|---|
| 1 | A team member on a member profile pays the price group linked to that profile (staff rate). |
| 2 | Otherwise, the public price group applied to the charge point or site is used (public rate). |
| 3 | Otherwise, the team's default price group applies. |

Team members can also have a `priceGroupId` set directly on their own record (see [step 6](#step-6--invite-staff-into-the-team)). We don't yet know how a member-level price group ranks against a profile-level one.

---

## 5. Use Case: Public vs Staff Tariffs

A car park has one set of charge points and two rates. Public drivers pay the public price group. Staff are invited as team members on a "Staff" profile and pay less per kWh.

| | Public driver | Staff member |
|---|---|---|
| **Team membership** | None needed | Invited by email |
| **Member profile** | None | Staff |
| **Price group type** | `public` | `member` |
| **Example rate** | £0.45 / kWh | £0.35 / kWh |

---

## 6. Step-by-Step Setup Flow

There are six steps. There's no need to create a user first, because staff are invited straight into the team.

```
1. Create team
2. Create price groups ──► Public (public) + Staff (member)
3. Set Public as default
4. Apply Public to the site / charge points
5. Create Staff profile ──► priceGroupId = Staff price group
6. Invite staff ──► teamMemberProfileId = Staff profile
```

### Step 1 — Create the team

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/teams` | Create the team (car park operator) | **Confirm fields** |

```json
{ "name": "Acme Car Park" }
```

Keep the returned `id` as `teamId`.

### Step 2 — Create the two price groups

The rate goes on the price group itself: `masterPrice` plus a `type` of `public` or `member`.

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/price-groups` | Create a price group with its kWh rate | **Confirmed** |

| Field | Type | Required | Notes |
|---|---|---|---|
| `name` | string | **Yes** | Display name |
| `type` | string | **Yes** | `public` or `member` |
| `masterPrice` | object | **Yes** | The kWh rate. Take its exact shape from Monta's "Create a price group" page. |
| `teamId` | int64 | No | The owning team |
| `fees` | array/object | No | Additional fees. Shape still to confirm. |

```json
// Public
{ "teamId": 123, "name": "Public", "type": "public", "masterPrice": { "...": "..." } }

// Staff
{ "teamId": 123, "name": "Staff", "type": "member", "masterPrice": { "...": "..." } }
```

Keep both returned IDs. In the examples below, the Public price group is `789` and the Staff price group is `790`.

### Step 3 — Make the public group the default

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `PUT` | `/price-groups/{id}/default` | Set a price group as the team default | **Confirmed** |

```http
PUT /price-groups/789/default
```

No request body.

### Step 4 — Apply the public group to the site or charge points

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `PUT` | `/price-groups/{id}/apply` | Apply to charge points, sites or team members | **Confirmed** |

| Field | Type | Notes |
|---|---|---|
| `selectedChargePointIds` | int64[] | Specific charge points |
| `selectedSiteIds` | int64[] | Whole sites |
| `teamId` | int64 | The team's members |

```json
// Whole site (recommended for a car park)
{ "selectedSiteIds": [456] }

// or specific charge points
{ "selectedChargePointIds": [101, 102] }

// or the team's members
{ "teamId": 123 }
```

> **Site vs team.** For a car park, applying to the site is simpler. Applying with `teamId` appears to cover **all** of the team's members, so don't use it for a staff-only rate. Link the staff rate through the profile in step 5 instead. This is our reading of the docs and still needs confirming (Q9 and Q10).

### Step 5 — Create the Staff member profile

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/team-member-profiles` | Create a member profile, `teamId` in the body | **Confirmed** |

**Required fields**

| Field | Type | Allowed values / notes |
|---|---|---|
| `name` | string | Profile name |
| `description` | string | Profile description |
| `role` | enum | `admin`, `user`, `other` |
| `teamWalletChargePaymentType` | enum | Defaults to `none`. See below. |
| `canPayForChargesCountryIds` | int32[] | Country IDs the member can pay for charges in |

**Main optional fields**

| Field | Type | Default | Notes |
|---|---|---|---|
| `teamId` | int64 | — | The owning team |
| `priceGroupId` | int64 \| null | Team default | **Set this to the Staff price group** |
| `costGroupId` | int64 \| null | — | Cost group |
| `canConfigureChargePoints` | bool | `false` | |
| `canPayWithTeamWallet` | bool | `false` | Monta shop purchases only (charge keys, stickers) |
| `canRequestSponsoring` | bool | `false` | |
| `canManageTeamMembers` | bool | `false` | |
| `canDepositToWallet` | bool \| null | — | Replaces the deprecated `canManageTeamWallet` |
| `canWithdrawFromWallet` | bool \| null | — | Replaces the deprecated `canManageTeamWallet` |
| `canManageChargeKeys` | bool \| null | — | |
| `kwhPriceCapAc` | number \| null | — | Max price per kWh the team covers on AC |
| `kwhPriceCapDc` | number \| null | — | Max price per kWh the team covers on DC |
| `sponsoredPriceGroupId` | int64 \| null | — | Home-charging reimbursement price group |
| `reimbursementEnabled` | bool | `false` | Home reimbursement master switch |
| `autoApproveElectricityCost` | bool | `false` | |
| `reimbursementPayoutSchedule` | enum \| null | — | |
| `reimbursementSubscription` | bool | `false` | |

**`teamWalletChargePaymentType` values**: where a member can pay for charging with the team wallet:

| Value | Meaning |
|---|---|
| `none` | Never (default) |
| `team` | On chargers belonging to this team |
| `team_and_parent` | On this team's and the parent account's chargers; no public or roaming |
| `partner` | On chargers with the same partner as this team |
| `operator` | On chargers with the same operator as this team |
| `selected_operators` | On chargers from selected operators |
| `all` | On any charger, including roaming |

```json
{
  "teamId": 123,
  "name": "Staff",
  "description": "Staff charging",
  "role": "user",
  "teamWalletChargePaymentType": "team",
  "canPayForChargesCountryIds": [1],
  "priceGroupId": 790
}
```

Keep the returned `id`. In the examples below it is `202`.

> We don't yet know how to look up country IDs (Q7 in [section 13](#13-open-questions)). `[1]` is a placeholder.

### Step 6 — Invite staff into the team

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/team-members` | Create (invite) a team member | **Confirmed** |

**Who to invite: send exactly one of these three.** Monta's field notes say the other two "must not be provided". The page summary says "and/or", so this still needs confirming.

| Field | Type | Notes |
|---|---|---|
| `email` | string \| null | Email address |
| `userId` | int64 \| null | An existing Monta user |
| `phone` | string \| null | E.164 format, e.g. `+447700900123` |

**Other fields**

| Field | Type | Required | Default | Notes |
|---|---|---|---|---|
| `role` | enum | **Yes** | — | `admin`, `user`, `other` |
| `teamId` | int64 | No | — | The team to invite into |
| `teamMemberProfileId` | int64 \| null | No | — | **Puts the member on the Staff profile** |
| `notifyUser` | bool | No | **`false`** | Sends the invitation email/SMS. **If false, no invite is sent.** |
| `immediateAccess` | bool \| null | No | `false` | Grants access without waiting for acceptance. Replaces the deprecated `autoAccept`. |
| `priceGroupId` | int64 \| null | No | Team default | Member-level price group |
| `chargePointIds` | int64[] \| null | No | — | Charge points the member can access |
| `partnerExternalId` | string \| null | No | — | Our own reference for this member |
| `partnerCustomPayload` | object \| null | No | — | Flat JSON object, max 1000 characters |
| `note` | string \| null | No | — | |
| `costCenterId` | int64 \| null | No | — | Must belong to the same operator |

It also accepts the same permission, wallet, price-cap and reimbursement fields as the member profile in step 5.

```json
{
  "teamId": 123,
  "role": "user",
  "email": "john.smith@acmecorp.com",
  "teamMemberProfileId": 202,
  "notifyUser": true
}
```

If a person doesn't have a Monta account yet, they're created with a null `userId`. When `immediateAccess` is `true`, the access is granted when they register.

> **Public drivers.** Do nothing. Public drivers are not added to the team, and they pay the public price group applied to the charge point or site.

---

## 7. Managing Members After Setup

### 7.1 Add or remove members of a profile

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/team-member-profiles/{id}/members` | Add or remove members of a profile | **Confirmed** |

| Field | Type | Notes |
|---|---|---|
| `{id}` (path) | int64 | The profile ID. **Required.** |
| `action` | string | `add` or `remove` |
| `team_member_ids` | int64[] \| null | The team members to add or remove. Note: this one field is **snake_case**. |

```json
{ "action": "add", "team_member_ids": [301, 302] }
```

### 7.2 Update a profile's settings

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `PATCH` | `/team-member-profiles/{id}` | Partial update of a profile | **Confirm fields** |

The route is confirmed. We assume it accepts the same fields as create ([step 5](#step-5--create-the-staff-member-profile)), but that hasn't been checked.

```json
{ "priceGroupId": 791 }
```

### 7.3 Update a team member

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `PATCH` | `/team-members/{id}` | Partial update of a team member | **Confirm fields** |

### 7.4 Other team member routes

These exist in Monta's docs but aren't wrapped by the package yet. Call them with the generic client (see [10.3](#103-generic-client)).

| Purpose | Method |
|---|---|
| Approve a member who requested to join | `POST` |
| Resend an invite and reset its expiry | `POST` |
| Bulk invite team members | `POST` |
| Reject a member who requested to join or was invited | `POST` |
| Transfer team ownership to another member | `PATCH` |
| List a team's members with their spending-limit usage | `GET` |
| "Team member changed" webhook | webhook |

---

## 8. Starting and Stopping Charges

### 8.1 Start a charge

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/charges` | Start a charge | **Confirmed** (route) |

| Field | Type | Required | Notes |
|---|---|---|---|
| `payingTeamId` | int64 | **Yes** | The team paying for the charge |
| `chargePointId` | int64 | **Yes** | The charge point to start on |
| `userId` | int64 \| null | No | The driver the charge is for |

```json
{
  "payingTeamId": 10,
  "chargePointId": 123,
  "userId": 456
}
```

> The field list above comes from our own summary, not a pasted Monta page. Check it against Monta's "Start a charge" page.

> **Never blindly retry a start.** If `POST /charges` fails with a 5xx, the charge may still have started. Check with `GET /charges` before trying again (see [10.7](#107-retries)).

### 8.2 Stop a charge

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charges/{id}/stop` | Stop a charge | **Confirmed** |

- Stopping is a **GET** request.
- `{id}` is the **charge ID**, not the charge point ID.
- The older `/charge-points/{id}/start` and `/charge-points/{id}/stop` routes from earlier drafts **do not exist**.

### 8.3 Reading charges

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charges` | List charges | **Confirmed** |
| `GET` | `/charges/{chargeId}` | Retrieve one charge | **Confirmed** |

### 8.4 Pagination

List routes take these query parameters:

| Parameter | Type | Default | Notes |
|---|---|---|---|
| `page` | int32 | `0` | **Zero-based** |
| `perPage` | int32 | `10` | 1 to 100 |

This is **confirmed** on `GET /team-member-profiles`, which also accepts `teamId` and `name` filters. It is **assumed** to be the same on charges, charge points, price groups and team members.

---

## 9. Route Reference

### 9.1 Setup flow

| Step | Method | Endpoint | Purpose | Status |
|---|---|---|---|---|
| 1 | `POST` | `/teams` | Create the team | Confirm fields |
| 2 | `POST` | `/price-groups` | Create public and staff price groups | Confirmed |
| 3 | `PUT` | `/price-groups/{id}/default` | Make the public group the default | Confirmed |
| 4 | `PUT` | `/price-groups/{id}/apply` | `selectedSiteIds` / `selectedChargePointIds` / `teamId` | Confirmed |
| 5 | `POST` | `/team-member-profiles` | Create the Staff profile (`priceGroupId`) | Confirmed |
| 6 | `POST` | `/team-members` | Invite staff (`teamMemberProfileId`, `notifyUser`) | Confirmed |

### 9.2 All routes by resource

**Authentication**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/auth/token` | Get an access token | Confirmed |

**Price groups**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/price-groups` | List price groups | Confirmed |
| `GET` | `/price-groups/{id}` | Retrieve a price group | Confirmed |
| `POST` | `/price-groups` | Create a price group | Confirmed |
| `PUT` | `/price-groups/{id}` | Update a price group | Confirmed (route) |
| `DELETE` | `/price-groups/{id}` | Delete a price group | Confirmed |
| `PUT` | `/price-groups/{id}/apply` | Apply to charge points, sites or members | Confirmed |
| `PUT` | `/price-groups/{id}/default` | Set as the team default | Confirmed |

**Team member profiles**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/team-member-profiles` | List profiles (`page`, `perPage`, `teamId`, `name`) | Confirmed |
| `GET` | `/team-member-profiles/{id}` | Retrieve a profile | Confirmed |
| `POST` | `/team-member-profiles` | Create a profile | Confirmed |
| `PATCH` | `/team-member-profiles/{id}` | Update a profile | Confirmed (route) |
| `DELETE` | `/team-member-profiles/{id}` | Delete a profile | Confirmed |
| `POST` | `/team-member-profiles/{id}/members` | Add or remove members | Confirmed |

**Team members**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/team-members` | List team members | Confirmed |
| `GET` | `/team-members/{id}` | Retrieve a team member | Confirmed |
| `POST` | `/team-members` | Create (invite) a team member | Confirmed |
| `PATCH` | `/team-members/{id}` | Update a team member | Confirmed (route) |
| `DELETE` | `/team-members/{id}` | Delete a team member | Confirmed |

**Charges**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charges` | List charges | Confirmed |
| `GET` | `/charges/{chargeId}` | Retrieve a charge | Confirmed |
| `POST` | `/charges` | Start a charge | Confirmed (route) |
| `GET` | `/charges/{id}/stop` | Stop a charge | Confirmed |

**Charge points**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charge-points` | List charge points | Confirmed |
| `GET` | `/charge-points/{chargePointId}` | Retrieve a charge point | Confirmed |
| `PATCH` | `/charge-points/{chargePointId}` | Update a charge point | Confirmed (route) |
| `GET` | `/charge-points/map` | Map/search view of charge points (not wrapped by the package) | Confirm fields |

"Confirmed (route)" means the method and path are confirmed, but the request body hasn't been checked.

---

## 10. Laravel Package Usage

The `laratables/monta-partner-api` package (Laravel 11, 12 and 13, PHP 8.2+) handles authentication, token caching, the base URL and the version header. It also provides typed resource classes for charges, charge points, price groups, member profiles and team members.

### 10.1 Installation and configuration

```bash
composer require laratables/monta-partner-api

# Optional: publish config/monta.php
php artisan vendor:publish --tag=monta-config
```

The service provider and the `Monta` facade are auto-discovered.

```env
MONTA_CLIENT_ID=your-client-id
MONTA_CLIENT_SECRET=your-client-secret

# Optional: these are the defaults
MONTA_BASE_URL=https://partner-api.monta.com/api/v1
MONTA_API_VERSION=v1
MONTA_CACHE_STORE=default
MONTA_HTTP_TIMEOUT=30
MONTA_HTTP_CONNECT_TIMEOUT=10
```

| Config key | Default | Purpose |
|---|---|---|
| `monta.base_url` | `https://partner-api.monta.com/api/v1` | API base URL |
| `monta.version` | `v1` | Value of the `Monta-Version` header |
| `monta.cache.store` | `default` | Laravel cache store for the token |
| `monta.cache.key` | `monta_access_token` | Cache key |
| `monta.cache.ttl_buffer_seconds` | `30` | Refresh this many seconds before expiry |
| `monta.http.timeout` | `30` | Request timeout (seconds) |
| `monta.http.connect_timeout` | `10` | Connect timeout (seconds) |
| `monta.http.retry.times` | `2` | Total attempts for **GET** requests |
| `monta.http.retry.sleep` | `100` | Milliseconds between GET attempts |

> The `Monta-Version` header is always sent. Setting `MONTA_API_VERSION` to an empty value sends an empty header rather than leaving it out, so keep it at `v1`.

### 10.2 Resource classes

Resource classes resolve from the container automatically. Type-hint them in a constructor or method. Every method returns the decoded JSON as an array.

| Class | Method | HTTP call |
|---|---|---|
| `ChargesResource` | `list(array $filters = [])` | `GET /charges` |
| | `find($id)` | `GET /charges/{id}` |
| | `start(array $payload)` | `POST /charges` |
| | `stop($chargeId)` | `GET /charges/{id}/stop` |
| `ChargePointsResource` | `list(array $filters = [])` | `GET /charge-points` |
| | `find($id)` | `GET /charge-points/{id}` |
| | `update($id, array $data)` | `PATCH /charge-points/{id}` |
| `PriceGroupsResource` | `list(array $filters = [])` | `GET /price-groups` |
| | `find($id)` | `GET /price-groups/{id}` |
| | `create(array $data)` | `POST /price-groups` |
| | `update($id, array $data)` | `PUT /price-groups/{id}` |
| | `delete($id)` | `DELETE /price-groups/{id}` |
| | `apply($id, array $data)` | `PUT /price-groups/{id}/apply` |
| | `setDefault($id)` | `PUT /price-groups/{id}/default` |
| `TeamMemberProfilesResource` | `list(array $filters = [])` | `GET /team-member-profiles` |
| | `find($id)` | `GET /team-member-profiles/{id}` |
| | `create(array $data)` | `POST /team-member-profiles` |
| | `update($id, array $data)` | `PATCH /team-member-profiles/{id}` |
| | `delete($id)` | `DELETE /team-member-profiles/{id}` |
| | `updateMembers($id, array $data)` | `POST /team-member-profiles/{id}/members` |
| `TeamMembersResource` | `list(array $filters = [])` | `GET /team-members` |
| | `find($id)` | `GET /team-members/{id}` |
| | `create(array $data)` | `POST /team-members` |
| | `update($id, array $data)` | `PATCH /team-members/{id}` |
| | `delete($id)` | `DELETE /team-members/{id}` |

All namespaces are `Monta\PartnerApi\Http\Resources\*`.

### 10.3 Generic client

Any route without a resource method, such as creating a team or bulk inviting, can be called through `MontaClientInterface` or the `Monta` facade. Paths are relative to the base URL.

```php
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Facades\Monta;

// Dependency injection (recommended)
public function __construct(private MontaClientInterface $monta) {}

$team = $this->monta->post('/teams', ['name' => 'Acme Car Park'])->json();

// Facade
$profiles = Monta::get('/team-member-profiles', ['teamId' => 123, 'perPage' => 50])->json();
```

Each call returns a Laravel `Illuminate\Http\Client\Response`:

```php
$response = $this->monta->get('/charges', ['page' => 0, 'perPage' => 25]);

$response->json();            // full decoded array
$response->json('data');      // one key
$response->json('data.0.id'); // dot notation
$response->collect('data');   // Laravel Collection
$response->status();          // e.g. 200
```

### 10.4 Example: full staff tariff setup

```php
<?php

namespace App\Services;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\PriceGroupsResource;
use Monta\PartnerApi\Http\Resources\TeamMemberProfilesResource;
use Monta\PartnerApi\Http\Resources\TeamMembersResource;

class CarParkSetupService
{
    public function __construct(
        private MontaClientInterface $monta,
        private PriceGroupsResource $priceGroups,
        private TeamMemberProfilesResource $profiles,
        private TeamMembersResource $members,
    ) {}

    /**
     * @param  int[]     $siteIds
     * @param  string[]  $staffEmails
     */
    public function setUp(string $carParkName, array $siteIds, array $staffEmails): void
    {
        // 1. Team
        $teamId = $this->monta->post('/teams', ['name' => $carParkName])->json('id');

        // 2. Price groups: the rate lives on the group (masterPrice)
        $public = $this->priceGroups->create([
            'teamId'      => $teamId,
            'name'        => 'Public',
            'type'        => 'public',
            'masterPrice' => [/* see Monta's create price group page */],
        ]);

        $staff = $this->priceGroups->create([
            'teamId'      => $teamId,
            'name'        => 'Staff',
            'type'        => 'member',
            'masterPrice' => [/* see Monta's create price group page */],
        ]);

        // 3. Public is the team default
        $this->priceGroups->setDefault($public['id']);

        // 4. Public applies to the car park sites
        $this->priceGroups->apply($public['id'], [
            'selectedSiteIds' => $siteIds,
        ]);

        // 5. Staff profile linked to the staff price group
        $profile = $this->profiles->create([
            'teamId'                      => $teamId,
            'name'                        => 'Staff',
            'description'                 => 'Staff charging',
            'role'                        => 'user',
            'teamWalletChargePaymentType' => 'team',
            'canPayForChargesCountryIds'  => [1], // placeholder: see open question Q7
            'priceGroupId'                => $staff['id'],
        ]);

        // 6. Invite each staff member onto the profile
        foreach ($staffEmails as $email) {
            $this->members->create([
                'teamId'              => $teamId,
                'role'                => 'user',
                'email'               => $email,   // only one of email / userId / phone
                'teamMemberProfileId' => $profile['id'],
                'notifyUser'          => true,     // default false = no invite sent
            ]);
        }
    }
}
```

### 10.5 Example: charges

```php
use Monta\PartnerApi\Http\Resources\ChargesResource;

public function __construct(private ChargesResource $charges) {}

// Start
$charge = $this->charges->start([
    'payingTeamId'  => 10,
    'chargePointId' => 123,
    'userId'        => 456, // optional
]);

// Stop: pass the charge ID, not the charge point ID
$this->charges->stop($charge['id']);

// Read
$this->charges->list(['page' => 0, 'perPage' => 25]);
$this->charges->find($charge['id']);
```

### 10.6 Example: moving members between profiles

```php
$this->profiles->updateMembers($oldProfileId, ['action' => 'remove', 'team_member_ids' => [301]]);
$this->profiles->updateMembers($newProfileId, ['action' => 'add',    'team_member_ids' => [301]]);
```

### 10.7 Retries

**Only GET requests are retried**, and only on 5xx responses (`monta.http.retry.times` total attempts, `monta.http.retry.sleep` ms apart). `POST`, `PATCH`, `PUT` and `DELETE` are **never** retried, because repeating one after a server error could run it twice. For example, it could start the same charge twice.

If a state-changing call fails with a 5xx:

1. Don't repeat it straight away.
2. Read the current state (for example `GET /charges`, or `GET /team-members?teamId=...`).
3. Only repeat the call if the change didn't happen.

If every GET attempt fails, the package throws `MontaApiException` with the final response.

### 10.8 Error handling

| Exception | Thrown when | Useful methods |
|---|---|---|
| `MontaAuthenticationException` | Token request failed (bad credentials), or any call returned **401**. The cached token is cleared. | `getMessage()` |
| `MontaApiException` | Any other non-2xx response | `getStatusCode()`, `getResponse()`, `getMessage()` (taken from the body's `message` or `error`) |

```php
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;

try {
    $charge = $this->charges->start($payload);
} catch (MontaAuthenticationException $e) {
    // Bad credentials, or 401. The cached token is cleared, so the next call re-authenticates.
    Log::critical('Monta auth failed', ['error' => $e->getMessage()]);
} catch (MontaApiException $e) {
    // Any other non-2xx, e.g. 422 "Charge point offline"
    Log::error('Monta API error', [
        'status' => $e->getStatusCode(),
        'body'   => $e->getResponse()->json(),
    ]);
}
```

### 10.9 Testing your integration

Mock the contract:

```php
use Illuminate\Http\Client\Response;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;

$this->mock(MontaClientInterface::class, function ($mock) {
    $mock->shouldReceive('post')
        ->with('/charges', \Mockery::any())
        ->andReturn(new Response(new Psr7Response(201, [], json_encode(['id' => 99]))));
});
```

Or fake at the HTTP layer:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'https://partner-api.monta.com/api/v1/auth/token' => Http::response(['accessToken' => 'tok', 'expiresIn' => 3600]),
    'https://partner-api.monta.com/api/v1/charges*'   => Http::response(['data' => []]),
]);
```

Run the package's own test suite with `composer test`.

---

## 11. Multiple Car Parks

Give each car park its own price groups and apply each group to its own site. A driver is charged the rate of the site they plug in at.

| | Car Park A | Car Park B |
|---|---|---|
| **Public rate** | £0.45 / kWh, applied to site A | £0.50 / kWh, applied to site B |
| **Staff rate** | £0.35 / kWh, Staff profile A | £0.40 / kWh, Staff profile B |

We still need to confirm with Monta:
- whether each car park should be its own team, or share one team with a profile per car park
- how a staff member on profile A is priced when charging at car park B (Q11)

---

## 12. Operational Notes

| Topic | Note |
|---|---|
| **Server-to-server only** | Credentials and tokens never go to a browser or mobile app. |
| **Rate limits** | The API is rate limited per credential. When exceeded, it returns **429**. The package does **not** retry 429s and raises `MontaApiException`, so back off before trying again. |
| **Idempotency** | Writes are not retried automatically. Check state before repeating a failed write (see [10.7](#107-retries)). |
| **IDs** | Store Monta IDs (team, price groups, profiles, members, charges) against our own records. Use `partnerExternalId` on team members to link back to ours. |
| **Invitations** | Always set `notifyUser: true` when the person should be told. Otherwise no invite is sent. |
| **Deprecated fields** | Use `immediateAccess`, not `autoAccept`. Use `canDepositToWallet`/`canWithdrawFromWallet`, not `canManageTeamWallet`. |
| **Webhooks** | Monta's docs list a "Team member changed" webhook. We haven't looked at its payload yet. It may be useful for tracking invitation acceptance. |

---

## 13. Open Questions

| # | Question | Ask |
|---|---|---|
| Q1 | Request body for `POST /teams`. | Docs |
| Q2 | Shape of the `masterPrice` object, the `fees` field, and how currency is set on price group create. | Docs |
| Q3 | Is `payingTeamId` required on `POST /charges`? Check the "Start a charge" page. | Docs |
| Q4 | Which fields `PATCH /team-member-profiles/{id}` accepts. We assume they match create. | Docs |
| Q5 | Which fields `PATCH /team-members/{id}` and `PUT /price-groups/{id}` accept. | Docs |
| Q6 | Do `page` (zero-based) and `perPage` apply to every list route, not just team member profiles? | Docs |
| Q7 | How to look up country IDs for `canPayForChargesCountryIds`. | Docs / Monta |
| Q8 | Team member invite: exactly one of `email`/`userId`/`phone`, or a combination? The field notes and page summary disagree. | Monta |
| Q9 | Does applying with `teamId` cover all team members? Is it the right way to give a whole team a rate? | Monta |
| Q10 | Does the staff (`member`) price group also need applying to the site, or is linking it through the profile enough? | Monta |
| Q11 | The price resolution order in [section 4](#4-expected-pricing-behaviour), including how a member-level `priceGroupId` ranks against the profile's, and staff charging at a different car park. | Monta |
| Q12 | Exact `/auth/token` response fields (`accessToken`/`expiresIn`). | Docs |

**Resolved since v1.3:**
- **Token endpoint:** `/auth/token` under the new base URL is correct.
- **`POST /team-member-profiles/{id}/members` body:** it is `action` (`add`/`remove`) and `team_member_ids`.
- **Allowed values:** `role` is `admin`/`user`/`other`. The `teamWalletChargePaymentType` values are listed in step 5.
- **Profile update route:** it is `PATCH /team-member-profiles/{id}`.

---

## 14. Change History

| Version | Date | Changes |
|---|---|---|
| 1.3 | 1 Dec 2026 | Aligned with the package README. |
| 1.4 | 2 Dec 2026 | Token endpoint confirmed. Added the `/members` body (`action`, `team_member_ids`), the allowed values for `role` and `teamWalletChargePaymentType`, full field tables for profiles and invites, the member management routes, a full route reference with statuses, and the package resource reference with examples. Fixed the open-questions numbering. Corrected the note on omitting the version header. |
