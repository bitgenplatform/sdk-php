<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Assets under management, in euros */
final readonly class DashboardAum
{
    public function __construct(
        public float $total,
        /** Variation since the first of the month, in percent */
        public float $month,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'total'), Cast::float($data, 'month'));
    }
}
