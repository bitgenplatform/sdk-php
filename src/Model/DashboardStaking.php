<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Staking of the customers a dashboard counts */
final readonly class DashboardStaking
{
    public function __construct(
        /** Revenues, in euros */
        public float $revenues,
        /** Average yield, in percent */
        public float $apy,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'revenues'), Cast::float($data, 'apy'));
    }
}
