<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\CoreConfigData;
use Bitgen\Sdk\Model\CoreSettingField;
use Bitgen\Sdk\Model\ApplicationEnding;
use Bitgen\Sdk\Model\ApplicationState;
use Bitgen\Sdk\Model\Extension;
use Bitgen\Sdk\Resource\CoreResource;
use Bitgen\Sdk\Resource\ExtensionResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** `$client->core->config()` / `configure()` and `$client->extension` (contract §§ 9 bis and 11 nonies) */
final class ApplicationsResourceTest extends TestCase
{
    use ModelShape;

    private const TOKEN = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    private const EXTENSION = '4e6f2a1c-8b3d-4f5e-9a7b-1c2d3e4f5a6b';
    private const APPLICATION = '9b8a7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';
    private const PRIVATE_KEY = 'a-private-key-of-the-custodian';
    private const API_KEY = 'an-api-key-of-the-custodian';

    /** A realistic `GET /applications/{organization}/core` — the secrets come masked */
    private const SETTINGS = [
        'CUSTODY' => [
            'enabled' => true, 'provider' => 'fireblocks',
            'config' => [
                ['name' => 'apiKey', 'data' => ['type' => 'password', 'value' => '***']],
                ['name' => 'webhook_receiver', 'data' => ['type' => 'webhook', 'value' => 'https://api.bitgen.com/custody/webhooks/token']],
                ['name' => 'service_fiat_fee', 'data' => ['type' => 'int', 'value' => 1.5]],
            ],
        ],
        'STAKING' => ['enabled' => false, 'provider' => null, 'config' => []],
    ];

    /** A realistic item of the catalogue — no value is the default of its type */
    private const EXTENSION_ITEM = [
        'uuid' => self::EXTENSION, 'state' => 'DISABLED', 'name' => 'auto-trading', 'category' => 'AI',
        'label' => ['fr' => 'Trading automatique', 'en' => 'Automated trading'],
        'description' => ['fr' => 'Un robot', 'en' => 'A bot'],
        'config' => ['version' => '1.0.0', 'url' => 'www.bitgen.com', 'access' => '/autotrading', 'logo' => 'data:image/svg+xml;base64,PHN2Zy8+', 'banner' => 'data:image/png;base64,iVBORw0='],
        'price' => ['setup' => 799, 'amount' => 350.5, 'cycle' => 'monthly', 'by' => 'user'],
        'somethingNew' => true,
    ];

