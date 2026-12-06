<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The organization a rule belongs to — `{ uuid, hub, name }` */
final readonly class RuleOrganization
{
    public function __construct(
        public string $uuid,
        /** The hub of the organization, `null` when it has none */
        public ?OrganizationHub $hub,
        public string $name,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $hub = Cast::nullableObject($data, 'hub');

        return new self(Cast::string($data, 'uuid'), $hub === null ? null : OrganizationHub::fromArray($hub), Cast::string($data, 'name'));
    }
}
