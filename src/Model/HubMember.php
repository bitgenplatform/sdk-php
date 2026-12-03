<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A member of a hub, and the roles they hold in it */
final readonly class HubMember
{
    /**
     * @param list<string> $roles `HubRole` values
     */
    public function __construct(
        /** The membership — what `member()`, `updateMember()` and `removeMember()` take */
        public string $uuid,
        public int $createdAt,
        /** `ENABLED`, or `REVOKED` once the member was removed */
        public string $state,
        public HubMemberPerson $member,
        public OrganizationHubBrief $hub,
        public array $roles,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            HubMemberPerson::fromArray(Cast::object($data, 'member')),
            OrganizationHubBrief::fromArray(Cast::object($data, 'hub')),
            Cast::strings($data, 'roles'),
        );
    }
}
