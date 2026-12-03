<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An organization, read on its own. Carries a `uuid`: accepted wherever an organization is expected. */
final readonly class Organization
{
    public function __construct(
        public string $uuid,
        public int $createdAt,
        public string $state,
        public ?AccountAddress $address,
        public ?OrganizationHubDetails $hub,
        public string $name,
        public string $registrationNumber,
        public string $vat,
        public OrganizationOptions $options,
        /** One of `OrganizationMode::VALUES` */
        public string $mode,
        public OrganizationFees $fees,
        public ?OrganizationOwner $owner,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $address = Cast::nullableObject($data, 'address');
        $hub = Cast::nullableObject($data, 'hub');
        $owner = Cast::nullableObject($data, 'owner');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            $address === null ? null : AccountAddress::fromArray($address),
            $hub === null ? null : OrganizationHubDetails::fromArray($hub),
            Cast::string($data, 'name'),
            Cast::string($data, 'registrationNumber'),
            Cast::string($data, 'vat'),
            OrganizationOptions::fromArray(Cast::object($data, 'options')),
            Cast::string($data, 'mode'),
            OrganizationFees::fromArray(Cast::object($data, 'fees')),
            $owner === null ? null : OrganizationOwner::fromArray($owner),
        );
    }
}
