<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An organization of a hub, as `$client->hub->organizations()` answers it */
final readonly class HubOrganization
{
    public function __construct(
        public string $uuid,
        public int $createdAt,
        public string $state,
        public string $name,
        public ?OrganizationOwner $owner,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $owner = Cast::nullableObject($data, 'owner');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            Cast::string($data, 'name'),
            $owner === null ? null : OrganizationOwner::fromArray($owner),
        );
    }
}
