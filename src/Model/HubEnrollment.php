<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The subscription of a hub to its plan */
final readonly class HubEnrollment
{
    public function __construct(
        /** `ENABLED` — a hub without an active subscription answers `404 unknown_enrollment` */
        public string $state,
        /** Epoch seconds */
        public int $startedAt,
        /** The next renewal, epoch seconds */
        public int $nextAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'state'), Cast::int($data, 'startedAt'), Cast::int($data, 'nextAt'));
    }
}
