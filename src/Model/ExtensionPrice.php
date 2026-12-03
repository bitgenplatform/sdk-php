<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What an extension costs: a setup fee once, then an amount per cycle — per organization, or per user of its plan */
final readonly class ExtensionPrice
{
    public function __construct(
        /** Charged once, at the request */
        public float $setup,
        /** Charged every `cycle` */
        public float $amount,
        /** `monthly`, `yearly`… — `free` for an extension that costs nothing */
        public string $cycle,
        /** `organization`, or `user`: the amount is then multiplied by the user quota of the plan */
        public string $by,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::float($data, 'setup'), Cast::float($data, 'amount'), Cast::string($data, 'cycle'), Cast::string($data, 'by'));
    }
}
