<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A module a bot serves: an installed application of the organization and the extension it runs */
final readonly class BotApplication
{
    public function __construct(
        public string $uuid,
        /** Epoch seconds: when the module was installed */
        public int $createdAt,
        /** `BotApplicationState` lists the known values: `ENABLED`, `PENDING`, `SUSPENDED` */
        public string $state,
        public BotExtension $extension,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            BotExtension::fromArray(Cast::object($data, 'extension')),
        );
    }
}
