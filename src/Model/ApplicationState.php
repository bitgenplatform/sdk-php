<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of an extension installed by an organization — `Application::$state` is a string */
final class ApplicationState
{
    public const ENABLED = 'ENABLED';
    /** Requested, awaiting the payment of its invoice and BITGEN's validation */
    public const PENDING = 'PENDING';
    /** Paused, by the organization or at the end of an unpaid period */
    public const SUSPENDED = 'SUSPENDED';
    /** Stopped by BITGEN: only BITGEN lifts it */
    public const LOCKED = 'LOCKED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::PENDING, self::SUSPENDED, self::LOCKED];

    private function __construct()
    {
    }
}
