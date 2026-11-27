<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * One percentage per window of a `History`: `d` over the last 24 hours, `w` 7 days, `m` 30 days, `y` a year,
 * `all` since the strategy was created. `null` when the window has no base to compute on.
 */
final readonly class StrategyRatios
{
    public function __construct(
        public ?float $d,
        public ?float $w,
        public ?float $m,
        public ?float $y,
        public ?float $all,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::nullableFloat($data, 'd'),
            Cast::nullableFloat($data, 'w'),
            Cast::nullableFloat($data, 'm'),
            Cast::nullableFloat($data, 'y'),
            Cast::nullableFloat($data, 'all'),
        );
    }
}
