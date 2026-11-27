<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of a bot — `Bot::$state` is a string; `BotResource::list()` leaves the `CLOSED` ones out unless `$includeClosed` */
final class BotState
{
    public const ENABLED = 'ENABLED';
    public const CLOSED = 'CLOSED';
    public const FROZEN = 'FROZEN';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::CLOSED, self::FROZEN];

    private function __construct()
    {
    }
}
