<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** How an organization is set up on the platform — `Organization::$mode` */
final class OrganizationMode
{
    public const INDIVIDUAL = 'individual';
    public const PREMIUM = 'premium';
    public const ENTERPRISE = 'enterprise';
    public const ASSOCIATION = 'association';

    /** Every value, in the order of the contract */
    public const VALUES = [self::INDIVIDUAL, self::PREMIUM, self::ENTERPRISE, self::ASSOCIATION];

    private function __construct()
    {
    }
}
