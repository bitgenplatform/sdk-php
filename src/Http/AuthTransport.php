<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Http;

use Bitgen\Sdk\Exception\BitgenException;

/**
 * One request as the credentials need it to sign in: with the headers given, nothing added to authenticate it,
 * nothing sent again.
 *
 * @internal
 */
interface AuthTransport
{
    /**
     * @param array<string, scalar|null> $query
     * @param array<string, string>      $auth
     *
     * @throws BitgenException
     */
    public function send(string $method, string $path, array $query = [], mixed $body = null, array $auth = []): mixed;
}
