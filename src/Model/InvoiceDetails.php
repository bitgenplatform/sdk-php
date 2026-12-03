<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The date and the number an invoice is printed with */
final readonly class InvoiceDetails
{
    /**
     * @param list<InvoicePayment> $payment
     */
    public function __construct(
        /** `dd/mm/yyyy` */
        public string $date,
        public string $number,
        public array $payment,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'date'), Cast::string($data, 'number'), Cast::objects($data, 'payment', InvoicePayment::fromArray(...)));
    }
}
