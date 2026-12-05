<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Http;

use Bitgen\Sdk\Exception\BitgenException;
use InvalidArgumentException;
use JsonException;

/**
 * The HTTP layer of the SDK: URL and query building, headers, JSON bodies, and the mapping of every answer
 * to a decoded value or a BitgenException. The wire itself is the Transport.
 *
 * @internal
 */
final class HttpClient implements AuthTransport
{
    /** Shortest secret that is redacted from an error — a real credential is far longer, a shorter one is a placeholder */
    private const MIN_REDACTED = 8;

    /** The start of a v4 error the API can follow with more — a second JSON, a page: its `message` is the code that counts */
    private const ERROR_HEAD = '~^[ \t\n\r]*\{[ \t\n\r]*"error"[ \t\n\r]*:[ \t\n\r]*true[ \t\n\r]*,[ \t\n\r]*"message"[ \t\n\r]*:[ \t\n\r]*"~';

    /** What a JSON escape `\x` stands for */
    private const ESCAPES = ['"' => '"', '\\' => '\\', '/' => '/', "'" => "'", 'b' => "\x08", 'f' => "\f", 'n' => "\n", 'r' => "\r", 't' => "\t"];

    /** The first window read for a code — widened, by doubling, until the code comes out of it whole */
    private const HEAD = 4096;

    /** The widest window read for a code: past it, what was read — redacted — is the code, shorter */
    private const MAX_WINDOW = 262144;

    /** The spaces a code is trimmed of, as the three SDKs trim them */
    private const SPACES = " \t\n\r";

    /** The deepest JSON encoding read: a request echoed inside a JSON text echoed in turn… */
    private const MAX_ESCAPE_LEVELS = 8;

    /** A call of a session client made before an organization was chosen */
    private const NO_SCOPE = 'This call needs a scope: call $client->useScope() with one of the organizations of the session, or give scope in the configuration';

    /** @var array<string, string> */
    private array $headers;

    /** Organization uuid the requests carry — null until a session client is given one */
    private ?string $chosenScope;

    private readonly Credentials $credentials;

