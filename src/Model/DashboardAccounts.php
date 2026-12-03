<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The balances of a customer, in euros */
final readonly class DashboardAccounts
{
    public function __construct(
        /** The EUR account */
        public float $euro,
        /** The crypto wallets */
        public float $crypto,
        /** Staking, capital and revenues */
        public float $staking,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'euro'), Cast::float($data, 'crypto'), Cast::float($data, 'staking'));
    }
}
