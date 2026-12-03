<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What `$client->identity->renew()` did */
final class IdentityRenewal
{
    /** The file was emptied and starts again: the person is not verified until it is validated anew */
    public const RESET = 'reset';
    /** A request went to the compliance of the organization, which decides */
    public const REQUESTED = 'requested';

    /** Every value, in the order of the contract */
    public const VALUES = [self::RESET, self::REQUESTED];

    private function __construct()
    {
    }
}
