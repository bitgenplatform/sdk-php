<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of a module a bot serves — `BotApplication::$state` is a string */
final class BotApplicationState
{
    public const ENABLED = 'ENABLED';
    public const PENDING = 'PENDING';
    public const SUSPENDED = 'SUSPENDED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::PENDING, self::SUSPENDED];

    private function __construct()
    {
    }
}
