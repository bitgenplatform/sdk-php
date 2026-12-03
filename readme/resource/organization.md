# Organizations

An organization is what a customer, a wallet, an order or an API key belongs to. A signed-in person works in every organization they collaborate in and reads them all here; a client built on an API key knows only its own, the one its scope names ([Configuration](../configuration.md)).

BITGEN opens the organizations: this resource lists, reads, changes and closes them.

The organization a call acts on is **the one given**, not the scope of the client: pass it, or leave it out to act on the scope.

Examples use `$client`, a `BitgenClient` configured with a login and a password ([Configuration](../configuration.md#session)).

## Methods

| Method | What it does | Returns |
|---|---|---|
| `list($offset, $limit, $includeClosed)` | The organizations of the caller | `Page<OrganizationListItem>` |
| `get($organization)` | One organization — the scope when nothing is given | `Organization` |
| `update($organization, ...)` | Changes it, or hands its ownership over | `void` |
| `close($organization)` | Closes it and revokes its API keys | `void` |
| `config($organization)` | The configuration: what its customers may do and receive, its look | `OrganizationConfig` |
| `configure($settings, $organization)` | Changes it — merged key by key | `void` |

Models of this resource, under `Bitgen\Sdk\Model`: `Organization`, `OrganizationListItem`, `UserOrganization`, `OrganizationFees`, `OrganizationOptions`, `OrganizationOwner`, `OrganizationHubBrief`, `OrganizationHubDetails`, `Fee`, `OrganizationConfig`, `OrganizationConfigGlobal`, `OrganizationConfigInterface` — and the constant classes `OrganizationMode`, `CustomerNotification`.

Wherever an organization is expected, give its uuid or a model that carries one — an `Organization`, an item of `list()`, or one of the organizations of `$client->account->get()`.

## List

```
$client->organization->list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null): Page
```

| Parameter | Type | Description |
|---|---|---|
| `$offset` | `?int` | Default 0 |
| `$limit` | `?int` | Default 10, up to 50 |
| `$includeClosed` | `?bool` | Default `false`: the organizations that were closed are left out |

A signed-in person reads the organizations of the hubs they belong to and those they have an active link with — **an invitation awaiting an answer is not one of them**, and is read in `$client->account->get()`. A client built on an API key reads the one of its scope.

```php
<?php

$organizations = $client->organization->list(limit: 50);

echo $organizations->count, PHP_EOL;               // 1
echo $organizations->items[0]->name, PHP_EOL;      // ACME
```

An item of this list is an `OrganizationListItem`: the same properties as a single read, except that its `address` is **the text of the address** and its `hub` carries no date.

## Get

```
$client->organization->get(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): Organization
```

```php
<?php

$organization = $client->organization->get();

echo $organization->name, PHP_EOL;                 // ACME
echo $organization->owner?->login, PHP_EOL;        // jean@valjean.fr
echo $organization->address?->address, PHP_EOL;    // 470 Prom. des Anglais, 06200 Nice
```

Returns an `Organization`:

| Property | Description |
|---|---|
| `uuid` | Identifier of the organization |
| `createdAt` | Epoch seconds |
| `state` | `ENABLED`, or `CLOSED` once it is closed |
| `address` | An `AccountAddress`, or `null` |
| `hub` | The hub it belongs to, or `null` |
| `name`, `registrationNumber`, `vat` | How it is identified |
| `options` | `canMandate`, and whether an API key may act for it |
| `mode` | One of `OrganizationMode::VALUES` |
| `fees` | The historical fee grid — the plan of the organization is what bills today |
| `owner` | Who owns it, or `null` |

## Update

```
$client->organization->update(string|Organization|OrganizationListItem|UserOrganization $organization, ?string $name = null, ?string $registrationNumber = null, ?string $vat = null, ?string $mode = null, ?string $address = null, ?array $options = null, ?string $hub = null, ?string $owner = null): void
```

| Parameter | Type | Description |
|---|---|---|
| `$name`, `$registrationNumber`, `$vat` | `?string` | How it is identified |
| `$mode` | `?string` | One of `OrganizationMode::VALUES` |
| `$address` | `?string` | Rewrites its address |
| `$options` | `?array` | The options BITGEN knows; whether an API key may act for the organization is BITGEN's to set |
| `$hub` | `?string` | Attaches it to that hub — which asks for the rights on it |
| `$owner` | `?string` | **Hands the ownership over** |

Everything is optional, and a field left out keeps its value. `$owner` moves the ownership: whoever held it loses it, and the person named receives it — on the link they already had, or on a link opened for them. Giving the ownership to someone who held no role yet takes a seat in the plan of the organization, and `426` says the plan has none left.

`$hub` attaches the organization to that hub: the person administers its membership, the hub is open (`410 hub_closed`) and the organization belongs to no other hub (`412 organization_already_hubbed`).

**A refused call may already have changed part of the organization**: the ownership moves first, then the address, then the hub, each written on its own. A `426` leaves the former owners without the ownership and nobody holding it; a refusal on `$hub` leaves the new owner and the new address in place. Give `$owner` and `$hub` each in a call of their own, and read the organization again after a refusal.

```php
<?php

$client->organization->update('ORGANIZATION_UUID', name: 'ACME SAS', owner: 'OTHER_UUID');
```

## Close

```
$client->organization->close(string|Organization|OrganizationListItem|UserOrganization $organization): void
```

Closes the organization, **revokes every API key it had** and detaches it from its hub. It is refused while a collaborator is still attached: take them off first ([Collaborators](collaborator.md#remove)).

```php
<?php

$client->organization->close('ORGANIZATION_UUID');
```

## Config

```
$client->organization->config(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): OrganizationConfig
```

| Argument | Type | Description |
|---|---|---|
| `organization` | `string\|Organization\|…\|null` | Its uuid or a model — the scope of the client when left out |

What the customers of the organization may do on their own, the emails they receive, and the look of its interface. Any role of the organization reads it, a customer included; a client built on an API key gets an `InvalidArgumentException` before any request.

```php
<?php

use Bitgen\Sdk\Model\CustomerNotification;

$config = $client->organization->config();

var_dump($config->global->user_can_actions);                                          // bool(true)
var_dump($config->global->users_notifications[CustomerNotification::BANK_CREDITED]);   // bool(false)
echo $config->interface->color, PHP_EOL;                                              // #1A1145
```

Returns an `OrganizationConfig`:

| Property | Description |
|---|---|
| `uuid` | The configuration |
| `state` | `CREATED` |
| `global` | An `OrganizationConfigGlobal`: `domain` (or `null`); `user_can_actions` — `true` lets the customers withdraw euros or crypto, buy, sell, stake, claim their rewards and unstake on their own, `false` refuses them `403 user_actions_disabled` (an API key and the people of the organization are never refused); `users_notifications` — the emails BITGEN sends to the customers, by `CustomerNotification`, `true` for the ones sent. Both read the configuration as the API reads it: `1` and the texts `"1"`, `"true"`, `"on"`, `"yes"` — in any case, between spaces —, which a configuration written by another client may hold, count as `true`; `apps_access` — which BITGEN applications the organization shows, kept for the BITGEN interface |
| `interface` | An `OrganizationConfigInterface`: `logo` (a `data:` URI), `color` and `textColor` (`#RRGGBB`) — `null` when not set |
| `data` | The whole configuration as stored, any other key `configure()` wrote included — a branch left empty reads `[]` there, the way the API writes an empty object, and `configure()` takes it back as such |

A configuration never written reads every key empty: **the customers may not act on their own, and receive none of the eight emails**.

## Configure

```
$client->organization->configure(array $settings, string|Organization|OrganizationListItem|UserOrganization|null $organization = null): void
```

| Argument | Type | Description |
|---|---|---|
| `settings` | `array` | The keys to change, as `config()` reads them in `data`: `['global' => […], 'interface' => […]]` |
| `organization` | `string\|Organization\|…\|null` | Its uuid or a model — the scope of the client when left out |

**What is sent is merged into the configuration, key by key**: a key left out keeps its value, a key sent replaces it. The owner and the administrators of the organization, or of its hub, change it, on an active organization — **it applies to the customers at once**. So that nothing is wiped out by mistake, the SDK refuses before any request settings that are not an array keyed by name, a `global`, `interface`, `users_notifications` or `apps_access` that is not an array keyed by name, a switch neither a boolean nor `null`, and a `domain`, `logo`, `color` or `textColor` neither a string nor `null` — an empty `[]` is accepted, as the API answers one.

```php
<?php

use Bitgen\Sdk\Model\CustomerNotification;

$client->organization->configure([
    'global' => ['user_can_actions' => true, 'users_notifications' => [CustomerNotification::BANK_CREDITED => true]],
    'interface' => ['color' => '#1A1145'],
]);
```

## Errors

In addition to the [common errors](../errors.md#common-errors):

| Status | Code | Meaning |
|---|---|---|
| `400` | `invalid_organization_mode` | `$mode` is not one of `OrganizationMode::VALUES` |
| `403` | `hub_not_addressable_by_api` | A hub is given, and an API key never reaches one |
| `403` | `missing_scope` | No organization was given, and the client carries no scope |
| `403` | `identity_not_verified` | The identity file of the person is not validated, and this organization asks for it |
| `403` | `forbidden_permission` | `configure`: the role of the person does not change the configuration |
| `404` | `unknown_organization` | No such organization |
| `404` | `unknown_hub` | No such hub |
| `404` | `unknown_user` | The owner named has no account |
| `410` | `organization_closed` | The organization is closed, or not active |
| `410` | `hub_closed` | The hub named is closed |
| `412` | `organization_already_hubbed` | The organization already belongs to another hub |
| `422` | `invalid_include_closed` | `$includeClosed` is neither `true` nor `false` |
| `424` | `organization_has_collaborations` | Collaborators are still attached to the organization |
| `426` | `subscription_required` | The organization has no active subscription |
| `426` | `quota_feature_missing` | Its plan carries no seat quota |
| `426` | `users_quota_exceeded` | Its plan has no seat left |

## Related

- [Collaborators](collaborator.md) — the people of an organization and their roles
- [Your account](account.md) — the organizations of the signed-in person, invitations included
- [API keys](apikeys.md) — the keys of an organization
- [Hubs](hub.md) — the hubs an organization belongs to, their members and their subscription
- [Errors](../errors.md)
