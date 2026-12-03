<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The share of one asset in what a dashboard counts — the euro is an asset of its own */
final readonly class DashboardShare
{
    public function __construct(
        /** The name of the asset, `Euro` for the EUR accounts */
        public string $label,
        /** Percent; the shares of a dashboard add up to exactly 100 */
        public float $value,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'label'), Cast::float($data, 'value'));
    }
}
