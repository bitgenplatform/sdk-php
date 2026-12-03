<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * The session of a user (`$client->auth`) — only with a login and a password, or a token, in the configuration;
 * a client built on an API key has no session, and every method here throws an InvalidArgumentException.
 */
class AuthResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Opens the session now and answers it — the first call of any resource does it on its own
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client holds no login and password to sign in with
     */
    public function login(): AuthSession
    {
        return $this->http->session()->signIn();
    }

    /**
     * Completes a sign-in the second factor held back, with the code of the authenticator of the user
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the code is empty, or no sign-in is awaiting a second factor
     */
    public function tfa(string $code): AuthSession
    {
        if (Text::isBlank($code)) {
            throw new InvalidArgumentException('code must be a non-empty string');
        }

        return $this->http->session()->tfa($code);
    }

    /**
     * Carries a session opened elsewhere — the token of a sign-in kept in your own state, or the one
     * `$client->account->activate()` answered. What the client held is dropped.
     *
     * @throws InvalidArgumentException the token is empty or not printable ASCII, or the client was not configured for a session
     */
    public function use(string $token): AuthSession
    {
        return $this->http->session()->use($token);
    }

    /**
     * Closes the session: the API forgets it, the SDK drops its token, and the next call opens another one
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client was not configured for a session
     */
    public function logout(): void
    {
        $this->http->session()->logout();
    }

    /**
     * The session the SDK holds — its token, to keep elsewhere, and when it ends; null when it holds none
     *
     * @phpstan-impure the session changes as the SDK signs in, completes a second factor or signs out
     *
     * @throws InvalidArgumentException the client was not configured for a session
     */
    public function session(): ?AuthSession
    {
        return $this->http->session()->session();
    }
}
