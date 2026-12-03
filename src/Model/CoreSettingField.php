<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** One field of the configuration of an organization — a `password` field is read as `***` */
final readonly class CoreSettingField
{
    public function __construct(
        /** The key of the field, as the connector of the catalogue names it */
        public string $name,
        public CoreConfigData $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'name'), CoreConfigData::fromArray(Cast::object($data, 'data')));
    }
}