    /**
     * @param string|Credentials $credentials the raw key, or what authenticates every request — a key or a session
     * @param string             $baseUrl     scheme://host[:port], no trailing slash
     * @param int                $timeoutMs   whole request timeout, 0 = none
     */
    public function __construct(
        private readonly Transport $transport,
        ?string $scope,
        string|Credentials $credentials,
        private readonly string $baseUrl,
        private readonly int $timeoutMs,
        string $userAgent,
    ) {
        $this->credentials = is_string($credentials) ? new ApiKeyCredentials($credentials) : $credentials;
        $this->credentials->attach($this);
        $this->chosenScope = $scope;
        $this->headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => $userAgent,
        ];
        if ($scope !== null) {
            $this->headers['BITGEN-Scope'] = $scope;
        }
    }

    /**
     * Organization uuid the requests carry — resources use it where the API expects the organization. Read without
     * one, it refuses the call before any request.
     *
     * @throws InvalidArgumentException
     */
    public function scope(): string
    {
        if ($this->chosenScope === null) {
            throw new InvalidArgumentException(self::NO_SCOPE);
        }

        return $this->chosenScope;
    }

    /** Work in another organization from now on, the credentials staying as they are */
    public function useScope(string $scope): void
    {
        $this->chosenScope = $scope;
        $this->headers['BITGEN-Scope'] = $scope;
    }

    /**
     * The credentials of the session, when the client was configured for one
     *
     * @throws InvalidArgumentException
     */
    public function session(): SessionCredentials
    {
        if (!$this->credentials instanceof SessionCredentials) {
            throw new InvalidArgumentException('$client->auth needs a login and a password, or a token, in the configuration');
        }

        return $this->credentials;
    }

    /**
     * Whether the client signs in a person, rather than calling with an API key
     *
     * @internal
     */
    public function hasSession(): bool
    {
        return $this->credentials instanceof SessionCredentials;
    }

    /**
     * Refuses, before any request, a call only a signed-in person may make: the API would answer
     * `400 missing_account_id` or refuse the whole call.
     *
     * @internal
     *
     * @throws InvalidArgumentException
     */
    public function requireSession(string $call): void
    {
        if (!$this->credentials instanceof SessionCredentials) {
            throw new InvalidArgumentException($call . ' needs a session: give a login and a password, or a token, in the configuration');
        }
    }

    /** @param array<string, scalar|null> $query */
    public function get(string $path, array $query = []): mixed
    {
        return $this->request('GET', $path, $query);
    }

    /** @param list<string> $secrets values this call carries that must never appear in an error */
    public function post(string $path, mixed $body = null, array $secrets = []): mixed
    {
        return $this->request('POST', $path, [], $body, $secrets);
    }

    /** @param list<string> $secrets values this call carries that must never appear in an error */
    public function put(string $path, mixed $body = null, array $secrets = []): mixed
    {
        return $this->request('PUT', $path, [], $body, $secrets);
    }

    /** @param list<string> $secrets values this call carries that must never appear in an error */
    public function patch(string $path, mixed $body = null, array $secrets = []): mixed
    {
        return $this->request('PATCH', $path, [], $body, $secrets);
    }

    public function delete(string $path, mixed $body = null): mixed
    {
        return $this->request('DELETE', $path, [], $body);
    }

    /**
     * Authenticates the request and sends it, once more when the API refused the session it carried.
     * Returns the decoded JSON answer — null on `204` or an empty body. Anything outside 2xx, a 2xx that is
     * not JSON, or no HTTP answer at all → BitgenException.
     *
     * @param non-empty-string           $method
     * @param array<string, scalar|null> $query null entries are skipped, booleans travel as `true` / `false`
     * @param mixed                      $body    JSON-encoded when not null; an empty array is sent as `{}`
     * @param list<string>               $secrets values this call carries that must never appear in an error
     * @param bool                       $unscoped the call goes without a scope too — the API reads none for it
     *
     * @throws BitgenException
     * @throws InvalidArgumentException a session client that has no scope yet, on a call that needs one — nothing was sent
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null, array $secrets = [], bool $unscoped = false): mixed
    {
        // Refused before the session is opened: no request at all leaves without the organization the call needs
        if (!$unscoped && $this->chosenScope === null) {
            throw new InvalidArgumentException(self::NO_SCOPE);
        }
        $auth = $this->credentials->headers();

        try {
            return $this->send($method, $path, $query, $body, $auth, $secrets);
        } catch (BitgenException $e) {
            if ($e->status !== 401 || !$this->credentials->renew()) {
                throw $e;
            }

            return $this->send($method, $path, $query, $body, $this->credentials->headers(), $secrets);
        }
    }

    /**
     * One request on the wire, with the headers given: nothing is added to authenticate it, nothing is sent again.
     *
     * @param non-empty-string           $method
     * @param array<string, scalar|null> $query
     * @param array<string, string>      $auth
     * @param list<string>               $secrets
     *
     * @throws BitgenException
     */
    public function send(string $method, string $path, array $query = [], mixed $body = null, array $auth = [], array $secrets = []): mixed
    {
        $url = $this->baseUrl . $path . self::queryString($query);
        $encoded = $body === null ? null : self::encode($body);

        try {
            $response = $this->transport->send($method, $url, array_merge($this->headers, $auth), $encoded, $this->timeoutMs);
        } catch (TransportException $e) {
            throw new BitgenException(0, $e->errorCode, $e);
        }

        $status = $response->status;
        // a byte order mark is dropped, as `fetch` drops it in the JS SDK
        $text = $status === 204 ? '' : (str_starts_with($response->body, "\u{FEFF}") ? substr($response->body, 3) : $response->body);

        // v4 sends the real HTTP status: anything outside 2xx is an error, a redirect included
        if ($status < 200 || $status > 299) {
            $code = self::errorCode($text);
            throw new BitgenException($status, $code !== null ? $this->redact($code, $secrets) : $this->rawBody($text, $response, $secrets));
        }
        if (trim($text, self::SPACES) === '') {
            return null;
        }
        try {
            return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // A 2xx that is not JSON is not an answer of the API (proxy page…): report it as an error
            throw new BitgenException($status, $this->rawBody($text, $response, $secrets));
        }
    }

    /**
     * A raw body that echoes the request (a debugging proxy page…) must not put a credential in the error. A secret
     * shorter than a credential can be (a placeholder of a test) is left alone: replacing its every occurrence would
     * garble the codes of the API (`unknown_asset` with the key `k`).
     */
    /** @param list<string> $secrets */
    private function redact(string $code, array $secrets = []): string
    {
        return self::redactedHead($code, array_values(array_filter(
            array_merge($this->credentials->secrets(), $secrets),
            static fn (string $secret): bool => mb_strlen($secret, 'UTF-8') >= self::MIN_REDACTED,
        )));
    }

    /**
     * The longest a secret can be written, escaped as many times as is read: `\"` doubles its backslashes at each
     * level — and the last level may write the quote `\u0022` —, `\uXXXX` adds one at each level, a pair of them
     * beyond the basic plane
     */
    private static function escapedLength(string $secret): int
    {
        $length = 0;
        foreach (mb_str_split($secret, 1, 'UTF-8') as $char) {
            if (preg_match('~^[\x20-\x7e]$~', $char) === 1 && strpbrk($char, '"\\/\'<>&') === false) {
                $length += 1;
            } elseif (strpbrk($char, '"\\/') !== false) {
                $length += 2 ** self::MAX_ESCAPE_LEVELS + 4;
            } else {
                $length += (strlen($char) === 4 ? 2 : 1) * (2 ** (self::MAX_ESCAPE_LEVELS - 1) + 5);
            }
        }

        return $length;
    }

    /**
     * The head of a text redacted, as long as the code needs. A window of the text is redacted, and only what lies a
     * margin before its end is kept — the longest a secret can be written —: an occurrence that starts there ends
     * inside the window, and is found whole. The window doubles until 200 characters come out after the spaces that
     * lead; at its widest, what was kept is the code
     *
     * @param list<string> $secrets
     */
    private static function redactedHead(string $text, array $secrets): string
    {
        $margin = max([0, ...array_map(self::escapedLength(...), $secrets)]);
        $lead = strspn($text, self::SPACES);
        // a secret made of blanks only can lie in the blanks that lead: the window then starts with them
        $blank = array_filter($secrets, static fn (string $secret): bool => trim($secret, self::SPACES) === '');
        $start = $blank !== [] ? 0 : max(0, $lead - $margin);
        for ($size = self::HEAD; ; $size *= 2) {
            $window = substr($text, $start, $size + $margin);
            $whole = $start + $size + $margin >= strlen($text);
            $kept = $whole ? strlen($window) : strlen(mb_strcut($window, 0, max(0, strlen($window) - $margin), 'UTF-8'));
            $spans = array_values(array_filter(self::spansOf($window, $secrets), static fn (array $span): bool => $span[0] < $kept));
            $read = self::replaced(substr($window, 0, $kept), $spans);
            if ($whole || $size >= self::MAX_WINDOW || mb_strlen($read, 'UTF-8') - ($lead - $start) >= BitgenException::MAX_CODE_LENGTH) {
                // the spaces before the window, as written: no more than a code can show
                return substr($text, $start - min($start, BitgenException::MAX_CODE_LENGTH), min($start, BitgenException::MAX_CODE_LENGTH)) . $read;
            }
        }
    }

    /**
     * The spans of every occurrence of a secret — as sent, or escaped by JSON encoders once or more (`\"`, `\/`,
     * `\n`, `\uXXXX`…): the text is read as is, then unescaped level by level, each byte keeping the span it comes
     * from, and every occurrence of every secret is found, overlapping ones included
     *
     * @param list<string> $secrets
     *
     * @return list<array{int, int}>
     */
    private static function spansOf(string $text, array $secrets): array
    {
        $spans = [];
        // the body as is: each byte its own span, no table needed
        [$viewed, $starts, $ends] = [$text, null, null];
        for ($level = 0; $level <= self::MAX_ESCAPE_LEVELS; $level++) {
            foreach ($secrets as $secret) {
                // found in order: an occurrence that overlaps the one before extends it
                $run = null;
                for ($at = strpos($viewed, $secret); $at !== false; $at = strpos($viewed, $secret, $at + 1)) {
                    $last = $at + strlen($secret) - 1;
                    [$from, $to] = [$starts === null ? $at : $starts[$at], $ends === null ? $last + 1 : $ends[$last]];
                    if ($run !== null && $from <= $spans[$run][1]) {
                        $spans[$run][1] = $to;
                    } else {
                        $spans[] = [$from, $to];
                        $run = array_key_last($spans);
                    }
                }
            }
            if (!str_contains($viewed, '\\')) {
                break;
            }
            [$viewed, $starts, $ends] = self::unescaped($viewed, $starts, $ends);
        }

        return $spans;
    }

    /**
     * The text with one level of JSON escapes read, each byte with the span of the body it comes from — `null` for the
     * body as is
     *
     * @param list<int>|null $starts
     * @param list<int>|null $ends
     *
     * @return array{string, list<int>, list<int>}
     */
    private static function unescaped(string $text, ?array $starts, ?array $ends): array
    {
        $result = '';
        $nextStarts = [];
        $nextEnds = [];
        for ($i = 0, $size = strlen($text); $i < $size;) {
            [$value, $length] = self::escapeAt($text, $i);
            $result .= $value;
            for ($byte = strlen($value); $byte > 0; $byte--) {
                $nextStarts[] = $starts === null ? $i : $starts[$i];
                $nextEnds[] = $ends === null ? $i + $length : $ends[$i + $length - 1];
            }
            $i += $length;
        }

        return [$result, $nextStarts, $nextEnds];
    }

    /**
     * What the text holds at `$i`: an escape read — a pair of `\u` escapes beyond the basic plane read as one
     * character —, or the byte itself
     *
     * @return array{string, int}
     */
    private static function escapeAt(string $text, int $i): array
    {
        $next = $text[$i + 1] ?? '';
        if ($text[$i] !== '\\' || $next === '') {
            return [$text[$i], 1];
        }
        if ($next === 'u' && preg_match('~\G[0-9a-fA-F]{4}~', $text, $hex, 0, $i + 2) === 1) {
            $code = (int) hexdec($hex[0]);
            $length = 6;
            if ($code >= 0xD800 && $code <= 0xDBFF && preg_match('~\G\\\\u(d[c-f][0-9a-f]{2})~i', $text, $low, 0, $i + 6) === 1) {
                $code = 0x10000 + (($code - 0xD800) << 10) + ((int) hexdec($low[1]) - 0xDC00);
                $length = 12;
            }

            // half a pair, alone, is no character in UTF-8: the backslash is read as itself
            return $code >= 0xD800 && $code <= 0xDFFF ? [$text[$i], 1] : [mb_chr($code, 'UTF-8'), $length];
        }

        return isset(self::ESCAPES[$next]) ? [self::ESCAPES[$next], 2] : [$text[$i], 1];
    }

    /**
     * The text with the union of the spans replaced by `[redacted]`
     *
     * @param list<array{int, int}> $spans
     */
    private static function replaced(string $text, array $spans): string
    {
        sort($spans);
        $merged = [];
        foreach ($spans as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        $result = '';
        $cursor = 0;
        foreach ($merged as [$start, $end]) {
            $result .= substr($text, $cursor, $start - $cursor) . '[redacted]';
            $cursor = $end;
        }

        return $result . substr($text, $cursor);
    }

    /** @param array<string, scalar|null> $query */
    private static function queryString(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            $pairs[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }
        if ($pairs === []) {
            return '';
        }

        return '?' . http_build_query($pairs, '', '&', PHP_QUERY_RFC3986);
    }

    private static function encode(mixed $body): string
    {
        // An empty PHP array would encode as `[]`: the API expects an object
        $value = $body === [] ? new \stdClass() : $body;

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The stable `message` of an API error body `{ error: true, message, code }` — or of one the API followed with
     * more —; null when the body is not one, or carries an empty `message`
     */
    private static function errorCode(string $text): ?string
    {
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = self::errorHead($text);
        }
        if (!is_array($decoded) || ($decoded['error'] ?? null) !== true || !is_string($decoded['message'] ?? null) || $decoded['message'] === '') {
            return null;
        }

        return $decoded['message'];
    }

    /**
     * The error a broken body starts with, or null: its `message`, a JSON string read to its closing quote
     *
     * @return array{error: true, message: mixed}|null
     */
    private static function errorHead(string $text): ?array
    {
        if (preg_match(self::ERROR_HEAD, $text, $head) !== 1) {
            return null;
        }
        $start = strlen($head[0]) - 1;
        $size = strlen($text);
        $at = $start + 1;
        while ($at < $size) {
            // the bytes that need no reading are skipped at once; a backslash takes the byte it escapes along
            $at += strcspn($text, '"\\', $at);
            if ($at >= $size || $text[$at] === '"') {
                break;
            }
            $at += 2;
        }

        return $at < $size ? ['error' => true, 'message' => json_decode(substr($text, $start, $at - $start + 1))] : null;
    }

    /** Raw body, or the reason phrase, or the status as text — never empty */
    /**
     * Raw body, or the reason phrase, or the status as text — never empty, redacted before it is trimmed
     *
     * @param list<string> $secrets
     */
    private function rawBody(string $text, Response $response, array $secrets): string
    {
        $trimmed = trim($this->redact($text, $secrets), self::SPACES);
        if ($trimmed !== '') {
            return $trimmed;
        }

        return $response->reason !== '' ? $this->redact($response->reason, $secrets) : (string) $response->status;
    }
}
