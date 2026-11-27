<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Why a strategy is resting — `Strategy::$idleReason`, `null` when it runs normally */
final class StrategyIdleReason
{
    public const ORGANIZATION_DISABLED = 'organization_disabled';
    public const EXTENSION_UNAVAILABLE = 'extension_unavailable';
    public const BOT_UNAVAILABLE = 'bot_unavailable';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ORGANIZATION_DISABLED, self::EXTENSION_UNAVAILABLE, self::BOT_UNAVAILABLE];

    private function __construct()
    {
    }
}
