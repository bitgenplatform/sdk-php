# Transactions

The transaction journal is the unified record of the fiat and crypto movements of your organization: bank deposits and withdrawals, custody deposits and withdrawals, and the internal legs of sales and staking. Transactions are created by the platform — never through the API — and referenced by the other resources: `$client->bank->withdraw()` and `$client->custody->withdraw()` return the uuid of the transaction they create. `$client->transaction` lists and reads them, with an API key or a session; and, with the session of its compliance, decides on a transaction the analysis held — **with real effects**: funds credited, sent, refunded or seized, emails. The journal is about what your customers move: the transactions of your **bots** are left out of it ([Bots](bot.md)).

Examples use `$client`, a configured `BitgenClient` ([Configuration](../configuration.md)), and `$customer`, the `Created` returned by `$client->customer->create()`.

![The lifecycle of a transaction: the compliance analysis, the nominal path of an incoming and of an outgoing transaction, the hold, the freeze, the refusal and the seizure](../media/transaction-lifecycle.svg)

## Methods

| Method | What it does | Returns |
|---|---|---|
| `list(...)` | Lists the transactions of your organization | `Page<Transaction>` |
| `get($transaction)` | Reads one transaction, by uuid or reference | `Transaction` |
| `validate($transaction)` | Clears a transaction `PENDING` or `FROZEN` | `void` |
| `complete($transaction)` | Ends a withdrawal `TRANSFERING` | `void` |
| `freeze($transaction)` | Holds a transaction `PENDING` | `void` |
| `fail($transaction, ...)` | Refuses it, and refunds the customer | `void` |
| `seize($transaction, ...)` | Seizes a transaction `FROZEN` | `void` |
| `escalate($transaction)` | Hands it to the hierarchy, by email | `void` |
| `request($transaction)` | Asks the hierarchy for its opinion, by email | `void` |

Models of this resource, under `Bitgen\Sdk\Model`: `Transaction`, `TransactionAlert`, `UserSummary`, `UserSummaryAccount`, `OrganizationSummary`, `OrganizationHub` — and the constant classes `TransactionState`, `TransactionSource`, `TransactionDirection`.

## List

```
$client->transaction->list(?UserRef $user = null, ?string $status = null, ?string $source = null, ?string $direction = null, string|Model\Asset|AssetRef|null $asset = null, ?int $offset = null, ?int $limit = null): Page<Transaction>
```

