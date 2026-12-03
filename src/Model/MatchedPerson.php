<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A person on one end of a link that `$client->search->collaboratorsDetailed()` found — a `Person` without the links they hold */
final readonly class MatchedPerson
{
    public function __construct(
        public string $uuid,
        public int $createdAt,
        public string $state,
        /** `false` once the account is closed */
        public bool $isAvailable,
        /** Email */
        public string $login,
        public CustomerAccount $account,
        public CustomerClient $client,
        public CustomerAction $action,
        public Identity $identity,
        /** Whether the person may sign in to the BITGEN web application */
        public bool $canLogin,
        /** A technical customer the organization runs for its own account */
        public bool $bot,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            Cast::bool($data, 'isAvailable'),
            Cast::string($data, 'login'),
            CustomerAccount::fromArray(Cast::object($data, 'account')),
            CustomerClient::fromArray(Cast::object($data, 'client')),
            CustomerAction::fromArray(Cast::object($data, 'action')),
            Identity::fromArray(Cast::object($data, 'identity')),
            Cast::bool($data, 'canLogin'),
            Cast::bool($data, 'bot'),
        );
    }
}
