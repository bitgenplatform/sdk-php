<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The session the SDK holds, as `$client->auth` answers it */
final readonly class AuthSession
{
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
    ) {
    }
}
