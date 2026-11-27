<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Why a guard rail or a closing placed an order — the `reason` of an `aitrading.action` delivery, absent when the engine decided */
final class StrategyExitReason
{
    public const STOP_LOSS = 'stop_loss';
    public const TAKE_PROFIT = 'take_profit';
    public const TRAILING_STOP = 'trailing_stop';
    public const CLOSED = 'closed';

    /** Every value, in the order of the contract */
    public const VALUES = [self::STOP_LOSS, self::TAKE_PROFIT, self::TRAILING_STOP, self::CLOSED];

    private function __construct()
    {
    }
}
