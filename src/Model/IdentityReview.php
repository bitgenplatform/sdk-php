<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A decision on a step, by the compliance of the organization or by the automatic check of the provider */
final readonly class IdentityReview
{
    public function __construct(
        /** `validate`, `reject`, or `request`: the document is asked for again */
        public string $action,
        /** Why — always given for `reject` and `request` */
        public ?string $reason,
        /** Epoch seconds */
        public int $at,
        /** The uuid of the person who decided, or the name of the identity provider for an automatic check */
        public string $by,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'action'), Cast::nullableString($data, 'reason'), Cast::int($data, 'at'), Cast::string($data, 'by'));
    }
}
