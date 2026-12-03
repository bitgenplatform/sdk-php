<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What a compliance officer reads before acting on an alert (`AlertResource::inspect()`) */
final readonly class AlertInspection
{
    /**
     * @param array<string, mixed> $user the customer as the API gives them, with `identity_state`, `age` (days since
     *                                   the account was created) and `risk_profile`
     */
    public function __construct(
        public TransactionAlert $alert,
        public array $user,
        public AlertContext $context,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            TransactionAlert::fromArray(Cast::object($data, 'alert')),
            Cast::object($data, 'user'),
            AlertContext::fromArray(Cast::object($data, 'context')),
        );
    }
}
