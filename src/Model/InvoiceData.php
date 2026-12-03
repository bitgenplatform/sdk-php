<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What an invoice is printed with */
final readonly class InvoiceData
{
    /**
     * @param list<InvoiceLine> $items
     */
    public function __construct(
        /** The title of the document, in the language of the invoice */
        public string $title,
        /** `FR` or `EN` */
        public string $locale,
        /** The billing address, on one line */
        public string $address,
        public array $items,
        public InvoiceDetails $invoice,
        public InvoiceCustomer $customer,
        /** `null` on the invoice of a customer */
        public ?InvoiceOrganization $organization,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $organization = Cast::nullableObject($data, 'organization');

        return new self(
            Cast::string($data, 'title'),
            Cast::string($data, 'locale'),
            Cast::string($data, 'address'),
            Cast::objects($data, 'items', InvoiceLine::fromArray(...)),
            InvoiceDetails::fromArray(Cast::object($data, 'invoice')),
            InvoiceCustomer::fromArray(Cast::object($data, 'customer')),
            $organization === null ? null : InvoiceOrganization::fromArray($organization),
        );
    }
}
