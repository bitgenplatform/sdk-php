<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Http;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\UserOrganization;
use InvalidArgumentException;
use LogicException;

/**
 * A session of a user: opened from a login and a password on the first call, carried as a bearer token, renewed
 * when it ends or when the API refuses it. With a token alone, the token is sent as is and never renewed.
 *
 * @internal
 */
final class SessionCredentials implements Credentials
{
    /** Where a session is opened, completed and closed */
    private const LOGIN_PATH = '/account/login';
    private const LOGOUT_PATH = '/account/login/logout';

    /** Seconds of margin before a session ends: it is renewed slightly early, rather than on the very second */
    private const EARLY_RENEWAL = 5;

    /** A token travels in a header: printable ASCII only, so nothing a malformed answer carries can start a header of its own */
    private const HEADER_SAFE = '/^[\x20-\x7E]+\z/';

    private ?AuthTransport $transport = null;

    private ?string $token;
    private ?string $user = null;
    private ?int $startAt = null;
    private ?int $endAt = null;
    /**
     * When the session held runs out, on this machine's clock: the length the API gave it, counted from the answer.
     * Measuring the length rather than trusting `endAt` keeps a clock that is off by minutes from renewing every call.
     */
    private ?int $expiresAt = null;
    private bool $rememberMe = false;
    private bool $tfaPending = false;
    /** @var list<UserOrganization>|null */
    private ?array $organizations = null;

    public function __construct(
        private readonly ?string $login,
        private readonly ?string $password,
        private readonly bool $remember,
        ?string $token,
    ) {
        $this->token = $token;
    }

    public function attach(AuthTransport $transport): void
    {
        $this->transport = $transport;
    }

    /**
     * @return array<string, string>
     *
     * @throws BitgenException
     */
    public function headers(): array
    {
        // A sign-in awaiting its second factor authenticates nothing: the code has to come first
        if ($this->tfaPending) {
            throw new BitgenException(0, 'tfa_required');
        }
        $token = $this->token;
        if ($token === null || $this->hasEnded()) {
            $session = $this->signIn();
            if ($session->isTfaRequired) {
                throw new BitgenException(0, 'tfa_required');
            }
            $token = $session->token;
        }

        return ['Authorization' => 'Bearer ' . $token];
    }

    /** @throws BitgenException */
    public function renew(): bool
    {
        if (!$this->canSignIn() || $this->tfaPending) {
            return false;
        }
        // The session the API refused must not be taken for a live one by signIn()
        $this->forget();

        return !$this->signIn()->isTfaRequired;
    }

    /**
     * Opens the session now, or answers the one held when it is still live. A sign-in awaiting its second factor is
     * started over, the person having had their chance to give the code.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client holds no login and password to sign in with
     */
    public function signIn(): AuthSession
    {
        $held = $this->session();
        if ($held !== null && !$this->tfaPending && !$this->hasEnded()) {
            return $held;
        }
        if (!$this->canSignIn()) {
            throw new InvalidArgumentException('login and password are needed to open a session');
        }
        $body = ['login' => $this->login, 'password' => $this->password, 'remember' => $this->remember];

        return $this->adopt(Cast::answer($this->send('POST', self::LOGIN_PATH, $body)));
    }

    /**
     * Completes a sign-in the second factor held back. A code that does not match leaves the sign-in where it was,
     * another one being accepted; a `404` says the API no longer holds that sign-in, so it is dropped.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException no sign-in is awaiting a second factor
     */
    public function tfa(string $code): AuthSession
    {
        if ($this->token === null || !$this->tfaPending) {
            throw new InvalidArgumentException('tfa() needs a sign-in awaiting its second factor');
        }
        $body = ['token' => $this->token, 'code' => $code];

        try {
            return $this->adopt(Cast::answer($this->send('PATCH', self::LOGIN_PATH, $body)));
        } catch (BitgenException $e) {
            if ($e->status === 404) {
                $this->forget();
            }

            throw $e;
        }
    }

    /**
     * Closes the session: the token is dropped as soon as the API has answered, kept when it did not answer at all
     *
     * @throws BitgenException
     */
    public function logout(): void
    {
        if ($this->token === null) {
            return;
        }
        // A sign-in awaiting its second factor holds no open session: dropping the token is the whole of it
        if ($this->tfaPending) {
            $this->forget();

            return;
        }
        $auth = ['Authorization' => 'Bearer ' . $this->token];
        try {
            $this->transport()->send('DELETE', self::LOGOUT_PATH, [], null, $auth);
        } catch (BitgenException $e) {
            if ($e->status !== 0) {
                $this->forget();
            }

            throw $e;
        }
        $this->forget();
    }

    /**
     * The token of the session and the password it is opened with: neither belongs in an error
     *
     * @return list<string>
     */
    public function secrets(): array
    {
        return array_values(array_filter([$this->token, $this->password], static fn (?string $value): bool => $value !== null));
    }

