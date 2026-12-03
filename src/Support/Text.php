<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Support;

/**
 * Texts the SDK checks before a request.
 *
 * @internal
 */
final class Text
{
    /** Empty, or made of spaces only — Unicode spaces included: a no-break space, an ideographic space */
    public static function isBlank(string $value): bool
    {
        return preg_match('/^\s*$/u', $value) === 1;
    }

    private function __construct()
    {
    }
}
