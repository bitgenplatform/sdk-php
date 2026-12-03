<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The emails BITGEN sends to the customers of an organization, one by one — the keys of
 * `OrganizationConfigGlobal::$users_notifications`. Only `true` sends the email: a key left out, `false` or `null`
 * does not.
 */
final class CustomerNotification
{
    public const IDENTITY_VALIDATED = 'identity_validated';
    public const IDENTITY_STEP_REJECTED = 'identity_step_rejected';
    public const IDENTITY_STEP_REQUESTED = 'identity_step_requested';
    public const IDENTITY_RENEWED = 'identity_renewed';
    public const IDENTITY_EXPIRING = 'identity_expiring';
    public const BANK_CREDITED = 'bank_credited';
    public const CUSTODY_RECEIVED = 'custody_received';
    public const TRADING_SELL_CREDITED = 'trading_sell_credited';

    /** Every value, in the order of the contract */
    public const VALUES = [
        self::IDENTITY_VALIDATED,
        self::IDENTITY_STEP_REJECTED,
        self::IDENTITY_STEP_REQUESTED,
        self::IDENTITY_RENEWED,
        self::IDENTITY_EXPIRING,
        self::BANK_CREDITED,
        self::CUSTODY_RECEIVED,
        self::TRADING_SELL_CREDITED,
    ];

    private function __construct()
    {
    }
}
