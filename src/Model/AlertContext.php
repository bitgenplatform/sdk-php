<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What surrounds an alert (`AlertInspection::$context`) */
final readonly class AlertContext
{
    public function __construct(
        /** The events journaled for the customer in the organization */
        public int $events_count,
        /** The alerts of the customer in the organization, this one included */
        public int $related_alerts_count,
        /** An ISO 8601 date — not epoch seconds — or `null` */
        public ?string $last_event_at,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::int($data, 'events_count'), Cast::int($data, 'related_alerts_count'), Cast::nullableString($data, 'last_event_at'));
    }
}
