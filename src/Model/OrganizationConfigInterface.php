<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The look of the interface of the organization, under `interface` of its configuration */
final readonly class OrganizationConfigInterface
{
    public function __construct(
        /** A `data:` URI, or null */
        public ?string $logo,
        /** Main color, as `#RRGGBB`, or null */
        public ?string $color,
        /** Color of the text on the main color, or null */
        public ?string $textColor,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::nullableString($data, 'logo'), Cast::nullableString($data, 'color'), Cast::nullableString($data, 'textColor'));
    }
}
