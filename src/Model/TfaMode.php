<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What `AccountResource::tfa()` does: turn the second factor on, or off */
final class TfaMode
{
    public const ENABLED = 'ENABLED';
    public const DISABLED = 'DISABLED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::DISABLED];

    private function __construct()
    {
    }
}
