<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\KycIdentity;
use Bitgen\Sdk\Model\SearchMatch;
use Bitgen\Sdk\Resource\SearchResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SearchResourceTest extends TestCase
{
    use ModelShape;

    private const TOKEN = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

    private const SUGGESTIONS = [
        'customers' => '/bff/search/customer',
        'collaborators' => '/bff/search/collaborator',
        'accounts' => '/bff/search/accounts',
        'hubs' => '/bff/search/hub',
        'organizations' => '/bff/search/organization',
    ];

    private const DETAILED = [
        'customersDetailed' => '/bff/search/customer/grid',
        'collaboratorsDetailed' => '/bff/search/collaborator/grid',
        'accountsDetailed' => '/bff/search/accounts/grid',
        'hubsDetailed' => '/bff/search/hub/grid',
        'organizationsDetailed' => '/bff/search/organization/grid',
    ];

    /** A session is needed everywhere except on the four the API answers with a key too */
    private const SESSION_ONLY = [
        'customers', 'customersDetailed', 'collaborators', 'accounts', 'accountsDetailed', 'hubs', 'hubsDetailed',
        'findCustomer', 'findCollaborator', 'findHub',
    ];

    private const WITH_A_KEY = ['collaboratorsDetailed', 'organizations', 'organizationsDetailed', 'findOrganization'];

    /** What the API answers beyond the fields a model keeps: internal ids, and what only the account holder uses */
    private const RAW_EXTRAS = ['"id"', 'hash', 'requestCode', 'secret', 'qrc', 'sessionId', 'throttling', 'details', 'referralId', '"code"'];

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function signedIn(): SearchResource
    {
        $credentials = new SessionCredentials(null, null, false, self::TOKEN);

        return new SearchResource(new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua'));
    }

    private function keyed(): SearchResource
    {
        return new SearchResource(new HttpClient($this->transport, 'org-uuid', 'a-long-api-key', 'https://api.test', 1000, 'ua'));
    }

    /**
     * A person as the detailed search of the links answers it: whole, with what no model keeps
     *
     * @return array<string, mixed>
     */
    private static function rawPerson(string $uuid, string $login): array
    {
        return [
            'id' => 25, 'uuid' => $uuid, 'updatedAt' => 1793407350, 'createdAt' => 1777026180, 'state' => 'ENABLED', 'isAvailable' => true,
            'login' => $login,
            'account' => [
                'id' => 26, 'uuid' => 'account-uuid', 'updatedAt' => 1777064448, 'createdAt' => 1777026180, 'state' => 'CREATED', 'isAvailable' => true,
                'email' => $login, 'firstname' => 'Ada', 'lastname' => 'Lovelace', 'fin' => 'FR-TAX-9087', 'birthdate' => 362793600,
                'phoneNumber' => 612345678, 'phoneZone' => '+33',
                'address' => ['id' => 9, 'uuid' => 'address-uuid', 'state' => 'CREATED', 'address' => '7 rue Parent de Rosan, 75016 Paris', 'details' => '{}'],
                'referralCode' => 'ZZ99YY88XX77', 'referralId' => null, 'referralInvitation' => null,
            ],
            'client' => [
                'id' => 26, 'uuid' => 'client-uuid', 'state' => 'ENABLED', 'throttlingAttempt' => 0, 'throttlingAt' => null,
                'roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => true, 'isValid' => true,
                'tfa' => ['secret' => 'JBSWY3DPEHPK3PXP', 'qrc' => 'otpauth://totp/account?secret=JBSWY3DPEHPK3PXP'],
            ],
            'action' => [
                'id' => 26, 'uuid' => 'action-uuid', 'state' => 'CREATED', 'spid' => -1, 'code' => '-1', 'hash' => '0123456789abcdef0123456789abcdef',
                'requestCode' => null, 'requestAction' => null, 'requestedAt' => null,
                'setup' => ['theme' => 'dark', 'currency' => 'EUR', 'locale' => 'EN', 'choosenOrganization' => 'BUSINESS', 'needActivation' => false, 'notify' => true, 'onboarding' => true],
            ],
            'identity' => [
                'id' => 27, 'uuid' => 'identity-' . $uuid, 'state' => 'VALIDATED', 'mode' => 'KYC', 'sessionId' => 'session-of-the-provider',
                'form' => ['european_residency' => true, 'ppe' => false, 'ppp' => false, 'source_income' => 'salary', 'net_income' => '30k-50k', 'experience' => 'beginner'],
                'data' => ['steps' => [], 'notifications' => true],
                'validatedAt' => 1777100000, 'expiresAt' => 1808636000, 'renewalNotifiedAt' => null,
            ],
            'canLogin' => true, 'bot' => false,
        ];
    }

    /**
     * The same person mapped into a `MatchedPerson`, field for field and in order — written by hand. `identity`
     * is apart, the customer tests map it.
     *
     * @return array<string, mixed>
     */
    private static function mappedPerson(string $uuid, string $login): array
    {
        return [
            'uuid' => $uuid,
            'createdAt' => 1777026180,
            'state' => 'ENABLED',
            'isAvailable' => true,
            'login' => $login,
            'account' => [
                'email' => $login,
                'firstname' => 'Ada',
                'lastname' => 'Lovelace',
                'fin' => 'FR-TAX-9087',
                'birthdate' => 362793600,
                'phoneNumber' => 612345678,
                'phoneZone' => '+33',
                'address' => ['uuid' => 'address-uuid', 'address' => '7 rue Parent de Rosan, 75016 Paris', 'state' => 'CREATED'],
                'referralCode' => 'ZZ99YY88XX77',
            ],
            'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => true, 'isValid' => true],
            'action' => ['setup' => ['theme' => 'dark', 'currency' => 'EUR', 'locale' => 'EN', 'choosenOrganization' => 'BUSINESS', 'needActivation' => false, 'notify' => true, 'onboarding' => true]],
            'canLogin' => true,
            'bot' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function rawOrganization(): array
    {
        return [
            'id' => 12, 'uuid' => 'org-uuid', 'updatedAt' => 1777026075, 'createdAt' => 1777026074, 'state' => 'ENABLED', 'isAvailable' => true,
            'address' => [
                'id' => 26, 'uuid' => 'org-address-uuid', 'updatedAt' => 1777026074, 'createdAt' => 1777026074, 'state' => 'VALIDATED',
                'isAvailable' => true, 'address' => '470 Prom. des Anglais, 06200 Nice', 'details' => '{"city":"Nice"}',
            ],
            'hub' => ['id' => 14, 'uuid' => 'hub-uuid', 'updatedAt' => 1777026027, 'createdAt' => 1777026027, 'state' => 'ENABLED', 'isAvailable' => true, 'name' => 'HUB', 'options' => ['white_label' => true]],
            'name' => 'ACME', 'registrationNumber' => '834477747', 'vat' => 'FR23834477747',
            'options' => ['canMandate' => true, 'openApi' => true], 'mode' => 'premium',
            'fees' => [
                'deposit' => ['percent' => 0.5, 'fiat' => 0.1], 'transaction' => ['percent' => 0.9, 'fiat' => 0.2],
                'staking' => ['percent' => 1.1, 'fiat' => 0.3], 'custody' => ['percent' => 1.3, 'fiat' => 0.4],
                'exit' => ['percent' => 1.5, 'fiat' => 0.25],
            ],
            'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
        ];
    }

    /** @return array<string, mixed> */
    private static function mappedOrganization(): array
    {
        return [
            'uuid' => 'org-uuid',
            'createdAt' => 1777026074,
            'state' => 'ENABLED',
            'address' => ['uuid' => 'org-address-uuid', 'address' => '470 Prom. des Anglais, 06200 Nice', 'state' => 'VALIDATED'],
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
            'options' => ['canMandate' => true, 'openApi' => true],
            'mode' => 'premium',
            'fees' => [
                'deposit' => ['percent' => 0.5, 'fiat' => 0.1],
                'transaction' => ['percent' => 0.9, 'fiat' => 0.2],
                'staking' => ['percent' => 1.1, 'fiat' => 0.3],
                'custody' => ['percent' => 1.3, 'fiat' => 0.4],
                'exit' => ['percent' => 1.5, 'fiat' => 0.25],
            ],
            'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
        ];
    }

    private static function assertNoRawExtra(object $model): void
    {
        $json = json_encode($model, JSON_THROW_ON_ERROR);
        foreach (self::RAW_EXTRAS as $extra) {
            self::assertStringNotContainsString($extra, $json, $extra . ' is kept by no model');
        }
    }

    public function testTheSuggestionsSendTheTextAndMapEachMatch(): void
    {
        $search = $this->signedIn();
        foreach (self::SUGGESTIONS as $name => $path) {
            $this->transport->willAnswer(200, self::json([['id' => 'user-uuid', 'label' => 'jane@acme.com', 'somethingNew' => 1]]));
            $matches = $search->{$name}('jane');

            self::assertSame('GET', $this->transport->last()['method'], $name);
            self::assertSame('https://api.test' . $path . '?search=jane', $this->transport->last()['url'], $name);
            self::assertCount(1, $matches);
            self::assertInstanceOf(SearchMatch::class, $matches[0]);
            self::assertSame(['id' => 'user-uuid', 'label' => 'jane@acme.com'], self::shapeOf($matches[0]), $name);
        }
    }

    public function testTheDetailedSearchesCallTheGrid(): void
    {
        $search = $this->signedIn();
        foreach (self::DETAILED as $name => $path) {
            $this->transport->willAnswer(200, '[]');
            self::assertSame([], $search->{$name}('acme'), $name);
            self::assertSame('https://api.test' . $path . '?search=acme', $this->transport->last()['url'], $name);
        }
    }

    public function testTheTextIsEncodedAPlusOfAnEmailWouldReachTheApiAsASpace(): void
    {
        $search = $this->signedIn();
        $this->transport->willAnswer(200, '[]');
        $search->accounts('jane+test@acme.com');
        self::assertSame('https://api.test/bff/search/accounts?search=jane%2Btest%40acme.com', $this->transport->last()['url']);

        $this->transport->willAnswer(200, '[]');
        $search->organizations('Acme & Co');
        self::assertSame('https://api.test/bff/search/organization?search=Acme%20%26%20Co', $this->transport->last()['url']);
    }

    public function testAShortOrEmptyTextIsSentAsIsTheApiDecides(): void
    {
        $search = $this->signedIn();
        $this->transport->willAnswer(200, '[]');
        $search->customers('');
        self::assertSame('https://api.test/bff/search/customer?search=', $this->transport->last()['url']);

        $this->transport->willAnswer(200, '[]');
        $search->customers('j');
        self::assertSame('https://api.test/bff/search/customer?search=j', $this->transport->last()['url']);
    }

    public function testCustomersDetailedMapsACustomerWithoutItsAlerts(): void
    {
        $body = CustomerResourceTest::CUSTOMER;
        unset($body['alert']);
        $this->transport->willAnswer(200, self::json([$body]));
        $customers = $this->signedIn()->customersDetailed('jean');

        self::assertCount(1, $customers);
        self::assertInstanceOf(KycIdentity::class, $customers[0]->identity);
        $mapped = self::shapeOf($customers[0]);
        $identity = $mapped['identity'];
        self::assertIsArray($identity);
        self::assertSame('id-1', $identity['uuid']);
        $business = $mapped['business'];
        self::assertIsArray($business);
        self::assertCount(1, $business);
        unset($mapped['identity'], $mapped['business']);
        // field for field and in order, written by hand — no `alert`, and `somethingNew` of the body must not appear
        self::assertSame([
            'uuid' => 'c-1',
            'state' => 'ENABLED',
            'isAvailable' => true,
            'createdAt' => 1699000000,
            'login' => 'jean@valjean.fr',
            'canLogin' => true,
            'account' => [
                'email' => 'jean@valjean.fr',
                'firstname' => 'Jean',
                'lastname' => 'Valjean',
                'fin' => null,
                'birthdate' => 315532800,
                'phoneNumber' => 612345678,
                'phoneZone' => '+33',
                'address' => ['uuid' => 'ad-1', 'address' => '1 rue de Paris', 'state' => 'VALIDATED'],
                'referralCode' => 'JEAN42',
            ],
            'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => false, 'isValid' => true],
            'action' => ['setup' => ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'CUSTOMER', 'needActivation' => false, 'notify' => true, 'onboarding' => true]],
            'collaborations' => [
                'collaborator' => [['uuid' => 'col-1', 'state' => 'ENABLED', 'roles' => ['ROLE_USER'], 'organization' => 'ACME', 'organizationUuid' => 'org-uuid', 'manager' => 'man-1']],
                'manager' => [],
            ],
        ], $mapped);
    }

    public function testAccountsDetailedMapsThePeopleAsTheAccountsList(): void
    {
        $this->transport->willAnswer(200, self::json([CollaboratorResourceTest::PERSON]));
        $people = $this->signedIn()->accountsDetailed('employee');

        $mapped = self::shapeOf($people[0]);
        $identity = $mapped['identity'];
        self::assertIsArray($identity);
        self::assertSame('identity-uuid', $identity['uuid']);
        unset($mapped['identity']);
        self::assertSame(CollaboratorResourceTest::PERSON_MAPPED, $mapped);
    }

    public function testCollaboratorsDetailedKeepsThePeopleAndTheOrganizationWholeAndNothingElse(): void
    {
        $body = [
            'uuid' => 'collab-uuid', 'createdAt' => 1777027045, 'state' => 'ENABLED', 'isAvailable' => true,
            'collaborator' => self::rawPerson('user-uuid', 'employee@acme.fr'),
            'manager' => self::rawPerson('manager-uuid', 'boss@acme.fr'),
            'organization' => self::rawOrganization(),
            'invitation' => [
                'id' => 4, 'uuid' => 'invitation-uuid', 'updatedAt' => 1777027001, 'isAvailable' => true, 'code' => 'A1B2C3D4E5F6',
                'createdAt' => 1777027000, 'state' => 'SENT', 'email' => 'invited@acme.fr', 'firstname' => 'Ada', 'lastname' => 'Byron', 'data' => '{"organizationName":"ACME"}',
            ],
            'roles' => ['ROLE_EMPLOYEE', 'ROLE_COMPLIANCE'], 'mandate' => 'MANDATED', 'mandatedAt' => 1777600000,
            'somethingNew' => true,
        ];
        $this->transport->willAnswer(200, self::json([$body]));
        $links = $this->keyed()->collaboratorsDetailed('acme');

        self::assertSame('https://api.test/bff/search/collaborator/grid?search=acme', $this->transport->last()['url']);
        self::assertCount(1, $links);
        self::assertNoRawExtra($links[0]);
        $mapped = self::shapeOf($links[0]);
        foreach (['collaborator' => 'user-uuid', 'manager' => 'manager-uuid'] as $end => $uuid) {
            $person = $mapped[$end];
            self::assertIsArray($person);
            $identity = $person['identity'];
            self::assertIsArray($identity);
            self::assertSame('identity-' . $uuid, $identity['uuid']);
            unset($person['identity']);
            $mapped[$end] = $person;
        }
        self::assertSame([
            'uuid' => 'collab-uuid',
            'createdAt' => 1777027045,
            'state' => 'ENABLED',
            'isAvailable' => true,
            'collaborator' => self::mappedPerson('user-uuid', 'employee@acme.fr'),
            'manager' => self::mappedPerson('manager-uuid', 'boss@acme.fr'),
            'organization' => self::mappedOrganization(),
            'invitation' => ['createdAt' => 1777027000, 'state' => 'SENT', 'email' => 'invited@acme.fr', 'firstname' => 'Ada', 'lastname' => 'Byron', 'data' => '{"organizationName":"ACME"}'],
            'roles' => ['ROLE_EMPLOYEE', 'ROLE_COMPLIANCE'],
            'mandate' => 'MANDATED',
            'mandatedAt' => 1777600000,
        ], $mapped);
    }

    public function testCollaboratorsDetailedKeepsTheNullEnds(): void
    {
        $this->transport->willAnswer(200, self::json([[
            'uuid' => 'collab-uuid', 'createdAt' => 1777027045, 'state' => 'ENABLED', 'isAvailable' => false,
            'collaborator' => null, 'manager' => null, 'organization' => self::rawOrganization(), 'invitation' => null,
            'roles' => [], 'mandate' => 'NONE', 'mandatedAt' => null,
        ]]));
        $link = $this->keyed()->collaboratorsDetailed('acme')[0];

        self::assertNull($link->collaborator);
        self::assertNull($link->manager);
        self::assertNull($link->invitation);
        self::assertNull($link->mandatedAt);
        self::assertFalse($link->isAvailable);
    }

    public function testARobotOnOneEndOfALinkIsToldApart(): void
    {
        $robot = self::rawPerson('robot-uuid', 'robot@acme.fr');
        $robot['bot'] = true;
        $this->transport->willAnswer(200, self::json([[
            'uuid' => 'collab-uuid', 'createdAt' => 1777027045, 'state' => 'ENABLED', 'isAvailable' => true,
            'collaborator' => $robot, 'manager' => null, 'organization' => self::rawOrganization(), 'invitation' => null,
            'roles' => ['ROLE_EMPLOYEE'], 'mandate' => 'NONE', 'mandatedAt' => null,
        ]]));
        $link = $this->keyed()->collaboratorsDetailed('robot')[0];

        self::assertNotNull($link->collaborator);
        self::assertTrue($link->collaborator->bot);
    }

    public function testOrganizationsDetailedMapsTheOrganizationAsItIsReadAlone(): void
    {
        $this->transport->willAnswer(200, self::json([self::rawOrganization()]));
        $organizations = $this->keyed()->organizationsDetailed('834477747');

        self::assertCount(1, $organizations);
        self::assertNoRawExtra($organizations[0]);
        self::assertSame(self::mappedOrganization(), self::shapeOf($organizations[0]));
    }

    public function testHubsDetailedMapsTheHubAndAnEmptyOptionsList(): void
    {
        $this->transport->willAnswer(200, self::json([
            ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []],
            ['uuid' => 'other-hub', 'state' => 'DISABLED', 'name' => 'Other', 'options' => ['white_label' => true]],
        ]));
        $hubs = $this->signedIn()->hubsDetailed('group');

        self::assertSame(['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []], self::shapeOf($hubs[0]));
        self::assertSame(['uuid' => 'other-hub', 'state' => 'DISABLED', 'name' => 'Other', 'options' => ['white_label' => true]], self::shapeOf($hubs[1]));
    }

    public function testFindLooksUpByUuidWhenNothingIsSaid(): void
    {
        $search = $this->signedIn();
        $this->transport->willAnswer(200, self::json(['id' => 'user-uuid', 'label' => 'jane@acme.com']));
        $match = $search->findCustomer('user-uuid');
        self::assertSame('https://api.test/bff/loadby/customer/user-uuid/uuid', $this->transport->last()['url']);
        self::assertNotNull($match);
        self::assertSame(['id' => 'user-uuid', 'label' => 'jane@acme.com'], self::shapeOf($match));

        $this->transport->willAnswer(200, self::json(['id' => 'user-uuid', 'label' => 'jane+acme@acme.com']));
        $search->findCollaborator('jane+acme@acme.com', 'login');
        self::assertSame('https://api.test/bff/loadby/collaborator/jane%2Bacme%40acme.com/login', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(['id' => 'hub-uuid', 'label' => 'ACME Group']));
        $search->findHub('ACME Group', 'name');
        self::assertSame('https://api.test/bff/loadby/hub/ACME%20Group/name', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(['id' => 'org-uuid', 'label' => 'ACME']));
        $this->keyed()->findOrganization('FR23834477747', 'vat');
        self::assertSame('https://api.test/bff/loadby/organization/FR23834477747/vat', $this->transport->last()['url']);
    }

    public function testFindAnswersNullWhenTheApiAnswersAnEmptyList(): void
    {
        $this->transport->willAnswer(200, '[]');
        self::assertNull($this->keyed()->findOrganization('nobody'));
    }

    public function testFindEncodesTheValueAndLetsTheApiJudgeTheIndex(): void
    {
        $search = $this->keyed();
        $this->transport->willAnswer(404, self::json(['error' => true, 'message' => 'not_found', 'code' => 404]));
        try {
            $search->findOrganization('A/B', 'name');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('not_found', $e->errorCode);
        }
        self::assertSame('https://api.test/bff/loadby/organization/A%2FB/name', $this->transport->last()['url']);

        $this->transport->willAnswer(400, self::json(['error' => true, 'message' => 'invalid_index', 'code' => 400]));
        try {
            $search->findOrganization('ACME', 'nickname');
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('invalid_index', $e->errorCode);
        }
        self::assertSame('https://api.test/bff/loadby/organization/ACME/nickname', $this->transport->last()['url']);
    }

    public function testFindRefusesAnEmptyOrDotSegmentBeforeAnyRequest(): void
    {
        $search = $this->keyed();
        $sent = count($this->transport->requests);
        foreach (['' => 'value must be a non-empty string', '.' => 'value must not be "." or ".."', '..' => 'value must not be "." or ".."'] as $bad => $message) {
            try {
                $search->findOrganization($bad);
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
            try {
                $search->findOrganization('ACME', $bad);
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame(str_replace('value', 'by', $message), $e->getMessage());
            }
        }
        self::assertCount($sent, $this->transport->requests);
    }

    public function testTheSearchesOnlyASessionMayMakeRefuseAKeyBeforeAnyRequest(): void
    {
        $search = $this->keyed();
        foreach (self::SESSION_ONLY as $name) {
            try {
                $search->{$name}('jane');
                self::fail('expected an InvalidArgumentException for ' . $name);
            } catch (InvalidArgumentException $e) {
                self::assertSame(
                    '$client->search->' . $name . '() needs a session: give a login and a password, or a token, in the configuration',
                    $e->getMessage(),
                );
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testTheOrganizationSearchesAndTheDetailedLinksTakeAKey(): void
    {
        $search = $this->keyed();
        foreach (self::WITH_A_KEY as $name) {
            $this->transport->willAnswer(200, $name === 'findOrganization' ? self::json(['id' => 'org-uuid', 'label' => 'ACME']) : '[]');
            $search->{$name}($name === 'findOrganization' ? 'org-uuid' : 'acme');
            self::assertSame('a-long-api-key', $this->transport->last()['headers']['Api-key'] ?? null, $name);
        }
    }

    public function testEveryMethodIsInOneOfTheTwoLists(): void
    {
        $methods = [];
        foreach ((new \ReflectionClass(SearchResource::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->name !== '__construct') {
                $methods[] = $method->name;
            }
        }
        $expected = [...self::SESSION_ONLY, ...self::WITH_A_KEY];
        sort($methods);
        sort($expected);
        self::assertSame($expected, $methods);
    }
}
