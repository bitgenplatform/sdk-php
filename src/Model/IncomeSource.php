<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The main source of income of a person — `source_income` of the KYC questionnaire */
final class IncomeSource
{
    public const SALARY = 'salary';
    public const SELF_EMPLOYED = 'self_employed';
    public const RENTAL_INCOME = 'rental_income';
    public const INVESTMENTS = 'investments';
    public const PENSION = 'pension';
    public const INHERITANCE = 'inheritance';
    public const SOCIAL_BENEFITS = 'social_benefits';
    public const OTHER = 'other';

    /** Every value, in the order of the contract */
    public const VALUES = [
        self::SALARY,
        self::SELF_EMPLOYED,
        self::RENTAL_INCOME,
        self::INVESTMENTS,
        self::PENSION,
        self::INHERITANCE,
        self::SOCIAL_BENEFITS,
        self::OTHER,
    ];

    private function __construct()
    {
    }
}
