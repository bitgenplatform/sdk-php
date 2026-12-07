# Your account

The account of the person the client is signed in as: what they see of themselves, what they may change, and the public calls that surround a session — a forgotten password, and signing up. An account of someone else is read and written through [Customers](customer.md).

Everything here but the four public calls needs a session ([Sign in](auth.md)): a client built on an API key is refused before any request is sent, with an `InvalidArgumentException`.

Examples use `$client`, a `BitgenClient` configured with a login and a password ([Configuration](../configuration.md#session)).

## Methods

| Method | What it does | Returns |
|---|---|---|
| `get()` | The whole account: identity file, organizations, settings, security, session | `Me` |
| `update(...)` | Theme, language, notifications, email, tax number | `void` |
| `address(...)` | The postal address of the account | `void` |
| `password($oldPassword, $password)` | Changes the password — **every session of the account ends** | `void` |
| `tfa($mode, $code, $secret)` | Turns the second factor on or off | `void` |
| `phishing($phishing)` | The anti-phishing sentence of the account | `void` |
| `collaborations($includeRevoked)` | The links to the organizations the person works in | `Page<Collaboration>` |
| `close($rebalanceTo)` | Closes the account | `void` |
| `requestPasswordReset($login)` | Emails the link that sets a new password — no credentials sent | `void` |
| `resetPassword($code, $password)` | Sets the new password with the code of that email — no credentials sent | `void` |
| `register($login, $password, ...)` | Signs up a new account — no credentials sent | `Created` |
| `activate(...)` | Activates an account: answers the session it opened, or the uuid of the account | `AuthSession\|Created` |

Models of this resource, under `Bitgen\Sdk\Model`: `Me`, `MeClient`, `MeTfa`, `MeSession`, `TfaMode`.

## Get

```
$client->account->get(): Me
```

The richest answer the API gives about a person, and the only one that carries their organizations, their security and their session — reading the account of someone else answers less ([Customers](customer.md#get)). It goes with or without a scope: it is where a client carrying a `token` finds the organizations to choose from ([Scope](../configuration.md#scope)).

```php
<?php

$me = $client->account->get();

echo $me->account->email, PHP_EOL;                 // jean@valjean.fr
echo count($me->organizations), PHP_EOL;           // 1
var_dump($me->client->hasTfa);                     // false
```

Returns a `Me`:

| Property | Description |
|---|---|
| `uuid` | Identifier of the person |
| `identity` | Their KYC or KYB file ([Activation and identity](../concepts.md#activation-and-identity)) |
| `business` | The identity files of the businesses they own |
| `organizations` | The organizations they work in — empty when there are none |
| `account` | Email, names, tax number, birthdate, phone, address, referral code |
| `notifications` | `login`: an email on every sign-in; `newsletter`: BITGEN's news |
| `client` | Roles held on the platform, and the state of the security of the account |
| `setup` | Theme, currency, language, and whether the account still awaits activation |
| `session` | When the session in use started and ends, and whether it was opened for a week |

An organization of `organizations` is a `UserOrganization`: the organization itself ([Organizations](organization.md#get)) plus the `collaboration` that attaches the person to it — its `uuid`, its `roles`, and a `state` of `CollaborationState::ENABLED` or `CollaborationState::WAIT`. **A `WAIT` link is an invitation awaiting an answer**, and its `invitation` says who it was sent to; that `uuid` is what [Invitations](invitation.md) take.

`client->tfa` is filled **only while the second factor is off**: a secret and the URI an authenticator reads, drawn again on every read. Show the one you read, then confirm that very one with `tfa()`.

## Update

```
$client->account->update(?string $theme = null, ?string $locale = null, ?array $notifications = null, ?string $email = null, ?string $fin = null): void
```

| Parameter | Type | Description |
|---|---|---|
| `$theme` | `?string` | Theme of the web application |
| `$locale` | `?string` | `Locale::FR` or `Locale::EN` — language of the application and of the emails |
| `$notifications` | `?array` | `['login' => bool, 'newsletter' => bool]` — what BITGEN emails the person |
| `$email` | `?string` | Changes the email, and the login with it |
| `$fin` | `?string` | Tax identification number, 100 characters max |

A field left out keeps its value. Names, phone and address are not of this call: BITGEN leaves them to the compliance of the organization.

```php
<?php

use Bitgen\Sdk\Model\Locale;

$client->account->update(theme: 'dark', locale: Locale::EN, notifications: ['newsletter' => false]);
```

An email another account already holds answers `409 email_already_used`.

## Address

```
$client->account->address(?string $address = null, ?string $uuid = null, ?string $main = null, ?bool $asDefault = null): void
```

| Parameter | Type | Description |
|---|---|---|
| `$address` | `?string` | The address, as one line of text |
| `$uuid` | `?string` | The address to rewrite, where the account has several |
| `$main` | `?string` | Makes an address already known the main one |
| `$asDefault` | `?bool` | With `$uuid`: makes that one the main address |

Three forms, and the API says which one it got: `$address` alone writes the first address of the account, `$uuid` with `$address` rewrites that one, `$main` promotes one. BITGEN opens this call to the compliance of the organization.

```php
<?php

$client->account->address(address: '35 rue du Bac, 75007 Paris');
```

## Password

```
$client->account->password(string $oldPassword, string $password): void
```

**Every session of the account ends**, the one that made the call included: the next call signs in again with the credentials of the configuration, so a client built on a login and a password keeps working — one built on a token alone does not, and needs the new one.

```php
<?php

$client->account->password('CURRENT_PASSWORD', 'NEW_PASSWORD');
```

Neither password ever appears in a `BitgenException`, whatever the API answers.

## Tfa

```
$client->account->tfa(string $mode, string $code, ?string $secret = null): void
```

| Parameter | Type | Description |
|---|---|---|
| `$mode` | `string` | `TfaMode::ENABLED` turns it on, `TfaMode::DISABLED` off |
| `$code` | `string` | The six digits of the authenticator of the person |
| `$secret` | `?string` | Turning it on: the secret read in `get()` |

```php
<?php

use Bitgen\Sdk\Model\TfaMode;

$me = $client->account->get();
// show $me->client->tfa->qrc as a QR code, then confirm with the code it produces
$client->account->tfa(TfaMode::ENABLED, '123456', $me->client->tfa?->secret);
```

Once it is on, a sign-in answers a session that waits: the code goes to `$client->auth->tfa($code)` ([Sign in](auth.md#tfa)).

## Phishing

```
$client->account->phishing(string $phishing): void
```

The sentence BITGEN repeats in its emails, so the person recognizes them.

```php
<?php

$client->account->phishing('blue horse battery');
```

## Collaborations

```
$client->account->collaborations(?bool $includeRevoked = null): Page
```

| Parameter | Type | Description |
|---|---|---|
| `$includeRevoked` | `?bool` | Default `false`: the links that were revoked are left out |

The active links of the person, as whole `Collaboration` models ([Collaborators](collaborator.md#get)) — the list is not paginated. **Links awaiting an answer are not here**: they are in `get()`, among the organizations. The links of someone else are read with `$client->customer->collaborations()` ([Customers](customer.md#collaborations)).

```php
<?php

$links = $client->account->collaborations();

echo $links->count, PHP_EOL;                       // 1
print_r($links->items[0]->roles);                  // Array ( [0] => ROLE_EMPLOYEE )
```

## Close

```
$client->account->close(?string $rebalanceTo = null): void
```

| Parameter | Type | Description |
|---|---|---|
| `$rebalanceTo` | `?string` | The uuid of the account that takes over the people this one was responsible for |

Closes the account. BITGEN keeps this call for its own administrators: a person cannot close their own account through the API. An account that also belongs to other organizations only loses its link to the one of the scope. Otherwise it is closed only once nothing is left on it: an EUR balance, crypto, a staking position, an order, an open transaction or a movement in progress each answer their own `412` ([Errors](#errors)).

## RequestPasswordReset

```
$client->account->requestPasswordReset(string $login): void
```

Emails that account a link, good for **fifteen minutes**. **No credentials are sent**, and the answer is the same whether the account exists or not, whether an email went out or not: the call never says who has an account.

```php
<?php

$client->account->requestPasswordReset('jean@valjean.fr');
```

## ResetPassword

```
$client->account->resetPassword(string $code, string $password): void
```

**No credentials are sent.** Every session of the account ends. Only two refusals come out of this call — `411 bad_password` on a password too weak, and `424 account_resources_locked` past the fifteen minutes; anything else answers as if it had worked, and changes nothing.

```php
<?php

$client->account->resetPassword('CODE_FROM_THE_EMAIL', 'NEW_PASSWORD');
```

## Register

```
$client->account->register(string $login, string $password, ?string $referral = null, ?string $locale = null): Created
```

| Parameter | Type | Description |
|---|---|---|
| `$login` | `string` | Email of the account to open — it becomes its login |
| `$password` | `string` | Its password |
| `$referral` | `?string` | Referral or invitation code, where BITGEN asks for one |
| `$locale` | `?string` | `Locale::FR` (default) or `Locale::EN` |

Signs up an account of its own, which then activates itself with the code BITGEN emails it. **No credentials are sent**, and this is never how a customer of your organization is created — that is `$client->customer->create()` ([Customers](customer.md#create)).

```php
<?php

$created = $client->account->register('jean@valjean.fr', 'THEIR_PASSWORD');

echo $created->uuid, PHP_EOL;                      // CUSTOMER_UUID
```

`410 register_service_closed` says BITGEN does not take sign-ups on this platform.

## Activate

```
$client->account->activate(?string $code = null, ?string $hash = null, ?string $uuid = null, ?string $password = null): AuthSession|Created
```

| Parameter | Type | Description |
|---|---|---|
| `$code` | `?string` | Activation code — the link of the activation email carries it, with the `$hash` |
| `$hash` | `?string` | The other part of that link: with `$code`, or with `$uuid` and `$password` |
| `$uuid` | `?string` | With `$hash` and `$password`: the account whose password is being set — the uuid its activation answered |
| `$password` | `?string` | The password to set, for an account an organization created |

**No credentials are sent.** An account that signed up on its own activates with its `$code`, and gets a session. An account an organization created goes in two calls, in this order: its `$hash` and `$code` — the link of its activation email carries both — activate it and answer its uuid alone, then its `$uuid`, `$hash` and `$password` set its password and open the session. A password set before the activation is kept, but the call answers `401 login_failed`. Activating also accepts the invitation of the organization that created the account, if there was one.

The answer is the session the API opened — carry it with `$client->auth->use()` — or a `Created` when it opened none: the activation of an account an organization created, and both calls for an account that may not sign in. `instanceof AuthSession` tells them apart. That session carries the `organizations` of the account, as a sign-in does ([Sign in](auth.md#login)). An answer that carries neither a session the SDK can send nor a uuid is reported as `0 session_not_opened`. Like the other public calls, it goes without a scope.

```php
<?php

use Bitgen\Sdk\Model\AuthSession;

$activated = $client->account->activate(code: 'CODE_FROM_THE_EMAIL', hash: 'HASH_FROM_THE_EMAIL');

// an account an organization created opens no session with its code: its uuid sets its password next
$answer = $activated instanceof AuthSession
    ? $activated
    : $client->account->activate(hash: 'HASH_FROM_THE_EMAIL', uuid: $activated->uuid, password: 'THEIR_PASSWORD');

if ($answer instanceof AuthSession) {
    $client->auth->use($answer->token);            // the client carries that session from now on
}
```

## Errors

In addition to the [common errors](../errors.md#common-errors):

| Status | Code | Meaning |
|---|---|---|
| `0` | `session_not_opened` | `activate`: the answer carries neither a session the SDK can send nor the uuid of the account. Raised by the SDK, after the request |
| `400` | `invalid_fin` | The tax number is longer than 100 characters |
| `400` | `invalid_password_strength` | The new password does not hold the policy of the platform |
| `400` | `invalid_tfa_secret` | The secret given is not the Base32 secret just read |
| `401` | `invalid_old_password` | The password in use does not match |
| `401` | `tfa_corrupted` | BITGEN cannot read the secret stored for this account |
| `401` | `login_failed` | `activate`: the password was set on an account that is not activated — not yet, frozen or closed —, and is kept all the same |
| `403` | `platform_admin_required` | Closing an account is kept for BITGEN's administrators |
| `403` | `not_compliance` | The address of an account is written by the compliance of its organization |
| `403` | `bad_referrer` | The referral code given designates nobody |
| `404` | `unknown_address` | That address does not belong to the account |
| `404` | `unknown_user` | No such account, or it is outside the scope in use |
| `406` | `bad_identity_state` | The state given for an identity file is not one of its states |
| `406` | `account_unavailable` | The activation link designates nobody |
| `409` | `account_unavailable` | An account already holds this email |
| `409` | `email_already_used` | Another account already holds this email |
| `409` | `tfa_already_enabled` | The second factor is already on |
| `410` | `register_service_closed` | BITGEN does not take sign-ups on this platform |
| `410` | `service_closed` | `activate`: BITGEN takes no activation either while sign-ups are closed |
| `410` | `account_unavailable` | The account was created too long ago to be activated now |
| `411` | `bad_password` | The password does not hold the policy of the platform |
| `412` | `account_unavailable` | The account does not await an activation |
| `412` | `unable_to_delete_owner` | `close`: the account owns the organization of the scope |
| `412` | `unable_to_delete_has_managed_collaborations` | `close`: the account is responsible for people, and `rebalanceTo` was not given |
| `412` | `rebalance_target_insufficient_role` | `close`: whoever takes over does not hold enough |
| `412` | `unable_to_delete_has_balance` | `close`: the EUR account is not empty |
| `412` | `unable_to_delete_has_pending_movement` | `close`: a bank movement is in progress |
| `412` | `unable_to_delete_has_crypto` | `close`: a custody wallet is not empty |
| `412` | `unable_to_delete_has_custody_movement` | `close`: a custody movement is in progress |
| `412` | `unable_to_delete_has_staking` | `close`: a staking position is open |
| `412` | `unable_to_delete_has_trading_order` | `close`: an order is in progress |
| `412` | `unable_to_delete_has_open_transaction` | `close`: a transaction of the account is still open |
| `417` | `missing_address_identifier` | `$address` alone on an account that has an address already, or none of `$address`, `$uuid` and `$main` |
| `417` | `bad_code` | The activation code does not match |
| `422` | `invalid_include_revoked` | `$includeRevoked` is neither `true` nor `false` |
| `423` | `service_restricted` | BITGEN only takes sign-ups that carry a referral code |
| `423` | `service_closed` | `activate`: sign-in is closed on the platform — the account is activated, or its password set, all the same |
| `424` | `account_resources_locked` | The code for a new password is past its fifteen minutes |
| `429` | `account_throttled` | `activate`: three refused sign-ins in a row locked the account for a while — it is activated, or its password set, all the same |

## Related

- [Sign in](auth.md) — opening the session these calls need
- [Organizations](organization.md) — the organizations of the account
- [Collaborators](collaborator.md) — the people of an organization and their roles
- [Invitations](invitation.md) — answering an invitation read in `get()`
- [Customers](customer.md) — the account of someone else
- [Errors](../errors.md)
