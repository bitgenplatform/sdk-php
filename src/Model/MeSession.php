<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The session that carried the call, as the API repeats it — its token is held by the client, not by this model */
final readonly class MeSession
{
    public function __construct(
        public int $sessionStartAt,
        public int $sessionEndAt,
        public bool $rememberMe,
        /** Opaque: what the API kept of the sign-in */
        public mixed $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::int($data, 'sessionStartAt'),
            Cast::int($data, 'sessionEndAt'),
            Cast::bool($data, 'rememberMe'),
            Cast::raw($data, 'data'),
        );
    }
}
