<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The net income bracket of a person — `net_income` of the KYC questionnaire */
final class NetIncome
{
    public const UNDER_15000 = 'under_15000';
    public const FROM_15000_TO_25000 = 'from_15000_to_25000';
    public const FROM_25000_TO_40000 = 'from_25000_to_40000';
    public const FROM_40000_TO_60000 = 'from_40000_to_60000';
    public const FROM_60000_TO_100000 = 'from_60000_to_100000';
    public const OVER_100000 = 'over_100000';

    /** Every value, in the order of the contract */
    public const VALUES = [
        self::UNDER_15000,
        self::FROM_15000_TO_25000,
        self::FROM_25000_TO_40000,
        self::FROM_40000_TO_60000,
        self::FROM_60000_TO_100000,
        self::OVER_100000,
    ];

    private function __construct()
    {
    }
}
