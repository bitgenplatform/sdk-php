<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A way an invoice is paid */
final readonly class InvoicePayment
{
    public function __construct(
        /** `sepa`… */
        public string $mode,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'mode'));
    }
}
