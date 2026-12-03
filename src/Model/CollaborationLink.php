<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The link as an organization of the signed-in person carries it (`Me::$organizations`) */
final readonly class CollaborationLink
{
    /**
     * @param list<string> $roles roles the link carries — see `CollaborationRole`
     */
    public function __construct(
        public string $uuid,
        /** One of `CollaborationState::VALUES` */
        public string $state,
        /** Filled while the link awaits an answer */
        public ?PendingInvitation $invitation,
        public array $roles,
        public string $mandate,
        public ?int $mandatedAt,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $invitation = Cast::nullableObject($data, 'invitation');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            $invitation === null ? null : PendingInvitation::fromArray($invitation),
            Cast::strings($data, 'roles'),
            Cast::string($data, 'mandate'),
            Cast::nullableInt($data, 'mandatedAt'),
        );
    }
}
