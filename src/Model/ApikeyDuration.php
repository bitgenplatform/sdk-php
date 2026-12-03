<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** How long a new key is valid — `ApikeysResource::create()` */
final class ApikeyDuration
{
    public const ONE_MONTH = '1month';
    public const THREE_MONTHS = '3month';
    public const ONE_YEAR = '1year';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ONE_MONTH, self::THREE_MONTHS, self::ONE_YEAR];

    private function __construct()
    {
    }
}
