<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** One line of an invoice — amounts in euros, for one unit: the total adds `amount` times `quantity`, or `amountWithoutVat` times `quantity` on a line with a service fee */
final readonly class InvoiceLine
{
    public function __construct(
        public string $label,
        /** One unit: its price with VAT — or, on a line with a service fee, its price less the fee */
        public float $amount,
        public int $quantity,
        public float $amountWithoutVat,
        /** The part that is a service fee, `0.0` when there is none */
        public float $serviceCost,
        public float $vat,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'label'),
            Cast::float($data, 'amount'),
            Cast::int($data, 'quantity'),
            Cast::float($data, 'amountWithoutVat'),
            Cast::float($data, 'serviceCost'),
            Cast::float($data, 'vat'),
        );
    }
}
