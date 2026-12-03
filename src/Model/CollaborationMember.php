<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A person on one end of a link: the collaborator, or the one responsible for them */
final readonly class CollaborationMember
{
    public function __construct(
        public string $uuid,
        public string $state,
        /** Email */
        public string $login,
        /** A technical customer the organization runs for its own account */
        public bool $bot,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            Cast::string($data, 'login'),
            Cast::bool($data, 'bot'),
        );
    }
}
