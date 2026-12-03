<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The organization an invoice is addressed to */
final readonly class InvoiceOrganization
{
    public function __construct(
        public string $name,
        /** Its registration number */
        public string $number,
        /** Its VAT number */
        public string $vat,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'name'), Cast::string($data, 'number'), Cast::string($data, 'vat'));
    }
}
