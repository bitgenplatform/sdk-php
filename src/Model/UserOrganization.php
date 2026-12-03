<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An organization of the signed-in person, with the link that attaches them to it */
final readonly class UserOrganization
{
    public function __construct(
        public string $uuid,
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
        /** What attaches the person to this organization — `WAIT` is an invitation awaiting an answer */
        public CollaborationLink $collaboration,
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
            CollaborationLink::fromArray(Cast::object($data, 'collaboration')),
        );
    }
}
