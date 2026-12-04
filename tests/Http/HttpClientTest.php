<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Http;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\TransportException;
use Bitgen\Sdk\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase
{
    private FakeTransport $transport;
    private HttpClient $http;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->http = new HttpClient($this->transport, 'org-uuid', 'SECRET-KEY', 'https://api.example.test', 30_000, 'bitgen-sdk-php/' . Version::VERSION);
    }

    public function testSendsTheExactHeadersAndUrl(): void
    {
        $this->transport->willAnswer(200, '{"ok":true}');
        self::assertSame(['ok' => true], $this->http->get('/asset'));

        $request = $this->transport->last();
        self::assertSame('GET', $request['method']);
        self::assertSame('https://api.example.test/asset', $request['url']);
        self::assertSame([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'bitgen-sdk-php/' . Version::VERSION,
            'BITGEN-Scope' => 'org-uuid',
            'Api-key' => 'SECRET-KEY',
        ], $request['headers']);
        self::assertNull($request['body']);
        self::assertSame(30_000, $request['timeoutMs']);
        self::assertSame('org-uuid', $this->http->scope());
    }

    public function testQueryStringSkipsNullsAndWritesBooleansAsWords(): void
    {
        $this->http->get('/customer', ['offset' => 0, 'limit' => 50, 'includeClosed' => true, 'strict' => false, 'manager' => null, 'q' => 'a b&c']);
        self::assertSame('https://api.example.test/customer?offset=0&limit=50&includeClosed=true&strict=false&q=a%20b%26c', $this->transport->last()['url']);

        $this->http->get('/customer', ['manager' => null]);
        self::assertSame('https://api.example.test/customer', $this->transport->last()['url']);
    }

    public function testBodiesAreJsonWithUnescapedSlashesAndAnEmptyArrayIsAnObject(): void
    {
        $this->transport->willAnswer(201, '{"uuid":"u"}');
        self::assertSame(['uuid' => 'u'], $this->http->post('/bank', ['amount' => '100.00', 'message' => 'BTGN/42', 'user' => null]));
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('{"amount":"100.00","message":"BTGN/42","user":null}', $this->transport->last()['body']);

        $this->http->put('/staking/p/rewards', []);
        self::assertSame('{}', $this->transport->last()['body']);

        $this->http->patch('/webhook/security/o/regenerate');
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertNull($this->transport->last()['body']);

        $this->http->delete('/webhooks/s');
        self::assertSame('DELETE', $this->transport->last()['method']);
    }

    public function testEmptyBodyAnd204GiveNull(): void
    {
        $this->transport->willAnswer(204, 'ignored');
        self::assertNull($this->http->post('/webhooks/s'));
        $this->transport->willAnswer(200, '  ');
        self::assertNull($this->http->get('/x'));
        $this->transport->willAnswer(200, '[]');
        self::assertSame([], $this->http->put('/account/u', ['action' => []]));
    }

    public function testJsonErrorBodyBecomesABitgenException(): void
    {
        $this->transport->willAnswer(416, '{"error":true,"message":"requested_amount_error","code":416}');
        try {
            $this->http->put('/bank/u', ['amount' => '50']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(416, $e->status);
            self::assertSame(416, $e->getCode());
            self::assertSame('requested_amount_error', $e->errorCode);
            self::assertSame('requested_amount_error (HTTP 416)', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    #[DataProvider('rawBodies')]
    public function testNonJsonEmptyAndRedirectAnswersKeepTheRawTextOrTheReason(int $status, string $body, string $reason, string $expected): void
    {
        $this->transport->willAnswer($status, $body, $reason);
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame($status, $e->status);
            self::assertSame($expected, $e->errorCode);
        }
    }

    /** @return iterable<string, array{int, string, string, string}> */
    public static function rawBodies(): iterable
    {
        yield 'html error page' => [502, "<html>Bad gateway</html>\n", 'Bad Gateway', '<html>Bad gateway</html>'];
        yield 'empty body with a reason' => [404, '', 'Not Found', 'Not Found'];
        yield 'empty body, no reason (HTTP/2)' => [404, '', '', '404'];
        yield 'redirect, never followed' => [302, '', 'Found', 'Found'];
        yield 'json without message' => [500, '{"error":true}', 'Internal Server Error', '{"error":true}'];
        yield 'json with a non-string message' => [500, '{"error":true,"message":123}', 'Internal Server Error', '{"error":true,"message":123}'];
        yield 'json with an empty message' => [500, '{"error":true,"message":""}', 'Internal Server Error', '{"error":true,"message":""}'];
        yield '2xx that is not json' => [200, 'not json at all', 'OK', 'not json at all'];
    }

    public function testABodyBrokenAfterAV4ErrorAnswersTheCodeOfThatError(): void
    {
        $this->transport->willAnswer(423, '{"error":true,"message":"identity_not_renewable","code":423}{"error":true,"message":"EntityManager is closed"}<html>500</html>');
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame([423, 'identity_not_renewable'], [$e->status, $e->errorCode]);
        }
    }

    public function testASecretEchoedEscapedWhateverTheEncoderAndHoweverManyTimesIsRedactedWhole(): void
    {
        $pem = "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASC/+abcdEFGHijklMNOPqrstUVWXyz0123456789/+ABCD\nZm9vYmFyYmF6cXV4LyszNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTIz/+Q2Nzg5\n-----END PRIVATE KEY-----";
        $password = "mot\"de\\passe-é😀/42<'&>fin";
        $inside = static fn (string $text, int $flags): string => substr((string) json_encode($text, $flags), 1, -1);
        $encoders = [
            'json' => static fn (string $text): string => $inside($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'slashes' => static fn (string $text): string => $inside($text, JSON_UNESCAPED_UNICODE),
            'php' => static fn (string $text): string => $inside($text, 0),
            'symfony' => static fn (string $text): string => $inside($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
            'upper' => static fn (string $text): string => (string) preg_replace_callback('~\\\\u([0-9a-f]{4})~', static fn (array $hex): string => '\u' . strtoupper($hex[1]), $inside($text, 0)),
            'twice' => static fn (string $text): string => $inside($inside($text, 0), 0),
            'eight' => static fn (string $text): string => array_reduce(range(1, 7), static fn (string $encoded): string => $inside($encoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $inside($text, 0)),
        ];
        foreach ($encoders as $name => $encode) {
            foreach ([$pem, $password, 'a-secret-that-ends-escaped/é"'] as $secret) {
                self::assertNotSame($secret, $encode($secret), $name);
                $this->transport->willAnswer(400, 'refused ' . $encode($secret) . ' end');
                try {
                    $this->http->post('/x', ['secret' => $secret], [$secret]);
                    self::fail('expected a BitgenException');
                } catch (BitgenException $e) {
                    self::assertSame('refused [redacted] end', $e->errorCode, $name);
                }
            }
        }
    }

    public function testASecretThatHoldsAnotherOneIsRedactedWhole(): void
    {
        $keyed = new HttpClient($this->transport, 'org-uuid', 'Hunter2Hunter2', 'https://api.example.test', 30_000, 'ua');
        $this->transport->willAnswer(400, 'refused Hunter2Hunter2-Secret-Suffix');
        try {
            $keyed->post('/x', [], ['Hunter2Hunter2-Secret-Suffix']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('refused [redacted]', $e->errorCode);
        }
    }

    public function testASecretThatIsNotUtf8IsRedactedAsSent(): void
    {
        $this->transport->willAnswer(400, "refused secret-\xff-bytes end");
        try {
            $this->http->post('/x', [], ["secret-\xff-bytes"]);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('refused [redacted] end', $e->errorCode);
        }
    }

    public function testAPlaceholderKeyShorterThanACredentialLeavesTheCodesReadable(): void
    {
        $short = new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.example.test', 30_000, 'ua');
        $this->transport->willAnswer(404, '{"error":true,"message":"unknown_asset","code":404}');
        try {
            $short->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('unknown_asset', $e->errorCode);
        }
    }

    public function testOverlappingSecretsAndASecretEndingWithSpacesAreRedactedWhole(): void
    {
        $cases = [
            ['AAAAbbbbCCCCddddEEEE', ['AAAAbbbbCCCC', 'CCCCddddEEEE'], 'refused [redacted]'],
            ['abcabcabcabcabcabc', ['abcabcabcabc'], 'refused [redacted]'],
            ['x Tr0ub4dor&3   after', ['Tr0ub4dor&3  '], 'refused x [redacted] after'],
        ];
        foreach ($cases as [$echo, $secrets, $code]) {
            foreach ([400, 200] as $status) {
                $this->transport->willAnswer($status, 'refused ' . $echo);
                try {
                    $this->http->post('/x', [], $secrets);
                    self::fail('expected a BitgenException');
                } catch (BitgenException $e) {
                    self::assertSame($code, $e->errorCode, $echo . ' ' . $status);
                }
            }
        }
    }

    public function testRedactingStaysLinearAndLight(): void
    {
        $started = microtime(true);
        $this->transport->willAnswer(400, 'Old' . str_repeat('\\', 40000));
        try {
            $this->http->post('/x', [], ['Old\\"Passw0rd!', '\\\\abcdefgh']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(substr('Old' . str_repeat('\\', 40000), 0, 200), $e->errorCode);
        }
        $secret = str_repeat('é/', 3000) . str_repeat('a', 200000);
        $this->transport->willAnswer(400, 'refused x' . $secret);
        try {
            $this->http->post('/x', [], [$secret]);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('refused x[redacted]', $e->errorCode);
        }
        self::assertLessThan(10, microtime(true) - $started);
        // a large page that echoes nothing escaped is read once, without a table of positions
        $before = memory_get_usage();
        $this->transport->willAnswer(502, str_repeat('x', 2_000_000));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException) {
        }
        self::assertLessThan(16_000_000, memory_get_peak_usage() - $before);
    }

    public function testABodyThatTheRedactionShortensIsReadFurtherNeverCutInsideASecret(): void
    {
        foreach ([str_repeat('Hunter2Hunter2', 6000) . ' end', str_repeat(' ', 70000) . 'Hunter2Hunter2 end'] as $body) {
            $this->transport->willAnswer(400, $body);
            try {
                $this->http->post('/x', [], ['Hunter2Hunter2']);
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame('[redacted] end', $e->errorCode);
            }
        }
    }

    public function testAPageOfSeveralMegabytesFullOfBackslashesIsReadInItsHeadOnly(): void
    {
        $started = microtime(true);
        $before = memory_get_usage();
        $this->transport->willAnswer(502, str_repeat('<p>C:\Users\x</p>', 250000));
        try {
            $this->http->post('/x', [], ['C:\Users\secret']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(substr(str_repeat('<p>C:\Users\x</p>', 20), 0, 200), $e->errorCode);
        }
        self::assertLessThan(3, microtime(true) - $started);
        self::assertLessThan(64_000_000, memory_get_peak_usage() - $before);
    }

    public function testASecretAtTheEdgeOfTheWindowReadIsRedactedWholeAndTheWindowIsBounded(): void
    {
        $alphabet = 'Zq7Xw2Lp0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $key = implode('', array_map(static fn (int $i): string => $alphabet[($i * 7) % 62], range(0, 999)));
        $long = str_repeat($key, 5);
        $pasted = substr(str_repeat($key, 4), 0, 3900);
        $cases = [
            [str_repeat(' ', 65536 + 12000 - 400) . $key . ' tail', [$key], '[redacted] tail'],
            [str_repeat(' ', 65536 + 12000 - 400) . str_repeat('x', 198) . $key . ' tail', [$key], substr(str_repeat('x', 198) . '[redacted] tail', 0, 200)],
            [str_repeat($key, 100), [$key], '[redacted]'],
            [(string) json_encode(['error' => true, 'message' => str_repeat($key, 100)]), [$key], '[redacted]'],
            [str_repeat(' ', 70000) . $long . ' tail', [$long], '[redacted] tail'],
            [$pasted . str_repeat('😀', 150) . str_repeat('b', 10000), [$pasted], '[redacted]' . str_repeat('😀', 150) . str_repeat('b', 40)],
            [str_repeat('a', 8_000_000), ['aaaaaaaa'], '[redacted]'],
            [str_repeat('a', 2_000_000) . ' end', ['aaaaaaaa'], '[redacted]'],
            [str_repeat('a', 262150) . ' Hunter2Hunter2 ' . str_repeat('x', 1000), ['aaaaaaaa', 'Hunter2Hunter2', str_repeat('z', 100)], '[redacted]'],
            [str_repeat(' ', 2_000_000) . '\x', ['Hunter2Hunter2'], '\x'],
        ];
        foreach ($cases as $index => [$body, $secrets, $code]) {
            $started = microtime(true);
            $this->transport->willAnswer(400, $body);
            try {
                $this->http->post('/x', [], $secrets);
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($code, $e->errorCode, (string) $index);
            }
            self::assertLessThan(5, microtime(true) - $started, (string) $index);
        }
    }

    public function testASecretEscapedUpTo8TimesAtTheEdgeOfTheWindowNeverShows(): void
    {
        $times = static fn (string $text, int $times): string => array_reduce(range(1, $times), static fn (string $encoded): string => (string) json_encode($encoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $text);
        $inside = static fn (string $text, int $flags): string => substr((string) json_encode($text, $flags), 1, -1);
        $quoted = 'tok_Zq7Xw2Lp' . str_repeat('"', 700);
        $accents = array_reduce(range(1, 6), static fn (string $encoded): string => $inside($encoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $inside(str_repeat('é', 100), 0));
        $cases = [
            [str_repeat(' ', 65304) . $times('Hunter2!', 6), 'Hunter2!', 'Hunter2!'],
            [$times($quoted, 7), $quoted, 'tok_Zq7Xw2Lp'],
            [(string) json_encode(['error' => true, 'message' => $times($quoted, 6)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $quoted, 'tok_Zq7Xw2Lp'],
            [str_repeat(' ', 70000) . $accents . ' tail', str_repeat('é', 100), 'u00e9'],
        ];
        foreach ($cases as [$body, $secret, $leak]) {
            $this->transport->willAnswer(400, $body);
            try {
                $this->http->post('/x', [], [$secret]);
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertStringContainsString('[redacted]', $e->errorCode);
                self::assertStringNotContainsString($leak, $e->errorCode);
            }
        }
    }

    public function testAnEchoThatStartsJustBeforeTheMarginOfTheWindowAndEndsInItIsRedactedWhole(): void
    {
        $inside = static fn (string $text, int $flags): string => substr((string) json_encode($text, $flags), 1, -1);
        $plain = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $cases = [
            ['abcdefghij' . str_repeat('"', 16), $plain],
            ['ab' . str_repeat('é', 30) . '"', 0],
        ];
        foreach ($cases as [$secret, $first]) {
            // escaped 7 times, then once more with `"` as `"`, as Symfony does: as long as the secret can be written
            $echo = array_reduce(range(1, 6), static fn (string $encoded): string => $inside($encoded, $plain), $inside($secret, $first));
            $echo = $inside($echo, JSON_HEX_QUOT | $plain);
            $this->transport->willAnswer(400, str_repeat(' ', 3896) . str_repeat('x', 199) . $echo . str_repeat('z', 20000));
            try {
                $this->http->post('/x', [], [$secret]);
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame(str_repeat('x', 199) . '[', $e->errorCode);
            }
        }
    }

    public function testABrokenV4ErrorWithAMessageOfMillionsOfCharactersIsRead(): void
    {
        $this->transport->willAnswer(400, '{"error":true,"message":"' . str_repeat('a', 12_000_000) . '"} trailing');
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(str_repeat('a', 200), $e->errorCode);
        }
        // the code of a v4 error is not trimmed: its spaces stay, as the API wrote them
        $this->transport->willAnswer(400, (string) json_encode(['error' => true, 'message' => str_repeat(' ', 300) . 'x']));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(str_repeat(' ', 200), $e->errorCode);
        }
        // a secret made of blanks only, in the blanks that lead
        $this->transport->willAnswer(400, (string) json_encode(['error' => true, 'message' => str_repeat("\t", 1100) . 'x']));
        try {
            $this->http->post('/x', [], [str_repeat("\t", 8)]);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('[redacted]x', $e->errorCode);
        }
        $this->transport->willAnswer(400, (string) json_encode(['error' => true, 'message' => str_repeat("\n", 30) . "invalid_amount"]));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(str_repeat("\n", 30) . "invalid_amount", $e->errorCode);
        }
    }

    public function testTheReasonPhraseOfAStatusIsRedactedToo(): void
    {
        $keyed = new HttpClient($this->transport, 'org-uuid', 'sk_live_0123456789abcdef', 'https://api.example.test', 30_000, 'ua');
        $this->transport->willAnswer(502, '', 'Bad sk_live_0123456789abcdef');
        try {
            $keyed->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('Bad [redacted]', $e->errorCode);
        }
    }

    public function testOnlyTheSpacesOfJsonAreTrimmed(): void
    {
        foreach ([[400, "\u{00A0}abc\u{00A0}"], [200, "\u{00A0}"], [400, "\0abc\x0B"], [200, "\x0B"]] as [$status, $body]) {
            $this->transport->willAnswer($status, $body);
            try {
                $this->http->get('/x');
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($body, $e->errorCode);
            }
        }
    }

    public function testAByteOrderMarkIsDroppedFromARawBody(): void
    {
        $this->transport->willAnswer(502, "\u{FEFF}proxy page");
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('proxy page', $e->errorCode);
        }
    }

    public function testASecretShorterThan8CharactersIsLeftAlone(): void
    {
        $this->transport->willAnswer(400, 'refused 😀😀😀😀');
        try {
            $this->http->post('/x', [], ['😀😀😀😀']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('refused 😀😀😀😀', $e->errorCode);
        }
    }

    public function testTheCodeOfAV4ErrorIsReadWhateverItsLettersAnythingElseStaysRawText(): void
    {
        $cases = [
            '{"error":true,"message":"required_index_missing::oldPassword","code":400}<br/>Warning' => 'required_index_missing::oldPassword',
            "\u{FEFF}" . '{"error":true,"message":"invalid_amount","code":416}' => 'invalid_amount',
            '{"message":"foo"}' => '{"message":"foo"}',
            '{"error":true,"message":"say \\"hi\\"","code":400}junk' => 'say "hi"',
            '{"error":true,"message":"","code":400}' => '{"error":true,"message":"","code":400}',
            '{"error":true,"message":"bad\x","code":400}<br/>' => '{"error":true,"message":"bad\x","code":400}<br/>',
            '{"error":true,"message":"' . str_repeat('a', 20000) . '"}x' => str_repeat('a', 200),
        ];
        foreach ($cases as $body => $code) {
            $this->transport->willAnswer(400, $body);
            try {
                $this->http->get('/x');
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testASecretEchoedAsSentIsRedactedWhole(): void
    {
        $password = "motdepaésse-hors-du-secret/42<'&>suite-du-secret";
        $this->transport->willAnswer(400, 'refused ' . $password);
        try {
            $this->http->post('/x', ['password' => $password], [$password]);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('refused [redacted]', $e->errorCode);
        }
    }

    public function testErrorCodeIsCappedAt200Characters(): void
    {
        $long = str_repeat('x', 250);
        $this->transport->willAnswer(400, json_encode(['error' => true, 'message' => $long, 'code' => 400], JSON_THROW_ON_ERROR));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(200, strlen($e->errorCode));
        }
        $this->transport->willAnswer(502, str_repeat('é', 250));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(200, preg_match_all('/./us', $e->errorCode));
        }
    }

    public function testNoHttpAnswerBecomesStatusZeroWithTheTransportErrorAsPrevious(): void
    {
        $this->transport->willFail(new TransportException('request_timeout', 'Operation timed out after 100 milliseconds', 28));
        try {
            $this->http->get('/hang');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(0, $e->status);
            self::assertSame('request_timeout', $e->errorCode);
            self::assertSame('request_timeout (HTTP 0)', $e->getMessage());
            self::assertInstanceOf(TransportException::class, $e->getPrevious());
        }
        $this->transport->willFail(new TransportException('network_error', 'Could not resolve host: api.example.test', 6));
        try {
            $this->http->get('/x');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('network_error', $e->errorCode);
            self::assertStringNotContainsString('SECRET-KEY', $e->getMessage() . ($e->getPrevious()?->getMessage() ?? ''));
        }
    }
}
