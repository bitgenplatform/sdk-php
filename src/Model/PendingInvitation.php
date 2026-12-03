<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An invitation as the account of its holder shows it — the API answers it unformatted, and the SDK keeps what is of use */
final readonly class PendingInvitation
{
    public function __construct(
        public string $state,
        /** Email the invitation was sent to */
        public string $email,
        public string $firstname,
        public ?string $lastname,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'state'),
            Cast::string($data, 'email'),
            Cast::string($data, 'firstname'),
            Cast::nullableString($data, 'lastname'),
        );
    }
}
