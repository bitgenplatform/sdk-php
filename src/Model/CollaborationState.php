<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of a collaboration — `WAIT` is an invitation awaiting an answer */
final class CollaborationState
{
    public const ENABLED = 'ENABLED';
    public const WAIT = 'WAIT';
    public const REVOKED = 'REVOKED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::WAIT, self::REVOKED];

    private function __construct()
    {
    }
}
