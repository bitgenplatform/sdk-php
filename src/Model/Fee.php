<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** One line of the historical fee grid of an organization — `-1` where no value was set */
final readonly class Fee
{
    public function __construct(
        public float $percent,
        public float $fiat,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'percent'), Cast::float($data, 'fiat'));
    }
}
