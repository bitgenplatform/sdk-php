<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A link that `$client->search->collaboratorsDetailed()` found: a `Collaboration` whose people on both ends and organization come whole */
final readonly class CollaborationMatch
{
    /**
     * @param list<string> $roles roles the link carries — see `CollaborationRole`
     */
    public function __construct(
        public string $uuid,
        public int $createdAt,
        /** One of `CollaborationState::VALUES` */
        public string $state,
        /** `false` once the link is closed */
        public bool $isAvailable,
        public ?MatchedPerson $collaborator,
        public ?MatchedPerson $manager,
        public Organization $organization,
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
            Cast::bool($data, 'isAvailable'),
            $collaborator === null ? null : MatchedPerson::fromArray($collaborator),
            $manager === null ? null : MatchedPerson::fromArray($manager),
            Organization::fromArray(Cast::object($data, 'organization')),
            $invitation === null ? null : CollaborationInvitation::fromArray($invitation),
            Cast::strings($data, 'roles'),
            Cast::string($data, 'mandate'),
            Cast::nullableInt($data, 'mandatedAt'),
        );
    }
}
