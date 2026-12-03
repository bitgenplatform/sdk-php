<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\ApikeyDuration;
use Bitgen\Sdk\Model\ApikeyState;
use Bitgen\Sdk\Model\CreatedApikey;
use Bitgen\Sdk\Resource\ApikeysResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ApikeysResourceTest extends TestCase
{
    use TypeErrors;

    private const KEY = '7081a2b3-c4d5-4e6f-9081-a2b3c4d5e6f7';
    private const UNKNOWN = '00000000-0000-4000-8000-000000000000';
    private const SECRET = 'a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1a3f1';
    private const TOKEN = 'session-access-token';

    /** A realistic `GET /organization/{organization}/apikeys/{apikey}` body (contract § 11) */
    public const APIKEY = [
        'uuid' => self::KEY, 'state' => 'ENABLED', 'name' => 'backend', 'permissions' => ['customer.read', 'bank.read', 'custody.write'], 'expireAt' => 1735689600, 'createdAt' => 1700000000,
        'organization' => [
            'uuid' => 'org-uuid', 'state' => 'ENABLED', 'name' => 'ACME',
            'hub' => ['uuid' => 'hub-1', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => ['white_label' => true]],
            'owner' => ['uuid' => 'owner-1', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => null],
        ],
        'somethingNew' => true,
    ];

    private FakeTransport $transport;
    private ApikeysResource $apikeys;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->apikeys = new ApikeysResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function testListSendsTheExactQueryAndMapsKeys(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::APIKEY]]));
        $page = $this->apikeys->list(includeRevoked: true, offset: 0, limit: 50);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid/apikeys?includeRevoked=true&offset=0&limit=50', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        self::assertSame(self::KEY, $page->items[0]->uuid);

        $this->apikeys->list();
        self::assertSame('https://api.test/organization/org-uuid/apikeys', $this->transport->last()['url']);
        $this->apikeys->list(includeRevoked: false);
        self::assertSame('https://api.test/organization/org-uuid/apikeys?includeRevoked=false', $this->transport->last()['url']);
    }

    public function testGetMapsTheKey(): void
    {
        $this->transport->willAnswer(200, self::json(self::APIKEY));
        $key = $this->apikeys->get(self::KEY);

        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY, $this->transport->last()['url']);
        self::assertSame(self::KEY, $key->uuid);
        self::assertSame(ApikeyState::ENABLED, $key->state);
        self::assertSame('backend', $key->name);
        self::assertSame(['customer.read', 'bank.read', 'custody.write'], $key->permissions);
        self::assertSame(1735689600, $key->expireAt);
        self::assertSame(1700000000, $key->createdAt);
        self::assertSame('org-uuid', $key->organization->uuid);
        self::assertSame('ENABLED', $key->organization->state);
        self::assertSame('ACME', $key->organization->name);
        self::assertNotNull($key->organization->hub);
        self::assertSame('hub-1', $key->organization->hub->uuid);
        self::assertSame('ENABLED', $key->organization->hub->state);
        self::assertSame('HUB', $key->organization->hub->name);
        self::assertSame(['white_label' => true], $key->organization->hub->options);
        self::assertNotNull($key->organization->owner);
        self::assertSame('owner-1', $key->organization->owner->uuid);
        self::assertSame('ceo@acme.fr', $key->organization->owner->login);
        self::assertSame('Anne', $key->organization->owner->firstname);
        self::assertNull($key->organization->owner->lastname);

        // a revoked key of an organization without hub nor owner; the scope is encoded in the path
        $apikeys = new ApikeysResource(new HttpClient($this->transport, 'org/1', 'k', 'https://api.test', 1000, 'ua'));
        $this->transport->willAnswer(200, self::json(['uuid' => '5d2e8c41-7b90-4f3a-a6c8-1e9b0d47f235', 'state' => 'REVOKED', 'name' => 'old', 'permissions' => [], 'expireAt' => 1700000000, 'createdAt' => 1690000000, 'organization' => ['uuid' => 'org/1', 'state' => 'ENABLED', 'name' => 'ACME', 'hub' => null, 'owner' => null]]));
        $revoked = $apikeys->get('5d2e8c41-7b90-4f3a-a6c8-1e9b0d47f235');
        self::assertSame('https://api.test/organization/org%2F1/apikeys/5d2e8c41-7b90-4f3a-a6c8-1e9b0d47f235', $this->transport->last()['url']);
        self::assertSame(ApikeyState::REVOKED, $revoked->state);
        self::assertSame([], $revoked->permissions);
        self::assertNull($revoked->organization->hub);
        self::assertNull($revoked->organization->owner);
    }

    public function testLogsMapTheCalls(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 2, 'items' => [
            ['date' => 1700000000, 'path' => 'GET /custody/c-1', 'payload' => '{"user":"c-1"}', 'status' => 200, 'error' => null],
            ['date' => 1700000060, 'path' => 'PUT /bank/c-1', 'payload' => '{"amount":"50.00","iban":"****"}', 'status' => 416, 'error' => '{"error":true,"message":"requested_amount_error","code":416}'],
        ]]));
        $page = $this->apikeys->logs(self::KEY, offset: 0, limit: 50);

        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY . '/logs?offset=0&limit=50', $this->transport->last()['url']);
        self::assertSame(2, $page->count);
        self::assertSame(1700000000, $page->items[0]->date);
        self::assertSame('GET /custody/c-1', $page->items[0]->path);
        self::assertSame('{"user":"c-1"}', $page->items[0]->payload);
        self::assertSame(200, $page->items[0]->status);
        self::assertNull($page->items[0]->error);
        self::assertSame(416, $page->items[1]->status);
        self::assertSame('{"error":true,"message":"requested_amount_error","code":416}', $page->items[1]->error);

        $this->apikeys->logs(self::KEY);
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY . '/logs', $this->transport->last()['url']);
    }

    public function testApiErrorsBecomeBitgenExceptions(): void
    {
        $cases = [
            [404, 'unknown_apikey', fn () => $this->apikeys->get(self::UNKNOWN)],
            [422, 'invalid_include_revoked', fn () => $this->apikeys->list(includeRevoked: true)],
            [403, 'forbidden_permission', fn () => $this->apikeys->logs(self::KEY)],
        ];
        foreach ($cases as [$status, $code, $call]) {
            $this->transport->willAnswer($status, self::json(['error' => true, 'message' => $code, 'code' => $status]));
            try {
                $call();
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testInvalidSegmentsAreRefusedBeforeAnyRequest(): void
    {
        foreach ([fn () => $this->apikeys->get(''), fn () => $this->apikeys->logs('..')] as $call) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException) {
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testTheKeyModelIsAccepted(): void
    {
        $this->transport->willAnswer(200, self::json(self::APIKEY));
        $key = $this->apikeys->get(self::KEY);
        $this->transport->willAnswer(200, self::json(self::APIKEY));
        $this->apikeys->get($key);
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY, $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->apikeys->logs($key, limit: 10);
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY . '/logs?limit=10', $this->transport->last()['url']);

        $sent = count($this->transport->requests);
        self::assertTypeError(fn () => $this->apikeys->get($key->organization)); // @phpstan-ignore argument.type
        self::assertCount($sent, $this->transport->requests);
    }

    private function session(): ApikeysResource
    {
        return new ApikeysResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, self::TOKEN), 'https://api.test', 1000, 'ua'));
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    public function testCreatePostsNamePermissionsAndDurationAndAnswersTheSecretOnce(): void
    {
        $this->transport->willAnswer(201, self::json(['apiKey' => self::SECRET, 'name' => 'backend']));
        $created = $this->session()->create('backend', ['asset.read', 'customer.write'], ApikeyDuration::THREE_MONTHS);

        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid/apikeys', $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        self::assertSame(['name' => 'backend', 'permissions' => ['asset.read', 'customer.write'], 'duration' => '3month'], $this->lastBody());
        self::assertEquals(new CreatedApikey(self::SECRET, 'backend'), $created);
        self::assertSame(self::SECRET, $created->apiKey);
        self::assertSame('backend', $created->name);

        $this->transport->willAnswer(201, self::json(['apiKey' => self::SECRET, 'name' => 'n']));
        $this->session()->create(str_repeat('n', 254) . '😀', ['asset.read'], ApikeyDuration::ONE_YEAR);
        self::assertSame(['name' => str_repeat('n', 254) . '😀', 'permissions' => ['asset.read'], 'duration' => '1year'], $this->lastBody());
        $this->transport->willAnswer(201, self::json(['apiKey' => self::SECRET, 'name' => 'x']));
        $this->session()->create('x', ['asset.read'], ApikeyDuration::ONE_MONTH);
        self::assertSame('1month', $this->lastBody()['duration']);
    }

    public function testDumpingACreatedKeyNeverShowsItsSecret(): void
    {
        $created = CreatedApikey::fromArray(['apiKey' => self::SECRET, 'name' => 'backend']);

        self::assertSame(['apiKey' => '[redacted]', 'name' => 'backend'], $created->__debugInfo());
        self::assertStringNotContainsString(self::SECRET, print_r($created, true));
        ob_start();
        var_dump($created);
        $dump = (string) ob_get_clean();
        self::assertStringNotContainsString(self::SECRET, $dump);
        self::assertStringContainsString('backend', $dump);
        $parameter = (new \ReflectionMethod(CreatedApikey::class, '__construct'))->getParameters()[0];
        self::assertSame('apiKey', $parameter->getName());
        self::assertCount(1, $parameter->getAttributes(\SensitiveParameter::class));
    }

    public function testCreateNeedsASessionAndValidArgumentsBeforeAnyRequest(): void
    {
        $cases = [
            ['$client->apikeys->create() needs a session: give a login and a password, or a token, in the configuration', fn () => $this->apikeys->create('backend', ['asset.read'], ApikeyDuration::ONE_MONTH)],
        ];
        foreach (['', '   ', str_repeat('n', 256), str_repeat('n', 255) . '😀'] as $name) {
            $cases[] = ['name must be a non-empty string of at most 255 characters', fn () => $this->session()->create($name, ['asset.read'], ApikeyDuration::ONE_MONTH)];
        }
        foreach ([[], ['asset.read', ''], ['  '], [['asset.read']], [5], [null], [1 => 'asset.read'], ['a' => 'asset.read']] as $permissions) {
            $cases[] = ['permissions must be a non-empty list of non-empty strings', fn () => $this->session()->create('backend', $permissions, ApikeyDuration::ONE_MONTH)]; // @phpstan-ignore argument.type
        }
        foreach (['2month', '1MONTH', 'ONE_MONTH', ''] as $duration) {
            $cases[] = ['duration must be 1month, 3month or 1year', fn () => $this->session()->create('backend', ['asset.read'], $duration)];
        }
        foreach ($cases as [$message, $call]) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException: ' . $message);
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testCreateErrorsBecomeBitgenExceptions(): void
    {
        foreach ([[400, 'wildcard_permission_forbidden'], [400, 'unknown_permission_nope.read'], [403, 'cannot_delegate_permission'], [412, 'api_disabled']] as [$status, $code]) {
            $this->transport->willAnswer($status, self::json(['error' => true, 'message' => $code, 'code' => $status]));
            try {
                $this->session()->create('backend', ['asset.read'], ApikeyDuration::ONE_MONTH);
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testRevokeDeletesTheKeyWithAKeyOrASession(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->apikeys->revoke(self::KEY);
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY, $this->transport->last()['url']);
        self::assertSame('k', $this->transport->last()['headers']['Api-key']);
        self::assertNull($this->transport->last()['body']);

        $this->transport->willAnswer(200, self::json(self::APIKEY));
        $key = $this->apikeys->get(self::KEY);
        $this->transport->willAnswer(200, '[]');
        $this->session()->revoke($key);
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . self::KEY, $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);

        $this->transport->willAnswer(404, self::json(['error' => true, 'message' => 'unknown_apikey', 'code' => 404]));
        try {
            $this->apikeys->revoke(self::UNKNOWN);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(404, $e->status);
            self::assertSame('unknown_apikey', $e->errorCode);
        }
    }

    public function testTheKeyIsNamedByItsUuidOnlyNeverByItsSecret(): void
    {
        $calls = [
            fn (string $apikey) => $this->apikeys->get($apikey),
            fn (string $apikey) => $this->apikeys->logs($apikey),
            fn (string $apikey) => $this->apikeys->revoke($apikey),
        ];
        foreach ([self::SECRET, 'nope', self::KEY . ' ', 'x' . self::KEY, self::KEY . "\n", str_replace('-', '', self::KEY), '$2y$10$abcdefghijklmnopqrstuv', '..'] as $apikey) {
            foreach ($calls as $call) {
                try {
                    $call($apikey);
                    self::fail('expected an InvalidArgumentException');
                } catch (InvalidArgumentException $e) {
                    self::assertSame('apikey must be the uuid of the key, never its secret', $e->getMessage());
                }
            }
        }
        foreach ($calls as $call) {
            try {
                $call(' ');
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame('apikey must be a non-empty uuid, or a model with a non-empty uuid', $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);

        $this->transport->willAnswer(200, self::json(self::APIKEY));
        $this->apikeys->get(strtoupper(self::KEY));
        self::assertSame('https://api.test/organization/org-uuid/apikeys/' . strtoupper(self::KEY), $this->transport->last()['url']);
    }
}
