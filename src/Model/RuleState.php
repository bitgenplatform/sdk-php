<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * States of a compliance rule — `Rule::$state` is a string. `PENDING` is a rule an import is still extracting: listed,
 * never read nor changed, and never a value to give — a rule is created and switched `ENABLED` or `DISABLED`.
 */
final class RuleState
{
    public const ENABLED = 'ENABLED';
    public const DISABLED = 'DISABLED';
    public const PENDING = 'PENDING';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::DISABLED, self::PENDING];

    private function __construct()
    {
    }
}
