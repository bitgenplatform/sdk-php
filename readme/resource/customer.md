# Customers

A customer is an end user of your organization on the BITGEN platform: a person (KYC) or a business (KYB) with a login, an identity file, settings and — once activated and verified — an EUR account, custody wallets, orders and staking positions. `$client->customer` creates customers, lists them, reads or updates an account and lists its links; with a session, the compliance of your organization freezes an account, unfreezes it, writes its address and changes its details, and BITGEN's administrators remove it. It is about the end users of your organization: the **bots** it runs for its own account are left out of `list()`, and are listed by [`$client->bot`](bot.md).

Examples use `$client`, a configured `BitgenClient` ([Configuration](../configuration.md)) — built with a session for `freeze`, `unfreeze`, `address`, `remove`, and for `update` when it changes the details —, and `$customer`, the `Created` returned by `create()`. A customer is designated by a `UserRef`: their uuid, or a model carrying it — `Created`, `Customer`, `Account`… ([User references](../concepts.md#user-references)).

![Activation and identity: from the creation of a customer to the financial resources](../media/activation.svg)

## Methods

| Method | What it does | Returns |
|---|---|---|
| `create(...)` | Creates a customer — or, with a role, a collaborator — in your organization, and sends them the activation email | `Created` |
| `list(...)` | Lists the customers of your organization | `Page<Customer>` |
| `get($user)` | Reads one account: identity files, details, settings | `Account` |
| `update($user, ...)` | Updates an account: its settings — and, with a session, its details: names, email, phone, tax number | `void` |
| `freeze($user)` | Freezes an account — a session of the compliance | `void` |
| `unfreeze($user)` | Unfreezes it: `ENABLED` again | `void` |
| `address($user, ...)` | Writes the postal address of an account — a session of the compliance | `void` |
| `collaborations($user, $includeRevoked)` | The links of an account to organizations | `Page<Collaboration>` |
| `remove($user, $rebalanceTo)` | Removes an account from your organization, or closes it — BITGEN's administrators, with a session | `void` |

Models of this resource, under `Bitgen\Sdk\Model`: `Created`, `Customer`, `CustomerAccount`, `AccountAddress`, `CustomerClient`, `CustomerAction`, `CustomerSetup`, `CustomerCollaborations`, `CollaboratorLink`, `ManagerLink`, `CustomerAlert`, `CustomerBusiness`, `Account`, `AccountNotifications`, `Identity` (`KycIdentity`, `KybIdentity`), `KycIdentityForm`, `KybIdentityForm`, `IdentityData`, `IdentityStep`, `Collaboration` — and the constant classes `CustomerState`, `IdentityState`, `IdentityMode`, `Locale`, `OrganizationCategory`.

## Create

```
$client->customer->create(string $email, ?string $manager = null, ?string $firstname = null, ?string $lastname = null, ?string $fin = null, ?bool $needActivation = null, ?bool $notify = null, ?bool $canLogin = null, ?string $locale = null, ?string $organization = null, ?string $role = null): Created
```

| Argument | Type | Description |
|---|---|---|
| `email` | `string` | Login of the customer — required |
| `manager` | `?string` | uuid of the collaborator of your organization who follows the person — required with an API key, refused before any request (`InvalidArgumentException`) when missing or empty. With a session, the person signed in follows them and this value is not read — BITGEN's administrators excepted. The person is created in your organization |
| `firstname`, `lastname` | `?string` | Optional |
| `fin` | `?string` | Tax identification number of the customer — optional, 100 characters max |
| `needActivation` | `?bool` | Default `true`: BITGEN emails the customer an activation link and the account stays `CREATED` (the bank, custody, trading and staking resources do not accept it) until they activate. `false`: the account is usable right away and BITGEN sends no email — for an organization that handles activation and notifications with its own system, or through webhooks |
| `notify` | `?bool` | Default `true`: the customer receives BITGEN's emails (newsletter). `false`: none |
| `canLogin` | `?bool` | Default `true`: the customer may sign in to the BITGEN web application. `false`: they cannot, and the activation answers only their `uuid` instead of a session |
| `locale` | `?string` | `Locale::FR` (default) or `Locale::EN` — anything else is refused before any request |
| `organization` | `?string` | Category: `OrganizationCategory::CUSTOMER` (default) or `OrganizationCategory::B2B` — `B2B` also opens a KYB file. `BUSINESS` is reserved to BITGEN administrators: like any other value, the SDK refuses it before any request |
| `role` | `?string` | `CollaborationRole::USER` (default): a customer. `EMPLOYEE`, `DEV`, `RESPONSIBLE`, `COMPLIANCE`, `COMPLIANCE_ADMIN` or `ADMIN` make the person a collaborator, see below. Any other value is refused before any request |

```php
<?php

use Bitgen\Sdk\Model\Locale;
use Bitgen\Sdk\Model\OrganizationCategory;

$customer = $client->customer->create(
    email: 'jean@valjean.fr',
    manager: 'MANAGER_UUID',
    firstname: 'Jean',
    lastname: 'Valjean',
    locale: Locale::FR,
    organization: OrganizationCategory::B2B,   // a business: a KYB file is opened too — CUSTOMER by default
);

echo $customer->uuid, PHP_EOL;
```

By default the API creates the account and sends the customer an activation email. Until they click it, the account stays `CREATED` (`setup->needActivation` is `true`) and the bank, custody, trading and staking resources do not accept it — only `list`, where it appears as `CREATED`, and `get` see it ([Activation and identity](../concepts.md#activation-and-identity)).

```php
<?php

$customer = $client->customer->create(
    email: 'jean@valjean.fr',
    manager: 'MANAGER_UUID',
    needActivation: false,   // you handle onboarding yourself
    notify: false,
);
```

With `needActivation: false` the account is usable right away and BITGEN sends no activation email — for an organization that handles activation and notifications with its own system, or through webhooks; with `notify: false` the customer receives no BITGEN email at all.

When the email already belongs to an active account whose KYC is validated, that account is **invited** to your organization instead of being created: a pending collaboration appears, a `customer.invitation.create` webhook is sent, and the attachment only takes effect once the person accepts. This holds whatever role you ask for. An active account without a validated KYC cannot be invited (`412 user_not_attachable`), a person who is already a **customer** of another organization cannot be invited as a customer (`409 user_already_assigned`) — being an employee elsewhere does not block anything —, a person already linked to your organization answers `409 collaboration_exists`, and an account still being created is refused for 14 days (`409 account_unavailable`).

With a role above `CollaborationRole::USER`, the person becomes a **collaborator** of your organization rather than a customer: `$client->collaborator->list()` lists them, `$client->customer->list()` does not.

```php
<?php

use Bitgen\Sdk\Model\CollaborationRole;

$colleague = $client->customer->create(
    email: 'ada@acme.fr',
    manager: 'MANAGER_UUID',
    firstname: 'Ada',
    role: CollaborationRole::EMPLOYEE,
);
```

The role is given only if the manager holds it, or a higher one: otherwise the person is created — or invited — as a customer, without an error. With a session, the manager is the person signed in, and a role above their own is refused (`403 forbidden_role_above_editor`) — BITGEN's administrators excepted. A role above `CollaborationRole::USER` takes a seat in the user quota of your plan (`426 users_quota_exceeded` when none is left); the customer quota of your plan is checked too, for a collaborator as for a customer (`426 quota_exceeded`).

Returns a `Created`: the `uuid` of the customer — pass it as is to the other resources.

## List

```
$client->customer->list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null, ?string $manager = null, ?bool $strict = null): Page<Customer>
```

With an API key, the list answers the customers of the organization of the `scope`. With a session, it answers the customers of every organization the user collaborates in ([Sign in](auth.md)) — `strict` bounds it to the organization of the `scope`.

| Argument | Type | Description |
|---|---|---|
| `offset`, `limit` | `?int` | [Pagination](../concepts.md#pagination) |
| `includeClosed` | `?bool` | Also returns the `CLOSED` customers — default `false` ([Query booleans](../concepts.md#query-booleans)) |
| `manager` | `?string` | Only the customers whose direct manager is this collaborator (uuid) |
| `strict` | `?bool` | With a session, only the customers of the organization of the `scope` — default `false`. A key is always bounded to its organization |

```php
<?php

$page = $client->customer->list(offset: 0, limit: 50);

foreach ($page->items as $item) {
    echo $item->login, ' ', $item->state, PHP_EOL;   // jean@valjean.fr ENABLED
}
```

Returns a page of `Customer`:

| Property | Description |
|---|---|
| `uuid`, `createdAt` | Identifier and creation time (epoch seconds) |
| `state` | `CustomerState::CREATED` (activation pending), `ENABLED`, `CLOSED` or `FROZEN` — a string; the `CustomerState` constants name the known values |
| `isAvailable` | `false` until the customer has activated their account, then `true` |
| `canLogin` | Whether the customer may sign in to the BITGEN web application |
| `login` | The email |
| `account` | `CustomerAccount`: `email`, `firstname`, `lastname`, `fin` (tax identification number), `birthdate` (date of birth, epoch seconds, or `null`), `phoneZone` and `phoneNumber` (dialing code, `+33` by default, and the number as an integer), `address` (`AccountAddress`: `uuid`, `address`, `state` — the state of the address record — or `null`), `referralCode` (the customer's own referral code, generated at creation) |
| `client` | `CustomerClient`: `roles` (platform roles of the account — always `ROLE_USER` for a customer), `hasTfa` (two-factor authentication enabled), `hasPhishing` (anti-phishing code enabled), `isValid` (`true` once the account has been activated) |
| `action->setup` | `CustomerSetup`: `theme` (theme of the BITGEN web application, `light` by default), `currency` (display currency, `EUR`), `locale` (language of the web application and of the emails: `Locale::FR` or `Locale::EN`), `choosenOrganization` (category chosen at signup: `OrganizationCategory::CUSTOMER`, `B2B` — a string, compare it with the constants), `needActivation` (activation email pending), `notify` (whether the customer accepts BITGEN emails), `onboarding` (whether the web onboarding has been completed) |
| `identity` | The KYC or KYB file of the customer ([Identity](#identity)) |
| `business` | The businesses of the customer, each with its KYB file: a list of `CustomerBusiness` (`identity`) |
| `collaborations->collaborator` | The customer's attachment to your organization, a list of `CollaboratorLink`: `uuid`, `state` (`WAIT` until activation, then `ENABLED`; `REVOKED` once removed), `roles` (`ROLE_USER` for a customer), `organization` (its name), `organizationUuid`, `manager` (uuid of the collaborator in charge of them) |
| `collaborations->manager` | Attachments where this account manages other people — always empty for a customer (a list of `ManagerLink`: `mandate`, `mandatedUntil`: CRM data, not needed for an integration) |
| `alert` | Active compliance alerts, a list of `CustomerAlert`: `uuid`, `state` (`OPEN`, `DECLARATED`, `CONFIRMED`), `severity` (`SUCCESS`, `WARNING`, `CRITICAL`), `sources` (the observations behind the alert — analysis data) |

## Get

```
$client->customer->get(UserRef $user): Account
```

`$user` is the customer, by uuid or by model ([User references](../concepts.md#user-references)).

```php
<?php

$account = $client->customer->get($customer);

echo $account->setup->needActivation ? 'activation pending' : 'activated', PHP_EOL;
echo $account->identity->state, PHP_EOL;   // VALIDATED once the verification is done
```

Returns an `Account`:

| Property | Description |
|---|---|
| `uuid` | The customer |
| `identity` | The KYC or KYB file of the customer ([Identity](#identity)) |
| `business` | The businesses of the customer, each with its KYB file: a list of `CustomerBusiness` |
| `account` | The same `CustomerAccount` as `Customer`, with `address` reduced to `uuid` and `address` (`state` is `null`) |
| `notifications` | `AccountNotifications` — email preferences: `login` (login-related emails), `newsletter` (BITGEN newsletter) |
| `setup` | The same `CustomerSetup` as `Customer->action->setup`: theme, display currency, language, category chosen at signup, activation pending, BITGEN emails accepted, onboarding completed |

An unknown customer answers `404 unknown_user`.

### Identity

`Identity` is the verification file of a person (`mode` `KYC`) or of a business (`KYB`). The questionnaire, the documents, their review and the renewal go through `$client->identity` ([Identity](identity.md)): read the progress here. Whether a validated identity is required before the financial resources depends on your organization ([Activation and identity](../concepts.md#activation-and-identity)).

| Property | Description |
|---|---|
| `uuid` | The file |
| `state` | `IdentityState::CREATED`, `IN_PROGRESS`, `WAIT`, `PENDING`, `VALIDATED`, `REJECTED`, `FROZEN`, `EXPIRED` or `CLOSED` — a string; the `IdentityState` constants name the known values |
| `mode` | `IdentityMode::KYC` or `IdentityMode::KYB` — a string |
| `form` | On a `KycIdentity`, a `KycIdentityForm` — the answers of the KYC questionnaire: `european_residency` (boolean), `ppe` (politically exposed person, boolean), `ppp` (relative of a politically exposed person, boolean), `source_income`, `net_income`, `experience` (crypto experience); plus `score` (internal scoring) and `submittedAt`. On a `KybIdentity`, a `KybIdentityForm`: `activity` (business activity), `score`, `submittedAt` |
| `data->steps` | One `IdentityStep` per step, `status` and `submittedAt` — KYC: `info`, `selfie`, `identity`, `residency`; KYB: `info`, `kbis`, `status`, `domiciliation`, `rbe`. `selected`: `passport` or `id` on the step `identity`, `null` elsewhere. `history`: the decisions taken on the step, oldest first — `IdentityReview`: `action` (`validate`, `reject` or `request`), `reason` (or `null`), `at`, `by` (the uuid of the person who decided, or the name of the identity provider for an automatic check); `[]` until the first one. `attempts`: how many times the identity provider refused the step on its own, `0` until the first refusal — at the third, the step is rejected and goes to a person; the count starts again when the file is renewed |
| `data->verificationUrl` | URL of the identity verification when the provider hosts it, `null` otherwise |
| `data->hosted` | Whether the verification is hosted by the provider (`null` when the API does not say) |
| `data->notifications` | Internal flag |
| `validatedAt`, `expiresAt` | Epoch seconds, or `null` |
| `renewalNotifiedAt` | When the renewal reminder was sent (epoch seconds, or `null`) — an identity expires after 12 months (6 for a politically exposed person) |

`Identity` is a class hierarchy: a `KycIdentity` or a `KybIdentity`, each with its typed `form` — narrow with `instanceof`. A `mode` the SDK does not know yet gives a plain `Identity`, with the common fields only.

```php
<?php

use Bitgen\Sdk\Model\KybIdentity;
use Bitgen\Sdk\Model\KycIdentity;

$identity = $client->customer->get($customer)->identity;

if ($identity instanceof KycIdentity) {
    echo $identity->form->source_income, PHP_EOL;   // salary
} elseif ($identity instanceof KybIdentity) {
    echo $identity->form->activity, PHP_EOL;
}
```

## Update

```
$client->customer->update(UserRef $user, ?string $theme = null, ?string $locale = null, ?array $notifications = null, ?string $firstname = null, ?string $lastname = null, ?string $email = null, ?string $phoneZone = null, int|string|null $phoneNumber = null, ?string $fin = null): void
```

`$user` is the account, by uuid or by model. Each argument is optional: an argument left to `null` is not sent, and the value keeps its own.

| Argument | Type | Description |
|---|---|---|
| `theme` | `?string` | Theme of the BITGEN web application (`light` by default) |
| `locale` | `?string` | Language of the web application and of the emails: `Locale::FR` or `Locale::EN` — anything else is refused before any request |
| `notifications` | `?array` | Email preferences, `['login' => bool, 'newsletter' => bool]` — `login` (login-related emails), `newsletter` (BITGEN newsletter) |
| `firstname`, `lastname` | `?string` | The names — 255 characters max |
| `email` | `?string` | Changes the email, and the login with it — 512 characters max |
| `phoneZone` | `?string` | The country calling code, such as `+33` — 6 characters max |
| `phoneNumber` | `int\|string\|null` | The number without its zone nor its leading zero, such as `612345678`: a whole number up to `2147483647`, or the string of its digits |
| `fin` | `?string` | Tax identification number — 100 characters max |

An API key writes the settings: `theme`, `locale`, `notifications`. **The details — names, email, phone, tax number — need a session**, and a key giving one is refused before any request. With a session, the person may change their own `email` and `fin`, and the compliance of your organization every detail of its customers; for anybody else, the API writes none of them and still answers. A detail cannot be emptied: an empty value is refused before any request.

```php
<?php

use Bitgen\Sdk\Model\Locale;

$client->customer->update($customer, locale: Locale::EN, notifications: ['login' => true, 'newsletter' => false]);

// with a session of the compliance
$client->customer->update($customer, lastname: 'Valjean', phoneZone: '+33', phoneNumber: 612345678);
```

An email another account already holds answers `409 email_already_used`, and a `fin` longer than 100 characters `400 invalid_fin` — both once the settings given with them are written: send a new email on its own to know what was kept. The API answers with an empty body.

## Freeze

```
$client->customer->freeze(UserRef $user): void
```

`user` is the account, **by uuid** or by model — an email answers `404 unknown_user`. Needs a session of the compliance of the customer — the administrators and the compliance administrators of the organization, and a compliance officer for the customers of its branch ([Configuration](../configuration.md#session)); a client built on an API key gets an `InvalidArgumentException` before any request.

**The freeze takes effect at once**: the account becomes `FROZEN`, every session of it ends, and its operations are refused until it is unfrozen. Freezing a frozen account changes nothing.

```php
<?php

$client->customer->freeze($customer);
```

## Unfreeze

```
$client->customer->unfreeze(UserRef $user): void
```

Makes the account `ENABLED`, with the same session — **whatever its state, frozen or not**: an account still awaiting its activation, frozen or never frozen, becomes `ENABLED` without it. Unfreeze only an account you froze, and freeze only an account that is active. Unfreezing an active account changes nothing.

```php
<?php

$client->customer->unfreeze($customer);
```

## Address

```
$client->customer->address(UserRef $user, ?string $address = null, ?string $uuid = null, ?string $main = null, ?bool $asDefault = null): void
```

`user` is the account, by uuid, email or model. Needs a session of the compliance of the customer — the administrators and the compliance administrators of the organization, and a compliance officer for the customers of its branch ([Configuration](../configuration.md#session)); a client built on an API key gets an `InvalidArgumentException` before any request. The three forms of [`$client->account->address()`](account.md#address): `address` alone writes the first address of the account, `uuid` with `address` rewrites that one, `main` makes an address already known the main one.

| Argument | Type | Description |
|---|---|---|
| `address` | `?string` | The address, as one line of text — alone, it writes the first address of the account |
| `uuid` | `?string` | With `address`: the address to rewrite |
| `asDefault` | `?bool` | With `uuid`: makes that one the main address |
| `main` | `?string` | Makes an address already known the main one |

```php
<?php

$client->customer->address($customer, address: '35 rue du Bac, 75007 Paris');
```

An account without an address yet takes `address` (`400 required_index_missing::address`), `uuid` and `main` playing no part. Once it has one, `address` alone answers `417 missing_address_identifier` — name the address to change with `uuid`, or choose the main one with `main` —, and an address of another account `404 unknown_address`.

## Collaborations

```
$client->customer->collaborations(UserRef $user, ?bool $includeRevoked = null): Page<Collaboration>
```

`user` is the account, by uuid, email or model — with a key or a session.

| Argument | Type | Description |
|---|---|---|
| `includeRevoked` | `?bool` | Default `false`: the links that were revoked are left out; a link awaiting an answer — an invitation, or the account of a customer not yet activated — is never listed |

**Only the links to the organizations where the caller may read the collaborators are answered**: a key reads the link to its own organization, and gets an empty list without the right to read them ([Rights](apikeys.md#rights)). The list is not paginated: `count` is everything there is. Each item is a `Collaboration`, as [Collaborators](collaborator.md#get) answers it.

```php
<?php

$links = $client->customer->collaborations($customer);

echo $links->items[0]->organization->name, PHP_EOL;   // ACME
```

## Remove

```
$client->customer->remove(UserRef $user, ?string $rebalanceTo = null): void
```

`$user` is the account, by uuid, email or model. **Kept for BITGEN's administrators, with a session**: anybody else gets `403 platform_admin_required`, and a key is refused before any request.

| Argument | Type | Description |
|---|---|---|
| `rebalanceTo` | `?string` | The uuid of the account that takes over the people this one was responsible for |

A person who also belongs to other organizations only loses their link to yours. Otherwise the account is closed, with its sessions and all its links — and it is closed only once nothing is left on it: an EUR balance, crypto, a staking position, an order, an open transaction or a movement in progress — and, for a bot, a strategy of the automated trading module not closed yet or a module it still serves — each answer their own `412` ([Errors](#errors)). The owner of your organization is never removed (`412 unable_to_delete_owner`), and a person responsible for others needs `rebalanceTo` (`412 unable_to_delete_has_managed_collaborations`).

```php
<?php

$client->customer->remove($customer);
```

The API answers with an empty body.

## Errors

In addition to the [common errors](../errors.md#common-errors):

| Status | `errorCode` | Meaning |
|---|---|---|
| `400` | `invalid_fin` | `fin` of `create` or `update` (tax identification number) is longer than 100 characters, or not a scalar |
| `400` | `required_index_missing::address` | `address`: the account has none yet, and `address` is missing |
| `403` | `manager_not_in_scope` | `create`, with an API key: the manager is not an active collaborator of your organization |
| `403` | `forbidden_role_above_editor` | `create`, with a session: the role is above the one of the person signed in |
| `403` | `insufficient_role` | `list`, with a session and without `strict`: the person may read the customers of no organization |
| `403` | `platform_admin_required` | `remove`: kept for BITGEN's administrators |
| `403` | `cannot_target_self` | `freeze`, `unfreeze`: the account is the caller's own |
| `403` | `forbidden_role` | `get`, `update`, `collaborations`, `address`, with a session: the person holds no role above this customer in your organization |
| `403` | `identity_not_verified` | `get`, `update`, `collaborations`, `address`, with a session: the identity file of the person is not validated, and your organization asks for it |
| `403` | `forbidden_account_freeze` | `freeze`: the caller is not the compliance of the customer |
| `403` | `forbidden_account_unfreeze` | `unfreeze`: the caller is not the compliance of the customer |
| `403` | `not_compliance` | `address`: the caller is not the compliance of the customer |
| `404` | `unknown_user` | Unknown customer, or one outside your organization (`get`, `freeze`…) — `freeze` and `unfreeze` take the uuid only; or unknown `manager` (`list`) or `rebalanceTo` (`remove`) |
| `404` | `unknown_address` | `address`: that address does not belong to the account |
| `409` | `user_already_assigned` | The person is already a **customer** of another organization. Being an employee elsewhere does not block anything: only the customer role is exclusive |
| `409` | `account_unavailable` | The email belongs to an account still being created (less than 14 days ago) |
| `409` | `collaboration_exists` | `create`: the email belongs to a person already linked to your organization |
| `409` | `email_already_used` | `update`: another account holds that email |
| `412` | `user_not_attachable` | The email belongs to an active account without a validated KYC |
| `412` | `unable_to_delete_owner` | `remove`: the account owns your organization |
| `412` | `unable_to_delete_has_managed_collaborations` | `remove`: the account is responsible for people, and `rebalanceTo` was not given |
| `412` | `rebalance_target_insufficient_role` | `remove`: whoever takes over does not hold enough |
| `412` | `unable_to_delete_has_balance` | `remove`: its EUR account is not empty |
| `412` | `unable_to_delete_has_pending_movement` | `remove`: a bank movement is in progress |
| `412` | `unable_to_delete_has_crypto` | `remove`: one of its custody wallets is not empty |
| `412` | `unable_to_delete_has_custody_movement` | `remove`: a custody movement is in progress |
| `412` | `unable_to_delete_has_staking` | `remove`: a staking position is open |
| `412` | `unable_to_delete_has_trading_order` | `remove`: an order is in progress |
| `412` | `unable_to_delete_has_open_transaction` | `remove`: a transaction of the account is still open |
| `412` | `unable_to_delete_has_strategy` | `remove`: the account is a bot, and one of its strategies of the automated trading module is not `CLOSED` yet |
| `412` | `unable_to_delete_assigned_bot` | `remove`: the account is a bot that still serves a module |
| `417` | `missing_address_identifier` | `address`: `address` alone on an account that has an address already, or none of `address`, `uuid` and `main` |
| `422` | `invalid_include_closed` | `includeClosed` is not a boolean value |
| `422` | `invalid_include_revoked` | `includeRevoked` is neither `true` nor `false` |
| `422` | `invalid_strict` | `strict` is neither `true` nor `false` |
| `423` | `collaboration_lock_unavailable` | `create`: another call is writing the links of this person — send it again |
| `426` | `subscription_required` | `create`: your organization has no active subscription |
| `426` | `quota_feature_missing` | `create`: the plan of your organization carries no customer quota |
| `426` | `quota_exceeded` | `create`: the customer quota of your plan is reached |
| `426` | `users_quota_exceeded` | `create`, with a role above the customer one: the user quota of your plan has no seat left |

## Related

- [User references](../concepts.md#user-references) — uuid or an object with a `uuid`
- [Activation and identity](../concepts.md#activation-and-identity) — what a customer can do before and after activation, and when a validated identity is required
- [Bank accounts](bank.md) — the EUR account of a customer
- [Custody wallets](custody.md) — their crypto wallets
- [Identity](identity.md) — the questionnaire, the documents and their review, the renewal of a file
- [Compliance alerts](alert.md) — the other way a customer is blocked
- [Collaborators](collaborator.md) — the shape of a link
- [Webhooks](webhooks.md) — `user.created` and the `user.identity.*` events
