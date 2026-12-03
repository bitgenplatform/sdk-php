<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The configuration of an organization, as `$client->organization->config()` reads it */
final readonly class OrganizationConfig
{
    /**
     * @param array<string, mixed> $data the whole configuration as stored, any other key included
     */
    public function __construct(
        public string $uuid,
        /** `CREATED` */
        public string $state,
        /** The known keys of `global` */
        public OrganizationConfigGlobal $global,
        /** The known keys of `interface` */
        public OrganizationConfigInterface $interface,
        public array $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $settings = Cast::object($data, 'data');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            OrganizationConfigGlobal::fromArray(Cast::object($settings, 'global')),
            OrganizationConfigInterface::fromArray(Cast::object($settings, 'interface')),
            $settings,
        );
    }
}
