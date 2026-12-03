<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** An organization in the list: its `address` is the text of the address, and its `hub` carries no date */
final readonly class OrganizationListItem
{
    public function __construct(
        public string $uuid,
        public int $createdAt,
        public string $state,
        /** The address as one line of text, empty when the organization has none */
        public string $address,
        public ?OrganizationHubBrief $hub,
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
        $hub = Cast::nullableObject($data, 'hub');
        $owner = Cast::nullableObject($data, 'owner');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            Cast::string($data, 'address'),
            $hub === null ? null : OrganizationHubBrief::fromArray($hub),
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
