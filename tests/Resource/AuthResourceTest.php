<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\BitgenClient;
use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Http\TransportException;
use Bitgen\Sdk\Resource\ApikeysResource;
use Bitgen\Sdk\Resource\AuthResource;
use Bitgen\Sdk\Resource\CustomerResource;
use Bitgen\Sdk\Resource\WebhooksResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class AuthResourceTest extends TestCase
{
    private const TOKEN = 'session-token-1';
    private const NEXT_TOKEN = 'session-token-2';
    private const TFA_TOKEN = 'tfa-token';
    /** What a call that needs an organization answers, before any request, while a session client has none */
    private const NO_SCOPE = 'This call needs a scope: call $client->useScope() with one of the organizations of the session, or give scope in the configuration';
    /** A sign-in answer without the key at all */
    private const ABSENT = 'absent';

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    /**
     * An account as the API answers it to a sign-in: the user, and the session to carry. `$length` is how long the
     * API gives it, in seconds — what the SDK counts from, rather than the epoch of its end.
     */
    private static function account(string $token, int $length = 3600, bool $rememberMe = false, mixed $organizations = AccountResourceTest::ME['organizations']): string
    {
        $now = time();
        $answer = ['uuid' => 'user-uuid', 'organizations' => $organizations];
        if ($organizations === self::ABSENT) {
            unset($answer['organizations']);
        }
        $answer['session'] = ['accessToken' => $token, 'sessionStartAt' => $now, 'sessionEndAt' => $now + $length, 'rememberMe' => $rememberMe];

        return json_encode($answer, JSON_THROW_ON_ERROR);
    }

    private static function error(int $status, string $code): string
    {
        return json_encode(['error' => true, 'message' => $code, 'code' => $status], JSON_THROW_ON_ERROR);
    }

    /** A client signing in with a login and a password */
    private function signingIn(bool $remember = false, ?string $scope = 'org-uuid'): HttpClient
    {
        $credentials = new SessionCredentials('user@example.com', 'secret-password', $remember, null);

        return new HttpClient($this->transport, $scope, $credentials, 'https://api.test', 1000, 'ua');
    }

    /** Asserts that `$call` is refused for the missing scope, before any request */
    private function assertRefusedWithoutScope(callable $call): void
    {
        $before = count($this->transport->requests);
        try {
            $call();
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame(self::NO_SCOPE, $e->getMessage());
        }
        self::assertCount($before, $this->transport->requests);
    }

    /**
     * `METHOD url` of every request sent, in order
     *
     * @return list<string>
     */
    private function paths(): array
    {
        return array_map(static fn (array $request): string => $request['method'] . ' ' . $request['url'], $this->transport->requests);
    }

    public function testAuthNeedsASession(): void
    {
        $http = new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua');
        $auth = new AuthResource($http);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$client->auth needs a login and a password, or a token, in the configuration');
        $auth->session();
    }

    public function testAnEmptyCodeIsRefusedBeforeAnyRequest(): void
    {
        $auth = new AuthResource($this->signingIn());

        try {
            $auth->tfa('  ');
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('code must be a non-empty string', $e->getMessage());
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testTheFirstCallSignsInAndTheNextOnesCarryTheToken(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        self::assertNull($auth->session());

        $this->transport->willAnswer(202, self::account(self::TOKEN))->willAnswer(200, '{"count":0}');
        $http->get('/asset');

        self::assertSame(['POST https://api.test/account/login', 'GET https://api.test/asset'], $this->paths());
        $login = $this->transport->requests[0];
        self::assertSame(['login' => 'user@example.com', 'password' => 'secret-password', 'remember' => false], json_decode((string) $login['body'], true, 512, JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('Authorization', $login['headers']);
        self::assertArrayNotHasKey('Api-key', $login['headers']);
        self::assertSame('org-uuid', $login['headers']['BITGEN-Scope']);

        $call = $this->transport->requests[1];
        self::assertSame('Bearer ' . self::TOKEN, $call['headers']['Authorization']);
        self::assertArrayNotHasKey('Api-key', $call['headers']);

        $this->transport->willAnswer(200, '{"count":0}');
        $http->get('/asset');
        self::assertCount(3, $this->transport->requests);

        $session = $auth->session();
        self::assertNotNull($session);
        self::assertSame('user-uuid', $session->user);
        self::assertSame(self::TOKEN, $session->token);
        self::assertSame($session->startAt + 3600, $session->endAt);
        self::assertFalse($session->rememberMe);
        self::assertFalse($session->isTfaRequired);
    }

    public function testLoginSignsInEarlyAndRememberAsksForAWeek(): void
    {
        $week = 7 * 24 * 3600;
        $this->transport->willAnswer(202, self::account(self::TOKEN, $week, true));
        $auth = new AuthResource($this->signingIn(remember: true));

        $session = $auth->login();
        self::assertSame(self::TOKEN, $session->token);
        self::assertSame($session->startAt + $week, $session->endAt);
        self::assertTrue($session->rememberMe);
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertTrue($body['remember']);
    }

    public function testASignInRefusedCarriesTheCodeOfTheApi(): void
    {
        $this->transport->willAnswer(401, self::error(401, 'login_failed'));
        $auth = new AuthResource($this->signingIn());

        try {
            $auth->login();
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(401, $e->status);
            self::assertSame('login_failed', $e->errorCode);
        }
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
        self::assertNull($auth->session());
    }

    public function testASessionTheApiRefusesIsOpenedAgainAndTheCallSentOnceMore(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport
            ->willAnswer(202, self::account(self::TOKEN))
            ->willAnswer(401, self::error(401, 'token_missmatch'))
            ->willAnswer(202, self::account(self::NEXT_TOKEN))
            ->willAnswer(200, '{"count":0}');

        self::assertSame(['count' => 0], $http->get('/asset'));
        self::assertSame([
            'POST https://api.test/account/login',
            'GET https://api.test/asset',
            'POST https://api.test/account/login',
            'GET https://api.test/asset',
        ], $this->paths());
        self::assertSame('Bearer ' . self::NEXT_TOKEN, $this->transport->last()['headers']['Authorization']);
        $session = $auth->session();
        self::assertNotNull($session);
        self::assertSame(self::NEXT_TOKEN, $session->token);
    }

    public function testA401IsAnsweredWithOneRetryNotASecondOne(): void
    {
        $http = $this->signingIn();
        $this->transport
            ->willAnswer(202, self::account(self::TOKEN))
            ->willAnswer(401, self::error(401, 'token_missmatch'))
            ->willAnswer(202, self::account(self::TOKEN))
            ->willAnswer(401, self::error(401, 'token_missmatch'));

        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(401, $e->status);
            self::assertSame('token_missmatch', $e->errorCode);
        }
        self::assertCount(4, $this->transport->requests);
    }

    public function testASessionKnownToBeOverIsRenewedBeforeTheCall(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        // a session shorter than the margin the SDK renews within: it is over before the call is sent
        $this->transport
            ->willAnswer(202, self::account(self::TOKEN, 3))
            ->willAnswer(202, self::account(self::NEXT_TOKEN))
            ->willAnswer(200, '{"count":0}');

        $auth->login();
        $http->get('/asset');

        self::assertSame([
            'POST https://api.test/account/login',
            'POST https://api.test/account/login',
            'GET https://api.test/asset',
        ], $this->paths());
        self::assertSame('Bearer ' . self::NEXT_TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testATokenGivenInTheConfigurationIsSentAsIsAndNeverRenewed(): void
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);
        $http = new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua');
        $auth = new AuthResource($http);

        $session = $auth->session();
        self::assertNotNull($session);
        self::assertNull($session->user);
        self::assertSame(self::TOKEN, $session->token);
        self::assertNull($session->endAt);

        $this->transport->willAnswer(200, '{"count":0}')->willAnswer(401, self::error(401, 'token_missmatch'));
        $http->get('/asset');
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);

        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('token_missmatch', $e->errorCode);
        }
        self::assertSame(['GET https://api.test/asset', 'GET https://api.test/asset'], $this->paths());
    }

    public function testASecondFactorHoldsEveryCallBackUntilTheCodeIsGiven(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));

        $pending = $auth->login();
        self::assertTrue($pending->isTfaRequired);
        self::assertSame(self::TFA_TOKEN, $pending->token);
        self::assertNull($pending->user);

        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(0, $e->status);
            self::assertSame('tfa_required', $e->errorCode);
        }
        self::assertCount(1, $this->transport->requests);

        $this->transport->willAnswer(417, self::error(417, 'unvalid_tfa'));
        try {
            $auth->tfa('000000');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('unvalid_tfa', $e->errorCode);
        }

        $this->transport->willAnswer(202, self::account(self::NEXT_TOKEN))->willAnswer(200, '{"count":0}');
        $session = $auth->tfa('123456');
        self::assertFalse($session->isTfaRequired);
        self::assertSame(self::NEXT_TOKEN, $session->token);
        self::assertSame(['token' => self::TFA_TOKEN, 'code' => '123456'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $http->get('/asset');
        self::assertSame('Bearer ' . self::NEXT_TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testTheSecondFactorIsAwaitedEvenWhenTheSignInHappensOnTheFirstCall(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));

        // No login() first: the call signs in, finds a second factor awaited, and nothing is sent with that token
        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame([0, 'tfa_required'], [$e->status, $e->errorCode]);
        }
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
        $session = $auth->session();
        self::assertNotNull($session);
        self::assertTrue($session->isTfaRequired);
    }

    public function testLogoutOfASignInAwaitingItsSecondFactorSendsNothing(): void
    {
        $auth = new AuthResource($this->signingIn());
        $this->transport->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));
        $auth->login();

        $auth->logout();
        self::assertNull($auth->session());
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
    }

    public function testASignInWithoutASessionIsReportedNotCarried(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, json_encode(['uuid' => 'user-uuid'], JSON_THROW_ON_ERROR));

        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame([0, 'session_not_opened'], [$e->status, $e->errorCode]);
        }
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
        self::assertNull($auth->session());

        // login() reports it the same way, rather than answering a session whose token is empty
        $this->transport->willAnswer(202, json_encode(['uuid' => 'user-uuid'], JSON_THROW_ON_ERROR));
        $this->expectException(BitgenException::class);
        $this->expectExceptionMessage('session_not_opened (HTTP 0)');
        $auth->login();
    }

    public function testAClientGivenATokenAloneSaysWhatItWouldNeedToSignInAgain(): void
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);
        $http = new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua');
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, '[]');
        $auth->logout();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('login and password are needed to open a session');
        $auth->login();
    }

    public function testATokenThatCouldNotTravelInAHeaderIsRefused(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $now = time();
        $this->transport->willAnswer(202, json_encode([
            'uuid' => 'user-uuid',
            'session' => ['accessToken' => "tok\r\nInjected: yes", 'sessionStartAt' => $now, 'sessionEndAt' => $now + 3600],
        ], JSON_THROW_ON_ERROR));

        try {
            $http->get('/asset');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame([0, 'session_not_opened'], [$e->status, $e->errorCode]);
        }
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
        self::assertNull($auth->session());
    }

    public function testASignInThatAnswersNothingAtAllIsReported(): void
    {
        $auth = new AuthResource($this->signingIn());
        $this->transport->willAnswer(204);

        $this->expectException(UnexpectedValueException::class);
        $auth->login();
    }

    public function testLoginDoesNotOpenASecondSessionWhileTheOneHeldIsLive(): void
    {
        $this->transport->willAnswer(202, self::account(self::TOKEN));
        $auth = new AuthResource($this->signingIn());

        $first = $auth->login();
        $again = $auth->login();

        self::assertEquals($first, $again);
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
    }

    public function testAClockFarOffDoesNotRenewOnEveryCall(): void
    {
        $http = $this->signingIn();
        // The API says when the session ends on its own clock; the SDK counts the length it was given. A clock an hour
        // behind would otherwise answer a session already over, and every call would sign in again.
        $anHourBehind = time() - 3600;
        $answer = json_encode([
            'uuid' => 'user-uuid',
            'session' => ['accessToken' => self::TOKEN, 'sessionStartAt' => $anHourBehind, 'sessionEndAt' => $anHourBehind + 3600, 'rememberMe' => false],
        ], JSON_THROW_ON_ERROR);
        $this->transport->willAnswer(202, $answer)->willAnswer(200, '{"count":0}')->willAnswer(200, '{"count":0}');

        $http->get('/asset');
        $http->get('/asset');
        self::assertSame(1, count(array_filter($this->paths(), static fn (string $p): bool => str_starts_with($p, 'POST'))));
    }

    public function testLogoutKeepsTheSessionWhenNoAnswerCameAtAll(): void
    {
        $auth = new AuthResource($this->signingIn());
        $this->transport->willAnswer(202, self::account(self::TOKEN));
        $auth->login();
        $this->transport->willFail(new TransportException('network_error', 'connection refused'));

        try {
            $auth->logout();
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(0, $e->status);
        }
        // Nothing says the API forgot the session: the token is kept rather than stranding a live session
        $session = $auth->session();
        self::assertNotNull($session);
        self::assertSame(self::TOKEN, $session->token);
    }

    public function testLoginStartsASignInAwaitingItsSecondFactorOver(): void
    {
        $auth = new AuthResource($this->signingIn());
        $this->transport
            ->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR))
            ->willAnswer(202, json_encode(['token' => 'tfa-token-2', 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));

        $auth->login();
        $again = $auth->login();

        self::assertSame('tfa-token-2', $again->token);
        self::assertSame(['POST https://api.test/account/login', 'POST https://api.test/account/login'], $this->paths());
    }

    public function testASignInTheApiNoLongerHoldsIsDroppedAWrongCodeIsNot(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));
        $auth->login();

        // a wrong code leaves the sign-in where it was: another code is still accepted
        $this->transport->willAnswer(417, self::error(417, 'unvalid_tfa'));
        try {
            $auth->tfa('000000');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('unvalid_tfa', $e->errorCode);
        }
        $pending = $auth->session();
        self::assertNotNull($pending);
        self::assertTrue($pending->isTfaRequired);

        // a 404 says the API does not hold that sign-in any more
        $this->transport->willAnswer(404, self::error(404, 'unknown_session'));
        try {
            $auth->tfa('123456');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('unknown_session', $e->errorCode);
        }
        self::assertNull($auth->session());

        // and the next call simply signs in again
        $this->transport->willAnswer(202, self::account(self::NEXT_TOKEN))->willAnswer(200, '{"count":0}');
        $http->get('/asset');
        self::assertSame('Bearer ' . self::NEXT_TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testTfaOutsideASignInThatAwaitsItIsAUsageError(): void
    {
        $this->transport->willAnswer(202, self::account(self::TOKEN));
        $auth = new AuthResource($this->signingIn());
        $auth->login();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tfa() needs a sign-in awaiting its second factor');
        $auth->tfa('123456');
    }

    public function testLogoutClosesTheSessionAndTheNextCallOpensAnotherOne(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport
            ->willAnswer(202, self::account(self::TOKEN))
            ->willAnswer(202, '[]')
            ->willAnswer(202, self::account(self::NEXT_TOKEN))
            ->willAnswer(200, '{"count":0}');

        $auth->login();
        $auth->logout();
        self::assertNull($auth->session());
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);

        $http->get('/asset');
        self::assertSame([
            'POST https://api.test/account/login',
            'DELETE https://api.test/account/login/logout',
            'POST https://api.test/account/login',
            'GET https://api.test/asset',
        ], $this->paths());
        self::assertSame('Bearer ' . self::NEXT_TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testLogoutDropsTheTokenWhenTheApiRefusesTheSession(): void
    {
        $auth = new AuthResource($this->signingIn());
        $this->transport->willAnswer(202, self::account(self::TOKEN))->willAnswer(404, self::error(404, 'unknown_session'));
        $auth->login();

        try {
            $auth->logout();
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('unknown_session', $e->errorCode);
        }
        // The API has answered: whatever it says, it is not holding that session any more
        self::assertNull($auth->session());
    }

    public function testLogoutWithoutASessionDoesNothing(): void
    {
        $auth = new AuthResource($this->signingIn());
        $auth->logout();
        self::assertSame([], $this->transport->requests);
    }

    public function testTheTokenAndThePasswordAreRedactedFromABodyThatEchoesThem(): void
    {
        $http = $this->signingIn();
        $this->transport->willAnswer(202, self::account(self::TOKEN));
        // A debugging proxy that echoes the request back, header and body alike
        $this->transport->willAnswer(502, 'proxy error while sending Bearer ' . self::TOKEN . ' {"password":"secret-password"}');

        try {
            $http->post('/asset', ['password' => 'secret-password']);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertStringNotContainsString(self::TOKEN, $e->errorCode);
            self::assertStringNotContainsString('secret-password', $e->errorCode);
            self::assertStringContainsString('[redacted]', $e->errorCode);
        }
    }

    public function testUseCarriesTheTokenGivenAndDropsTheSignInAwaitingItsSecondFactor(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR));
        $auth->login();

        $carried = $auth->use(self::TOKEN);

        self::assertFalse($carried->isTfaRequired);
        $this->transport->willAnswer(200, '{"count":0}');
        $http->get('/asset');
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testUseForgetsTheUserAndTheBoundsOfTheSessionHeld(): void
    {
        $http = $this->signingIn(true);
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, self::account(self::TOKEN, rememberMe: true));
        $auth->login();

        $carried = $auth->use(self::NEXT_TOKEN);

        self::assertSame(
            [null, self::NEXT_TOKEN, null, null, false, false],
            [$carried->user, $carried->token, $carried->startAt, $carried->endAt, $carried->rememberMe, $carried->isTfaRequired]
        );
    }

    public function testUseRefusesAnEmptyToken(): void
    {
        $auth = new AuthResource($this->signingIn());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('token must be a non-empty printable ASCII string');
        $auth->use('');
    }

    public function testUseRefusesATokenThatCouldNotTravelInAHeader(): void
    {
        $auth = new AuthResource($this->signingIn());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('token must be a non-empty printable ASCII string');
        $auth->use("tok\r\nInjected: yes");
    }

    public function testUseScopeMovesTheCallsToAnotherOrganization(): void
    {
        $http = $this->signingIn();
        $this->transport->willAnswer(202, self::account(self::TOKEN))->willAnswer(200, '{"count":0}');
        $http->get('/asset');

        $http->useScope('other-org');
        $this->transport->willAnswer(200, '{"count":0}');
        $http->get('/asset');

        self::assertSame('other-org', $this->transport->last()['headers']['BITGEN-Scope']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        self::assertSame('other-org', $http->scope());
    }

    public function testAKeyAlwaysNamesItsOrganizationASessionMayGoWithoutOneNeverAnEmptyOne(): void
    {
        foreach ([
            static fn () => new BitgenClient(apiKey: 'k'),
            static fn () => new BitgenClient(scope: '', login: 'user@example.com', password: 'p'),
        ] as $build) {
            try {
                $build();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame('scope must be a non-empty string', $e->getMessage());
            }
        }
        self::assertNull((new BitgenClient(login: 'user@example.com', password: 'p'))->auth->session());
        self::assertSame(self::TOKEN, (new BitgenClient(token: self::TOKEN))->auth->session()?->token);
    }

    public function testWithoutAScopeSigningInAnswersTheOrganizationsAndAScopedCallIsRefusedBeforeAnyRequest(): void
    {
        $http = $this->signingIn(scope: null);
        $auth = new AuthResource($http);

        // refused before the lazy sign-in: not even the sign-in leaves
        $this->assertRefusedWithoutScope(static fn () => $http->get('/asset'));
        self::assertSame([], $this->transport->requests);

        $this->transport->willAnswer(202, self::account(self::TOKEN));
        $organizations = $auth->login()->organizations;
        self::assertNotNull($organizations);
        self::assertCount(1, $organizations);
        self::assertSame('org-uuid', $organizations[0]->uuid);
        self::assertSame('ACME', $organizations[0]->name);
        self::assertSame(['POST https://api.test/account/login'], $this->paths());
        self::assertArrayNotHasKey('BITGEN-Scope', $this->transport->requests[0]['headers']);

        // signed in, still no organization chosen: refused, nothing sent — the same refusal where the scope is a path
        // segment or a field of the body
        $this->assertRefusedWithoutScope(static fn () => $http->get('/asset'));
        $this->assertRefusedWithoutScope(static fn () => (new ApikeysResource($http))->list());
        $this->assertRefusedWithoutScope(static fn () => (new WebhooksResource($http))->subscribe('a-webhook-type'));

        // one organization: the application takes it
        $http->useScope($organizations[0]->uuid);
        $this->transport->willAnswer(200, '{"count":0}');
        $http->get('/asset');
        self::assertSame('org-uuid', $this->transport->last()['headers']['BITGEN-Scope']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testWithoutAScopeTheSecondFactorAndTheSignOutGoThroughTheHeaderLeftOut(): void
    {
        $auth = new AuthResource($this->signingIn(scope: null));
        $this->transport
            ->willAnswer(202, json_encode(['token' => self::TFA_TOKEN, 'checker' => 'tfa', 'isAuth' => false], JSON_THROW_ON_ERROR))
            ->willAnswer(202, self::account(self::NEXT_TOKEN))
            ->willAnswer(202, '[]');

        self::assertNull($auth->login()->organizations);
        self::assertCount(1, $auth->tfa('123456')->organizations ?? []);
        $auth->logout();

        self::assertSame([
            'POST https://api.test/account/login', 'PATCH https://api.test/account/login', 'DELETE https://api.test/account/login/logout',
        ], $this->paths());
        foreach ($this->transport->requests as $request) {
            self::assertArrayNotHasKey('BITGEN-Scope', $request['headers']);
        }
        self::assertNull($auth->session());
    }

    public function testTheOrganizationsStayWithTheSessionAndARenewalBringsTheNewOnes(): void
    {
        $http = $this->signingIn();
        $auth = new AuthResource($http);
        $this->transport->willAnswer(202, self::account(self::TOKEN));
        $auth->login();

        self::assertCount(1, $auth->login()->organizations ?? []);
        self::assertCount(1, $auth->session()->organizations ?? []);
        self::assertCount(1, $this->transport->requests);

        // the session is refused: the SDK signs in again, and the answer of that sign-in is what it holds
        $this->transport
            ->willAnswer(401, self::error(401, 'token_missmatch'))
            ->willAnswer(202, self::account(self::NEXT_TOKEN, organizations: []))
            ->willAnswer(200, '{"count":0}');
        $http->get('/asset');
        self::assertSame([], $auth->session()?->organizations);

        // a session carried from a token comes with no sign-in answer
        self::assertNull($auth->use(self::TOKEN)->organizations);
    }

    public function testAUserWhoWorksNowhereNullOrNothingReadsAsNoOrganization(): void
    {
        foreach ([null, self::ABSENT] as $organizations) {
            $this->transport->willAnswer(202, self::account(self::TOKEN, organizations: $organizations));
            self::assertSame([], (new AuthResource($this->signingIn(scope: null)))->login()->organizations);
        }
    }
}
