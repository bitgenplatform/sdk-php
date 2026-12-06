<?php

declare(strict_types=1);

namespace Bitgen\Sdk;

use Bitgen\Sdk\Http\ApiKeyCredentials;
use Bitgen\Sdk\Http\BaseUrl;
use Bitgen\Sdk\Http\Credentials;
use Bitgen\Sdk\Http\CurlTransport;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Http\Timeout;
use Bitgen\Sdk\Resource\AccountResource;
use Bitgen\Sdk\Resource\ApikeysResource;
use Bitgen\Sdk\Resource\AuthResource;
use Bitgen\Sdk\Resource\AssetResource;
use Bitgen\Sdk\Resource\BankResource;
use Bitgen\Sdk\Resource\AutotradingResource;
use Bitgen\Sdk\Resource\BotResource;
use Bitgen\Sdk\Resource\CollaboratorResource;
use Bitgen\Sdk\Resource\CoreResource;
use Bitgen\Sdk\Resource\CustodyResource;
use Bitgen\Sdk\Resource\CustomerResource;
use Bitgen\Sdk\Resource\DashboardResource;
use Bitgen\Sdk\Resource\InvoiceResource;
use Bitgen\Sdk\Resource\AlertResource;
use Bitgen\Sdk\Resource\HubResource;
use Bitgen\Sdk\Resource\ExtensionResource;
use Bitgen\Sdk\Resource\IdentityResource;
use Bitgen\Sdk\Resource\InvitationResource;
use Bitgen\Sdk\Resource\OrganizationResource;
use Bitgen\Sdk\Resource\RuleResource;
use Bitgen\Sdk\Resource\SearchResource;
use Bitgen\Sdk\Resource\StakingResource;
use Bitgen\Sdk\Resource\TradingResource;
use Bitgen\Sdk\Resource\TransactionResource;
use Bitgen\Sdk\Resource\WebhooksResource;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * Entry point of the SDK: one instance per set of credentials — an API key, or the login and password of a user —
 * and the resources hang off it (`$client->customer`, `$client->bank`, `$client->custody`, `$client->trading`,
 * `$client->transaction`, `$client->staking`, `$client->core`, `$client->webhooks`, `$client->apikeys`,
 * `$client->asset`, `$client->bot`, `$client->account`, `$client->organization`, `$client->collaborator`,
 * `$client->invitation`). An invalid configuration throws an InvalidArgumentException here, before any request
 * is sent.
 *
 * ```php
 * $client = new BitgenClient(scope: 'YOUR_ORGANIZATION_SCOPE', apiKey: 'YOUR_API_KEY', env: Env::SANDBOX);
 * $client = new BitgenClient(login: 'user@example.com', password: 'THEIR_PASSWORD'); // the scope is chosen after signing in
 * ```
 */
class BitgenClient
{
    /** The session of a user: sign-in, second factor, sign-out */
    public readonly AuthResource $auth;
    /** The customers of the organization: creation, listing, accounts */
    public readonly CustomerResource $customer;
    /** The EUR account of each customer */
    public readonly BankResource $bank;
    /** The crypto wallets of each customer, per asset: deposit addresses, balances, on-chain withdrawals */
    public readonly CustodyResource $custody;
    /** Purchases and sales of crypto for a customer, through the exchange of the platform */
    public readonly TradingResource $trading;
    /** The journal of the fiat and crypto movements of the organization, read-only */
    public readonly TransactionResource $transaction;
    /** Staking positions of the customers: providers, movements, rewards, portfolio */
    public readonly StakingResource $staking;
    /** The catalogue of the connectors of the platform, read-only */
    public readonly CoreResource $core;
    /** The deliveries of the events of the organization to an endpoint: setup, subscriptions, logs, `verify()` */
    public readonly WebhooksResource $webhooks;
    /** The keys of the organization and the journal of their calls, read-only */
    public readonly ApikeysResource $apikeys;
    /** The catalogue of assets, tickers and EUR price histories */
    public readonly AssetResource $asset;
    /** The technical customers the organization runs for its own account, and the modules they serve */
    public readonly BotResource $bot;
    /** The module that invests for the organization's own account: strategies, guard rails, curve, journal, portfolio */
    public readonly AutotradingResource $autotrading;
    /** The account of the signed-in person, and the public calls around a session */
    public readonly AccountResource $account;
    /** The organizations of the caller */
    public readonly OrganizationResource $organization;
    /** The people of an organization and the roles they hold */
    public readonly CollaboratorResource $collaborator;
    /** The invitations received and sent */
    public readonly InvitationResource $invitation;
    /** People, hubs and organizations found from a few characters typed */
    public readonly SearchResource $search;
    /** The extensions of the BITGEN store, and the ones an organization installed */
    public readonly ExtensionResource $extension;
    /** The verification of a person (KYC) or of a business (KYB): questionnaire, documents, renewal, review */
    public readonly IdentityResource $identity;
    /** The figures of a home screen: the dashboard of an organization and the one of a customer */
    public readonly DashboardResource $dashboard;

    /** The invoices of the organization, and the link to their PDF */
    public readonly InvoiceResource $invoice;

    /** The compliance alerts of the organization, and what its compliance does with them */
    public readonly AlertResource $alert;

    /** The hubs of the signed-in person: their members, their organizations, their subscription */
    public readonly HubResource $hub;

