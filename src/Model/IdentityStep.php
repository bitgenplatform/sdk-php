<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** One step of an identity verification (`info`, `selfie`, `identity`, `residency` — `info`, `kbis`, `status`, `domiciliation`, `rbe`) */
final readonly class IdentityStep
{
    /**
     * @param list<IdentityReview> $history
     */
    public function __construct(
        /** `CREATED`, `IN_PROGRESS` (asked for again), `PENDING` (sent, awaiting a decision), `VALIDATED` or `REJECTED` */
        public string $status,
        /** Epoch seconds */
        public ?int $submittedAt,
        /** Step `identity` only: `passport` or `id` — `IdentityDocumentType` */
        public ?string $selected = null,
        /** The decisions taken on the step, oldest first — empty until the first one */
        public array $history = [],
        /**
         * How many times the identity provider refused the step on its own — 0 until the first refusal. At the
         * third, the step is rejected and goes to a person. Starts again when the file is renewed
         */
        public int $attempts = 0,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'status'),
            Cast::nullableInt($data, 'submittedAt'),
            Cast::nullableString($data, 'selected'),
            Cast::objects($data, 'history', IdentityReview::fromArray(...)),
            Cast::int($data, 'attempts'),
        );
    }
}
