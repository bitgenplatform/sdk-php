<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The second factor to set up: the secret to show as a QR code, and the URI an authenticator reads */
final readonly class MeTfa
{
    public function __construct(
        public string $secret,
        public string $qrc,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'secret'), Cast::string($data, 'qrc'));
    }
}
