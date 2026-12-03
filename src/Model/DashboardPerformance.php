<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Performance over 30 days, in percent */
final readonly class DashboardPerformance
{
    public function __construct(
        public float $value,
        /** The one of the crypto market */
        public float $market,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'value'), Cast::float($data, 'market'));
    }
}
