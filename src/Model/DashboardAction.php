<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What a line of the latest operations of a dashboard records — `DashboardOperation::$action` */
final class DashboardAction
{
    /** A deposit, EUR or crypto */
    public const DEPOSIT = 'deposit';
    /** A withdrawal, EUR or crypto */
    public const WITHDRAWAL = 'withdrawal';
    /** Crypto put into staking */
    public const STAKE = 'stake';
    /** Crypto taken out of staking */
    public const UNSTAKE = 'unstake';
    /** A purchase */
    public const BUY = 'buy';
    /** A sale */
    public const SELL = 'sell';
    /** Staking revenues claimed */
    public const CLAIM = 'claim';

    /** Every value, in the order of the contract */
    public const VALUES = [self::DEPOSIT, self::WITHDRAWAL, self::STAKE, self::UNSTAKE, self::BUY, self::SELL, self::CLAIM];

    private function __construct()
    {
    }
}
