<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * Roles a collaboration carries, by growing weight. `USER` is the plain customer, `ADMIN` the highest a
 * collaborator hands out. `OWNER` is read, never written: ownership moves with the organization itself.
 */
final class CollaborationRole
{
    public const USER = 'ROLE_USER';
    public const EMPLOYEE = 'ROLE_EMPLOYEE';
    public const APP = 'ROLE_APP';
    public const DEV = 'ROLE_DEV';
    public const RESPONSIBLE = 'ROLE_RESPONSIBLE';
    public const COMPLIANCE = 'ROLE_COMPLIANCE';
    public const COMPLIANCE_ADMIN = 'ROLE_COMPLIANCE_ADMIN';
    public const ADMIN = 'ROLE_ADMIN';
    public const OWNER = 'ROLE_OWNER';

    /** Every value, in the order of the contract */
    public const VALUES = [
        self::USER,
        self::EMPLOYEE,
        self::APP,
        self::DEV,
        self::RESPONSIBLE,
        self::COMPLIANCE,
        self::COMPLIANCE_ADMIN,
        self::ADMIN,
        self::OWNER,
    ];

    private function __construct()
    {
    }
}
