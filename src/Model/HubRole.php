<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The roles of a member of a hub — `HubMember::$roles`; an administrator holds every right in each organization of the hub */
final class HubRole
{
    public const ADMIN = 'ROLE_HUB_ADMIN';
    public const OWNER = 'ROLE_HUB_OWNER';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ADMIN, self::OWNER];

    private function __construct()
    {
    }
}
