<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Severities of a compliance alert — `Alert::$severity` is a string */
final class AlertSeverity
{
    public const SUCCESS = 'SUCCESS';
    public const WARNING = 'WARNING';
    public const CRITICAL = 'CRITICAL';

    /** Every value, in the order of the contract */
    public const VALUES = [self::SUCCESS, self::WARNING, self::CRITICAL];

    private function __construct()
    {
    }
}
