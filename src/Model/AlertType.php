<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Types of a compliance alert — `Alert::$type` is a string */
final class AlertType
{
    public const KYT = 'KYT';
    public const KYC_EXPIRE = 'KYC_EXPIRE';
    public const SUSPICIOUS_ACTIVITY = 'SUSPICIOUS_ACTIVITY';
    public const AML = 'AML';
    public const SANCTIONS = 'SANCTIONS';

    /** Every value, in the order of the contract */
    public const VALUES = [self::KYT, self::KYC_EXPIRE, self::SUSPICIOUS_ACTIVITY, self::AML, self::SANCTIONS];

    private function __construct()
    {
    }
}
