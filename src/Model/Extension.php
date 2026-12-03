<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An extension of the BITGEN store — the disabled ones are listed too. Carries a `uuid`: accepted wherever an extension is expected */
final readonly class Extension
{
    /**
     * @param array<string, string> $label       name by language (`fr`, `en`)
     * @param array<string, string> $description description by language (`fr`, `en`)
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
        public array $description,
        public ExtensionConfig $config,
        public ExtensionPrice $price,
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
            Cast::stringMap($data, 'description'),
            ExtensionConfig::fromArray(Cast::object($data, 'config')),
            ExtensionPrice::fromArray(Cast::object($data, 'price')),
        );
    }
}
