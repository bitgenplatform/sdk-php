<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** How the BITGEN interface shows an extension */
final readonly class ExtensionConfig
{
    public function __construct(
        public string $version,
        public string $url,
        /** The page of the BITGEN interface the extension opens */
        public string $access,
        /** A `data:` URI */
        public string $logo,
        /** A `data:` URI */
        public string $banner,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'version'),
            Cast::string($data, 'url'),
            Cast::string($data, 'access'),
            Cast::string($data, 'logo'),
            Cast::string($data, 'banner'),
        );
    }
}
