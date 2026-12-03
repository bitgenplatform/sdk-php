<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Http;

/**
 * How a request is authenticated, and whether a `401` is worth sending it again.
 *
 * @internal
 */
interface Credentials
{
    /**
     * The headers that authenticate one request
     *
     * @return array<string, string>
     */
    public function headers(): array;

    /** Called once when a call answered `401`: `true` when a session was opened again and the call is worth sending again */
    public function renew(): bool;

    /**
     * The values the requests carry that must never appear in an error
     *
     * @return list<string>
     */
    public function secrets(): array;

    /** The transport a sign-in travels through — given by the HttpClient that holds these credentials */
    public function attach(AuthTransport $transport): void;
}
