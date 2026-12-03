<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of an invoice — `Invoice::$state` is a string: `PENDING` until it is paid; `CANCELLED` by BITGEN */
final class InvoiceState
{
    public const PENDING = 'PENDING';
    public const PAID = 'PAID';
    public const CANCELLED = 'CANCELLED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::PENDING, self::PAID, self::CANCELLED];

    private function __construct()
    {
    }
}
