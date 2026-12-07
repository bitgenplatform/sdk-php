<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Collaboration;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Locale;
use Bitgen\Sdk\Model\Me;
use Bitgen\Sdk\Model\TfaMode;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use InvalidArgumentException;

/**
 * The account of the signed-in person (`$client->account`): what they see of themselves, what they may change,
 * and the four public calls around a session — a forgotten password, signing up, activating. An account of
 * someone else is read and written through `$client->customer`.
 *
 * Everything but those four needs a session: a client built on an API key is refused before any request.
 */
class AccountResource
{
    private const SECURITY_PATH = '/account/security/password';
    private const REGISTER_PATH = '/account/register';

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The whole account: identity file, organizations with their links, settings, security, session in use
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key, which this call needs a session for
     */
    public function get(): Me
    {
        $this->http->requireSession('$client->account->get()');

        return Me::fromArray(Cast::answer($this->http->request('GET', '/account', unscoped: true)));
    }

    /**
     * The settings of the account — a field left out keeps its value
     *
     * @param array{login?: bool, newsletter?: bool}|null $notifications what BITGEN emails the person
     * @param string|null                                 $email         changes the email, and the login with it
     * @param string|null                                 $fin           tax identification number, 100 characters max
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function update(
        ?string $theme = null,
        ?string $locale = null,
        ?array $notifications = null,
        ?string $email = null,
        ?string $fin = null,
    ): void {
        $this->http->requireSession('$client->account->update()');
        $action = self::compact(['theme' => $theme, 'locale' => $locale === null ? null : Enum::ensure($locale, Locale::VALUES, 'locale')]);
        $account = self::compact(['email' => $email, 'fin' => $fin]);
        $body = self::compact([
            'action' => $action === [] ? null : $action,
            'notifications' => $notifications,
            'account' => $account === [] ? null : $account,
        ]);
        $this->http->put('/account', $body);
    }

    /**
     * The postal address of the account — BITGEN opens this one to the compliance of the organization.
     * Three forms: `$address` alone writes the first one, `$uuid` with `$address` rewrites that one
     * (`$asDefault` makes it the main address), `$main` promotes an address already known.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function address(?string $address = null, ?string $uuid = null, ?string $main = null, ?bool $asDefault = null): void
    {
        $this->http->requireSession('$client->account->address()');
        $this->http->put('/account/address', self::compact([
            'address' => $address,
            'uuid' => $uuid,
            'main' => $main,
            'asDefault' => $asDefault,
        ]));
    }

    /**
     * Changes the password, and **ends every session of the account** — the one that made the call included.
     * Neither password ever appears in a BitgenException.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function password(string $oldPassword, string $password): void
    {
        $this->http->requireSession('$client->account->password()');
        $this->http->put('/account/password', ['oldPassword' => $oldPassword, 'password' => $password], self::secrets($oldPassword, $password));
    }

    /**
     * Turns the second factor on with the secret just read, or off — the code of the authenticator either way
     *
     * @param string $mode   `TfaMode::ENABLED` or `TfaMode::DISABLED`
     * @param string $code   the six digits of the authenticator of the person
     * @param string|null $secret turning it on: the secret read in `get()`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function tfa(string $mode, string $code, ?string $secret = null): void
    {
        $this->http->requireSession('$client->account->tfa()');
        $body = self::compact(['mode' => Enum::ensure($mode, TfaMode::VALUES, 'mode'), 'code' => $code, 'secret' => $secret]);
        $this->http->put('/account/tfa', $body, self::secrets($secret));
    }

    /**
     * The anti-phishing sentence BITGEN repeats in its emails, so the person recognizes them
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function phishing(string $phishing): void
    {
        $this->http->requireSession('$client->account->phishing()');
        $this->http->put('/account/phishing', ['phishing' => $phishing]);
    }

    /**
     * The active links of the person — the revoked ones with `$includeRevoked`. Not paginated, and the links
     * awaiting an answer are not here: they are in `get()`, among the organizations.
     *
     * @return Page<Collaboration>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function collaborations(?bool $includeRevoked = null): Page
    {
        $this->http->requireSession('$client->account->collaborations()');

        return Page::fromArray(
            Cast::answer($this->http->get('/account/collaborations', ['includeRevoked' => $includeRevoked])),
            Collaboration::fromArray(...),
        );
    }

    /**
     * Closes the account — BITGEN keeps this call for its own administrators
     *
     * @param string|null $rebalanceTo the uuid of the account that takes over the people this one was responsible for
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function close(?string $rebalanceTo = null): void
    {
        $this->http->requireSession('$client->account->close()');
        $this->http->delete('/account', self::compact(['rebalanceTo' => $rebalanceTo]));
    }

    /**
     * Emails a person the link that lets them set a new password, good for fifteen minutes. **No credentials
     * are sent**, and the answer is the same whether the account exists or not.
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function requestPasswordReset(string $login): void
    {
        $this->http->send('POST', self::SECURITY_PATH, [], ['login' => $login], []);
    }

    /**
     * Sets the new password with the code of that email. **No credentials are sent**, and every session of the
     * account ends. Only `411 bad_password` and `424 account_resources_locked` come out of this call.
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function resetPassword(string $code, string $password): void
    {
        $this->http->send('PATCH', self::SECURITY_PATH, [], ['code' => $code, 'password' => $password], [], self::secrets($password));
    }

    /**
     * Signs up an account of its own, which then activates itself with the code BITGEN emails it. **No
     * credentials are sent**, and this is never how a customer of your organization is created — that is
     * `$client->customer->create()`.
     *
     * @param string|null $referral referral or invitation code, where BITGEN asks for one
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function register(string $login, string $password, ?string $referral = null, ?string $locale = null): Created
    {
        $body = self::compact([
            'login' => $login,
            'password' => $password,
            'referral' => $referral,
            'locale' => $locale === null ? null : Enum::ensure($locale, Locale::VALUES, 'locale'),
        ]);

        return Created::fromArray(Cast::answer($this->http->send('POST', self::REGISTER_PATH, [], $body, [], self::secrets($password))));
    }

    /**
     * Activates an account, or sets the password of one an organization created. **No credentials are sent.**
     * Two forms: a `$code` — with the `$hash` the link of the activation email carries along — activates the
     * account, and `$uuid` with `$hash` and `$password` sets the password of an account an organization created,
     * once activated. Activating also accepts the invitation of that organization.
     *
     * Answers the session the API opened — carry it with `$client->auth->use()` — or a `Created` when it opened
     * none: an account an organization created, activated with its code, then sets its password with that uuid;
     * an account that may not sign in is only confirmed.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function activate(?string $code = null, ?string $hash = null, ?string $uuid = null, ?string $password = null): AuthSession|Created
    {
        $body = self::compact(['code' => $code, 'hash' => $hash, 'uuid' => $uuid, 'password' => $password]);
        $answer = $this->http->send('PATCH', self::REGISTER_PATH, [], $body, [], self::secrets($password));

        return SessionCredentials::readActivation(Cast::answer($answer));
    }

    /**
     * The passwords a call carries, so a body echoed back by a proxy cannot put one in an error
     *
     * @return list<string>
     */
    private static function secrets(?string ...$values): array
    {
        return array_values(array_filter($values, static fn (?string $value): bool => $value !== null && $value !== ''));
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
