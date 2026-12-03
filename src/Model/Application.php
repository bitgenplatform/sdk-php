<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An extension installed by an organization. Carries a `uuid`: accepted wherever an installed application is expected */
final readonly class Application
{
    public function __construct(
        public string $uuid,
        /** Epoch seconds */
        public int $createdAt,
        /** One of `ApplicationState::VALUES` */
        public string $state,
        public ApplicationExtension $extension,
        public ?ApplicationBot $bot,
        /** The end of the period paid — epoch seconds, `null` when nothing recurs */
        public ?int $nextPaymentAt,
        /** A pause or a cancellation asked for and not applied yet — one of `ApplicationEnding::VALUES` */
        public ?string $ending,
        /** When it applies — epoch seconds */
        public ?int $endingAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $bot = Cast::nullableObject($data, 'bot');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            ApplicationExtension::fromArray(Cast::object($data, 'extension')),
            $bot === null ? null : ApplicationBot::fromArray($bot),
            Cast::nullableInt($data, 'nextPaymentAt'),
            Cast::nullableString($data, 'ending'),
            Cast::nullableInt($data, 'endingAt'),
        );
    }
}
