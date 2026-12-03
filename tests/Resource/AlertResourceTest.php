<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\Alert;
use Bitgen\Sdk\Model\AlertSeverity;
use Bitgen\Sdk\Model\AlertState;
use Bitgen\Sdk\Model\AlertType;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Resource\AlertResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AlertResourceTest extends TestCase
{
    use ModelShape;
    use TypeErrors;

    private const UUID = '6c1e8a2b-4d3f-4e5a-9b7c-0d1e2f3a4b5c';
    private const USER = '3c9e7a51-2b4d-4f6a-8e1c-5d7b9a0f2e48';
    private const TOKEN = 'session-access-token';

    /** A realistic `GET /alert` item (contract § 11 terdecies), keys in the order the API sends them */
    public const ALERT = [
        'uuid' => self::UUID, 'updatedAt' => 1795569900, 'createdAt' => 1795569874, 'state' => 'OPEN',
        'organization' => ['uuid' => 'org-uuid', 'state' => 'ENABLED', 'hub' => null, 'name' => 'ACME'],
        'user' => ['uuid' => self::USER, 'account' => ['email' => 'jane@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe', 'fin' => null], 'bot' => false],
        'assignee' => null, 'severity' => 'WARNING', 'type' => 'SUSPICIOUS_ACTIVITY', 'description' => 'Two withdrawals in a minute', 'confidence' => 72,
        'recommendation' => 'Ask the customer', 'factors' => ['velocity'], 'sources' => ['observation' => ['source' => 'custody']],
        'history' => [['action' => 'escalate', 'by' => 'officer-1', 'at' => 1795569880]], 'incidentKey' => 'incident-1',
        'risk_profile' => ['level' => 'medium'],
        'somethingNew' => true,
    ];

    private FakeTransport $transport;
    private AlertResource $alerts;
    private AlertResource $session;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->alerts = new AlertResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
        $this->session = new AlertResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, self::TOKEN), 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    public function testListSendsTheFiltersAndMapsTheAlertsWhole(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 31, 'items' => [self::ALERT]]));
        $page = $this->alerts->list(status: AlertState::OPEN, severity: AlertSeverity::WARNING, type: AlertType::SUSPICIOUS_ACTIVITY, user: self::USER, offset: 0, limit: 50);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/alert?status=OPEN&severity=WARNING&type=SUSPICIOUS_ACTIVITY&user=' . self::USER . '&offset=0&limit=50', $this->transport->last()['url']);
        self::assertSame(31, $page->count);
        self::assertInstanceOf(Alert::class, $page->items[0]);
        self::assertSame([
            'uuid' => self::UUID,
            'state' => 'OPEN',
            'severity' => 'WARNING',
            'type' => 'SUSPICIOUS_ACTIVITY',
            'description' => 'Two withdrawals in a minute',
            'confidence' => 72,
            'recommendation' => 'Ask the customer',
            'factors' => ['velocity'],
            'sources' => ['observation' => ['source' => 'custody']],
            'history' => [['action' => 'escalate', 'by' => 'officer-1', 'at' => 1795569880]],
            'incidentKey' => 'incident-1',
            'createdAt' => 1795569874,
            'updatedAt' => 1795569900,
            'user' => ['uuid' => self::USER, 'account' => ['email' => 'jane@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe', 'fin' => null], 'bot' => false],
            'assignee' => null,
            'organization' => ['uuid' => 'org-uuid', 'state' => 'ENABLED', 'hub' => null, 'name' => 'ACME'],
            'risk_profile' => ['level' => 'medium'],
        ], self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->session->list(user: new Created(self::USER));
        self::assertSame('https://api.test/alert?user=' . self::USER, $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->alerts->list();
        self::assertSame('https://api.test/alert', $this->transport->last()['url']);
    }

    public function testTheConstantsAreTheValuesOfTheApi(): void
    {
        self::assertSame(['OPEN', 'RESOLVED', 'DISMISSED', 'DECLARATED', 'CONFIRMED'], AlertState::VALUES);
        self::assertSame(['SUCCESS', 'WARNING', 'CRITICAL'], AlertSeverity::VALUES);
        self::assertSame(['KYT', 'KYC_EXPIRE', 'SUSPICIOUS_ACTIVITY', 'AML', 'SANCTIONS'], AlertType::VALUES);
    }

    public function testInspectMapsTheAlertTheCustomerAndTheContext(): void
    {
        $alert = self::ALERT;
        unset($alert['risk_profile']);
        $user = ['uuid' => self::USER, 'bot' => false, 'identity_state' => 'VALIDATED', 'age' => 120, 'risk_profile' => null];
        $this->transport->willAnswer(200, self::json(['alert' => $alert, 'user' => $user, 'context' => ['events_count' => 67, 'related_alerts_count' => 18, 'last_event_at' => '2026-11-25T01:24:25+00:00']]));
        $inspection = $this->session->inspect(self::UUID);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/alert/' . self::UUID . '/inspect', $this->transport->last()['url']);
        self::assertSame(self::UUID, $inspection->alert->uuid);
        self::assertSame('Two withdrawals in a minute', $inspection->alert->description);
        self::assertSame($user, $inspection->user);
        self::assertSame(['events_count' => 67, 'related_alerts_count' => 18, 'last_event_at' => '2026-11-25T01:24:25+00:00'], self::shapeOf($inspection->context));

        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::ALERT]]));
        $listed = $this->alerts->list()->items[0];
        $this->transport->willAnswer(200, self::json(['alert' => $alert, 'user' => $user, 'context' => ['events_count' => 0, 'related_alerts_count' => 1, 'last_event_at' => null]]));
        self::assertNull($this->session->inspect($listed)->context->last_event_at);
        self::assertSame('https://api.test/alert/' . self::UUID . '/inspect', $this->transport->last()['url']);
    }

    public function testTheFiveActionsPatchTheAlertWithTheActionAndTheReasonWhenGiven(): void
    {
        $calls = [
            'proceed' => fn (?string $reason) => $this->session->proceed(self::UUID, $reason),
            'ignore' => fn (?string $reason) => $this->session->ignore(self::UUID, $reason),
            'escalate' => fn (?string $reason) => $this->session->escalate(self::UUID, $reason),
            'request' => fn (?string $reason) => $this->session->request(self::UUID, $reason),
            'report' => fn (?string $reason) => $this->session->report(self::UUID, $reason),
        ];
        foreach ($calls as $action => $call) {
            $this->transport->willAnswer(200, '[]');
            $call(null);
            self::assertSame('PATCH', $this->transport->last()['method']);
            self::assertSame('https://api.test/alert/' . self::UUID, $this->transport->last()['url']);
            self::assertSame(['action' => $action], $this->lastBody());
            self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
            $this->transport->willAnswer(200, '[]');
            $call('Checked with the customer');
            self::assertSame(['action' => $action, 'reason' => 'Checked with the customer'], $this->lastBody());
        }
        $this->transport->willAnswer(200, '[]');
        $this->session->proceed(self::UUID, '');
        self::assertSame(['action' => 'proceed', 'reason' => ''], $this->lastBody());
    }

    public function testConfirmDeclarationPatchesTheReference(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->session->confirmDeclaration(self::UUID, 'TRACFIN-2026-0042');
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/alert/' . self::UUID . '/declaration', $this->transport->last()['url']);
        self::assertSame(['tracfinRef' => 'TRACFIN-2026-0042'], $this->lastBody());
        $this->transport->willAnswer(200, '[]');
        $this->session->confirmDeclaration(self::UUID, str_repeat('r', 99) . '😀');
        self::assertSame(['tracfinRef' => str_repeat('r', 99) . '😀'], $this->lastBody());
    }

    public function testAKeyIsRefusedBeforeAnyRequestWhereASessionIsNeeded(): void
    {
        $calls = [
            'inspect' => fn () => $this->alerts->inspect(self::UUID),
            'proceed' => fn () => $this->alerts->proceed(self::UUID),
            'ignore' => fn () => $this->alerts->ignore(self::UUID),
            'escalate' => fn () => $this->alerts->escalate(self::UUID),
            'request' => fn () => $this->alerts->request(self::UUID),
            'report' => fn () => $this->alerts->report(self::UUID),
            'confirmDeclaration' => fn () => $this->alerts->confirmDeclaration(self::UUID, 'REF'),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame('$client->alert->' . $name . '() needs a session: give a login and a password, or a token, in the configuration', $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testBadArgumentsAreRefusedBeforeAnyRequest(): void
    {
        $cases = [
            ['status must be OPEN, RESOLVED, DISMISSED, DECLARATED or CONFIRMED', fn () => $this->alerts->list(status: 'open')],
            ['severity must be SUCCESS, WARNING or CRITICAL', fn () => $this->alerts->list(severity: 'warning')],
            ['type must be KYT, KYC_EXPIRE, SUSPICIOUS_ACTIVITY, AML or SANCTIONS', fn () => $this->alerts->list(type: 'nope')],
            ['tracfinRef must be a non-empty string of at most 100 characters', fn () => $this->session->confirmDeclaration(self::UUID, '')],
            ['tracfinRef must be a non-empty string of at most 100 characters', fn () => $this->session->confirmDeclaration(self::UUID, '  ')],
            ['tracfinRef must be a non-empty string of at most 100 characters', fn () => $this->session->confirmDeclaration(self::UUID, str_repeat('r', 101))],
            ['tracfinRef must be a non-empty string of at most 100 characters', fn () => $this->session->confirmDeclaration(self::UUID, str_repeat('r', 100) . '😀')],
            ['alert must be a non-empty uuid, or a model with a non-empty uuid', fn () => $this->session->proceed(' ')],
            ['alert must not be "." or ".."', fn () => $this->session->inspect('..')],
        ];
        foreach ($cases as [$message, $call]) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException: ' . $message);
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertTypeError(fn () => $this->session->report(self::UUID, 5)); // @phpstan-ignore argument.type
        self::assertSame([], $this->transport->requests);

        $this->transport->willAnswer(200, '[]');
        $this->session->confirmDeclaration('a/b', 'REF');
        self::assertSame('https://api.test/alert/a%2Fb/declaration', $this->transport->last()['url']);
    }

    public function testApiErrorsBecomeBitgenExceptions(): void
    {
        $cases = [
            [403, 'not_compliance', fn () => $this->session->inspect(self::UUID)],
            [404, 'unknown_alert', fn () => $this->session->proceed(self::UUID)],
            [422, 'invalid_transition', fn () => $this->session->ignore(self::UUID)],
            [409, 'alert_already_declared', fn () => $this->session->report(self::UUID)],
            [409, 'alert_already_escalated', fn () => $this->session->escalate(self::UUID)],
            [422, 'alert_no_compliance_admin_available', fn () => $this->session->request(self::UUID)],
            [404, 'unknown_declaration', fn () => $this->session->confirmDeclaration(self::UUID, 'REF')],
            [400, 'invalid_alert_state', fn () => $this->alerts->list()],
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
}
