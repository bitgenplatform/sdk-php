<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Risk profile of a strategy — the four first buy and sell in real time, `DCA` buys at every due date and holds */
final class StrategyRisk
{
    public const PRUDENT = 'PRUDENT';
    public const BALANCED = 'BALANCED';
    public const DYNAMIC = 'DYNAMIC';
    public const OFFENSIVE = 'OFFENSIVE';
    public const DCA = 'DCA';

    /** Every value, in the order of the contract */
    public const VALUES = [self::PRUDENT, self::BALANCED, self::DYNAMIC, self::OFFENSIVE, self::DCA];

    private function __construct()
    {
    }
}
