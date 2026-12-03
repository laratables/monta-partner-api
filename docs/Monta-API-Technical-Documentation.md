# Monta Partner API — Technical Documentation

*EV Charging Integration — Internal Reference*

| Item | Detail |
|---|---|
| **Version** | 1.7 (aligned with `laratables/monta-partner-api` v2.1.2) |
| **Date** | 2 December 2026 |
| **Audience** | Internal technical staff only |
| **API version** | v1 |

> **Internal document.** It contains integration details and must not be shared externally.

---

## Contents

1. [Overview](#1-overview)
2. [Authentication](#2-authentication)
3. [Key Concepts](#3-key-concepts)
4. [Pricing Behaviour](#4-pricing-behaviour)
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

The response contains the access token and its lifetime in seconds. The package expects `accessToken` and `expiresIn`, and also accepts `access_token` and `expires_in`. The exact response field names haven't been checked against Monta's docs:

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
- On a **401** from any endpoint, the package clears the cached token, fetches a new one and resends the request **once**. This is safe for every verb, because Monta rejects a 401 before doing anything. If the retry is also a 401, it throws `MontaAuthenticationException`.
- When the token is missing or stale, a cache lock (on stores that support locks: array, file, database, redis, memcached) makes sure only one worker fetches a new token. The others wait up to 5 seconds and reuse it.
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
| `teams:read` / `teams:write` / `teams:delete` | Teams |
| `charge-points:read` / `charge-points:write` / `charge-points:delete` | Sites and charge points |
| `map:read` | `GET /charge-points/map` |
| `charge-odometer:delete` | Withdrawing odometer readings |
| Charge and price group scopes | Sections 6 and 8. Check the exact scope names in Monta Hub. |

> **Server-to-server only.** `clientId` and `clientSecret` must never reach a browser or mobile app. All calls must come from the backend.

---

## 3. Key Concepts

| Concept | Description |
|---|---|
| **Team** | The organisational unit that owns charge points, price groups, member profiles and members. |
| **Charge Point** | A physical charging unit. Belongs to a team and can be grouped into a site. |
| **Site** | A physical location, such as a car park. A price group can be applied to a whole site. |
| **Price Group** | Monta's tariff. The kWh rate is set on the price group itself (`masterPrice`) and its `type` is `public` or `member`. There is **no separate tariff step**. |
| **Default Price Group** | Set with `PUT /price-groups/{id}/default`. It is applied **in advance**, not as a fallback when a charge starts. The default public group goes on new charge points added to the team, and the default member group goes to new members when they join. |
| **Team Member Profile** | Monta's "member group". A template of settings (role, permissions, wallet rules and an optional `priceGroupId`) that applies to every member on the profile. If no `priceGroupId` is given, members get the team's default member price group. |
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

## 4. Pricing Behaviour

> **Confirmed by Monta.**

| Rule | Who | Price paid |
|---|---|---|
| 1 | **Team members** | Their member price: the price group on their membership, set either directly (`priceGroupId` on the member) or through their member profile (e.g. Staff). This applies **even when the charge point is public**, but **only on that team's own charge points**. |
| 2 | **Everyone else** | The public price group applied to the charge point or its site. |
| 3 | **Defaults** | Applied **in advance**, not as a fallback when a charge starts. The default public group is applied automatically to **new charge points** added to the team. The default member group is given automatically to **new members** when they join. |

What this means in practice:

- **Every charge point must have a public price group applied.** Applying it at site level (step 4) covers every charge point on the site. Also set it as the default (step 3) so that charge points added later get it automatically.
- **Don't add public drivers to the team.** Anyone added to the team without a profile or price group gets the team's **default member** price group, not the public rate.
- **Forcing a price for one session.** When starting a charge through the API (`POST /charges`), pass `priceGroupId` to use a specific price group for that session (see [8.1](#81-start-a-charge)).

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
1. Create team and site
2. Create price groups ──► Public (public) + Staff (member)
3. Set Public as default
4. Apply Public to the site / charge points
5. Create Staff profile ──► priceGroupId = Staff price group
6. Invite staff ──► teamMemberProfileId = Staff profile
```

### Step 1 — Create the team and site

**1a. Create the team**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/teams` | Create the team (car park operator) | **Confirmed** |

| Field | Type | Required | Notes |
|---|---|---|---|
| `name` | string | **Yes** | Team name |
| `contactEmail` | string | **Yes** | Returned as `email` by the GET routes |
| `type` | enum | **Yes** | `private`, `professional`, `operator` |
| `address` | object | **Yes** | Only `countryId` is mandatory. `address1`, `city` and `zipCode` must be given together or all left null. |
| `userId` / `userEmail` | int64 / string | No | The team owner |
| `operatorId` | int64 | No | Defaults to the consumer's operator |
| `financeEmail`, `legalEmail` | string | No | |
| `companyName`, `vatNumber`, `companyRegistrationNumber` | string | No | |
| `category` | string | No | e.g. `parking`, `company`, `fleet`. Monta picks a default from `type`. |
| `joinCode` | string | No | 4–50 characters, unique across Monta (422 if taken). Generated if omitted. |

`partnerExternalId` and `partnerCustomPayload` are deprecated on teams. Use `customFields` instead.

```json
{
  "name": "Acme Car Park",
  "contactEmail": "ops@acme.test",
  "type": "professional",
  "category": "parking",
  "address": { "countryId": 1 }
}
```

Keep the returned `id` as `teamId`.

**1b. Create the site**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/sites` | Create the car park site | **Confirmed** |

| Field | Type | Required | Notes |
|---|---|---|---|
| `teamId` | int64 | **Yes** | The team from 1a |
| `name` | string | **Yes** | Site name |
| `visibility` | enum | **Yes** | `public` (any Monta user can charge) or `private` (team members / access-token holders only). This does **not** control map visibility. |
| `address` | object | **Yes** | `countryId` always required. Either give `address1`, `city` and `zipCode` (coordinates are geocoded), or leave them null and send `latitude`/`longitude`. |
| `latitude` / `longitude` | number | If no street address | Overrides geocoding when sent |
| `showOnMap` | bool | No | Default `true`. Independent of `visibility`. |
| `driverSupportVisibility` | enum | No | `inherit` (default), `public`, `off` |
| `partnerExternalId` | string | No | Our own reference |
| `note` | string | No | Visible in the app |

`operatorId` is deprecated on sites, because a site always takes its team's operator.

```json
{
  "teamId": 123,
  "name": "Acme Car Park — Leeds",
  "visibility": "public",
  "address": { "countryId": 1, "address1": "1 High St", "city": "Leeds", "zipCode": "LS1 1AA" }
}
```

Keep the returned `id` for step 4. Charge points are then assigned to the site.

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

The default is applied **in advance**: charge points added to the team **later** automatically get this public price group. It doesn't change existing charge points, so step 4 is still needed for those. The default member price group works the same way for new members (see [section 4](#4-pricing-behaviour)).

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

> **Apply the public group at site level.** That covers every charge point on the site. The staff (`member`) price group does **not** need applying to the site, because staff get it through their member profile (step 5), and member prices apply on all of the team's own charge points.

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

> We don't yet know how to look up country IDs (Q1 in [section 13](#13-open-questions)). `[1]` is a placeholder.

### Step 6 — Invite staff into the team

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/team-members` | Create (invite) a team member | **Confirmed** |

**Who to invite: send exactly one of these three.** Each field's note in Monta's docs says the other two "must not be provided".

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

> **Always set a profile or price group.** A member invited without `teamMemberProfileId` or `priceGroupId` gets the team's **default member** price group, not the public rate.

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

| Method | Endpoint | Purpose | Package method |
|---|---|---|---|
| `POST` | `/team-members/{id}/accept` | Approve a member who requested to join | `accept($id)` |
| `POST` | `/team-members/{id}/reject` | Reject a member who requested to join or was invited | `reject($id)` |
| `POST` | `/team-members/{id}/resend-invite` | Resend an invite and reset its expiry | `resendInvite($id)` |
| `POST` | `/team-members/bulk` | Invite up to 50 members in one request | `bulkInvite($data)` |
| `PATCH` | `/team-members/{id}/transfer-ownership` | Make this member the team owner | `transferOwnership($id)` |
| `GET` | `/teams/{teamId}/member-spending` | Members' spend caps and usage this period | `spending($teamId)` |

All are **Confirmed**. None of them takes a request body except bulk invite.

**Bulk invite.** The body is `teamId` plus `members`, a list of 1–50 items. Each item takes the same fields as a single invite (step 6). Each member is processed independently, and the response lists the outcome of each one in order. **A failure on one member doesn't fail the request or throw**, so check every entry in the response.

```json
{
  "teamId": 123,
  "members": [
    { "role": "user", "email": "a@acme.test", "teamMemberProfileId": 202, "notifyUser": true },
    { "role": "user", "phone": "+447700900123", "teamMemberProfileId": 202, "notifyUser": true }
  ]
}
```

**Transfer ownership.** This reassigns the team owner and **all team charge points** to the target member, and promotes them to admin.

**Member spending.** This returns the team's accepted members. Each one comes with the spending limits that apply to them, set either on the member or on their member profile, plus what they've used and have left this period. Limits on the whole team, a charge key or a vehicle aren't included.

Monta's docs also list a "Team member changed" webhook.

---

## 8. Starting and Stopping Charges

### 8.1 Start a charge

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `POST` | `/charges` | Start a charge | **Confirmed** |

| Field | Type | Required | Notes |
|---|---|---|---|
| `payingTeamId` | int64 | **Yes** | The team paying for the charge |
| `chargePointId` | int64 | **Yes** | The charge point to start on |
| `userId` | int64 \| null | No | The driver the charge is for |
| `priceGroupId` | int64 | No | Forces this price group for the session, overriding the normal [pricing rules](#4-pricing-behaviour) |

```json
{
  "payingTeamId": 10,
  "chargePointId": 123,
  "userId": 456,
  "priceGroupId": 790
}
```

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
| `DELETE` | `/charges/{chargeId}/odometer-readings/{readingId}` | Withdraw an odometer reading we recorded | **Confirmed** |

You can only withdraw odometer readings with source `partner_api`, meaning ones recorded through the Partner API. Any other reading returns **403**. Withdrawing needs the `charge-odometer:delete` scope.

### 8.4 Charge points and sites

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `DELETE` | `/charge-points/{chargePointId}` | Delete a charge point | **Confirmed** |
| `GET` | `/charge-points/map` | Charge points / sites inside a map area | **Confirmed** |
| `DELETE` | `/sites/{siteId}` | Delete a site. This also removes its charge points from the site. | **Confirmed** |

**Map query parameters.** All are required:

| Parameter | Range | Notes |
|---|---|---|
| `topLatitude`, `bottomLatitude` | -90 to 90 | Northern and southern edges of the map area |
| `leftLongitude`, `rightLongitude` | -180 to 180 | Western and eastern edges of the map area |
| `centerLatitude`, `centerLongitude` | | Centre of the map |
| `zoom` | 1–15 | Only changes the result shape: below 14 gives clustered pins, 14 and above gives individual charge points and sites |
| `includeBusy` | bool | Default `true` |
| `includeAllOperators` | bool | Default `false`, which returns only our own charge points |

The map area, not the zoom, decides which area is returned. This route needs the `map:read` scope.

### 8.5 Pagination

List routes take these query parameters:

| Parameter | Type | Default | Notes |
|---|---|---|---|
| `page` | int32 | `0` | **Zero-based** |
| `perPage` | int32 | `10` | 1 to 100 |

This is **confirmed** on `GET /team-member-profiles`, `GET /teams` and `GET /sites`. It is assumed to be the same on the other list routes.

Useful list filters:
- **Teams:** `type`, `operatorId`, `ids` (comma-separated), `fromUpdatedAt`, `includeDeleted`. Filter by external ID with `customFields=externalId:<value>`, because `partnerExternalId` is deprecated.
- **Sites:** `teamId`, `name` and `city` (partial, case-insensitive), `countryId`, `partnerExternalId`, `sortByLocation` (`lat,long`, nearest first), `includeDeleted`.
- **Team member profiles:** `teamId`, `name`.

---

## 9. Route Reference

### 9.1 Setup flow

| Step | Method | Endpoint | Purpose | Status |
|---|---|---|---|---|
| 1a | `POST` | `/teams` | Create the team | Confirmed |
| 1b | `POST` | `/sites` | Create the site | Confirmed |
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

**Teams**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/teams` | List teams | Confirmed |
| `GET` | `/teams/{id}` | Retrieve a team | Confirmed |
| `POST` | `/teams` | Create a team | Confirmed |
| `PATCH` | `/teams/{id}` | Update a team (omitted fields unchanged) | Confirmed |
| `DELETE` | `/teams/{id}` | Delete a team | Confirmed |
| `GET` | `/teams/{teamId}/member-spending` | Members' spend caps and usage | Confirmed |

**Sites**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/sites` | List sites | Confirmed |
| `GET` | `/sites/{siteId}` | Retrieve a site | Confirmed |
| `POST` | `/sites` | Create a site | Confirmed |
| `PATCH` | `/sites/{siteId}` | Update a site | Confirmed (route) |
| `DELETE` | `/sites/{siteId}` | Delete a site | Confirmed |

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
| `POST` | `/team-members/{id}/accept` | Approve a join request | Confirmed |
| `POST` | `/team-members/{id}/reject` | Reject a join request or invite | Confirmed |
| `POST` | `/team-members/{id}/resend-invite` | Resend an invite | Confirmed |
| `POST` | `/team-members/bulk` | Bulk invite (1–50) | Confirmed |
| `PATCH` | `/team-members/{id}/transfer-ownership` | Transfer team ownership | Confirmed |

**Charges**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charges` | List charges | Confirmed |
| `GET` | `/charges/{chargeId}` | Retrieve a charge | Confirmed |
| `POST` | `/charges` | Start a charge | Confirmed |
| `GET` | `/charges/{id}/stop` | Stop a charge | Confirmed |
| `DELETE` | `/charges/{chargeId}/odometer-readings/{readingId}` | Withdraw an odometer reading | Confirmed |

**Charge points**

| Method | Endpoint | Purpose | Status |
|---|---|---|---|
| `GET` | `/charge-points` | List charge points | Confirmed |
| `GET` | `/charge-points/{chargePointId}` | Retrieve a charge point | Confirmed |
| `PATCH` | `/charge-points/{chargePointId}` | Update a charge point | Confirmed (route) |
| `DELETE` | `/charge-points/{chargePointId}` | Delete a charge point | Confirmed |
| `GET` | `/charge-points/map` | Charge points / sites inside a map area | Confirmed |

"Confirmed (route)" means the method and path are confirmed, but the request body hasn't been checked.

---

## 10. Laravel Package Usage

The `laratables/monta-partner-api` package (Laravel 11, 12 and 13, PHP 8.2+) handles authentication, token caching, the base URL and the version header. It also provides typed resource classes for teams, sites, charges, charge points, price groups, member profiles and team members.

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
MONTA_CACHE_STORE=
MONTA_HTTP_TIMEOUT=30
MONTA_HTTP_CONNECT_TIMEOUT=10
```

| Config key | Default | Purpose |
|---|---|---|
| `monta.base_url` | `https://partner-api.monta.com/api/v1` | API base URL |
| `monta.version` | `v1` | Value of the `Monta-Version` header |
| `monta.cache.store` | `null` (app default store) | Laravel cache store for the token. Empty or `default` also uses the app default |
| `monta.cache.key` | `monta_access_token` | Cache key |
| `monta.cache.ttl_buffer_seconds` | `30` | Refresh this many seconds before expiry |
| `monta.http.timeout` | `30` | Request timeout (seconds) |
| `monta.http.connect_timeout` | `10` | Connect timeout (seconds) |
| `monta.http.retry.times` | `2` | Total attempts for **GET** requests |
| `monta.http.retry.sleep` | `100` | Milliseconds between GET attempts |

> The `Monta-Version` header is always sent. Setting `MONTA_API_VERSION` to an empty value sends an empty header rather than leaving it out, so keep it at `v1`.

### 10.2 Resource classes

Resource classes resolve from the container automatically. Type-hint them in a constructor or method. Every method returns the decoded JSON as an array. When Monta replies with no body (for example a 204 from `stop`, `apply` or `delete`), you get `[]`.

| Class | Method | HTTP call |
|---|---|---|
| `ChargesResource` | `list(array $filters = [])` | `GET /charges` |
| | `find($id)` | `GET /charges/{id}` |
| | `start(array $payload)` | `POST /charges` |
| | `stop($chargeId)` | `GET /charges/{id}/stop` |
| | `deleteOdometerReading($chargeId, $readingId)` | `DELETE /charges/{chargeId}/odometer-readings/{readingId}` |
| `ChargePointsResource` | `list(array $filters = [])` | `GET /charge-points` |
| | `find($id)` | `GET /charge-points/{id}` |
| | `update($id, array $data)` | `PATCH /charge-points/{id}` |
| | `delete($id)` | `DELETE /charge-points/{id}` |
| | `map(array $query)` | `GET /charge-points/map` |
| `TeamsResource` | `list(array $filters = [])` | `GET /teams` |
| | `find($id)` | `GET /teams/{id}` |
| | `create(array $data)` | `POST /teams` |
| | `update($id, array $data)` | `PATCH /teams/{id}` |
| | `delete($id)` | `DELETE /teams/{id}` |
| `SitesResource` | `list(array $filters = [])` | `GET /sites` |
| | `find($id)` | `GET /sites/{id}` |
| | `create(array $data)` | `POST /sites` |
| | `update($id, array $data)` | `PATCH /sites/{id}` |
| | `delete($id)` | `DELETE /sites/{id}` |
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
| | `accept($id)` | `POST /team-members/{id}/accept` |
| | `reject($id)` | `POST /team-members/{id}/reject` |
| | `resendInvite($id)` | `POST /team-members/{id}/resend-invite` |
| | `bulkInvite(array $data)` | `POST /team-members/bulk` |
| | `transferOwnership($id)` | `PATCH /team-members/{id}/transfer-ownership` |
| | `spending($teamId)` | `GET /teams/{teamId}/member-spending` |

All namespaces are `Monta\PartnerApi\Http\Resources\*`.

#### Resource contracts

Each resource implements small interfaces from `Monta\PartnerApi\Contracts\Resources` for the basic operations it supports. Resource-specific methods (`apply`, `setDefault`, `start`, `stop`, `accept`, `map` and so on) aren't part of any contract.

| Contract | Method |
|---|---|
| `Listable` | `list(array $filters = []): array` |
| `Findable` | `find(int\|string $id): array` |
| `Creatable` | `create(array $data): array` |
| `Updatable` | `update(int\|string $id, array $data): array` |
| `Deletable` | `delete(int\|string $id): array` |
| `CrudResource` | All five |

| Resource | Implements |
|---|---|
| Teams, Sites, PriceGroups, TeamMemberProfiles, TeamMembers | `CrudResource` |
| ChargePoints | `Listable`, `Findable`, `Updatable`, `Deletable` |
| Charges | `Listable`, `Findable` |

Type-hint a contract when code only needs one capability:

```php
use Monta\PartnerApi\Contracts\Resources\Listable;

function exportAll(Listable $resource): array
{
    return $resource->list(['page' => 0, 'perPage' => 100]);
}
```

### 10.3 Generic client

Any route without a resource method can be called through `MontaClientInterface` or the `Monta` facade. The client still handles the token, version header, 401 refresh and GET retries. Paths are relative to the base URL.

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
```

```php
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Facades\Monta;

// Dependency injection (recommended)
public function __construct(private MontaClientInterface $monta) {}

$teams = $this->monta->get('/teams', ['type' => 'professional'])->json();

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

use Monta\PartnerApi\Http\Resources\PriceGroupsResource;
use Monta\PartnerApi\Http\Resources\SitesResource;
use Monta\PartnerApi\Http\Resources\TeamMemberProfilesResource;
use Monta\PartnerApi\Http\Resources\TeamMembersResource;
use Monta\PartnerApi\Http\Resources\TeamsResource;

class CarParkSetupService
{
    public function __construct(
        private TeamsResource $teams,
        private SitesResource $sites,
        private PriceGroupsResource $priceGroups,
        private TeamMemberProfilesResource $profiles,
        private TeamMembersResource $members,
    ) {}

    /**
     * @param  array<string, mixed>  $address  countryId, address1, city, zipCode
     * @param  string[]              $staffEmails
     */
    public function setUp(string $carParkName, string $contactEmail, array $address, array $staffEmails): void
    {
        // 1a. Team
        $teamId = $this->teams->create([
            'name'         => $carParkName,
            'contactEmail' => $contactEmail,
            'type'         => 'professional',
            'category'     => 'parking',
            'address'      => ['countryId' => $address['countryId']],
        ])['id'];

        // 1b. Site
        $siteId = $this->sites->create([
            'teamId'     => $teamId,
            'name'       => $carParkName,
            'visibility' => 'public',
            'address'    => $address,
        ])['id'];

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

        // 4. Public applies to the car park site
        $this->priceGroups->apply($public['id'], [
            'selectedSiteIds' => [$siteId],
        ]);

        // 5. Staff profile linked to the staff price group
        $profile = $this->profiles->create([
            'teamId'                      => $teamId,
            'name'                        => 'Staff',
            'description'                 => 'Staff charging',
            'role'                        => 'user',
            'teamWalletChargePaymentType' => 'team',
            'canPayForChargesCountryIds'  => [1], // placeholder: see open question Q1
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

Bulk invite, checking each result:

```php
$results = $this->members->bulkInvite([
    'teamId'  => $teamId,
    'members' => array_map(fn (string $email) => [
        'role'                => 'user',
        'email'               => $email,
        'teamMemberProfileId' => $profileId,
        'notifyUser'          => true,
    ], $emails),
]);

// One entry per input member, in order. Failures are reported here, not thrown.
```

### 10.7 Retries

**Only GET requests are retried** (`monta.http.retry.times` total attempts). A GET is retried on 5xx responses, on **429** and on connection errors. After a 429, the package waits for the `Retry-After` header (capped at 5 seconds). Otherwise it waits `monta.http.retry.sleep` ms. `POST`, `PATCH`, `PUT` and `DELETE` are **never** retried, because repeating one after a server error could run it twice. For example, it could start the same charge twice.

If a state-changing call fails with a 5xx:

1. Don't repeat it straight away.
2. Read the current state (for example `GET /charges`, or `GET /team-members?teamId=...`).
3. Only repeat the call if the change didn't happen.

If every GET attempt fails, the package throws `MontaApiException` with the final response.

### 10.8 Error handling

| Exception | Thrown when | Useful methods |
|---|---|---|
| `MontaAuthenticationException` | The token request failed (bad credentials), or a call still returned **401** after the package refreshed the token and resent it once | `getMessage()` |
| `MontaApiException` | Any other non-2xx response | `getStatusCode()`, `getResponse()`, `getMessage()` (taken from the body's `message` or `error`) |

```php
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;

try {
    $charge = $this->charges->start($payload);
} catch (MontaAuthenticationException $e) {
    // Bad credentials, or still 401 after the automatic token refresh and resend.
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

Give each car park its own public price group and apply it to that car park's site. Public drivers pay the rate of the site they plug in at.

Member prices work differently. A member's price applies on **all of the team's own charge points**, whichever site they're on (see [section 4](#4-pricing-behaviour), rule 1). So:

- **One team for both car parks:** a staff member pays their profile's rate at both car parks. Profiles A and B can't give different staff rates per site.
- **One team per car park:** each team has its own Staff profile and rate, so staff pay the rate of the car park's team. A person who needs the staff rate at both car parks must be a member of both teams.

Use one team per car park when staff rates differ by site.

| | Car Park A | Car Park B |
|---|---|---|
| **Public rate** | £0.45 / kWh, applied to site A | £0.50 / kWh, applied to site B |
| **Staff rate** | £0.35 / kWh, Staff profile in team A | £0.40 / kWh, Staff profile in team B |

---

## 12. Operational Notes

| Topic | Note |
|---|---|
| **Public price coverage** | Every charge point needs a public price group. Apply it at site level, and set it as the team default so new charge points get it automatically. |
| **Server-to-server only** | Credentials and tokens never go to a browser or mobile app. |
| **Rate limits** | The API is rate limited per credential and returns **429** when the limit is exceeded. GETs are retried automatically, honouring `Retry-After`. Writes aren't retried: they raise `MontaApiException`, so back off before trying again. The map route uses a "Fair-Use" rate limit policy. |
| **Idempotency** | Writes are not retried automatically. Check state before repeating a failed write (see [10.7](#107-retries)). |
| **IDs** | Store Monta IDs (team, site, price groups, profiles, members, charges) against our own records. Use `partnerExternalId` on sites and team members, and `customFields.externalId` on teams, to link back to ours. |
| **Invitations** | Always set `notifyUser: true` when the person should be told. Otherwise no invite is sent. |
| **Deprecated fields** | Use `immediateAccess`, not `autoAccept`. Use `canDepositToWallet`/`canWithdrawFromWallet`, not `canManageTeamWallet`. |
| **Destructive calls** | Deleting a site removes its charge points from the site. Transferring ownership moves all team charge points to the new owner. Confirm before calling either. |
| **Bulk invites** | Check every entry in the response, because per-member failures aren't thrown. |
| **Webhooks** | Monta's docs list a "Team member changed" webhook. We haven't looked at its payload yet. It may be useful for tracking invitation acceptance. |

---

## 13. Open Questions

Every route in this document has been checked against Monta's docs, and Monta has confirmed the pricing behaviour. One question remains:

| # | Question |
|---|---|
| Q1 | How do we look up country IDs for `canPayForChargesCountryIds`? The sites list refers to a countries endpoint. |

**Not yet checked (low priority).** These are details to look up on Monta's docs pages when they're first needed. They don't need raising with Monta:
- the format of `masterPrice` and `fees` on price group create, and how currency is set
- the request bodies for `PATCH /team-member-profiles/{id}`, `PATCH /team-members/{id}`, `PATCH /sites/{siteId}` and `PUT /price-groups/{id}`
- whether `page`/`perPage` work the same on the charges, charge points, price groups and team members lists
- the exact `/auth/token` response field names (the package accepts both camelCase and snake_case)
- whether applying a price group with `teamId` assigns it to every existing team member (Monta's pricing answer didn't cover this)

**Resolved:**
- **Price resolution (Monta):** members pay their member price on the team's own charge points, everyone else pays the public price, and defaults are applied in advance. See [section 4](#4-pricing-behaviour).
- **Staff price group on the site:** not needed. Staff get it through their profile.
- **Token endpoint:** `/auth/token` under the new base URL is correct.
- **`POST /teams` and `POST /sites`:** the bodies are documented in [step 1](#step-1--create-the-team-and-site).
- **`POST /charges`:** `payingTeamId` and `chargePointId` are required, and `userId` is optional.
- **Inviting a member:** send exactly one of `email`, `userId` or `phone`.
- **`POST /team-member-profiles/{id}/members`:** the body is `action` (`add`/`remove`) and `team_member_ids`.
- **Allowed values:** `role` is `admin`/`user`/`other`. The `teamWalletChargePaymentType` values are in step 5.
- **The remaining team member routes:** accept, reject, resend invite, bulk invite, transfer ownership and member spending are all confirmed and wrapped.

---

## 14. Change History

| Version | Date | Changes |
|---|---|---|
| 1.3 | 1 Dec 2026 | Aligned with the package README. |
| 1.4 | 2 Dec 2026 | Token endpoint confirmed. Added the `/members` body (`action`, `team_member_ids`), the allowed values for `role` and `teamWalletChargePaymentType`, full field tables for profiles and invites, the member management routes, a full route reference with statuses, and the package resource reference with examples. Fixed the open-questions numbering. Corrected the note on omitting the version header. |
| 1.5 | 2 Dec 2026 | Aligned with package v2.1.0. Added team and site creation (step 1), the full team member routes (accept, reject, resend, bulk invite, transfer ownership, spending), charge point delete and map, odometer reading withdrawal, Teams and Sites resources, resource contracts, and empty-response handling. Updated 401 handling (automatic token refresh and one resend). Cut the open questions to the three that need Monta. |
| 1.6 | 2 Dec 2026 | Aligned with package v2.1.1. Pricing behaviour confirmed by Monta (section 4): member prices apply on the team's own charge points, everyone else pays the public price, and defaults are applied in advance rather than as a fallback. Added `priceGroupId` to start a charge. Updated steps 3, 4 and 6 and the multiple car parks section (one team per car park for per-site staff rates). Open questions cut to one. |
| 1.7 | 3 Dec 2026 | Aligned with package v2.1.2. `monta.cache.store` now defaults to the app's default cache store (the old `default` value threw `Cache store [default] is not defined`). |
