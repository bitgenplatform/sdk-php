<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A suggestion of `$client->search`: the uuid of what was found, and the text that names it */
final readonly class SearchMatch
{
    public function __construct(
        /** The uuid of what was found — a person, a hub, an organization */
        public string $id,
        /** The email of a person, the name of a hub or an organization */
        public string $label,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            Cast::string($data, 'label'),
        );
    }
}
