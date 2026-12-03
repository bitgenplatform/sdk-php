<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** How the end of an extension was asked — `ScheduledEnding::$ending`, `Application::$ending` */
final class ApplicationEnding
{
    /** A pause: the extension stops, and can be taken up again */
    public const SUSPEND = 'SUSPEND';
    /** A cancellation */
    public const CANCEL = 'CANCEL';

    /** Every value, in the order of the contract */
    public const VALUES = [self::SUSPEND, self::CANCEL];

    private function __construct()
    {
    }
}
