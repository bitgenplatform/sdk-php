<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** Options of an organization */
final readonly class OrganizationOptions
{
    public function __construct(
        /** Whether a mandate may be given to a collaborator */
        public bool $canMandate,
        /** Whether an API key may act for the organization */
        public bool $openApi,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::bool($data, 'canMandate'), Cast::bool($data, 'openApi'));
    }
}
