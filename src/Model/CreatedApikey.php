<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A key just created (`ApikeysResource::create()`) — the only time the API gives its secret */
final readonly class CreatedApikey
{
    public function __construct(
        /** The secret of the key, to keep at once: the API stores only its hashes and never gives it again */
        #[\SensitiveParameter]
        public string $apiKey,
        public string $name,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'apiKey'), Cast::string($data, 'name'));
    }

    /**
     * What `var_dump()` and `print_r()` show: the name, never the secret
     *
     * @return array{apiKey: string, name: string}
     */
    public function __debugInfo(): array
    {
        return ['apiKey' => '[redacted]', 'name' => $this->name];
    }
}
