<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The historical fee grid of an organization — the plan of the organization is what bills today */
final readonly class OrganizationFees
{
    public function __construct(
        public Fee $deposit,
        public Fee $transaction,
        public Fee $staking,
        public Fee $custody,
        public Fee $exit,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Fee::fromArray(Cast::object($data, 'deposit')),
            Fee::fromArray(Cast::object($data, 'transaction')),
            Fee::fromArray(Cast::object($data, 'staking')),
            Fee::fromArray(Cast::object($data, 'custody')),
            Fee::fromArray(Cast::object($data, 'exit')),
        );
    }
}
