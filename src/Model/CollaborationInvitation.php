<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The invitation that opened a link, while it awaits an answer — answering it destroys it */
final readonly class CollaborationInvitation
{
    public function __construct(
        public int $createdAt,
        public string $state,
        /** Email the invitation was sent to */
        public string $email,
        public string $firstname,
        public ?string $lastname,
        /** Raw JSON: the name of the organization and of the person who invited */
        public string $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            Cast::string($data, 'email'),
            Cast::string($data, 'firstname'),
            Cast::nullableString($data, 'lastname'),
            Cast::string($data, 'data'),
        );
    }
}
