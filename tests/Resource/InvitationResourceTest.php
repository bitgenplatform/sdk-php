<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Resource\InvitationResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InvitationResourceTest extends TestCase
{
    private const TOKEN = '2913a06af66070de5662167d532ed9c7';

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private static function error(int $status, string $code): string
    {
        return json_encode(['error' => true, 'message' => $code, 'code' => $status], JSON_THROW_ON_ERROR);
    }

    private function signedIn(): InvitationResource
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);

        return new InvitationResource(new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua'));
    }

    private function keyed(): InvitationResource
    {
        return new InvitationResource(new HttpClient($this->transport, 'org-uuid', 'a-long-api-key', 'https://api.test', 1000, 'ua'));
    }

    public function testAcceptAndDeclineSendTheAction(): void
    {
        $invitation = $this->signedIn();
        $this->transport->willAnswer(202, '[]');
        $invitation->accept('collab-uuid');
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/invitation/collab-uuid', $this->transport->last()['url']);
        self::assertSame(['action' => 'accept'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(202, '[]');
        $invitation->decline('collab-uuid');
        self::assertSame(['action' => 'decline'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testAcceptTakesTheLinkAsAModel(): void
    {
        $link = \Bitgen\Sdk\Model\CollaborationLink::fromArray([
            'uuid' => 'collab-uuid', 'state' => 'WAIT', 'invitation' => null, 'roles' => ['ROLE_ADMIN'], 'mandate' => 'NONE', 'mandatedAt' => null,
        ]);
        $this->transport->willAnswer(202, '[]');
        $this->signedIn()->accept($link);
        self::assertSame('https://api.test/invitation/collab-uuid', $this->transport->last()['url']);
    }

    public function testAnsweringAnInvitationNeedsASession(): void
    {
        $invitation = $this->keyed();
        foreach (['accept', 'decline'] as $name) {
            try {
                $invitation->{$name}('collab-uuid');
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame(
                    '$client->invitation->' . $name . '() needs a session: give a login and a password, or a token, in the configuration',
                    $e->getMessage(),
                );
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testResendAndResendActivationWorkWithAKey(): void
    {
        $invitation = $this->keyed();
        $this->transport->willAnswer(201, '[]');
        $invitation->resend('collab-uuid');
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/invitation/collab-uuid/resend', $this->transport->last()['url']);
        self::assertSame('a-long-api-key', $this->transport->last()['headers']['Api-key']);

        $this->transport->willAnswer(200, json_encode(['uuid' => 'user-uuid'], JSON_THROW_ON_ERROR));
        $created = $invitation->resendActivation('user-uuid');
        self::assertSame('user-uuid', $created->uuid);
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/customer/user-uuid/resend-activation', $this->transport->last()['url']);

        // a model carrying the uuid is accepted, like everywhere a user is expected
        $this->transport->willAnswer(200, json_encode(['uuid' => 'user-uuid'], JSON_THROW_ON_ERROR));
        $invitation->resendActivation(new Created('user-uuid'));
        self::assertSame('https://api.test/customer/user-uuid/resend-activation', $this->transport->last()['url']);
    }

    public function testIdentifiersAreEncodedAsPathSegments(): void
    {
        $invitation = $this->keyed();
        $this->transport->willAnswer(201, '[]');
        $invitation->resend('collab/1');
        self::assertSame('https://api.test/invitation/collab%2F1/resend', $this->transport->last()['url']);

        // an email is an identifier the call takes: its `+` and `@` are encoded, never sent as is
        $this->transport->willAnswer(200, json_encode(['uuid' => 'user-uuid'], JSON_THROW_ON_ERROR));
        $invitation->resendActivation('john+test@doe.com');
        self::assertSame('https://api.test/customer/john%2Btest%40doe.com/resend-activation', $this->transport->last()['url']);
    }

    public function testEmptyArgumentsAreRefusedBeforeAnyRequest(): void
    {
        $cases = [
            ['collaboration must be a non-empty string', function (): void { $this->signedIn()->accept(''); }],
            ['user must be a non-empty uuid or email, or a model with a non-empty uuid', function (): void { $this->keyed()->resendActivation(''); }],
        ];
        foreach ($cases as [$message, $call]) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testErrorsSurfaceAsBitgenException(): void
    {
        $cases = [[412, 'invitation_not_waiting'], [403, 'forbidden_invitation_action'], [404, 'unknown_invitation']];
        foreach ($cases as [$status, $code]) {
            $this->transport->willAnswer($status, self::error($status, $code));
            try {
                $this->signedIn()->accept('collab-uuid');
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }
}
