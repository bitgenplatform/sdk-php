<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What one does with an invitation received */
final class InvitationAction
{
    public const ACCEPT = 'accept';
    public const DECLINE = 'decline';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ACCEPT, self::DECLINE];

    private function __construct()
    {
    }
}
