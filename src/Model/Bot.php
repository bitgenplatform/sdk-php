<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * A technical customer the organization runs for its own account: an account like any other, flagged as a bot,
 * left out of the assets under management and of the customer count, absent from the customers and from the
 * journal of transactions, and unable to sign in.
 *
 * `BotResource::list()` and `::get()` answer the identity of a bot and its modules, and nothing more: the details
 * of the account behind it are read through `$client->customer`.
 */
final readonly class Bot
{
    /**
     * @param list<BotApplication> $applications the modules this bot serves, empty when it serves none
     */
    public function __construct(
        public string $uuid,
        /** Epoch seconds */
        public int $createdAt,
        /** `BotState` lists the known values: `ENABLED`, `CLOSED`, `FROZEN` */
        public string $state,
        /** `false` once the bot is closed */
        public bool $isAvailable,
        /** `bot_<id>@<uuid of the organization>` — rewritten when the bot is closed */
        public string $login,
        public array $applications,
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
            Cast::objects($data, 'applications', BotApplication::fromArray(...)),
        );
    }
}
