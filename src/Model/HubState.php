<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** States of a hub — the `state` of the hubs `$client->hub` reads; only BITGEN closes a hub */
final class HubState
{
    public const ENABLED = 'ENABLED';
    public const CLOSED = 'CLOSED';

    /** Every value, in the order of the contract */
    public const VALUES = [self::ENABLED, self::CLOSED];

    private function __construct()
    {
    }
}
