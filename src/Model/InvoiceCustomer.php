<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The person an invoice is addressed to — for an organization, its owner */
final readonly class InvoiceCustomer
{
    public function __construct(
        public string $firstname,
        public string $lastname,
        public string $email,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'firstname'), Cast::string($data, 'lastname'), Cast::string($data, 'email'));
    }
}
