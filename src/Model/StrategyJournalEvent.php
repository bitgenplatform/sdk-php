<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What a line of the journal of a strategy is — `StrategyJournalEntry::$event` */
final class StrategyJournalEvent
{
    public const BUY = 'buy';
    public const SELL = 'sell';
    public const GUARD = 'guard';
    public const PAUSED = 'paused';
    public const CLOSING = 'closing';
    public const CLOSED = 'closed';
    public const IDLE = 'idle';
    public const RESUMED = 'resumed';
    public const DELIVERING = 'delivering';
    public const DELIVERED = 'delivered';
    public const DUST = 'dust';
    public const FAILED = 'failed';

    /** Every value, in the order of the contract */
    public const VALUES = [self::BUY, self::SELL, self::GUARD, self::PAUSED, self::CLOSING, self::CLOSED, self::IDLE, self::RESUMED, self::DELIVERING, self::DELIVERED, self::DUST, self::FAILED];

    private function __construct()
    {
    }
}
