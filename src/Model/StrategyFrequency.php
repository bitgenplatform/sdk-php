<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Pace of a strategy — `AUTO` is real time; a `DCA` takes a dated pace, so `AUTO` is refused for it */
final class StrategyFrequency
{
    public const AUTO = 'AUTO';
    public const DAILY = 'DAILY';
    public const WEEKLY = 'WEEKLY';
    public const MONTHLY = 'MONTHLY';

    /** Every value, in the order of the contract */
    public const VALUES = [self::AUTO, self::DAILY, self::WEEKLY, self::MONTHLY];

    private function __construct()
    {
    }
}
