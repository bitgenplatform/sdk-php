<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The connector an organization uses for one type, and its configuration */
final readonly class CoreSetting
{
    /**
     * @param list<CoreSettingField> $config the fields of the connector, with the values of the organization
     */
    public function __construct(
        public bool $enabled,
        /** The `name` of a connector of the catalogue — `null` for `STAKING`, which takes its providers by asset */
        public ?string $provider,
        public array $config,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::bool($data, 'enabled'),
            Cast::nullableString($data, 'provider'),
            Cast::objects($data, 'config', CoreSettingField::fromArray(...)),
        );
    }
}
