<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Model\CollaborationState;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Locale;
use Bitgen\Sdk\Model\TfaMode;
use Bitgen\Sdk\Resource\AccountResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AccountResourceTest extends TestCase
{
    use ModelShape;

    private const TOKEN = '2913a06af66070de5662167d532ed9c7';
    private const PASSWORD = 'secret-password';
    private const NEW_PASSWORD = 'another-password';

    /** A realistic `GET /account` body (contract § 11 quater) */
    public const ME = [
        'uuid' => 'user-uuid',
        'identity' => [
            'uuid' => 'identity-uuid', 'state' => 'VALIDATED', 'mode' => 'KYC',
            'form' => ['european_residency' => null, 'ppe' => null, 'ppp' => null, 'source_income' => null, 'net_income' => null, 'experience' => null, 'submittedAt' => null, 'score' => 0],
            'data' => ['steps' => [], 'notifications' => false, 'verificationUrl' => null],
            'validatedAt' => null, 'expiresAt' => null, 'renewalNotifiedAt' => null,
        ],
        'business' => [],
        'organizations' => [[
            'uuid' => 'org-uuid', 'state' => 'ENABLED',
            'address' => ['uuid' => 'address-uuid', 'address' => '470 Prom. des Anglais, 06200 Nice'],
            'hub' => ['uuid' => 'hub-uuid', 'updatedAt' => 1777026027, 'createdAt' => 1777026027, 'state' => 'ENABLED', 'isAvailable' => true, 'name' => 'HUB', 'options' => ['white_label' => true]],
            'name' => 'ACME', 'registrationNumber' => '834477747', 'vat' => 'FR23834477747',
            'options' => ['canMandate' => false, 'openApi' => true], 'mode' => 'enterprise',
            'fees' => [
                'deposit' => ['percent' => 0.5, 'fiat' => 0.1], 'transaction' => ['percent' => 0.9, 'fiat' => 0.2],
                'staking' => ['percent' => 1.1, 'fiat' => 0.3], 'custody' => ['percent' => 1.3, 'fiat' => 0.4],
                'exit' => ['percent' => 1.5, 'fiat' => 0.25],
            ],
            'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
            'collaboration' => [
                'uuid' => 'collab-uuid', 'state' => 'WAIT',
                'invitation' => ['state' => 'SENT', 'email' => 'user@example.com', 'firstname' => 'Jean', 'lastname' => 'Valjean'],
                'roles' => ['ROLE_ADMIN'], 'mandate' => 'NONE', 'mandatedAt' => 1777600000,
            ],
        ]],
        'account' => [
            'email' => 'user@example.com', 'firstname' => 'Jean', 'lastname' => 'Valjean', 'fin' => 'FR-TAX-9087', 'birthdate' => 362793600,
            'phoneNumber' => 612345678, 'phoneZone' => '+33', 'address' => ['uuid' => 'address-uuid', 'address' => '35 rue du Bac'], 'referralCode' => 'AB12CD34EF56',
        ],
        'notifications' => ['login' => false, 'newsletter' => true],
        'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => false, 'isValid' => true, 'tfa' => ['secret' => 'CX23AO5GUQ7QRUJ67MVV', 'qrc' => 'otpauth://totp/BITGEN:local']],
        'setup' => ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'BUSINESS', 'needActivation' => true, 'notify' => true, 'onboarding' => null],
        'session' => ['accessToken' => self::TOKEN, 'sessionStartAt' => 1796154520, 'sessionEndAt' => 1796158120, 'rememberMe' => false, 'data' => []],
        'somethingNew' => true,
    ];

    public const COLLABORATION = [
        'uuid' => 'collab-uuid', 'createdAt' => 1777027045, 'state' => 'ENABLED',
        'collaborator' => ['uuid' => 'user-uuid', 'state' => 'ENABLED', 'login' => 'user@example.com', 'bot' => false],
        'manager' => null,
        'organization' => [
            'uuid' => 'org-uuid', 'createdAt' => 1777026074, 'state' => 'ENABLED',
            'hub' => ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => []],
            'name' => 'ACME', 'mode' => 'enterprise', 'owner' => null,
        ],
        'invitation' => null, 'roles' => ['ROLE_OWNER'], 'mandate' => 'NONE', 'mandatedAt' => null,
    ];

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private static function error(int $status, string $code): string
    {
        return json_encode(['error' => true, 'message' => $code, 'code' => $status], JSON_THROW_ON_ERROR);
    }

    /** A resource on a client that carries a session opened with a token */
    private function signedIn(): AccountResource
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);

        return new AccountResource(new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua'));
    }

    /** A resource on a client that carries a session opened with a token, and no scope chosen yet */
    private function unscoped(): AccountResource
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);

        return new AccountResource(new HttpClient($this->transport, null, $credentials, 'https://api.test', 1000, 'ua'));
    }

    /** A resource on a client that carries an API key */
    private function keyed(): AccountResource
    {
        return new AccountResource(new HttpClient($this->transport, 'org-uuid', 'a-long-api-key', 'https://api.test', 1000, 'ua'));
    }

    public function testGetMapsTheWholeAccountWithItsOrganizationsAndTheWaitingLink(): void
    {
        $this->transport->willAnswer(200, self::json(self::ME));
        $me = $this->signedIn()->get();

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/account', $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        // the invitation awaiting an answer is in the account, with the uuid the invitation methods take
        self::assertSame(CollaborationState::WAIT, $me->organizations[0]->collaboration->state);
        // the whole account, field for field and in order — written by hand: `identity` apart (the customer tests
        // map it), the `accessToken` of the body is **not** a field of the model (the client holds it), an
        // organization of the account carries no `createdAt`, and `somethingNew` of the body must not appear
        $mapped = self::shapeOf($me);
        $identity = $mapped['identity'];
        self::assertIsArray($identity);
        self::assertSame('identity-uuid', $identity['uuid']);
        unset($mapped['identity']);
        self::assertSame([
            'uuid' => 'user-uuid',
            'business' => [],
            'organizations' => [[
                'uuid' => 'org-uuid',
                'state' => 'ENABLED',
                'address' => ['uuid' => 'address-uuid', 'address' => '470 Prom. des Anglais, 06200 Nice', 'state' => null],
                'hub' => [
                    'uuid' => 'hub-uuid',
                    'updatedAt' => 1777026027,
                    'createdAt' => 1777026027,
                    'state' => 'ENABLED',
                    'isAvailable' => true,
                    'name' => 'HUB',
                    'options' => ['white_label' => true],
                ],
                'name' => 'ACME',
                'registrationNumber' => '834477747',
                'vat' => 'FR23834477747',
                'options' => ['canMandate' => false, 'openApi' => true],
                'mode' => 'enterprise',
                'fees' => [
                    'deposit' => ['percent' => 0.5, 'fiat' => 0.1],
                    'transaction' => ['percent' => 0.9, 'fiat' => 0.2],
                    'staking' => ['percent' => 1.1, 'fiat' => 0.3],
                    'custody' => ['percent' => 1.3, 'fiat' => 0.4],
                    'exit' => ['percent' => 1.5, 'fiat' => 0.25],
                ],
                'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
                'collaboration' => [
                    'uuid' => 'collab-uuid',
                    'state' => 'WAIT',
                    'invitation' => ['state' => 'SENT', 'email' => 'user@example.com', 'firstname' => 'Jean', 'lastname' => 'Valjean'],
                    'roles' => ['ROLE_ADMIN'],
                    'mandate' => 'NONE',
                    'mandatedAt' => 1777600000,
                ],
            ]],
            'account' => [
                'email' => 'user@example.com',
                'firstname' => 'Jean',
                'lastname' => 'Valjean',
                'fin' => 'FR-TAX-9087',
                'birthdate' => 362793600,
                'phoneNumber' => 612345678,
                'phoneZone' => '+33',
                'address' => ['uuid' => 'address-uuid', 'address' => '35 rue du Bac', 'state' => null],
                'referralCode' => 'AB12CD34EF56',
            ],
            'notifications' => ['login' => false, 'newsletter' => true],
            'client' => [
                'roles' => ['ROLE_USER'],
                'hasTfa' => false,
                'hasPhishing' => false,
                'isValid' => true,
                'tfa' => ['secret' => 'CX23AO5GUQ7QRUJ67MVV', 'qrc' => 'otpauth://totp/BITGEN:local'],
            ],
            'setup' => ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'BUSINESS', 'needActivation' => true, 'notify' => true, 'onboarding' => null],
            'session' => ['sessionStartAt' => 1796154520, 'sessionEndAt' => 1796158120, 'rememberMe' => false, 'data' => []],
        ], $mapped);
    }

    public function testGetKeepsNullablesAndIgnoresUnknownKeys(): void
    {
        // an account whose security is on: no secret to show any more, and a session kept for a week
        $body = self::ME;
        $body['organizations'] = [];
        $body['client']['tfa'] = null;
        $body['client']['hasTfa'] = true;
        $body['client']['hasPhishing'] = true;
        $body['account']['address'] = null;
        $body['session']['rememberMe'] = true;
        $this->transport->willAnswer(200, self::json($body));
        $me = $this->signedIn()->get();

        self::assertSame([], $me->organizations);
        self::assertNull($me->client->tfa);
        self::assertNull($me->account->address);
        self::assertTrue($me->client->hasTfa);
        self::assertTrue($me->client->hasPhishing);
        self::assertTrue($me->session->rememberMe);
    }

    public function testUpdateSendsTheSettingsUnderActionAndTheDetailsUnderAccount(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->signedIn()->update(theme: 'dark', locale: Locale::EN, notifications: ['newsletter' => false], email: 'new@example.com', fin: 'FR123');

        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/account', $this->transport->last()['url']);
        self::assertSame(
            ['action' => ['theme' => 'dark', 'locale' => 'EN'], 'notifications' => ['newsletter' => false], 'account' => ['email' => 'new@example.com', 'fin' => 'FR123']],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        // nothing given, nothing sent
        $this->transport->willAnswer(200, '[]');
        $this->signedIn()->update();
        self::assertSame('{}', $this->transport->last()['body']);

        // a single field does not drag the others along
        $this->transport->willAnswer(200, '[]');
        $this->signedIn()->update(locale: Locale::FR);
        self::assertSame(['action' => ['locale' => 'FR']], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testUpdateRefusesALocaleOutsideTheListBeforeAnyRequest(): void
    {
        try {
            $this->signedIn()->update(locale: 'de');
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('locale must be FR or EN', $e->getMessage());
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testAddressSendsTheThreeFormsAsTheyAre(): void
    {
        $account = $this->signedIn();
        $this->transport->willAnswer(200, '[]');
        $account->address(address: '35 rue du Bac, 75007 Paris');
        self::assertSame('https://api.test/account/address', $this->transport->last()['url']);
        self::assertSame(['address' => '35 rue du Bac, 75007 Paris'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(200, '[]');
        $account->address(address: '2 rue Neuve', uuid: 'address-uuid', asDefault: true);
        self::assertSame(['address' => '2 rue Neuve', 'uuid' => 'address-uuid', 'asDefault' => true], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(200, '[]');
        $account->address(main: 'address-uuid');
        self::assertSame(['main' => 'address-uuid'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testPasswordSendsBothAndKeepsThemOutOfTheError(): void
    {
        $this->transport->willAnswer(400, self::json(['error' => true, 'message' => 'bad body ' . self::NEW_PASSWORD, 'code' => 400]));
        try {
            $this->signedIn()->password(self::PASSWORD, self::NEW_PASSWORD);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(400, $e->status);
            self::assertSame('bad body [redacted]', $e->errorCode);
        }
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/account/password', $this->transport->last()['url']);
        self::assertSame(
            ['oldPassword' => self::PASSWORD, 'password' => self::NEW_PASSWORD],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function testTfaAndPhishing(): void
    {
        $account = $this->signedIn();
        $this->transport->willAnswer(200, '[]');
        $account->tfa(TfaMode::ENABLED, '123456', 'CX23AO5GUQ7QRUJ67MVV');
        self::assertSame('https://api.test/account/tfa', $this->transport->last()['url']);
        self::assertSame(
            ['mode' => 'ENABLED', 'code' => '123456', 'secret' => 'CX23AO5GUQ7QRUJ67MVV'],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $this->transport->willAnswer(200, '[]');
        $account->tfa(TfaMode::DISABLED, '654321');
        self::assertSame(['mode' => 'DISABLED', 'code' => '654321'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(200, '[]');
        $account->phishing('blue horse');
        self::assertSame('https://api.test/account/phishing', $this->transport->last()['url']);
        self::assertSame(['phishing' => 'blue horse'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        try {
            $account->tfa('on', '123456');
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('mode must be ENABLED or DISABLED', $e->getMessage());
        }
    }

    public function testCollaborationsAndClose(): void
    {
        $account = $this->signedIn();
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::COLLABORATION]]));
        $page = $account->collaborations();
        self::assertSame('https://api.test/account/collaborations', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        self::assertSame('collab-uuid', $page->items[0]->uuid);
        self::assertSame(['ROLE_OWNER'], $page->items[0]->roles);
        self::assertSame('user@example.com', $page->items[0]->collaborator?->login);
        self::assertNull($page->items[0]->manager);
        self::assertSame('ACME', $page->items[0]->organization->name);

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $account->collaborations(includeRevoked: true);
        self::assertSame('https://api.test/account/collaborations?includeRevoked=true', $this->transport->last()['url']);

        $this->transport->willAnswer(200, '[]');
        $account->close(rebalanceTo: 'other-uuid');
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/account', $this->transport->last()['url']);
        self::assertSame(['rebalanceTo' => 'other-uuid'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testThePublicCallsSendNoCredentials(): void
    {
        $account = $this->keyed();

        $this->transport->willAnswer(202, '[]');
        $account->requestPasswordReset('user@example.com');
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/account/security/password', $this->transport->last()['url']);
        self::assertArrayNotHasKey('Api-key', $this->transport->last()['headers']);
        self::assertArrayNotHasKey('Authorization', $this->transport->last()['headers']);
        self::assertSame(['login' => 'user@example.com'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(202, '[]');
        $account->resetPassword('reset-code', self::NEW_PASSWORD);
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertArrayNotHasKey('Api-key', $this->transport->last()['headers']);

        $this->transport->willAnswer(201, self::json(['uuid' => 'user-uuid']));
        $created = $account->register('user@example.com', self::NEW_PASSWORD, locale: Locale::FR);
        self::assertSame('user-uuid', $created->uuid);
        self::assertSame('https://api.test/account/register', $this->transport->last()['url']);
        self::assertArrayNotHasKey('Api-key', $this->transport->last()['headers']);
        self::assertSame(
            ['login' => 'user@example.com', 'password' => self::NEW_PASSWORD, 'locale' => 'FR'],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        // three calls, three requests: none of them opened a session
        self::assertCount(3, $this->transport->requests);
    }

    public function testActivateAnswersTheSessionTheApiOpenedOrTheUuidOfTheAccount(): void
    {
        $account = $this->keyed();
        $this->transport->willAnswer(202, self::json([
            'uuid' => 'user-uuid',
            'organizations' => self::ME['organizations'],
            'session' => ['accessToken' => self::TOKEN, 'sessionStartAt' => 1796154520, 'sessionEndAt' => 1796158120, 'rememberMe' => false],
        ]));
        $session = $account->activate(uuid: 'user-uuid', hash: 'a-hash', password: self::NEW_PASSWORD);

        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/account/register', $this->transport->last()['url']);
        self::assertArrayNotHasKey('Api-key', $this->transport->last()['headers']);
        self::assertInstanceOf(AuthSession::class, $session);
        self::assertSame('user-uuid', $session->user);
        self::assertSame(self::TOKEN, $session->token);
        self::assertSame(1796158120, $session->endAt);
        self::assertFalse($session->isTfaRequired);
        // the activation opens a session as a sign-in does: the organizations to choose from come with it
        self::assertSame('org-uuid', ($session->organizations ?? [])[0]->uuid ?? null);
        self::assertCount(1, $session->organizations ?? []);

        // an account an organization created opens no session with its code: the uuid sets its password next
        $this->transport->willAnswer(202, self::json(['uuid' => 'user-uuid']));
        self::assertEquals(new Created('user-uuid'), $account->activate(code: 'a-code', hash: 'a-hash'));
        self::assertSame(['code' => 'a-code', 'hash' => 'a-hash'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
        $this->transport->willAnswer(202, self::json(['uuid' => 'user-uuid', 'session' => null]));
        self::assertEquals(new Created('user-uuid'), $account->activate(code: 'a-code'));

        // a second factor still awaited is a session to complete, not a confirmation
        $this->transport->willAnswer(202, self::json(['token' => self::TOKEN, 'checker' => 'tfa', 'isAuth' => false]));
        $pending = $account->activate(code: 'a-code');
        self::assertInstanceOf(AuthSession::class, $pending);
        self::assertTrue($pending->isTfaRequired);
        self::assertSame(self::TOKEN, $pending->token);
    }

    public function testActivateReportsAnAnswerWithNeitherASessionItCanSendNorAUuid(): void
    {
        $account = $this->keyed();
        $answers = [
            'malformed token' => ['uuid' => 'user-uuid', 'session' => ['accessToken' => "tok\r\nInjected: yes"]],
            'second factor without token' => ['uuid' => 'user-uuid', 'checker' => 'tfa', 'isAuth' => false],
            'empty' => [],
            'blank uuid' => ['uuid' => ''],
            'numeric uuid' => ['uuid' => 42],
        ];
        foreach ($answers as $name => $answer) {
            $this->transport->willAnswer(202, self::json($answer));
            $before = count($this->transport->requests);
            try {
                $account->activate(code: 'a-code');
                self::fail('expected a BitgenException for ' . $name);
            } catch (BitgenException $e) {
                self::assertSame(0, $e->status, $name);
                self::assertSame('session_not_opened', $e->errorCode, $name);
            }
            self::assertCount($before + 1, $this->transport->requests, $name);
        }
    }

    public function testAnApiKeyIsRefusedBeforeAnyRequestOnEverythingThatNeedsASession(): void
    {
        $account = $this->keyed();
        $calls = [
            'get' => static function (AccountResource $a): void { $a->get(); },
            'update' => static function (AccountResource $a): void { $a->update(theme: 'dark'); },
            'address' => static function (AccountResource $a): void { $a->address(main: 'x'); },
            'password' => static function (AccountResource $a): void { $a->password('a', 'b'); },
            'tfa' => static function (AccountResource $a): void { $a->tfa(TfaMode::DISABLED, '1'); },
            'phishing' => static function (AccountResource $a): void { $a->phishing('x'); },
            'collaborations' => static function (AccountResource $a): void { $a->collaborations(); },
            'close' => static function (AccountResource $a): void { $a->close(); },
        ];
        foreach ($calls as $name => $call) {
            try {
                $call($account);
                self::fail('expected an InvalidArgumentException for ' . $name);
            } catch (InvalidArgumentException $e) {
                self::assertSame(
                    '$client->account->' . $name . '() needs a session: give a login and a password, or a token, in the configuration',
                    $e->getMessage(),
                );
            }
        }
        self::assertSame([], $this->transport->requests, 'nothing was sent');
    }

    public function testErrorsSurfaceAsBitgenException(): void
    {
        $cases = [[404, 'unknown_user'], [403, 'forbidden_permission'], [409, 'email_already_used']];
        foreach ($cases as [$status, $code]) {
            $this->transport->willAnswer($status, self::error($status, $code));
            try {
                $this->signedIn()->get();
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testWithoutAScopeGetReadsTheOrganizationsAndThePublicCallsGoThrough(): void
    {
        $account = $this->unscoped();
        $this->transport
            ->willAnswer(200, self::json(self::ME))
            ->willAnswer(202, '[]')
            ->willAnswer(202, '[]')
            ->willAnswer(201, self::json(['uuid' => 'user-uuid']))
            ->willAnswer(202, self::json(['uuid' => 'user-uuid', 'session' => self::ME['session']]));

        self::assertSame('org-uuid', $account->get()->organizations[0]->uuid);
        $account->requestPasswordReset('user@example.com');
        $account->resetPassword('reset-code', self::NEW_PASSWORD);
        $account->register('user@example.com', self::NEW_PASSWORD);
        $activated = $account->activate(uuid: 'user-uuid', hash: 'a-hash', password: self::NEW_PASSWORD);
        self::assertSame(self::TOKEN, $activated instanceof AuthSession ? $activated->token : null);

        self::assertSame([
            'GET https://api.test/account', 'POST https://api.test/account/security/password', 'PATCH https://api.test/account/security/password',
            'POST https://api.test/account/register', 'PATCH https://api.test/account/register',
        ], array_map(static fn (array $request): string => $request['method'] . ' ' . $request['url'], $this->transport->requests));
        foreach ($this->transport->requests as $request) {
            self::assertArrayNotHasKey('BITGEN-Scope', $request['headers']);
        }

        // what needs an organization is refused before any request
        try {
            $account->collaborations();
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertStringStartsWith('This call needs a scope', $e->getMessage());
        }
        self::assertCount(5, $this->transport->requests);

        // with a scope it goes too, and carries it
        $this->transport->willAnswer(200, self::json(self::ME));
        $this->signedIn()->get();
        self::assertSame('org-uuid', $this->transport->last()['headers']['BITGEN-Scope']);
    }

    public function testGetReadsNullOrganizationsAsAnEmptyList(): void
    {
        $this->transport->willAnswer(200, self::json(['organizations' => null] + self::ME));
        self::assertSame([], $this->unscoped()->get()->organizations);
    }
}
