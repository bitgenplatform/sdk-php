<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The proof of identity a person gives — `documentType` of the `IDENTITY` document */
final class IdentityDocumentType
{
    /** One file: `passport` */
    public const PASSPORT = 'passport';
    /** An identity card, two files: `recto` and `verso` */
    public const ID = 'id';

    /** Every value, in the order of the contract */
    public const VALUES = [self::PASSPORT, self::ID];

    private function __construct()
    {
    }
}
