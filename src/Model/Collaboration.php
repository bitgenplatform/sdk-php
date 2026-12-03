<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The link between a person and an organization: the roles it carries, who is responsible, and its state */
final readonly class Collaboration
{
    /**
     * @param list<string> $roles roles the link carries — see `CollaborationRole`
     */
    public function __construct(
        public string $uuid,
        public int $createdAt,
        /** One of `CollaborationState::VALUES` */
        public string $state,
        public ?CollaborationMember $collaborator,
        public ?CollaborationMember $manager,
        public CollaborationOrganization $organization,
        /** Filled while the link awaits an answer */
        public ?CollaborationInvitation $invitation,
        public array $roles,
        public string $mandate,
        public ?int $mandatedAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $collaborator = Cast::nullableObject($data, 'collaborator');
        $manager = Cast::nullableObject($data, 'manager');
        $invitation = Cast::nullableObject($data, 'invitation');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            $collaborator === null ? null : CollaborationMember::fromArray($collaborator),
            $manager === null ? null : CollaborationMember::fromArray($manager),
            CollaborationOrganization::fromArray(Cast::object($data, 'organization')),
            $invitation === null ? null : CollaborationInvitation::fromArray($invitation),
            Cast::strings($data, 'roles'),
            Cast::string($data, 'mandate'),
            Cast::nullableInt($data, 'mandatedAt'),
        );
    }
}
