<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The organization of a link, as the link answers it */
final readonly class CollaborationOrganization
{
    public function __construct(
        public string $uuid,
        public int $createdAt,
        public string $state,
        public ?OrganizationHubBrief $hub,
        public string $name,
        /** One of `OrganizationMode::VALUES` */
        public string $mode,
        public ?OrganizationOwner $owner,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $hub = Cast::nullableObject($data, 'hub');
        $owner = Cast::nullableObject($data, 'owner');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            $hub === null ? null : OrganizationHubBrief::fromArray($hub),
            Cast::string($data, 'name'),
            Cast::string($data, 'mode'),
            $owner === null ? null : OrganizationOwner::fromArray($owner),
        );
    }
}
