<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The security of one's own account — `tfa` is filled only while the second factor is off, and is drawn again on every read */
final readonly class MeClient
{
    /**
     * @param list<string> $roles roles held on the platform
     */
    public function __construct(
        public array $roles,
        public bool $hasTfa,
        public bool $hasPhishing,
        /** `true` once the account has been activated */
        public bool $isValid,
        /** The secret to turn the second factor on, while it is off */
        public ?MeTfa $tfa,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $tfa = Cast::nullableObject($data, 'tfa');

        return new self(
            Cast::strings($data, 'roles'),
            Cast::bool($data, 'hasTfa'),
            Cast::bool($data, 'hasPhishing'),
            Cast::bool($data, 'isValid'),
            $tfa === null ? null : MeTfa::fromArray($tfa),
        );
    }
}