    /** A realistic item of `GET /applications/{organization}/apps`, with what no model keeps */
    private const APPLICATION_ITEM = [
        'uuid' => self::APPLICATION, 'createdAt' => 1794233124, 'state' => 'SUSPENDED', 'mode' => 'APP',
        'extension' => ['uuid' => self::EXTENSION, 'state' => 'ENABLED'],
        'bot' => ['uuid' => 'bot-uuid', 'state' => 'ENABLED', 'login' => 'bot_x@org-uuid', 'account' => ['id' => 12, 'uuid' => 'account-uuid'], 'bot' => true],
        'nextPaymentAt' => 1796825402, 'ending' => 'CANCEL', 'endingAt' => 1796825403,
        'config' => '{"webhooks":true}', 'token' => null,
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

    private function http(bool $signedIn): HttpClient
    {
        $credentials = $signedIn ? new SessionCredentials(null, null, false, self::TOKEN) : 'a-long-api-key';

        return new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua');
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    public function testConfigReadsTheSettingsOfTheScopeByType(): void
    {
        $this->transport->willAnswer(200, self::json(self::SETTINGS));
        $settings = (new CoreResource($this->http(false)))->config();

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/applications/org-uuid/core', $this->transport->last()['url']);
        self::assertSame(['CUSTODY', 'STAKING'], array_keys($settings));
        self::assertSame([
            'enabled' => true,
            'provider' => 'fireblocks',
            'config' => [
                ['name' => 'apiKey', 'data' => ['type' => 'password', 'value' => '***']],
                ['name' => 'webhook_receiver', 'data' => ['type' => 'webhook', 'value' => 'https://api.bitgen.com/custody/webhooks/token']],
                ['name' => 'service_fiat_fee', 'data' => ['type' => 'int', 'value' => 1.5]],
            ],
        ], self::shapeOf($settings['CUSTODY']));
        self::assertSame(['enabled' => false, 'provider' => null, 'config' => []], self::shapeOf($settings['STAKING']));
    }

    public function testConfigOfAnOrganizationThatNeverConfiguredAnythingIsEmpty(): void
    {
        $this->transport->willAnswer(200, '[]');
        self::assertSame([], (new CoreResource($this->http(false)))->config('other-org'));
        self::assertSame('https://api.test/applications/other-org/core', $this->transport->last()['url']);
    }

    public function testConfigureSendsTheSettingsAsGivenAndAnObjectWhenEmpty(): void
    {
        $core = new CoreResource($this->http(true));
        $this->transport->willAnswer(200, '[]');
        $core->configure(self::SETTINGS);
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/applications/org-uuid/core', $this->transport->last()['url']);
        self::assertSame(self::SETTINGS, $this->lastBody());

        // nothing to change: an empty JSON object, never a list
        $this->transport->willAnswer(200, '[]');
        $core->configure([], 'other-org');
        self::assertSame('{}', $this->transport->last()['body']);
        self::assertSame('https://api.test/applications/other-org/core', $this->transport->last()['url']);
    }

    public function testConfigureKeepsTheSecretsSentOutOfTheError(): void
    {
        $settings = ['CUSTODY' => ['enabled' => true, 'provider' => 'fireblocks', 'config' => [
            ['name' => 'apiKey', 'data' => ['type' => 'password', 'value' => self::API_KEY]],
            ['name' => 'privateKey', 'data' => ['type' => 'password', 'value' => self::PRIVATE_KEY]],
        ]]];
        $this->transport->willAnswer(400, self::json(['error' => true, 'message' => 'bad config ' . self::API_KEY . ' ' . self::PRIVATE_KEY, 'code' => 400]));
        try {
            (new CoreResource($this->http(true)))->configure($settings);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('bad config [redacted] [redacted]', $e->errorCode);
        }
        self::assertSame($settings, $this->lastBody());

        // the fields by name — the API reads that too: the secrets are kept out the same way
        $byName = ['CUSTODY' => ['enabled' => true, 'provider' => 'fireblocks', 'config' => ['apiKey' => $settings['CUSTODY']['config'][0], 'privateKey' => $settings['CUSTODY']['config'][1]]]];
        $this->transport->willAnswer(400, self::json(['error' => true, 'message' => 'bad config ' . self::API_KEY . ' ' . self::PRIVATE_KEY, 'code' => 400]));
        try {
            (new CoreResource($this->http(true)))->configure($byName);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame('bad config [redacted] [redacted]', $e->errorCode);
        }
    }

    public function testConfigureRefusesAListBeforeAnyRequest(): void
    {
        try {
            (new CoreResource($this->http(true)))->configure([self::SETTINGS['CUSTODY']]); // @phpstan-ignore argument.type
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('$settings must be keyed by connector type', $e->getMessage());
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testConfigureKeepsTheSecretsOfTheModelsOfTheSdkOutOfTheErrorToo(): void
    {
        $settings = ['CUSTODY' => (object) ['enabled' => true, 'provider' => 'fireblocks', 'config' => [
            new CoreSettingField('apiKey', new CoreConfigData('password', self::API_KEY)),
            ['name' => 'privateKey', 'data' => (object) ['type' => 'password', 'value' => self::PRIVATE_KEY]],
        ]]];
        $echo = 'proxy echo: ' . $this->encodeLikeTheSdk($settings);
        $this->transport->willAnswer(400, $echo);
        try {
            (new CoreResource($this->http(true)))->configure($settings); // @phpstan-ignore argument.type
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(mb_substr(str_replace([self::API_KEY, self::PRIVATE_KEY], '[redacted]', $echo), 0, 200), $e->errorCode);
        }
    }

    private function encodeLikeTheSdk(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function testConfigureNeedsASession(): void
    {
        try {
            (new CoreResource($this->http(false)))->configure(self::SETTINGS);
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('$client->core->configure() needs a session: give a login and a password, or a token, in the configuration', $e->getMessage());
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testTheCatalogueMapsEachExtensionWhole(): void
    {
        $extensions = new ExtensionResource($this->http(false));
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::EXTENSION_ITEM]]));
        $page = $extensions->list();

        self::assertSame('https://api.test/applications/extensions', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        // field for field and in order, written by hand — `somethingNew` of the body must not appear
        self::assertSame([
            'uuid' => self::EXTENSION,
            'state' => 'DISABLED',
            'name' => 'auto-trading',
            'category' => 'AI',
            'label' => ['fr' => 'Trading automatique', 'en' => 'Automated trading'],
            'description' => ['fr' => 'Un robot', 'en' => 'A bot'],
            'config' => ['version' => '1.0.0', 'url' => 'www.bitgen.com', 'access' => '/autotrading', 'logo' => 'data:image/svg+xml;base64,PHN2Zy8+', 'banner' => 'data:image/png;base64,iVBORw0='],
            'price' => ['setup' => 799, 'amount' => 350.5, 'cycle' => 'monthly', 'by' => 'user'],
        ], self::shapeOf($page->items[0]));
        // an integer amount is read as a float: JSON alone would not tell 799 from 799.0
        self::assertSame(799.0, $page->items[0]->price->setup);

        $this->transport->willAnswer(200, self::json(self::EXTENSION_ITEM));
        $extension = $extensions->get(self::EXTENSION);
        self::assertSame('https://api.test/applications/extensions/' . self::EXTENSION, $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(self::EXTENSION_ITEM));
        $extensions->get($extension);
        self::assertSame('https://api.test/applications/extensions/' . self::EXTENSION, $this->transport->last()['url']);
    }

    public function testInstalledMapsTheApplicationsAndKeepsNothingInternal(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::APPLICATION_ITEM]]));
        $page = (new ExtensionResource($this->http(false)))->installed();

        self::assertSame('https://api.test/applications/org-uuid/apps', $this->transport->last()['url']);
        self::assertSame([
            'uuid' => self::APPLICATION,
            'createdAt' => 1794233124,
            'state' => ApplicationState::SUSPENDED,
            'extension' => ['uuid' => self::EXTENSION, 'state' => 'ENABLED'],
            'bot' => ['uuid' => 'bot-uuid', 'state' => 'ENABLED', 'login' => 'bot_x@org-uuid'],
            'nextPaymentAt' => 1796825402,
            'ending' => ApplicationEnding::CANCEL,
            'endingAt' => 1796825403,
        ], self::shapeOf($page->items[0]));
    }

