<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of an automated-trading strategy — `Strategy::$state`; `AutotradingResource::list()` leaves the `CLOSED` ones out unless `$includeClosed` */
final class StrategyState
{
    public const RUNNING = 'RUNNING';
    public const PAUSED = 'PAUSED';
    public const CLOSING = 'CLOSING';
    public const CLOSED = 'CLOSED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::RUNNING, self::PAUSED, self::CLOSING, self::CLOSED];

    private function __construct()
    {
    }
}
