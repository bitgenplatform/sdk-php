<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The documents of an identity file — what `$client->identity->upload()` sends and `$client->identity->document()` reads. KYC: `IDENTITY`, `RESIDENCY`; KYB: `KBIS`, `STATUS`, `DOMICILIATION`, `RBE`
 */
final class IdentityDocument
{
    /** A passport, or an identity card recto and verso — `IdentityDocumentType` */
    public const IDENTITY = 'identity';
    /** A proof of address */
    public const RESIDENCY = 'residency';
    /** The registration extract of the business */
    public const KBIS = 'kbis';
    /** The articles of association */
    public const STATUS = 'status';
    /** The proof of the address of the registered office */
    public const DOMICILIATION = 'domiciliation';
    /** The register of beneficial owners */
    public const RBE = 'rbe';

    /** Every value, in the order of the contract */
    public const VALUES = [self::IDENTITY, self::RESIDENCY, self::KBIS, self::STATUS, self::DOMICILIATION, self::RBE];

    private function __construct()
    {
    }
}
