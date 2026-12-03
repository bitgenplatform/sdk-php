<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of a compliance alert — `Alert::$state` is a string; `OPEN`, `DECLARATED` and `CONFIRMED` are active and block the customer */
final class AlertState
{
    public const OPEN = 'OPEN';
    public const RESOLVED = 'RESOLVED';
    public const DISMISSED = 'DISMISSED';
    public const DECLARATED = 'DECLARATED';
    public const CONFIRMED = 'CONFIRMED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::OPEN, self::RESOLVED, self::DISMISSED, self::DECLARATED, self::CONFIRMED];

    private function __construct()
    {
    }
}
