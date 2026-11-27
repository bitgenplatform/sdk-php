<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Which emails the supervisor of the bot receives — a strategy stuck for want of funds is reported whatever this says */
final class StrategyNotifyMode
{
    public const EVERY_ORDER = 'EVERY_ORDER';
    public const THRESHOLDS = 'THRESHOLDS';
    public const DAILY = 'DAILY';
    public const NEVER = 'NEVER';

    /** Every value, in the order of the contract */
    public const VALUES = [self::EVERY_ORDER, self::THRESHOLDS, self::DAILY, self::NEVER];

    private function __construct()
    {
    }
}