    /**
     * The session held, null when none is
     *
     * @phpstan-impure the session changes as the SDK signs in, completes a second factor or signs out
     */
    public function session(): ?AuthSession
    {
        return $this->token === null ? null : $this->snapshot();
    }

    private function canSignIn(): bool
    {
        return $this->login !== null && $this->password !== null;
    }

    /** Whether the session the SDK holds has run out — a token given in the configuration has no known length */
    private function hasEnded(): bool
    {
        return $this->expiresAt !== null && time() >= $this->expiresAt;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws BitgenException
     */
    private function send(string $method, string $path, array $body): mixed
    {
        return $this->transport()->send($method, $path, [], $body, []);
    }

    private function transport(): AuthTransport
    {
        if ($this->transport === null) {
            throw new LogicException('these credentials were not attached to a transport');
        }

        return $this->transport;
    }

    /**
     * Takes in what the API answered: a session to carry, or the token its second factor completes. An answer that
     * carries neither leaves nothing to send: it is reported rather than kept.
     *
     * @param array<string, mixed> $answer
     *
     * @throws BitgenException
     */
    private function adopt(array $answer): AuthSession
    {
        $read = self::readSession($answer);
        if ($read === null) {
            $this->forget();

            throw new BitgenException(0, 'session_not_opened');
        }
        $this->tfaPending = $read->isTfaRequired;
        $this->token = $read->token;
        $this->user = $read->user;
        $this->startAt = $read->startAt;
        $this->endAt = $read->endAt;
        $this->rememberMe = $read->rememberMe;
        $this->organizations = $read->organizations;
        $length = self::lengthOf($this->startAt, $this->endAt);
        $this->expiresAt = $length === null ? null : time() + $length - self::EARLY_RENEWAL;

        return $this->snapshot();
    }

    /**
     * What a sign-in — or an activation that opens one — answered, read as a session. Null when the answer
     * carries no token to send: an activation that answered the uuid of the account alone, or a malformed token.
     *
     * @internal
     *
     * @param array<string, mixed> $answer
     */
    public static function readSession(array $answer): ?AuthSession
    {
        $session = Cast::nullableObject($answer, 'session') ?? [];
        $tfaPending = Cast::nullableString($answer, 'checker') === 'tfa';
        $token = $tfaPending ? Cast::nullableString($answer, 'token') : Cast::nullableString($session, 'accessToken');
        if ($token === null || preg_match(self::HEADER_SAFE, $token) !== 1) {
            return null;
        }

        return new AuthSession(
            $tfaPending ? null : Cast::nullableString($answer, 'uuid'),
            $token,
            $tfaPending ? null : Cast::nullableInt($session, 'sessionStartAt'),
            $tfaPending ? null : Cast::nullableInt($session, 'sessionEndAt'),
            !$tfaPending && Cast::bool($session, 'rememberMe'),
            $tfaPending,
            $tfaPending ? null : Cast::objects($answer, 'organizations', UserOrganization::fromArray(...)),
        );
    }

    /**
     * What an activation answered: the session it opened, or `{ uuid }` when it opened none. An answer that carries
     * a session the SDK cannot send, or neither a session nor a uuid, is reported rather than read as a confirmation.
     *
     * @internal
     *
     * @param array<string, mixed> $answer
     *
     * @throws BitgenException
     */
    public static function readActivation(array $answer): AuthSession|Created
    {
        $session = self::readSession($answer);
        if ($session !== null) {
            return $session;
        }
        $uuid = $answer['uuid'] ?? null;
        if (!isset($answer['session']) && !isset($answer['checker']) && is_string($uuid) && $uuid !== '') {
            return new Created($uuid);
        }

        throw new BitgenException(0, 'session_not_opened');
    }

    /**
     * Carries this token from now on, as a token given in the configuration does: nothing is known of when it
     * ends, so it is sent until the API refuses it. What the session held before is dropped.
     *
     * @throws InvalidArgumentException
     */
    public function use(string $token): AuthSession
    {
        if (preg_match(self::HEADER_SAFE, $token) !== 1) {
            throw new InvalidArgumentException('token must be a non-empty printable ASCII string');
        }
        $this->forget();
        $this->token = $token;

        return $this->snapshot();
    }

    private function forget(): void
    {
        $this->token = null;
        $this->user = null;
        $this->startAt = null;
        $this->endAt = null;
        $this->expiresAt = null;
        $this->rememberMe = false;
        $this->tfaPending = false;
        $this->organizations = null;
    }

    /** How long the API gave the session, in seconds — null when its answer does not say */
    private static function lengthOf(?int $startAt, ?int $endAt): ?int
    {
        if ($startAt === null || $endAt === null || $endAt <= $startAt) {
            return null;
        }

        return $endAt - $startAt;
    }

    private function snapshot(): AuthSession
    {
        return new AuthSession(
            $this->user,
            $this->token ?? '',
            $this->startAt,
            $this->endAt,
            $this->rememberMe,
            $this->tfaPending,
            $this->organizations,
        );
    }
}
