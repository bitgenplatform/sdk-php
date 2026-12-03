<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\CollaborationRole;
use Bitgen\Sdk\Model\CollaborationState;
use Bitgen\Sdk\Resource\CollaboratorResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CollaboratorResourceTest extends TestCase
{
    use ModelShape;

    /** A realistic item of `GET /accounts` (contract § 11 sexies) */
    public const PERSON = [
        'uuid' => 'user-uuid', 'createdAt' => 1777026180, 'state' => 'ENABLED', 'isAvailable' => true, 'login' => 'employee@acme.fr',
        'account' => [
            'email' => 'employee@acme.fr', 'firstname' => 'Ada', 'lastname' => 'Lovelace', 'fin' => 'FR-TAX-9087', 'birthdate' => 362793600,
            'phoneNumber' => 612345678, 'phoneZone' => '+33',
            'address' => ['uuid' => 'address-uuid', 'state' => 'CREATED', 'address' => '7 rue Parent de Rosan, 75016 Paris'],
            'referralCode' => 'ZZ99YY88XX77',
        ],
        'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => true, 'hasPhishing' => true, 'isValid' => true],
        'action' => ['setup' => ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'BUSINESS', 'needActivation' => true, 'notify' => true, 'onboarding' => null]],
        'identity' => [
            'uuid' => 'identity-uuid', 'state' => 'VALIDATED', 'mode' => 'KYC',
            'form' => ['european_residency' => null, 'ppe' => null, 'ppp' => null, 'source_income' => null, 'net_income' => null, 'experience' => null, 'submittedAt' => null, 'score' => 0],
            'data' => ['steps' => [], 'notifications' => false, 'verificationUrl' => null],
            'validatedAt' => null, 'expiresAt' => null, 'renewalNotifiedAt' => null,
        ],
        'canLogin' => true, 'bot' => false,
        'collaborations' => [
            'collaborator' => [['uuid' => 'collab-uuid', 'state' => 'WAIT', 'roles' => ['ROLE_EMPLOYEE'], 'organization' => 'ACME', 'organizationUuid' => 'org-uuid', 'manager' => 'manager-uuid']],
            'manager' => [['uuid' => 'collab-uuid', 'state' => 'WAIT', 'mandate' => 'NONE', 'mandatedUntil' => '12/05/2027', 'account' => 'invited@acme.fr', 'organizationUuid' => 'org-uuid', 'roles' => ['ROLE_EMPLOYEE']]],
        ],
        'somethingNew' => true,
    ];

    public const COLLABORATION = [
        'uuid' => 'collab-uuid', 'createdAt' => 1777027045, 'state' => 'ENABLED',
        'collaborator' => ['uuid' => 'user-uuid', 'state' => 'ENABLED', 'login' => 'employee@acme.fr', 'bot' => false],
        'manager' => ['uuid' => 'manager-uuid', 'state' => 'ENABLED', 'login' => 'boss@acme.fr', 'bot' => false],
        'organization' => [
            'uuid' => 'org-uuid', 'createdAt' => 1777026074, 'state' => 'ENABLED',
            'hub' => ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => ['canMandate' => true]],
            'name' => 'ACME', 'mode' => 'enterprise',
            'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
        ],
        'invitation' => ['createdAt' => 1777027000, 'state' => 'SENT', 'email' => 'invited@acme.fr', 'firstname' => 'Ada', 'lastname' => 'Byron', 'data' => '{"organizationName":"ACME"}'],
        'roles' => ['ROLE_EMPLOYEE'], 'mandate' => 'NONE', 'mandatedAt' => 1777600000,
    ];

    /**
     * `GET /accounts` mapped into `Person`, field for field and in order — written by hand, never derived from the
     * fixture: a mapping that drops a field, reads the wrong key or invents one fails against this. `identity` is
     * apart (the customer tests map it), and `somethingNew` of the fixture must not appear.
     */
    public const PERSON_MAPPED = [
        'uuid' => 'user-uuid',
        'createdAt' => 1777026180,
        'state' => 'ENABLED',
        'isAvailable' => true,
        'login' => 'employee@acme.fr',
        'account' => [
            'email' => 'employee@acme.fr',
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'fin' => 'FR-TAX-9087',
            'birthdate' => 362793600,
            'phoneNumber' => 612345678,
            'phoneZone' => '+33',
            'address' => ['uuid' => 'address-uuid', 'address' => '7 rue Parent de Rosan, 75016 Paris', 'state' => 'CREATED'],
            'referralCode' => 'ZZ99YY88XX77',
        ],
        'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => true, 'hasPhishing' => true, 'isValid' => true],
        'action' => ['setup' => ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'BUSINESS', 'needActivation' => true, 'notify' => true, 'onboarding' => null]],
        'canLogin' => true,
        'bot' => false,
        'collaborations' => [
            'collaborator' => [['uuid' => 'collab-uuid', 'state' => 'WAIT', 'roles' => ['ROLE_EMPLOYEE'], 'organization' => 'ACME', 'organizationUuid' => 'org-uuid', 'manager' => 'manager-uuid']],
            'manager' => [['uuid' => 'collab-uuid', 'state' => 'WAIT', 'mandate' => 'NONE', 'mandatedUntil' => '12/05/2027', 'account' => 'invited@acme.fr', 'organizationUuid' => 'org-uuid', 'roles' => ['ROLE_EMPLOYEE']]],
        ],
    ];

    private FakeTransport $transport;
    private CollaboratorResource $collaborator;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->collaborator = new CollaboratorResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private static function error(int $status, string $code): string
    {
        return json_encode(['error' => true, 'message' => $code, 'code' => $status], JSON_THROW_ON_ERROR);
    }

    public function testListAnswersTheCollaboratorsWithTheirLinksWaitingOnesIncluded(): void
    {
        $person = self::PERSON;
        unset($person['isAvailable']);   // `GET /user` answers the person without it
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [$person]]));
        $page = $this->collaborator->list(offset: 0, limit: 50, includeClosed: true, strict: true, manager: 'manager-uuid');

        self::assertSame('https://api.test/user?offset=0&limit=50&includeClosed=true&strict=true&manager=manager-uuid', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        // the same person as `/accounts`, without `isAvailable` — and a link awaiting an answer on both ends
        $mapped = self::shapeOf($page->items[0]);
        $identity = $mapped['identity'];
        self::assertIsArray($identity);
        self::assertSame('identity-uuid', $identity['uuid']);
        unset($mapped['identity']);
        $expected = self::PERSON_MAPPED;
        unset($expected['isAvailable']);
        self::assertSame($expected, $mapped);
        self::assertSame(CollaborationState::WAIT, $page->items[0]->collaborations->collaborator[0]->state);

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->collaborator->list();
        self::assertSame('https://api.test/user', $this->transport->last()['url']);
    }

    public function testAccountsAnswersEveryPersonOfTheScope(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::PERSON]]));
        $page = $this->collaborator->accounts(strict: false);

        self::assertSame('https://api.test/accounts?strict=false', $this->transport->last()['url']);
        $mapped = self::shapeOf($page->items[0]);
        $identity = $mapped['identity'];
        self::assertIsArray($identity);
        self::assertSame('identity-uuid', $identity['uuid']);
        unset($mapped['identity']);
        self::assertSame(self::PERSON_MAPPED, $mapped);
    }

    public function testARobotIsAPersonLikeAnotherWithBotSet(): void
    {
        $robot = array_merge(self::PERSON, ['login' => 'bot@acme.fr', 'canLogin' => false, 'bot' => true]);
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [$robot]]));
        $page = $this->collaborator->accounts();
        self::assertTrue($page->items[0]->bot);
        self::assertFalse($page->items[0]->canLogin);

        $listed = $robot;
        unset($listed['isAvailable']);   // `GET /user` answers the robot without it
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [$listed]]));
        $collaborators = $this->collaborator->list();
        self::assertTrue($collaborators->items[0]->bot);

        $collaborator = array_merge(self::COLLABORATION['collaborator'], ['bot' => true]);
        $this->transport->willAnswer(200, self::json(array_merge(self::COLLABORATION, ['collaborator' => $collaborator])));
        $link = $this->collaborator->get('org-uuid', 'collab-uuid');
        self::assertTrue($link->collaborator?->bot);
        self::assertFalse($link->manager?->bot);
    }

    public function testCollaborationsAndGetMapTheLink(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::COLLABORATION]]));
        $page = $this->collaborator->collaborations('org-uuid', offset: 10, limit: 20);
        self::assertSame('https://api.test/organization/org-uuid/collaborations?offset=10&limit=20', $this->transport->last()['url']);
        self::assertSame('collab-uuid', $page->items[0]->uuid);

        $this->transport->willAnswer(200, self::json(self::COLLABORATION));
        $link = $this->collaborator->get('org-uuid', 'collab-uuid');
        self::assertSame('https://api.test/organization/org-uuid/collaborations/collab-uuid', $this->transport->last()['url']);
        // the whole link, field for field and in order: a mapping that drops one, or reads the wrong key, fails here
        self::assertSame([
            'uuid' => 'collab-uuid',
            'createdAt' => 1777027045,
            'state' => 'ENABLED',
            'collaborator' => ['uuid' => 'user-uuid', 'state' => 'ENABLED', 'login' => 'employee@acme.fr', 'bot' => false],
            'manager' => ['uuid' => 'manager-uuid', 'state' => 'ENABLED', 'login' => 'boss@acme.fr', 'bot' => false],
            'organization' => [
                'uuid' => 'org-uuid',
                'createdAt' => 1777026074,
                'state' => 'ENABLED',
                'hub' => ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => ['canMandate' => true]],
                'name' => 'ACME',
                'mode' => 'enterprise',
                'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
            ],
            'invitation' => [
                'createdAt' => 1777027000,
                'state' => 'SENT',
                'email' => 'invited@acme.fr',
                'firstname' => 'Ada',
                'lastname' => 'Byron',
                'data' => '{"organizationName":"ACME"}',
            ],
            'roles' => ['ROLE_EMPLOYEE'],
            'mandate' => 'NONE',
            'mandatedAt' => 1777600000,
        ], self::shapeOf($link));

        // the link may be given as the model
        $this->transport->willAnswer(200, self::json(self::COLLABORATION));
        $this->collaborator->get('org-uuid', $link);
        self::assertSame('https://api.test/organization/org-uuid/collaborations/collab-uuid', $this->transport->last()['url']);
    }

    public function testAddAndAssign(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => 'collab-uuid']));
        $created = $this->collaborator->add('org-uuid', 'user-uuid', [CollaborationRole::EMPLOYEE]);
        self::assertSame('collab-uuid', $created->uuid);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid/collaborations', $this->transport->last()['url']);
        self::assertSame(
            ['collaborator' => 'user-uuid', 'roles' => ['ROLE_EMPLOYEE']],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $this->transport->willAnswer(201, self::json(['uuid' => 'collab-uuid']));
        $this->collaborator->assign('org-uuid', 'user-uuid', role: CollaborationRole::COMPLIANCE, manager: 'manager-uuid');
        self::assertSame('https://api.test/organization/org-uuid/collaborations/assign', $this->transport->last()['url']);
        self::assertSame(
            ['collaborator' => 'user-uuid', 'role' => 'ROLE_COMPLIANCE', 'manager' => 'manager-uuid'],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function testUpdateRemoveAndRemoveRole(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->collaborator->update('org-uuid', 'collab-uuid', roles: [CollaborationRole::ADMIN], manager: 'none');
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame(
            ['roles' => ['ROLE_ADMIN'], 'manager' => 'none'],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $this->transport->willAnswer(200, '[]');
        $this->collaborator->remove('org-uuid', 'collab-uuid', rebalanceTo: 'other-uuid');
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame(['rebalanceTo' => 'other-uuid'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(200, '[]');
        $this->collaborator->remove('org-uuid', 'collab-uuid');
        self::assertSame('{}', $this->transport->last()['body']);

        $this->transport->willAnswer(200, '[]');
        $this->collaborator->removeRole('org-uuid', 'collab-uuid', CollaborationRole::EMPLOYEE);
        self::assertSame('https://api.test/organization/org-uuid/collaborations/collab-uuid/roles/ROLE_EMPLOYEE', $this->transport->last()['url']);
    }

    public function testArgumentsAreCheckedBeforeAnyRequest(): void
    {
        $roleMessage = 'role must be ROLE_USER, ROLE_EMPLOYEE, ROLE_APP, ROLE_DEV, ROLE_RESPONSIBLE, ROLE_COMPLIANCE, ROLE_COMPLIANCE_ADMIN, ROLE_ADMIN or ROLE_OWNER';
        $cases = [
            [$roleMessage, function (): void { $this->collaborator->add('org-uuid', 'user-uuid', ['ROLE_ROOT']); }],
            [$roleMessage, function (): void { $this->collaborator->removeRole('org-uuid', 'collab-uuid', 'ROLE_ROOT'); }],
            ['organization must be a non-empty string', function (): void { $this->collaborator->get('', 'collab-uuid'); }],
            ['collaboration must be a non-empty string', function (): void { $this->collaborator->get('org-uuid', ''); }],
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
        $cases = [
            [403, 'insufficient_role'], [403, 'editor_not_superior_to_collaborator'], [409, 'cannot_remove_last_owner'],
            [412, 'unable_to_delete_has_managed_collaborations'], [423, 'collaboration_lock_unavailable'], [426, 'users_quota_exceeded'],
            [431, 'collaboration_path_too_long'],
        ];
        foreach ($cases as [$status, $code]) {
            $this->transport->willAnswer($status, self::error($status, $code));
            try {
                $this->collaborator->list();
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }
}
