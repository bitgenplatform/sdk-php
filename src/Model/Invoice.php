<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An invoice of the organization (`InvoiceResource::list()`) */
final readonly class Invoice
{
    public function __construct(
        public string $uuid,
        /** One of `InvoiceState::VALUES` */
        public string $state,
        /** The total to pay, in euros */
        public float $amount,
        public InvoiceData $data,
        /** Epoch seconds */
        public int $createdAt,
        /** Epoch seconds */
        public int $updatedAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            Cast::float($data, 'amount'),
            InvoiceData::fromArray(Cast::object($data, 'data')),
            Cast::int($data, 'createdAt'),
            Cast::int($data, 'updatedAt'),
        );
    }
}
