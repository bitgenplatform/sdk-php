<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The weight of one asset of the universe of a strategy. The shares come the largest first, an asset with nothing
 * in it last at zero; they add up to 100 as soon as a position is worth something, and are all zero when the
 * strategy holds nothing.
 */
final readonly class StrategyDistribution
{
    public function __construct(
        /** ISO code of the asset */
        public string $asset,
        /** What it is worth, in EUR */
        public string $amount,
        /** Its share of the whole */
        public float $percent,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'asset'),
            Cast::string($data, 'amount'),
            Cast::float($data, 'percent'),
        );
    }
}
