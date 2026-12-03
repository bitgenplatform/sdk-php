<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The hub as a single read answers it: the same fields, with the dates */
final readonly class OrganizationHubDetails
{
    /**
     * @param array<string, mixed> $options internal
     */
    public function __construct(
        public string $uuid,
        public int $updatedAt,
        public int $createdAt,
        public string $state,
        public bool $isAvailable,
        public string $name,
        public array $options,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'updatedAt'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            Cast::bool($data, 'isAvailable'),
            Cast::string($data, 'name'),
            Cast::object($data, 'options'),
        );
    }
}
