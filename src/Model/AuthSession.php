<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The session the SDK holds, as `$client->auth` answers it */
final readonly class AuthSession
{
    /**
     * @param list<UserOrganization>|null $organizations the organizations of the user, as the sign-in answered them — an
     *                                                   invitation awaiting an answer included (`collaboration->state`
     *                                                   `WAIT`); empty when they work in none. Null when the SDK holds no
     *                                                   sign-in answer: a token given in the configuration or to `use()`,
     *                                                   or a second factor still awaited — `$client->account->get()` reads them
     */
    public function __construct(
        /** uuid of the user the session belongs to — null while the second factor is awaited */
        public ?string $user,
        /** The token sent on every call; while `isTfaRequired`, the one `tfa()` completes */
        public string $token,
        /** Epoch seconds — null while the second factor is awaited */
        public ?int $startAt,
        /** Epoch seconds: a week after `startAt` with `remember`, an hour otherwise — null while the second factor is awaited */
        public ?int $endAt,
        /** Whether the session was opened for a week */
        public bool $rememberMe,
        /** True when the account carries a second factor and `tfa()` has not been called yet: no call is authenticated until then */
        public bool $isTfaRequired,
        public ?array $organizations = null,
    ) {
    }
}
