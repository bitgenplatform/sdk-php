<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Collaboration;
use Bitgen\Sdk\Model\CollaborationRole;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\Locale;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\OrganizationCategory;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use Bitgen\Sdk\Support\UserId;
use InvalidArgumentException;

/**
 * `/customer`, `/account` — the customers of the organization (`$client->customer`). Freezing an account and
 * writing its address are the compliance's, with a session; removing one is kept for BITGEN's administrators.
 *
 * @phpstan-import-type UserRef from UserId
 */
class CustomerResource
{
    /** The roles `create` gives: the plain customer, then the collaborators up to the administrator */
    private const ROLES = [
        CollaborationRole::USER,
        CollaborationRole::EMPLOYEE,
        CollaborationRole::DEV,
        CollaborationRole::RESPONSIBLE,
        CollaborationRole::COMPLIANCE,
        CollaborationRole::COMPLIANCE_ADMIN,
        CollaborationRole::ADMIN,
    ];

    /** The details `update` writes under `account`, with the length of their column: beyond it, the API fails */
    private const DETAILS = ['firstname' => 255, 'lastname' => 255, 'email' => 512, 'phoneZone' => 6, 'fin' => 100];

    /** `phone_number` is a signed integer column */
    private const PHONE_MAX = 2147483647;

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Create a customer of the organization — or, with `$role`, a collaborator — or invite an existing,
     * KYC-validated account to it. By default an activation email is sent: the account stays `CREATED` and
     * invisible to the financial routes (bank, custody, trading, staking) until they activate (`$needActivation:
     * false` skips it).
     *
     * @param string             $email          login of the customer
     * @param string|null        $manager        uuid of the collaborator of the organization who follows the person — required with an API key; with a session, the person signed in follows them and this value is not read (BITGEN's administrators excepted)
     * @param string|null        $fin            tax identification number, 100 characters max
     * @param bool|null          $needActivation default true: activation email, account `CREATED` until activated — false: usable right away, no email
     * @param bool|null          $notify         default true: the customer receives BITGEN's emails (newsletter) — false: none
     * @param bool|null          $canLogin       default true: the customer may sign in to the BITGEN web application — false: they cannot, and the activation answers only their uuid instead of a session
     * @param string|null        $locale         `FR` (default) or `EN` — a `Locale` constant
     * @param string|null        $organization   category: `CUSTOMER` (default) or `B2B` (also opens a KYB file) — an `OrganizationCategory` constant; `BUSINESS` is reserved to platform administrators
     * @param string|null        $role           default `CollaborationRole::USER`, a customer; `EMPLOYEE`, `DEV`, `RESPONSIBLE`, `COMPLIANCE`, `COMPLIANCE_ADMIN` or `ADMIN` make the person a collaborator — given only if the manager holds it, or a higher one: otherwise the person is created as a customer, without an error
     *
     * @throws InvalidArgumentException `$organization` is not an `OrganizationCategory` (`BUSINESS` included), `$locale` is not `FR` or `EN`, `$role` is not a role `create` gives, `$manager` is empty, or missing with an API key
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     */
    public function create(
        string $email,
        ?string $manager = null,
        ?string $firstname = null,
        ?string $lastname = null,
        ?string $fin = null,
        ?bool $needActivation = null,
        ?bool $notify = null,
        ?bool $canLogin = null,
        ?string $locale = null,
        ?string $organization = null,
        ?string $role = null,
    ): Created {
        if ($manager !== null && trim($manager) === '') {
            throw new InvalidArgumentException('manager must be a non-empty string');
        }
        if ($manager === null && !$this->http->hasSession()) {
            throw new InvalidArgumentException('manager is required with an API key: the uuid of the collaborator who follows the person');
        }
        $body = [
            'account' => self::compact([
                'email' => $email,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'fin' => $fin,
                'needActivation' => $needActivation,
                'notify' => $notify,
                'canLogin' => $canLogin,
            ]),
            // The organization is always the scope: a caller never picks another one
            'group' => self::compact([
                'manager' => $manager,
                'role' => $role === null ? null : Enum::ensure($role, self::ROLES, 'role'),
                'organization' => $this->http->scope(),
            ]),
            'locale' => self::locale($locale),
            // `BUSINESS` is reserved to platform administrators: refused here, like any string outside the list
            'organization' => $organization === null ? null : Enum::ensure($organization, OrganizationCategory::VALUES, 'organization'),
        ];

        return Created::fromArray(Cast::answer($this->http->post('/customer', self::compact($body))));
    }

    /**
     * The customers of the organization — a freshly created one appears as `CREATED`
     *
     * @param bool|null   $includeClosed also the `CLOSED` customers
     * @param string|null $manager       only the customers directly managed by this collaborator (uuid)
     * @param bool|null   $strict        with a session, only the customers of the organization of the scope — a key is always bounded to it
     *
     * @return Page<Customer>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null, ?string $manager = null, ?bool $strict = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/customer', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed, 'manager' => $manager, 'strict' => $strict])),
            Customer::fromArray(...),
        );
    }

    /**
     * One account, by uuid (or email) or by model
     *
     * @param UserRef $user
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Created|Customer|Account|UserSummary|OrderUser $user): Account
    {
        return Account::fromArray(Cast::answer($this->http->get('/account/' . Path::segment(UserId::resolve($user), 'user'))));
    }

    /**
     * Update an account — a field left out keeps its value. A key writes the settings: theme, locale,
     * notifications. The details — names, email, phone, tax number — need a session: the person may change their
     * own `$email` and `$fin`, the compliance of the organization all of them; for anybody else, the API writes none
     * and answers all the same.
     *
     * @param UserRef                                     $user
     * @param string|null                                 $locale        `FR` or `EN` — a `Locale` constant
     * @param array{login?: bool, newsletter?: bool}|null $notifications
     * @param string|null                                 $firstname     255 characters max
     * @param string|null                                 $lastname      255 characters max
     * @param string|null                                 $email         changes the login as well — 512 characters max
     * @param string|null                                 $phoneZone     the country calling code, such as `+33` — 6 characters max
     * @param int|string|null                             $phoneNumber   without its zone nor its leading zero, such as `612345678` — a whole number up to 2147483647, or its digits
     * @param string|null                                 $fin           tax identification number, 100 characters max
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key and a detail is given — nothing was sent
     */
    public function update(
        string|Created|Customer|Account|UserSummary|OrderUser $user,
        ?string $theme = null,
        ?string $locale = null,
        ?array $notifications = null,
        ?string $firstname = null,
        ?string $lastname = null,
        ?string $email = null,
        ?string $phoneZone = null,
        int|string|null $phoneNumber = null,
        ?string $fin = null,
    ): void {
        $path = '/account/' . Path::segment(UserId::resolve($user), 'user');
        $account = self::details(['firstname' => $firstname, 'lastname' => $lastname, 'email' => $email, 'phoneZone' => $phoneZone, 'fin' => $fin]);
        if ($phoneNumber !== null) {
            $account['phoneNumber'] = self::phoneNumber($phoneNumber);
        }
        if ($account !== []) {
            $this->http->requireSession('$client->customer->update() with $firstname, $lastname, $email, $phoneZone, $phoneNumber or $fin');
        }
        $action = self::compact(['theme' => $theme, 'locale' => self::locale($locale)]);
        $body = self::compact(['action' => $action === [] ? null : $action, 'notifications' => $notifications, 'account' => $account]);
        $this->http->put($path, $body);
    }

    /**
     * Freezes an account, by uuid: every session of it ends, and it stays blocked until `unfreeze()`. A session of
     * the compliance
     *
     * @param UserRef $user
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function freeze(string|Created|Customer|Account|UserSummary|OrderUser $user): void
    {
        $this->http->requireSession('$client->customer->freeze()');
        $this->http->patch('/account/freeze/' . Path::segment(UserId::resolve($user), 'user'));
    }

    /**
     * Makes an account, by uuid, `ENABLED` — whatever its state, frozen or not: only unfreeze an account you froze.
     * A session of the compliance
     *
     * @param UserRef $user
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function unfreeze(string|Created|Customer|Account|UserSummary|OrderUser $user): void
    {
        $this->http->requireSession('$client->customer->unfreeze()');
        $this->http->patch('/account/unfreeze/' . Path::segment(UserId::resolve($user), 'user'));
    }

    /**
     * The postal address of an account, in the three forms of `$client->account->address()` — a session of the
     * compliance
     *
     * @param UserRef $user
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function address(
        string|Created|Customer|Account|UserSummary|OrderUser $user,
        ?string $address = null,
        ?string $uuid = null,
        ?string $main = null,
        ?bool $asDefault = null,
    ): void {
        $this->http->requireSession('$client->customer->address()');
        $this->http->put('/account/address/' . Path::segment(UserId::resolve($user), 'user'), self::compact([
            'address' => $address,
            'uuid' => $uuid,
            'main' => $main,
            'asDefault' => $asDefault,
        ]));
    }

    /**
     * The links of an account, active ones — revoked ones with `$includeRevoked`. Only the links to the
     * organizations the caller may read the people of are answered. Not paginated
     *
     * @param UserRef $user
     *
     * @return Page<Collaboration>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function collaborations(string|Created|Customer|Account|UserSummary|OrderUser $user, ?bool $includeRevoked = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/account/' . Path::segment(UserId::resolve($user), 'user') . '/collaborations', ['includeRevoked' => $includeRevoked])),
            Collaboration::fromArray(...),
        );
    }

    /**
     * Removes an account, by uuid — kept for BITGEN's administrators, with a session. A person who also belongs to
     * other organizations only loses their link to this one; otherwise the account is closed.
     *
     * @param UserRef     $user
     * @param string|null $rebalanceTo the uuid of the account that takes over the people this one was responsible for
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function remove(string|Created|Customer|Account|UserSummary|OrderUser $user, ?string $rebalanceTo = null): void
    {
        $this->http->requireSession('$client->customer->remove()');
        $path = '/account/' . Path::segment(UserId::resolve($user), 'user');
        if ($rebalanceTo !== null && Text::isBlank($rebalanceTo)) {
            throw new InvalidArgumentException('rebalanceTo must be a non-empty string');
        }
        $this->http->delete($path, self::compact(['rebalanceTo' => $rebalanceTo]));
    }

    /**
     * The details given to `update`, each one checked against its column
     *
     * @param array<string, string|null> $values
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException
     */
    private static function details(array $values): array
    {
        $details = [];
        foreach ($values as $name => $value) {
            if ($value === null) {
                continue;
            }
            $max = self::DETAILS[$name];
            if (Text::isBlank($value) || mb_strlen($value, 'UTF-8') > $max) {
                throw new InvalidArgumentException($name . ' must be a non-empty string of at most ' . $max . ' characters');
            }
            $details[$name] = $value;
        }

        return $details;
    }

    /**
     * A phone number without its zone, as a whole number or the string of its digits
     *
     * @throws InvalidArgumentException
     */
    private static function phoneNumber(int|string $value): int|string
    {
        $valid = is_int($value) ? $value >= 0 : preg_match('/^[0-9]+$/', $value) === 1;
        if (!$valid || (float) $value > self::PHONE_MAX) {
            throw new InvalidArgumentException('phoneNumber must be a whole number from 0 to ' . self::PHONE_MAX . ', or the string of its digits');
        }

        return $value;
    }

    /**
     * `FR` or `EN` — a string outside `Locale::VALUES` is a caller's mistake, refused before any request
     *
     * @throws InvalidArgumentException
     */
    private static function locale(?string $locale): ?string
    {
        return $locale === null ? null : Enum::ensure($locale, Locale::VALUES, 'locale');
    }

    /**
     * The entries that were given: a null value — or an empty array — is not sent
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function compact(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
