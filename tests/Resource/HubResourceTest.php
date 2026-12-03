<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\AccountAddress;
use Bitgen\Sdk\Model\HubMember;
use Bitgen\Sdk\Model\HubOrganization;
use Bitgen\Sdk\Model\HubRole;
use Bitgen\Sdk\Model\HubState;
use Bitgen\Sdk\Model\OrganizationHubBrief;
use Bitgen\Sdk\Resource\HubResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HubResourceTest extends TestCase
{
    use ModelShape;

    private const HUB = '7c2d9e41-5a3b-4f6c-8d1e-2b3a4c5d6e7f';
    private const MEMBERSHIP = '1a2b3c4d-5e6f-4a7b-8c9d-0e1f2a3b4c5d';
    private const ORGANIZATION = '9e8d7c6b-5a4f-4e3d-2c1b-0a9f8e7d6c5b';
    private const USER = '3c9e7a51-2b4d-4f6a-8e1c-5d7b9a0f2e48';

    /** A hub as `GET /hub/{hub}` answers it (contract § 11 quattuordecies) */
    public const HUB_BRIEF = ['uuid' => self::HUB, 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []];

    /** A member as `GET /hub/{hub}/memberships/{membership}` answers it, the address with its internal fields */
    public const MEMBER = [
        'uuid' => self::MEMBERSHIP, 'createdAt' => 1777041410, 'state' => 'ENABLED',
        'member' => [
            'uuid' => self::USER, 'state' => 'ENABLED', 'login' => 'marie@acme.fr',
            'account' => [
                'email' => 'marie@acme.fr', 'firstname' => 'Marie', 'lastname' => 'Dupont', 'fin' => null, 'phoneNumber' => 612345678, 'phoneZone' => '+33',
                'address' => ['id' => 27, 'uuid' => 'address-uuid', 'updatedAt' => 1777026180, 'createdAt' => 1777026180, 'state' => 'CREATED', 'isAvailable' => true, 'organization' => null, 'address' => '1 rue de Paris, 75001 Paris', 'details' => '{}'],
            ],
            'bot' => false,
        ],
        'hub' => self::HUB_BRIEF,
        'roles' => ['ROLE_HUB_OWNER'],
    ];

    public const HUB_ORGANIZATION = [
        'uuid' => self::ORGANIZATION, 'createdAt' => 1777026074, 'state' => 'ENABLED', 'name' => 'ACME',
        'owner' => ['uuid' => self::USER, 'login' => 'marie@acme.fr', 'firstname' => 'Marie', 'lastname' => 'Dupont'],
    ];

    public const SUBSCRIPTION = [
        'label' => '{"fr":"Offre growth","en":"Growth offer"}', 'description' => '{"fr":"En croissance","en":"Growing"}',
        'price' => 7500, 'setupFee' => 10000, 'cycle' => 'monthly',
        'features' => [
            ['label' => '{"fr":"Utilisateurs CRM","en":"CRM users"}', 'description' => '{"fr":"Nombre","en":"Number"}', 'data' => 20, 'isHidden' => false],
            ['label' => 'Plain text', 'description' => ['fr' => 'Déjà décodé', 'en' => 'Already decoded'], 'data' => '30+', 'isHidden' => true],
            ['label' => '[]', 'description' => '{}', 'data' => true, 'isHidden' => false],
            ['label' => '{"fr":"Portefeuilles","en":null,"de":5}', 'description' => ['a', 'b'], 'data' => '{"type":"int","value":0}', 'isHidden' => false],
            ['label' => 'Note', 'description' => 'Note', 'data' => '{"note":"no value"}', 'isHidden' => false],
        ],
        'enrollment' => ['state' => 'ENABLED', 'startedAt' => 1776981600, 'nextAt' => 1787522400],
    ];

    private FakeTransport $transport;
    private HubResource $keyed;
    private HubResource $hubs;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->keyed = new HubResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
        $this->hubs = new HubResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, 'session-access-token'), 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function lastBody(): mixed
    {
        return json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheConstantsAreTheValuesOfTheApi(): void
    {
        self::assertSame(['ROLE_HUB_ADMIN', 'ROLE_HUB_OWNER'], HubRole::VALUES);
        self::assertSame(['ENABLED', 'CLOSED'], HubState::VALUES);
    }

    public function testListAndGetReadTheHubs(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::HUB_BRIEF]]));
        $page = $this->hubs->list(offset: 0, limit: 50, includeClosed: true);
        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub?offset=0&limit=50&includeClosed=true', $this->transport->last()['url']);
        self::assertSame('Bearer session-access-token', $this->transport->last()['headers']['Authorization']);
        self::assertSame(1, $page->count);
        self::assertSame(['uuid' => self::HUB, 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []], self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, self::json(self::HUB_BRIEF));
        $hub = $this->hubs->get(self::HUB);
        self::assertSame('https://api.test/hub/' . self::HUB, $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(self::HUB_BRIEF));
        $this->hubs->get($hub);
        self::assertSame('https://api.test/hub/' . self::HUB, $this->transport->last()['url']);
    }

    public function testUpdateSendsTheNameOnly(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->hubs->update(self::HUB, 'ACME Holding');
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub/' . self::HUB, $this->transport->last()['url']);
        self::assertSame(['name' => 'ACME Holding'], $this->lastBody());
        $this->transport->willAnswer(200, '[]');
        $this->hubs->update(OrganizationHubBrief::fromArray(self::HUB_BRIEF), str_repeat('n', 254) . '😀');
        self::assertSame(['name' => str_repeat('n', 254) . '😀'], $this->lastBody());
    }

    public function testTheMembersAreReadWholeTheAddressReduced(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::MEMBER]]));
        $page = $this->hubs->members(self::HUB, limit: 50);
        self::assertSame('https://api.test/hub/' . self::HUB . '/memberships?limit=50', $this->transport->last()['url']);
        self::assertInstanceOf(HubMember::class, $page->items[0]);
        self::assertSame([
            'uuid' => self::MEMBERSHIP, 'createdAt' => 1777041410, 'state' => 'ENABLED',
            'member' => [
                'uuid' => self::USER, 'state' => 'ENABLED', 'login' => 'marie@acme.fr',
                'account' => [
                    'email' => 'marie@acme.fr', 'firstname' => 'Marie', 'lastname' => 'Dupont', 'fin' => null, 'phoneNumber' => 612345678, 'phoneZone' => '+33',
                    'address' => ['uuid' => 'address-uuid', 'address' => '1 rue de Paris, 75001 Paris', 'state' => 'CREATED'],
                ],
                'bot' => false,
            ],
            'hub' => ['uuid' => self::HUB, 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []],
            'roles' => ['ROLE_HUB_OWNER'],
        ], self::shapeOf($page->items[0]));
        self::assertInstanceOf(AccountAddress::class, $page->items[0]->member->account->address);

        $this->transport->willAnswer(200, self::json(self::MEMBER));
        $member = $this->hubs->member(self::HUB, self::MEMBERSHIP);
        self::assertSame('https://api.test/hub/' . self::HUB . '/memberships/' . self::MEMBERSHIP, $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(['uuid' => 'x', 'member' => ['account' => ['address' => null]]]));
        self::assertNull($this->hubs->member(self::HUB, $member)->member->account->address);
    }

    public function testTheMembersAreWrittenWithTheirRolesSentOnce(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::MEMBERSHIP]));
        self::assertSame(self::MEMBERSHIP, $this->hubs->addMember(self::HUB, 'marie@acme.fr', [HubRole::ADMIN])->uuid);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub/' . self::HUB . '/memberships', $this->transport->last()['url']);
        self::assertSame(['member' => 'marie@acme.fr', 'roles' => ['ROLE_HUB_ADMIN']], $this->lastBody());
        $this->transport->willAnswer(201, self::json(['uuid' => self::MEMBERSHIP]));
        $this->hubs->addMember(self::HUB, self::USER, [HubRole::ADMIN, HubRole::OWNER, HubRole::ADMIN]);
        self::assertSame(['member' => self::USER, 'roles' => ['ROLE_HUB_ADMIN', 'ROLE_HUB_OWNER']], $this->lastBody());

        $this->transport->willAnswer(200, '[]');
        $this->hubs->updateMember(self::HUB, HubMember::fromArray(self::MEMBER), [HubRole::OWNER]);
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub/' . self::HUB . '/memberships/' . self::MEMBERSHIP, $this->transport->last()['url']);
        self::assertSame(['roles' => ['ROLE_HUB_OWNER']], $this->lastBody());

        $this->transport->willAnswer(200, '[]');
        $this->hubs->removeMember(self::HUB, self::MEMBERSHIP);
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub/' . self::HUB . '/memberships/' . self::MEMBERSHIP, $this->transport->last()['url']);
    }

    public function testTheOrganizationsAreListedAndDetached(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::HUB_ORGANIZATION]]));
        $page = $this->hubs->organizations(self::HUB, includeClosed: false);
        self::assertSame('https://api.test/hub/' . self::HUB . '/organizations?includeClosed=false', $this->transport->last()['url']);
        self::assertInstanceOf(HubOrganization::class, $page->items[0]);
        self::assertSame(self::HUB_ORGANIZATION, self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, '[]');
        $this->hubs->detach(self::HUB, self::ORGANIZATION);
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/hub/' . self::HUB . '/organizations/' . self::ORGANIZATION, $this->transport->last()['url']);
        $this->transport->willAnswer(200, '[]');
        $this->hubs->detach(self::HUB, $page->items[0]);
        self::assertSame('https://api.test/hub/' . self::HUB . '/organizations/' . self::ORGANIZATION, $this->transport->last()['url']);
        self::assertFalse(method_exists($this->hubs, 'attach'));
    }

    public function testTheSubscriptionIsDecoded(): void
    {
        $this->transport->willAnswer(200, self::json(self::SUBSCRIPTION));
        $subscription = $this->hubs->subscription(self::HUB);
        self::assertSame('https://api.test/subscription/hub/' . self::HUB, $this->transport->last()['url']);
        self::assertSame([
            'label' => ['fr' => 'Offre growth', 'en' => 'Growth offer'],
            'description' => ['fr' => 'En croissance', 'en' => 'Growing'],
            'price' => 7500, 'setupFee' => 10000, 'cycle' => 'monthly',
            'features' => [
                ['label' => ['fr' => 'Utilisateurs CRM', 'en' => 'CRM users'], 'description' => ['fr' => 'Nombre', 'en' => 'Number'], 'data' => 20, 'isHidden' => false],
                ['label' => ['fr' => 'Plain text', 'en' => 'Plain text'], 'description' => ['fr' => 'Déjà décodé', 'en' => 'Already decoded'], 'data' => '30+', 'isHidden' => true],
                ['label' => [], 'description' => [], 'data' => true, 'isHidden' => false],
                ['label' => ['fr' => 'Portefeuilles'], 'description' => [], 'data' => 0, 'isHidden' => false],
                ['label' => ['fr' => 'Note', 'en' => 'Note'], 'description' => ['fr' => 'Note', 'en' => 'Note'], 'data' => '{"note":"no value"}', 'isHidden' => false],
            ],
            'enrollment' => ['state' => 'ENABLED', 'startedAt' => 1776981600, 'nextAt' => 1787522400],
        ], self::shapeOf($subscription));
        self::assertSame(7500.0, $subscription->price);
    }

    public function testEveryCallNeedsASession(): void
    {
        $calls = [
            'list' => fn () => $this->keyed->list(),
            'get' => fn () => $this->keyed->get(self::HUB),
            'update' => fn () => $this->keyed->update(self::HUB, 'x'),
            'members' => fn () => $this->keyed->members(self::HUB),
            'member' => fn () => $this->keyed->member(self::HUB, self::MEMBERSHIP),
            'addMember' => fn () => $this->keyed->addMember(self::HUB, self::USER, [HubRole::ADMIN]),
            'updateMember' => fn () => $this->keyed->updateMember(self::HUB, self::MEMBERSHIP, [HubRole::ADMIN]),
            'removeMember' => fn () => $this->keyed->removeMember(self::HUB, self::MEMBERSHIP),
            'organizations' => fn () => $this->keyed->organizations(self::HUB),
            'detach' => fn () => $this->keyed->detach(self::HUB, self::ORGANIZATION),
            'subscription' => fn () => $this->keyed->subscription(self::HUB),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame('$client->hub->' . $name . '() needs a session: give a login and a password, or a token, in the configuration', $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testBadArgumentsAreRefusedBeforeAnyRequest(): void
    {
        $cases = [];
        foreach (['', '   ', str_repeat('n', 256), str_repeat('n', 255) . '😀'] as $name) {
            $cases[] = [fn () => $this->hubs->update(self::HUB, $name), 'name must be a non-empty string of at most 255 characters'];
        }
        foreach ([[], ['ROLE_ADMIN'], [HubRole::ADMIN, 'ROLE_OWNER'], [5]] as $roles) {
            $cases[] = [fn () => $this->hubs->addMember(self::HUB, self::USER, $roles), 'roles must be a non-empty list of ROLE_HUB_ADMIN or ROLE_HUB_OWNER']; // @phpstan-ignore argument.type
            $cases[] = [fn () => $this->hubs->updateMember(self::HUB, self::MEMBERSHIP, $roles), 'roles must be a non-empty list of ROLE_HUB_ADMIN or ROLE_HUB_OWNER']; // @phpstan-ignore argument.type
        }
        $cases[] = [fn () => $this->hubs->addMember(self::HUB, '', [HubRole::ADMIN]), 'user must be a non-empty uuid or email, or a model with a non-empty uuid'];
        $cases[] = [fn () => $this->hubs->get(''), 'hub must be a non-empty string'];
        $cases[] = [fn () => $this->hubs->subscription('..'), 'hub must not be "." or ".."'];
        $cases[] = [fn () => $this->hubs->member(self::HUB, ''), 'membership must be a non-empty string'];
        $cases[] = [fn () => $this->hubs->detach(self::HUB, ' '), 'organization must be a non-empty string'];
        foreach ($cases as [$call, $message]) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException: ' . $message);
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testApiErrorsBecomeBitgenExceptions(): void
    {
        $cases = [
            [403, 'forbidden_role', fn () => $this->hubs->get(self::HUB)],
            [404, 'unknown_hub', fn () => $this->hubs->list()],
            [410, 'hub_closed', fn () => $this->hubs->update(self::HUB, 'x')],
            [403, 'hub_owner_requires_super', fn () => $this->hubs->addMember(self::HUB, self::USER, [HubRole::OWNER])],
            [409, 'membership_exists', fn () => $this->hubs->addMember(self::HUB, self::USER, [HubRole::ADMIN])],
            [426, 'users_quota_exceeded', fn () => $this->hubs->addMember(self::HUB, self::USER, [HubRole::ADMIN])],
            [409, 'cannot_remove_last_hub_owner', fn () => $this->hubs->removeMember(self::HUB, self::MEMBERSHIP)],
            [404, 'unknown_membership', fn () => $this->hubs->member(self::HUB, self::MEMBERSHIP)],
            [404, 'organization_not_in_hub', fn () => $this->hubs->detach(self::HUB, self::ORGANIZATION)],
            [404, 'unknown_enrollment', fn () => $this->hubs->subscription(self::HUB)],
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
