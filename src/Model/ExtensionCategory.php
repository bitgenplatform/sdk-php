<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Categories of an extension — `BotExtension::$category` is a string */
final class ExtensionCategory
{
    public const AI = 'AI';
    public const CGP = 'CGP';
    public const MISC = 'MISC';

    /** Every value, in the order of the contract */
    public const VALUES = [self::AI, self::CGP, self::MISC];

    private function __construct()
    {
    }
}
