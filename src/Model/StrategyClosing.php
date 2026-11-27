<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What a closing does with the positions — `KEEP` delivers them to the custody wallets of the bot */
final class StrategyClosing
{
    public const SELL_ALL = 'SELL_ALL';
    public const KEEP = 'KEEP';

    /** Every value, in the order of the contract */
    public const VALUES = [self::SELL_ALL, self::KEEP];

    private function __construct()
    {
    }
}
