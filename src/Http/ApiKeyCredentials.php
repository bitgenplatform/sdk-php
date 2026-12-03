<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Http;

/**
 * A key, sent as is on every request.
 *
 * @internal
 */
final class ApiKeyCredentials implements Credentials
{
    public function __construct(private readonly string $apiKey)
    {
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return ['Api-key' => $this->apiKey];
    }

    public function renew(): bool
    {
        return false;
    }

    /** @return list<string> */
    public function secrets(): array
    {
        return [$this->apiKey];
    }

    public function attach(AuthTransport $transport): void
    {
    }
}