| Argument | Type | Description |
|---|---|---|
| `user` | `?UserRef` | Only the transactions of this customer (uuid or model; unknown → `404 unknown_user`) |
| `status` | `?string` | Only this state: `TransactionState::ANALYZING`, `PENDING`, `COMPLETED`, `FROZEN`, `FAILED`, `TRANSFERING` (the API's spelling) or `SEIZED` — anything else is refused before any request |
| `source` | `?string` | `TransactionSource::BANK` or `TransactionSource::CUSTODY` |
| `direction` | `?string` | `TransactionDirection::IN` or `TransactionDirection::OUT` |
| `asset` | `string\|Model\Asset\|AssetRef\|null` | Only this asset, by ISO code, uuid or model |
| `offset`, `limit` | `?int` | [Pagination](../concepts.md#pagination) — `limit` up to 100 on this list |

```php
<?php

use Bitgen\Sdk\Asset;
use Bitgen\Sdk\Model\TransactionDirection;
use Bitgen\Sdk\Model\TransactionSource;
use Bitgen\Sdk\Model\TransactionState;

$page = $client->transaction->list(
    user: $customer,
    status: TransactionState::PENDING,
    source: TransactionSource::CUSTODY,
    direction: TransactionDirection::OUT,
    asset: Asset::ETH,
    offset: 0,
    limit: 100,
);

foreach ($page->items as $transaction) {
    echo $transaction->direction, ' ', $transaction->asset, ' ', $transaction->amount, ' ', $transaction->state, PHP_EOL;
}
```

Returns a page of `Transaction`.

## Get

```
$client->transaction->get(string|Transaction $transaction): Transaction
```

`$transaction` is the uuid of the transaction, its `reference`, or a `Transaction`.

```php
<?php

$withdrawal = $client->bank->withdraw($customer, '50.00');

$transaction = $client->transaction->get($withdrawal->transaction);
echo $transaction->state, PHP_EOL;   // PENDING
```

Returns a `Transaction`:

| Property | Description |
|---|---|
| `uuid` | The transaction |
| `state` | `TransactionState::ANALYZING`, `PENDING`, `COMPLETED`, `FROZEN`, `FAILED`, `TRANSFERING` or `SEIZED` — a string; the cycle is below the table |
| `source` | `TransactionSource::BANK` (EUR) or `TransactionSource::CUSTODY` (crypto) — a string |
| `direction` | `TransactionDirection::IN` or `TransactionDirection::OUT` — a string |
| `asset` | The asset ISO code — `EUR` for a bank transaction |
| `amount` | The amount, in that asset (a `float` — for crypto, the exact amount is the string held by the custody wallet) |
| `eurValue` | EUR value when recorded, or `null` |
| `reference` | The reference, or `null` |
| `credited` | For an incoming transaction: `true` once the EUR account or the wallet has actually been credited, right after `COMPLETED` |
| `silent` | `true` for an internal leg (staking, sale) that is not an operation of the customer |
| `data` | Additional context set by the platform (compliance details, internal flags), an associative array — varies with the transaction, not needed for an integration |
| `createdAt`, `updatedAt` | Epoch seconds |
| `owner` | The customer, a `UserSummary`: `uuid`, `state`, `login`, `account` (`UserSummaryAccount`: `firstname`, `lastname`, `fin`) — or `null` |
| `assignee` | The compliance officer assigned while the transaction is on hold (`PENDING`, `FROZEN`), a `UserSummary`; `null` otherwise |
| `organization` | `OrganizationSummary`: `uuid`, `state`, `name`, `hub` — the hub the organization belongs to (`OrganizationHub`: `uuid`, `name`, or `null`) — or `null` |
| `alert` | The compliance alert attached to the transaction (`TransactionAlert`), or `null`: `uuid`, `state` (`OPEN`, `RESOLVED`, `DISMISSED`, `DECLARATED`, `CONFIRMED`), `severity` (`SUCCESS`, `WARNING`, `CRITICAL`), `type` (`KYT`, `KYC_EXPIRE`, `SUSPICIOUS_ACTIVITY`, `AML`, `SANCTIONS`), `description`, `confidence` (confidence of the analysis, 0–100), `recommendation` (suggested action), `factors` (elements that weighed in the analysis), `sources` (the observations analysed), `history` (state changes of the alert), `incidentKey` (groups the alerts of a same incident), `createdAt`, `updatedAt`, `user` (the customer), `assignee` (the compliance officer), `organization` — `factors`, `history`, `user`, `assignee` and `organization` are kept as the API gives them (`mixed`) |

An unknown uuid or reference, or a transaction outside your organization, answers `404 unknown_transaction`.

Every transaction is born `ANALYZING`, the compliance analysis — the internal legs too. A clean verdict sends an incoming transaction to `COMPLETED`, then the EUR account or the wallet is credited; an outgoing one to `TRANSFERING` — the wire or the on-chain send executes — then `COMPLETED` at its confirmation. An alert, or a crypto deposit on a frozen wallet, holds it in `PENDING`: an `alert` is attached and the compliance of your organization becomes the `assignee`. The compliance then freezes it (`PENDING` → `FROZEN`), validates it (`PENDING` or `FROZEN` → `COMPLETED` for an incoming transaction, `TRANSFERING` for an outgoing one; the alert is `RESOLVED`), refuses it (`PENDING` or `FROZEN` → `FAILED`) or seizes it (`FROZEN` → `SEIZED`); an execution that fails also ends `FAILED` (`TRANSFERING` → `FAILED`). `COMPLETED`, `FAILED` and `SEIZED` are terminal. A failed incoming transaction was never credited; a failed outgoing one releases its reserve or re-credits the wallet. Two exceptions appear in the list: a crypto deposit that failed on chain is recorded `FAILED` right away, and the return or the seizure of a refused or seized deposit is a separate outgoing transaction, born `TRANSFERING`. The internal legs (`silent`) go through the analysis like the others and send no event.

## Validate

```
$client->transaction->validate(string|Transaction $transaction): void
```

Clears a transaction `PENDING` or `FROZEN`: **the funds move** — a deposit becomes `COMPLETED` and is credited, a withdrawal becomes `TRANSFERING` and leaves —, and the open alert of the transaction is closed.

Needs a session of the compliance of the customer of the transaction — the administrators and the compliance administrators of the organization, and a compliance officer for the customers of its branch ([Configuration](../configuration.md#session)); a client built on an API key gets an `InvalidArgumentException` before any request. `transaction` is its uuid or a model — the reference is not accepted here.

```php
<?php

$client->transaction->validate('TRANSACTION_UUID');
```

## Complete

```
$client->transaction->complete(string|Transaction $transaction): void
```

Ends a withdrawal `TRANSFERING` whose transfer went through: `COMPLETED`.

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->complete('TRANSACTION_UUID');
```

## Freeze

```
$client->transaction->freeze(string|Transaction $transaction): void
```

Holds a transaction `PENDING`: `FROZEN`. The compliance administrators of your organization are emailed.

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->freeze('TRANSACTION_UUID');
```

## Fail

```
$client->transaction->fail(string|Transaction $transaction, ?string $iban = null, ?string $bic = null, ?string $bank = null): void
```

Refuses a transaction `PENDING` or `FROZEN`: `FAILED`, and the customer is refunded — a deposit sent back, a withdrawal released. **For a bank deposit, the account given replaces the bank details of the customer** before the refund is sent there — even when the decision then loses to another one (`409 transaction_already_decided`). On any other transaction, or for a customer without bank details, it is ignored.

| Argument | Type | Description |
|---|---|---|
| `iban`, `bic`, `bank` | `?string` | For a bank deposit, the account it is refunded to. Leave them out to refund the account on file |

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->fail('TRANSACTION_UUID', iban: 'FR7630006000011234567890189', bic: 'AGRIFRPP');
```

## Seize

```
$client->transaction->seize(string|Transaction $transaction, ?string $iban = null, ?string $beneficiary = null, ?string $reference = null, ?string $bic = null, ?string $bank = null, ?string $address = null, ?string $tag = null): void
```

Seizes a transaction `FROZEN`: `SEIZED`, and **the funds go to the destination given** — a crypto seizure takes deposits only (`422 custody_seizure_deposit_only`). The SDK refuses before any request a bank account that misses a part, an address left out, or both kinds of destination at once; the API checks the IBAN (`422 invalid_iban`) and the address for the asset.

| Argument | Type | Description |
|---|---|---|
| `iban`, `beneficiary`, `reference` | `?string` | A bank deposit: the account the funds go to, who holds it, and the reference of the decision — all three |
| `bic`, `bank` | `?string` | A bank deposit: the BIC and the name of the bank, optional |
| `address`, `tag` | `?string` | A crypto deposit: the address the funds go to, and its tag where the network needs one |

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->seize('TRANSACTION_UUID', iban: 'FR7630006000011234567890189', beneficiary: 'Trésor public', reference: 'SEIZURE-2026-12');
```

## Escalate

```
$client->transaction->escalate(string|Transaction $transaction): void
```

Hands a transaction `PENDING` or `FROZEN` to a compliance administrator above the customer — the owner when there is none —, who is emailed. Its state does not change; one already with a compliance administrator, an administrator or the owner answers `409 transaction_already_escalated`, and `422 transaction_no_compliance_admin_available` when nobody can take it.

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->escalate('TRANSACTION_UUID');
```

## Request

```
$client->transaction->request(string|Transaction $transaction): void
```

Asks a compliance administrator, an administrator or the owner above the customer for their opinion, by email. Its state does not change; the same refusals as `escalate`.

The same session and the same `transaction` as `validate`.

```php
<?php

$client->transaction->request('TRANSACTION_UUID');
```

## Errors

In addition to the [common errors](../errors.md#common-errors):

| Status | `errorCode` | Meaning |
|---|---|---|
| `400` | `invalid_transaction_state` | `status` is not one of the transaction states |
| `404` | `unknown_user` | `list`: unknown `user` |
| `404` | `unknown_asset` | `list`: unknown `asset` |
| `403` | `not_compliance` | A decision: the caller is not the compliance of the customer |
| `404` | `unknown_transaction` | Unknown uuid or reference, or outside your organization |
| `409` | `transaction_already_decided` | A decision: the transaction was decided in the meantime |
| `409` | `transaction_already_escalated` | `escalate`, `request`: the transaction is already with a compliance administrator, an administrator or the owner |
| `422` | `invalid_transition` | A decision: the transaction is not in the state the action needs |
| `422` | `transaction_no_compliance_admin_available` | `escalate`, `request`: nobody can take the transaction |
| `422` | `invalid_iban` | `fail`, `seize`: the IBAN is not valid |
| `422` | `custody_seizure_deposit_only` | `seize`: a crypto withdrawal is not seized |
| `422` | `seizure_target_invalid` | `seize`: the address is not one of the network of the asset |
| `422` | `seizure_target_tag_required` | `seize`: the network asks for a `tag` |
| `422` | `custody_seizure_wallet_unresolved` | `seize`: the wallet of the crypto deposit cannot be found |
| `422` | `custody_seizure_org_unresolved` | `seize`: the organization of the wallet of the crypto deposit cannot be found |
| `503` | `custody_address_unverifiable` | `seize`: the address could not be checked right now |

## Related

- [Bank accounts](bank.md) — EUR withdrawals return a transaction uuid
- [Custody wallets](custody.md) — on-chain withdrawals return a transaction uuid
- [Pagination](../concepts.md#pagination) — `limit` up to 100 on this list
- [Webhooks](webhooks.md) — `bank.transaction`, `custody.transaction`, `alert.opened`, `alert.status`