    public function testInstalledKeepsTheNullables(): void
    {
        $item = self::APPLICATION_ITEM;
        $item['bot'] = null;
        $item['nextPaymentAt'] = null;
        $item['ending'] = null;
        $item['endingAt'] = null;
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [$item]]));
        $application = (new ExtensionResource($this->http(false)))->installed('other-org')->items[0];

        self::assertSame('https://api.test/applications/other-org/apps', $this->transport->last()['url']);
        self::assertNull($application->bot);
        self::assertNull($application->nextPaymentAt);
        self::assertNull($application->ending);
        self::assertNull($application->endingAt);
    }

    public function testRequestSendsTheExtensionAndAnswersTheApplication(): void
    {
        $extensions = new ExtensionResource($this->http(true));
        $this->transport->willAnswer(201, self::json(['uuid' => self::APPLICATION]));
        self::assertSame(self::APPLICATION, $extensions->request(self::EXTENSION)->uuid);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/applications/org-uuid/extension', $this->transport->last()['url']);
        self::assertSame(['extension' => self::EXTENSION], $this->lastBody());

        $this->transport->willAnswer(201, self::json(['uuid' => self::APPLICATION]));
        $extensions->request(Extension::fromArray(self::EXTENSION_ITEM), 'other-org');
        self::assertSame('https://api.test/applications/other-org/extension', $this->transport->last()['url']);
        self::assertSame(['extension' => self::EXTENSION], $this->lastBody());

        // an empty extension is refused before any request, as everywhere an identifier is expected
        $sent = count($this->transport->requests);
        try {
            $extensions->request('  ');
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('extension must be a non-empty uuid, or a model with a non-empty uuid', $e->getMessage());
        }
        self::assertCount($sent, $this->transport->requests);
    }

    public function testActivateAnswersTheStateOrNullWhenAScheduledEndWasWithdrawn(): void
    {
        $extensions = new ExtensionResource($this->http(true));
        $this->transport->willAnswer(200, self::json(['state' => 'PENDING']));
        self::assertSame(ApplicationState::PENDING, $extensions->activate(self::APPLICATION));
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/applications/extensions/' . self::APPLICATION . '/activate', $this->transport->last()['url']);

        $this->transport->willAnswer(200, '[]');
        self::assertNull($extensions->activate(\Bitgen\Sdk\Model\Application::fromArray(self::APPLICATION_ITEM)));
        self::assertSame('https://api.test/applications/extensions/' . self::APPLICATION . '/activate', $this->transport->last()['url']);
    }

    public function testSuspendAndCancelAnswerTheEndScheduledOrNull(): void
    {
        $extensions = new ExtensionResource($this->http(true));
        $this->transport->willAnswer(200, self::json(['ending' => 'SUSPEND', 'endingAt' => 1796825402]));
        $ending = $extensions->suspend(self::APPLICATION);
        self::assertNotNull($ending);
        self::assertSame(['ending' => 'SUSPEND', 'endingAt' => 1796825402], self::shapeOf($ending));
        self::assertSame('https://api.test/applications/extensions/' . self::APPLICATION . '/suspend', $this->transport->last()['url']);

        $this->transport->willAnswer(200, '[]');
        self::assertNull($extensions->cancel(self::APPLICATION));
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/applications/extensions/' . self::APPLICATION . '/cancel', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(['ending' => 'CANCEL', 'endingAt' => 1796825403]));
        $cancelled = $extensions->cancel(self::APPLICATION);
        self::assertNotNull($cancelled);
        self::assertSame(['ending' => 'CANCEL', 'endingAt' => 1796825403], self::shapeOf($cancelled));
    }

    public function testTheWritesNeedASession(): void
    {
        $extensions = new ExtensionResource($this->http(false));
        foreach (['request' => self::EXTENSION, 'activate' => self::APPLICATION, 'suspend' => self::APPLICATION, 'cancel' => self::APPLICATION] as $name => $arg) {
            try {
                $extensions->{$name}($arg);
                self::fail('expected an InvalidArgumentException for ' . $name);
            } catch (InvalidArgumentException $e) {
                self::assertSame('$client->extension->' . $name . '() needs a session: give a login and a password, or a token, in the configuration', $e->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testIdentifiersAreEncodedAsPathSegments(): void
    {
        $extensions = new ExtensionResource($this->http(true));
        $this->transport->willAnswer(200, '[]');
        (new CoreResource($this->http(false)))->config('org/1');
        self::assertSame('https://api.test/applications/org%2F1/core', $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(self::EXTENSION_ITEM));
        $extensions->get('ext?1');
        self::assertSame('https://api.test/applications/extensions/ext%3F1', $this->transport->last()['url']);
        $this->transport->willAnswer(200, '[]');
        $extensions->cancel('app/1');
        self::assertSame('https://api.test/applications/extensions/app%2F1/cancel', $this->transport->last()['url']);

        $sent = count($this->transport->requests);
        foreach (['', '.', '..'] as $bad) {
            foreach ([fn () => $extensions->get($bad), fn () => $extensions->installed($bad), fn () => $extensions->activate($bad)] as $call) {
                try {
                    $call();
                    self::fail('expected an InvalidArgumentException');
                } catch (InvalidArgumentException) {
                }
            }
        }
        self::assertCount($sent, $this->transport->requests);
    }
}
