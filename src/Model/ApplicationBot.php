<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The bot that runs an installed application on behalf of the organization — read in full with `$client->bot` */
final readonly class ApplicationBot
{
    public function __construct(
        public string $uuid,
        public string $state,
        public string $login,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'uuid'), Cast::string($data, 'state'), Cast::string($data, 'login'));
    }
}
