<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** One of the latest operations of the customers of an organization */
final readonly class DashboardOperation
{
    public function __construct(
        /** The customer who made it, `''` when unknown */
        public string $name,
        /** One of `DashboardAction::VALUES` */
        public string $action,
        /** ISO code, `EUR` for a euro movement */
        public string $asset,
        /** In the asset of the line */
        public float $amount,
        /** Its value in euros, `null` when no price is known */
        public ?float $value,
        /** Epoch seconds */
        public int $date,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'name'),
            Cast::string($data, 'action'),
            Cast::string($data, 'asset'),
            Cast::float($data, 'amount'),
            Cast::nullableFloat($data, 'value'),
            Cast::int($data, 'date'),
        );
    }
}
