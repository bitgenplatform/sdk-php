<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The extension an installed application runs — the catalogue (`$client->extension->list()`) names it */
final readonly class ApplicationExtension
{
    public function __construct(
        public string $uuid,
        /** `ExtensionState` lists the known values: `ENABLED`, `DISABLED` */
        public string $state,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'uuid'), Cast::string($data, 'state'));
    }
}
