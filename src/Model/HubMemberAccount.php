<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The account of a member of a hub */
final readonly class HubMemberAccount
{
    public function __construct(
        public string $email,
        public string $firstname,
        public ?string $lastname,
        /** Tax identification number, or null */
        public ?string $fin,
        public ?int $phoneNumber,
        public ?string $phoneZone,
        /** The postal address — `uuid`, `address` and `state` — or null */
        public ?AccountAddress $address,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $address = Cast::nullableObject($data, 'address');

        return new self(
            Cast::string($data, 'email'),
            Cast::string($data, 'firstname'),
            Cast::nullableString($data, 'lastname'),
            Cast::nullableString($data, 'fin'),
            Cast::nullableInt($data, 'phoneNumber'),
            Cast::nullableString($data, 'phoneZone'),
            $address === null ? null : AccountAddress::fromArray($address),
        );
    }
}
