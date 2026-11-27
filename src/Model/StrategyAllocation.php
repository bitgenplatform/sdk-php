<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Who spreads the capital over the universe — only `AUTO` is accepted on a write */
final class StrategyAllocation
{
    public const AUTO = 'AUTO';
    public const MANUAL = 'MANUAL';

    /** Every value, in the order of the contract */
    public const VALUES = [self::AUTO, self::MANUAL];

    private function __construct()
    {
    }
}
