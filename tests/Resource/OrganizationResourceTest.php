<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\CustomerNotification;
use Bitgen\Sdk\Model\OrganizationConfig;
use Bitgen\Sdk\Model\OrganizationMode;
use Bitgen\Sdk\Resource\OrganizationResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OrganizationResourceTest extends TestCase
{
    use ModelShape;
    use TypeErrors;

    private const FEES = [
        'deposit' => ['percent' => 0.5, 'fiat' => 0.1], 'transaction' => ['percent' => 0.9, 'fiat' => 0.2],
        'staking' => ['percent' => 1.1, 'fiat' => 0.3], 'custody' => ['percent' => 1.3, 'fiat' => 0.4],
        'exit' => ['percent' => 1.5, 'fiat' => 0.25],
    ];

    /** A realistic `GET /organization/{organization}` body (contract § 11 quinquies) */
    public const ORGANIZATION = [
        'uuid' => 'org-uuid', 'createdAt' => 1777026074, 'state' => 'ENABLED',
        'address' => ['uuid' => 'address-uuid', 'address' => '470 Prom. des Anglais, 06200 Nice'],
        'hub' => ['uuid' => 'hub-uuid', 'updatedAt' => 1777026027, 'createdAt' => 1777026027, 'state' => 'ENABLED', 'isAvailable' => true, 'name' => 'HUB', 'options' => ['white_label' => true]],
        'name' => 'ACME', 'registrationNumber' => '834477747', 'vat' => 'FR23834477747',
        'options' => ['canMandate' => false, 'openApi' => true], 'mode' => 'enterprise', 'fees' => self::FEES,
        'owner' => ['uuid' => 'owner-uuid', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Hopper'],
        'somethingNew' => true,
    ];

    /** In the list the address is the text of the address, and the hub carries no date */
    public const LISTED = [
        'uuid' => 'org-uuid', 'createdAt' => 1777026074, 'state' => 'ENABLED',
        'address' => '470 Prom. des Anglais, 06200 Nice',
        'hub' => ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => ['white_label' => true]],
        'name' => 'ACME', 'registrationNumber' => '834477747', 'vat' => 'FR23834477747',
        'options' => ['canMandate' => false, 'openApi' => true], 'mode' => 'enterprise', 'fees' => self::FEES,
        'owner' => null,
    ];

    /** A realistic `GET /config/{organization}` (contract § 11 quinquies) */
    public const CONFIG = [
        'uuid' => 'config-uuid', 'state' => 'CREATED',
        'data' => [
            'global' => [
                'domain' => 'app.example.com', 'user_can_actions' => true,
                'users_notifications' => ['identity_validated' => true, 'identity_step_rejected' => true, 'identity_step_requested' => true, 'identity_renewed' => true, 'identity_expiring' => true, 'bank_credited' => false, 'custody_received' => null, 'trading_sell_credited' => 'yes'],
                'apps_access' => ['bitgen_cgp' => true],
            ],
            'interface' => ['logo' => 'data:image/png;base64,iVBORw0=', 'color' => '#1A1145', 'textColor' => '#FFFFFF'],
            'theme' => 'kept',
        ],
    ];

    private FakeTransport $transport;
    private OrganizationResource $organization;
    private OrganizationResource $session;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->organization = new OrganizationResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
        $this->session = new OrganizationResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, 'session-access-token'), 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private static function error(int $status, string $code): string
    {
        return json_encode(['error' => true, 'message' => $code, 'code' => $status], JSON_THROW_ON_ERROR);
    }

    public function testCreateIsNotOffered(): void
    {
        self::assertFalse(method_exists(OrganizationResource::class, 'create'));
    }

    public function testListMapsTheItemsAndSendsTheQuery(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::LISTED]]));
        $page = $this->organization->list(offset: 0, limit: 50, includeClosed: true);

        self::assertSame('https://api.test/organization?offset=0&limit=50&includeClosed=true', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        // the whole item: the address is text here, the hub carries no date, and `owner` may be null
        self::assertSame([
            'uuid' => 'org-uuid',
            'createdAt' => 1777026074,
            'state' => 'ENABLED',
            'address' => '470 Prom. des Anglais, 06200 Nice',
            'hub' => ['uuid' => 'hub-uuid', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => ['white_label' => true]],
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
            'owner' => null,
        ], self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->organization->list();
        self::assertSame('https://api.test/organization', $this->transport->last()['url']);
    }

    public function testGetTakesTheScopeByDefaultAndMapsTheOrganization(): void
    {
        $this->transport->willAnswer(200, self::json(self::ORGANIZATION));
        $organization = $this->organization->get();

        self::assertSame('https://api.test/organization/org-uuid', $this->transport->last()['url']);
        self::assertSame(OrganizationMode::ENTERPRISE, $organization->mode);
        // the whole organization, field for field and in order — `somethingNew` of the body must not appear
        self::assertSame([
            'uuid' => 'org-uuid',
            'createdAt' => 1777026074,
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
        ], self::shapeOf($organization));

        // by uuid, and by model
        $this->transport->willAnswer(200, self::json(self::ORGANIZATION));
        $this->organization->get('other-uuid');
        self::assertSame('https://api.test/organization/other-uuid', $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(self::ORGANIZATION));
        $this->organization->get($organization);
        self::assertSame('https://api.test/organization/org-uuid', $this->transport->last()['url']);
    }

    public function testTheOptionsOfAnOrganizationAreReadOneByOne(): void
    {
        $body = self::ORGANIZATION;
        $body['options'] = ['canMandate' => true, 'openApi' => false];
        $this->transport->willAnswer(200, self::json($body));
        $organization = $this->organization->get();

        self::assertTrue($organization->options->canMandate);
        self::assertFalse($organization->options->openApi);
    }

    public function testGetKeepsTheNullables(): void
    {
        $body = self::ORGANIZATION;
        $body['address'] = null;
        $body['hub'] = null;
        $body['owner'] = null;
        $this->transport->willAnswer(200, self::json($body));
        $organization = $this->organization->get();

        self::assertNull($organization->address);
        self::assertNull($organization->hub);
        self::assertNull($organization->owner);
    }

    public function testUpdateAndClose(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->organization->update('org-uuid', name: 'ACME SAS', owner: 'other-uuid', options: ['canMandate' => true]);
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid', $this->transport->last()['url']);
        self::assertSame(
            ['name' => 'ACME SAS', 'options' => ['canMandate' => true], 'owner' => 'other-uuid'],
            json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $this->transport->willAnswer(200, '[]');
        $this->organization->close('org-uuid');
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/organization/org-uuid', $this->transport->last()['url']);
    }

    public function testAnEmptySegmentIsRefusedBeforeAnyRequest(): void
    {
        try {
            $this->organization->get('');
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('organization must be a non-empty string', $e->getMessage());
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testErrorsSurfaceAsBitgenException(): void
    {
        $cases = [
            [403, 'forbidden_permission'], [404, 'unknown_organization'],
            [424, 'organization_has_collaborations'], [426, 'users_quota_exceeded'],
        ];
        foreach ($cases as [$status, $code]) {
            $this->transport->willAnswer($status, self::error($status, $code));
            try {
                $this->organization->get('org-uuid');
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testConfigReadsTheScopeByDefaultAndMapsTheKnownKeys(): void
    {
        $this->transport->willAnswer(200, self::json(self::CONFIG));
        $config = $this->session->config();
        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/config/org-uuid', $this->transport->last()['url']);
        self::assertSame('Bearer session-access-token', $this->transport->last()['headers']['Authorization']);
        self::assertInstanceOf(OrganizationConfig::class, $config);
        self::assertSame('config-uuid', $config->uuid);
        self::assertSame('CREATED', $config->state);
        self::assertSame('app.example.com', $config->global->domain);
        self::assertTrue($config->global->user_can_actions);
        self::assertSame([
            'identity_validated' => true, 'identity_step_rejected' => true, 'identity_step_requested' => true, 'identity_renewed' => true,
            'identity_expiring' => true, 'bank_credited' => false, 'custody_received' => false, 'trading_sell_credited' => true,
        ], $config->global->users_notifications);
        self::assertSame(['bitgen_cgp' => true], $config->global->apps_access);
        self::assertSame('data:image/png;base64,iVBORw0=', $config->interface->logo);
        self::assertSame('#1A1145', $config->interface->color);
        self::assertSame('#FFFFFF', $config->interface->textColor);
        self::assertSame(self::CONFIG['data'], $config->data);

        $this->transport->willAnswer(200, self::json(self::CONFIG));
        $this->session->config('other-org');
        self::assertSame('https://api.test/config/other-org', $this->transport->last()['url']);
    }

    public function testAConfigurationNeverWrittenReadsAsEverythingOff(): void
    {
        $this->transport->willAnswer(200, self::json(['uuid' => 'config-uuid', 'state' => 'CREATED', 'data' => ['global' => ['domain' => null], 'interface' => ['logo' => null, 'color' => null, 'textColor' => null]]]));
        $config = $this->session->config();
        self::assertNull($config->global->domain);
        self::assertFalse($config->global->user_can_actions);
        self::assertSame([], $config->global->users_notifications);
        self::assertSame([], $config->global->apps_access);
        self::assertNull($config->interface->logo);
    }

    public function testASwitchReadsAsTheApiReadsIt(): void
    {
        $cases = [[true, true], [1, true], [1.0, true], ['1', true], ['true', true], ['TRUE', true], [' yes ', true], ["\x0Bon", true],
            [false, false], [0, false], [2, false], ['0', false], ['false', false], ['no', false], ['off', false], ['', false], ['maybe', false], [null, false], [[], false], [['a' => 1], false], ["\x0Cyes", false], ["\u{00A0}yes", false], ["\0yes", false]];
        foreach ($cases as [$value, $on]) {
            $switches = ['user_can_actions' => $value, 'users_notifications' => [CustomerNotification::BANK_CREDITED => $value]];
            $this->transport->willAnswer(200, self::json(['uuid' => 'u', 'state' => 'CREATED', 'data' => ['global' => $switches]]));
            $global = $this->session->config()->global;
            self::assertSame([$on, $on], [$global->user_can_actions, $global->users_notifications[CustomerNotification::BANK_CREDITED]], (string) json_encode($value));
        }
    }

    public function testConfigurePatchesTheSettingsAsGiven(): void
    {
        $settings = [
            'global' => ['user_can_actions' => false, 'users_notifications' => [CustomerNotification::BANK_CREDITED => true, CustomerNotification::CUSTODY_RECEIVED => null]],
            'interface' => ['color' => '#000000', 'logo' => null],
        ];
        $this->transport->willAnswer(200, '[]');
        $this->session->configure($settings);
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/config/org-uuid', $this->transport->last()['url']);
        self::assertSame($settings, json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        $this->transport->willAnswer(200, '[]');
        $this->session->configure(['global' => ['domain' => 'app.example.com', 'apps_access' => ['bitgen_cgp' => false]], 'theme' => 'kept'], 'other-org');
        self::assertSame('https://api.test/config/other-org', $this->transport->last()['url']);
        self::assertSame(['global' => ['domain' => 'app.example.com', 'apps_access' => ['bitgen_cgp' => false]], 'theme' => 'kept'], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));

        // the API answers an empty object as `[]`: a configuration read is sent back as it is
        $this->transport->willAnswer(200, '[]');
        $this->session->configure(['global' => ['apps_access' => [], 'users_notifications' => []], 'interface' => []]);
        self::assertSame(['global' => ['apps_access' => [], 'users_notifications' => []], 'interface' => []], json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testTheConfigurationNeedsASession(): void
    {
        foreach (['config' => fn () => $this->organization->config(), 'configure' => fn () => $this->organization->configure([])] as $name => $call) {
            try {
                $call();
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame('$client->organization->' . $name . '() needs a session: give a login and a password, or a token, in the configuration', $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testSettingsThatWouldOverwriteABranchAreRefusedBeforeAnyRequest(): void
    {
        $cases = [
            [['a'], "settings must be an array keyed by name: ['global' => …, 'interface' => …]"],
            [['global' => 'x'], 'settings.global must be an array keyed by name'],
            [['global' => null], 'settings.global must be an array keyed by name'],
            [['interface' => ['a', 'b']], 'settings.interface must be an array keyed by name'],
            [['global' => ['domain' => 5]], 'settings.global.domain must be a string or null'],
            [['interface' => ['logo' => []]], 'settings.interface.logo must be a string or null'],
            [['interface' => ['color' => 0]], 'settings.interface.color must be a string or null'],
            [['interface' => ['textColor' => false]], 'settings.interface.textColor must be a string or null'],
            [['global' => ['user_can_actions' => 'yes']], 'settings.global.user_can_actions must be true, false or null'],
            [['global' => ['apps_access' => true]], 'settings.global.apps_access must be an array keyed by name'],
            [['global' => ['users_notifications' => true]], 'settings.global.users_notifications must be an array keyed by email'],
            [['global' => ['users_notifications' => [true]]], 'settings.global.users_notifications must be an array keyed by email'],
            [['global' => ['users_notifications' => ['bank_credited' => 1]]], 'settings.global.users_notifications.bank_credited must be true, false or null'],
        ];
        foreach ($cases as [$settings, $message]) {
            try {
                $this->session->configure($settings);
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testTheConfigurationErrorsBecomeBitgenExceptions(): void
    {
        $cases = [[403, 'config_not_addressable_by_api'], [403, 'forbidden_permission'], [403, 'identity_not_verified'], [404, 'unknown_organization'], [410, 'organization_closed']];
        foreach ($cases as [$status, $code]) {
            foreach ([fn () => $this->session->config(), fn () => $this->session->configure(['interface' => ['color' => '#000000']])] as $call) {
                $this->transport->willAnswer($status, self::error($status, $code));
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
}
