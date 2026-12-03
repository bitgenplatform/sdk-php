<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The person a membership of a hub is for */
final readonly class HubMemberPerson
{
    public function __construct(
        public string $uuid,
        public string $state,
        /** Email */
        public string $login,
        public HubMemberAccount $account,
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
            HubMemberAccount::fromArray(Cast::object($data, 'account')),
            Cast::bool($data, 'bot'),
        );
    }
}