    /** The compliance rules of the organization: the knowledge its analysis reads, and the import of PDFs */
    public readonly RuleResource $rule;

    private readonly HttpClient $http;

    /**
     * Exactly one way to authenticate: `$apiKey`, `$login` with `$password`, or `$token`.
     *
     * @param string|null $scope    uuid of the organization the calls are made in (`BITGEN-Scope` header) — required with
     *                              `$apiKey`; a session may sign in without it and be given it by `useScope()`
     * @param string|null $apiKey   the raw key of a machine integration (`Api-key` header)
     * @param string      $env      target environment, one of the `Env` constants — `Env::PRODUCTION` by default
     * @param string|null $host     custom hostname (bare: no scheme, port or path), used instead of `$env`
     * @param int|null    $port     port — with `$host` (default 80) or `Env::LOCALHOST` (default 3002)
     * @param bool        $isSsl    `https` (default) or `http`, with `$host`
     * @param int|float   $timeout  request timeout in seconds, `30` by default, `0` = none
     * @param string|null $login    email of the user to sign in as, with `$password`
     * @param string|null $password their password
     * @param string|null $token    token of a session already open, sent as is and never renewed
     * @param bool        $remember with `$login` / `$password`: a session of a week instead of an hour
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        ?string $scope = null,
        ?string $apiKey = null,
        string $env = Env::PRODUCTION,
        ?string $host = null,
        ?int $port = null,
        bool $isSsl = true,
        int|float $timeout = Timeout::DEFAULT,
        ?string $login = null,
        ?string $password = null,
        ?string $token = null,
        bool $remember = false,
    ) {
        // A key always names its organization; a session may choose it after signing in
        if ($scope !== null || $apiKey !== null) {
            self::requireHeaderValue($scope ?? '', 'scope');
        }

        $http = new HttpClient(
            new CurlTransport(),
            $scope,
            self::resolveCredentials($apiKey, $login, $password, $token, $remember),
            BaseUrl::resolve($env, $host, $port, $isSsl),
            Timeout::toMilliseconds($timeout),
            'bitgen-sdk-php/' . Version::VERSION,
        );

        $this->auth = new AuthResource($http);
        $this->customer = new CustomerResource($http);
        $this->bank = new BankResource($http);
        $this->custody = new CustodyResource($http);
        $this->trading = new TradingResource($http);
        $this->transaction = new TransactionResource($http);
        $this->core = new CoreResource($http);
        $this->staking = new StakingResource($http, $this->core);
        $this->webhooks = new WebhooksResource($http);
        $this->apikeys = new ApikeysResource($http);
        $this->asset = new AssetResource($http);
        $this->bot = new BotResource($http);
        $this->autotrading = new AutotradingResource($http);
        $this->account = new AccountResource($http);
        $this->organization = new OrganizationResource($http);
        $this->collaborator = new CollaboratorResource($http);
        $this->invitation = new InvitationResource($http);
        $this->search = new SearchResource($http);
        $this->extension = new ExtensionResource($http);
        $this->identity = new IdentityResource($http);
        $this->dashboard = new DashboardResource($http);
        $this->invoice = new InvoiceResource($http);
        $this->alert = new AlertResource($http);
        $this->hub = new HubResource($http);
        $this->rule = new RuleResource($http);
        $this->http = $http;
    }

    /**
     * Work in this organization from now on — its uuid replaces the `scope` of the configuration, the credentials stay.
     * With a session, it is how the organization chosen among the `organizations` of the sign-in is given.
     */
    public function useScope(string $scope): void
    {
        self::requireHeaderValue($scope, 'scope');
        $this->http->useScope($scope);
    }

    /**
     * The credentials of the configuration: exactly one way among a key, a login with its password, and a token of a
     * session already open. The values are checked here, before any request, and never echoed in a message.
     *
     * @throws InvalidArgumentException
     */
    private static function resolveCredentials(?string $apiKey, ?string $login, ?string $password, ?string $token, bool $remember): Credentials
    {
        $ways = [$apiKey !== null, $login !== null || $password !== null, $token !== null];
        if (count(array_filter($ways)) !== 1) {
            throw new InvalidArgumentException('exactly one of apiKey, login with password, and token is needed');
        }
        if ($apiKey !== null) {
            self::requireHeaderValue($apiKey, 'apiKey');

            return new ApiKeyCredentials($apiKey);
        }
        if ($token !== null) {
            self::requireHeaderValue($token, 'token');

            return new SessionCredentials(null, null, $remember, $token);
        }
        // login and password travel in a body, not in a header: any non-empty string goes
        self::requireText($login, 'login');
        self::requireText($password, 'password');

        return new SessionCredentials($login, $password, $remember, null);
    }

    /** A value the API receives in a body and that must not be empty — the value itself is never echoed */
    private static function requireText(?string $value, string $name): void
    {
        if ($value === null || Text::isBlank($value)) {
            throw new InvalidArgumentException(sprintf('%s must be a non-empty string', $name));
        }
    }

    /** Non-empty printable ASCII (a header value) — the value itself is never echoed */
    private static function requireHeaderValue(string $value, string $name): void
    {
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('%s must be a non-empty string', $name));
        }
        if (preg_match('/^[\x20-\x7E]+\z/', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('%s contains invalid characters (printable ASCII expected)', $name));
        }
    }
}
