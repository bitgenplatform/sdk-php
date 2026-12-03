<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The experience of a person with crypto-assets — `experience` of the KYC questionnaire */
final class CryptoExperience
{
    public const NEVER = 'never';
    public const LESS_THAN_1_YEAR = 'less_than_1_year';
    public const FROM_1_TO_3_YEARS = 'from_1_to_3_years';
    public const OVER_3_YEARS = 'over_3_years';

    /** Every value, in the order of the contract */
    public const VALUES = [self::NEVER, self::LESS_THAN_1_YEAR, self::FROM_1_TO_3_YEARS, self::OVER_3_YEARS];

    private function __construct()
    {
    }
}
