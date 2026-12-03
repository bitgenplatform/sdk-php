<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A pause or a cancellation scheduled at the end of the period paid */
final readonly class ScheduledEnding
{
    public function __construct(
        /** One of `ApplicationEnding::VALUES` */
        public string $ending,
        /** Epoch seconds */
        public int $endingAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'ending'), Cast::int($data, 'endingAt'));
    }
}
