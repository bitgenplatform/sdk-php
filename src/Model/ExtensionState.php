<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of an extension — `BotExtension::$state` is a string */
final class ExtensionState
{
    public const ENABLED = 'ENABLED';
    public const DISABLED = 'DISABLED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::DISABLED];

    private function __construct()
    {
    }
}
