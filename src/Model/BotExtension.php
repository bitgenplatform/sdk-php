<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The extension a module runs */
final readonly class BotExtension
{
    /**
     * @param array<string, string> $label display name by language (`fr`, `en`)
     */
    public function __construct(
        public string $uuid,
        /** `ExtensionState` lists the known values: `ENABLED`, `DISABLED` */
        public string $state,
        /** Technical name, e.g. `auto-trading` */
        public string $name,
        /** `ExtensionCategory` lists the known values: `AI`, `CGP`, `MISC` */
        public string $category,
        public array $label,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            Cast::string($data, 'name'),
            Cast::string($data, 'category'),
            Cast::stringMap($data, 'label'),
        );
    }
}
