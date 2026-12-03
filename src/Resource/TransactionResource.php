<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Asset;
use Bitgen\Sdk\Model\AssetRef;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\Transaction;
use Bitgen\Sdk\Model\TransactionDirection;
use Bitgen\Sdk\Model\TransactionSource;
use Bitgen\Sdk\Model\TransactionState;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\AssetId;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use Bitgen\Sdk\Support\UserId;
use InvalidArgumentException;

/**
 * `/transaction` — the unified journal of the fiat and crypto movements of the organization (`$client->transaction`):
 * read with an API key or a session, decided by the compliance of the organization with a session — with real effects.
 *
 * @phpstan-import-type UserRef from UserId
 */
class TransactionResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The transactions of the organization, optionally filtered — `$limit` up to 100 on this route
     *
     * @param UserRef|null               $user      only the transactions of this customer (unknown → `404 unknown_user`)
     * @param string|null                $status    only this state — a `TransactionState` constant
     * @param string|null                $source    `BANK` or `CUSTODY` — a `TransactionSource` constant
     * @param string|null                $direction `IN` or `OUT` — a `TransactionDirection` constant
     * @param string|Asset|AssetRef|null $asset     only this asset (ISO code, uuid or model)
     *
     * @return Page<Transaction>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(
        string|Created|Customer|Account|UserSummary|OrderUser|null $user = null,
        ?string $status = null,
        ?string $source = null,
        ?string $direction = null,
        string|Asset|AssetRef|null $asset = null,
        ?int $offset = null,
        ?int $limit = null,
    ): Page {
        $query = [
            'user' => $user === null ? null : UserId::resolve($user),
            'status' => $status === null ? null : Enum::ensure($status, TransactionState::VALUES, 'status'),
            'source' => $source === null ? null : Enum::ensure($source, TransactionSource::VALUES, 'source'),
            'direction' => $direction === null ? null : Enum::ensure($direction, TransactionDirection::VALUES, 'direction'),
            'asset' => $asset === null ? null : AssetId::resolve($asset),
            'offset' => $offset,
            'limit' => $limit,
        ];

        return Page::fromArray(Cast::answer($this->http->get('/transaction', $query)), Transaction::fromArray(...));
    }

    /**
     * One transaction, by uuid, by reference, or by model
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Transaction $transaction): Transaction
    {
        return Transaction::fromArray(Cast::answer($this->http->get('/transaction/' . Path::segment($transaction instanceof Transaction ? $transaction->uuid : $transaction, 'transaction'))));
    }

    /**
     * Clears a transaction `PENDING` or `FROZEN`: the funds move — a deposit is credited, a withdrawal leaves
     * (`TRANSFERING`) — and the open alert of the transaction is closed. A session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function validate(string|Transaction $transaction): void
    {
        $this->decide('validate', $transaction);
    }

    /**
     * Ends a withdrawal `TRANSFERING`: `COMPLETED`. A session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function complete(string|Transaction $transaction): void
    {
        $this->decide('complete', $transaction);
    }

    /**
     * Holds a transaction `PENDING`: `FROZEN` — the compliance administrators of the organization are emailed. A
     * session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function freeze(string|Transaction $transaction): void
    {
        $this->decide('freeze', $transaction);
    }

    /**
     * Fails a transaction `PENDING` or `FROZEN`: `FAILED`, and the customer is refunded. For a bank deposit, the account
     * given **replaces the bank details of the customer** before the refund is sent there. A session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function fail(string|Transaction $transaction, ?string $iban = null, ?string $bic = null, ?string $bank = null): void
    {
        $this->decide('fail', $transaction, self::compact(['iban' => $iban, 'bic' => $bic, 'bank' => $bank]));
    }

    /**
     * Seizes a transaction `FROZEN`: `SEIZED`, the funds go to the destination given — a bank account (`$iban`,
     * `$beneficiary`, `$reference`, and `$bic`, `$bank`) for a bank transaction, an address (`$address`, and `$tag`) for a
     * crypto deposit, never both. A session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function seize(
        string|Transaction $transaction,
        ?string $iban = null,
        ?string $beneficiary = null,
        ?string $reference = null,
        ?string $bic = null,
        ?string $bank = null,
        ?string $address = null,
        ?string $tag = null,
    ): void {
        $toBank = $iban !== null || $beneficiary !== null || $reference !== null || $bic !== null || $bank !== null;
        $toAddress = $address !== null || $tag !== null;
        if ($toBank === $toAddress) {
            throw new InvalidArgumentException('a seizure goes to a bank account ($iban, $beneficiary, $reference) or to an $address, never both');
        }
        $required = $toBank ? ['iban' => $iban, 'beneficiary' => $beneficiary, 'reference' => $reference] : ['address' => $address];
        foreach ($required as $name => $value) {
            if ($value === null || Text::isBlank($value)) {
                throw new InvalidArgumentException(sprintf('%s must be a non-empty string', $name));
            }
        }
        $destination = $toBank
            ? ['iban' => $iban, 'beneficiary' => $beneficiary, 'reference' => $reference, 'bic' => $bic, 'bank' => $bank]
            : ['address' => $address, 'tag' => $tag];
        $this->decide('seize', $transaction, self::compact($destination));
    }

    /**
     * Hands a transaction `PENDING` or `FROZEN` to a compliance administrator of the hierarchy — or the owner — who is
     * emailed. A session of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function escalate(string|Transaction $transaction): void
    {
        $this->decide('escalate', $transaction);
    }

    /**
     * Asks the hierarchy — compliance administrator, administrator, or the owner — for its opinion, by email. A session
     * of the compliance
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function request(string|Transaction $transaction): void
    {
        $this->decide('request', $transaction);
    }

    /**
     * @param array<string, string> $body
     *
     * @throws BitgenException
     * @throws InvalidArgumentException
     */
    private function decide(string $action, string|Transaction $transaction, array $body = []): void
    {
        $this->http->requireSession('$client->transaction->' . $action . '()');
        $uuid = $transaction instanceof Transaction ? $transaction->uuid : $transaction;
        $this->http->patch('/transaction/' . Path::segment($uuid, 'transaction'), ['action' => $action] + $body);
    }

    /**
     * @param array<string, string|null> $values
     *
     * @return array<string, string>
     */
    private static function compact(array $values): array
    {
        return array_filter($values, static fn (?string $value): bool => $value !== null);
    }
}
