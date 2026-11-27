<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\BotApplicationState;
use Bitgen\Sdk\Model\BotState;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\ExtensionCategory;
use Bitgen\Sdk\Model\ExtensionState;
use Bitgen\Sdk\Resource\BotResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BotResourceTest extends TestCase
{
    use TypeErrors;

    /** A realistic module of a bot (contract § 11 bis) */
    public const MODULE = [
        'uuid' => 'module-1', 'createdAt' => 1701100000, 'state' => 'ENABLED',
        'extension' => ['uuid' => 'ext-1', 'state' => 'ENABLED', 'name' => 'auto-trading', 'category' => 'AI', 'label' => ['fr' => 'IA trading bot', 'en' => 'AI trading bot']],
    ];

    /** A realistic `GET /bot/{bot}` body — the identity of the bot and its modules, nothing more */
    public const BOT = [
        'uuid' => 'bot-1', 'createdAt' => 1701100000, 'state' => 'ENABLED', 'isAvailable' => true,
        'login' => 'bot_xTsIUym8872s@org-uuid', 'applications' => [self::MODULE],
        'somethingNew' => true,
    ];

    private FakeTransport $transport;
    private BotResource $bot;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->bot = new BotResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function testCreateSendsNoBodyAndAnswersTheBot(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => 'bot-1']));
        $created = $this->bot->create();

        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/bot', $this->transport->last()['url']);
        self::assertNull($this->transport->last()['body']);
        self::assertSame('bot-1', $created->uuid);
    }

    public function testListSendsTheExactQueryAndMapsBots(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::BOT]]));
        $page = $this->bot->list(includeClosed: true, offset: 0, limit: 50);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/bot?includeClosed=true&offset=0&limit=50', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        self::assertSame('bot-1', $page->items[0]->uuid);

        $this->bot->list();
        self::assertSame('https://api.test/bot', $this->transport->last()['url']);
        $this->bot->list(includeClosed: false);
        self::assertSame('https://api.test/bot?includeClosed=false', $this->transport->last()['url']);
    }

    public function testGetMapsTheBotAndItsModules(): void
    {
        $this->transport->willAnswer(200, self::json(self::BOT));
        $bot = $this->bot->get('bot-1');

        self::assertSame('https://api.test/bot/bot-1', $this->transport->last()['url']);
        self::assertSame('bot-1', $bot->uuid);
        self::assertSame(1701100000, $bot->createdAt);
        self::assertSame(BotState::ENABLED, $bot->state);
        self::assertTrue($bot->isAvailable);
        self::assertSame('bot_xTsIUym8872s@org-uuid', $bot->login);

        self::assertCount(1, $bot->applications);
        $module = $bot->applications[0];
        self::assertSame('module-1', $module->uuid);
        self::assertSame(1701100000, $module->createdAt);
        self::assertSame(BotApplicationState::ENABLED, $module->state);
        self::assertSame('ext-1', $module->extension->uuid);
        self::assertSame(ExtensionState::ENABLED, $module->extension->state);
        self::assertSame('auto-trading', $module->extension->name);
        self::assertSame(ExtensionCategory::AI, $module->extension->category);
        self::assertSame(['fr' => 'IA trading bot', 'en' => 'AI trading bot'], $module->extension->label);
    }

    public function testGetAcceptsAModelAndEncodesThePath(): void
    {
        $this->transport->willAnswer(200, self::json(self::BOT));
        $bot = $this->bot->get('bot-1');

        $this->transport->willAnswer(200, self::json(self::BOT));
        $this->bot->get($bot);
        self::assertSame('https://api.test/bot/bot-1', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(self::BOT));
        $this->bot->get(new Created('bot/2'));
        self::assertSame('https://api.test/bot/bot%2F2', $this->transport->last()['url']);
    }

    public function testAssignAndDetachSendThePatchAndTheDelete(): void
    {
        $this->transport->willAnswer(200, self::json(['uuid' => 'bot-1']));
        $this->bot->assign('bot-1', 'module-1');
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/bot/bot-1/assign/module-1', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(['uuid' => 'bot-1']));
        $this->bot->detach('bot-1', 'module-1');
        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/bot/bot-1/assign/module-1', $this->transport->last()['url']);
    }

    public function testAssignAcceptsTheModuleAsAModel(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::MODULE]]));
        $modules = $this->bot->modules('bot-1');
        self::assertSame('https://api.test/bot/bot-1/assign', $this->transport->last()['url']);
        self::assertSame(1, $modules->count);

        $this->transport->willAnswer(200, self::json(['uuid' => 'bot-1']));
        $this->bot->assign('bot-1', $modules->items[0]);
        self::assertSame('https://api.test/bot/bot-1/assign/module-1', $this->transport->last()['url']);
    }

    public function testCloseSendsTheDelete(): void
    {
        $this->transport->willAnswer(200, self::json(['uuid' => 'bot-1']));
        $this->bot->close('bot-1');

        self::assertSame('DELETE', $this->transport->last()['method']);
        self::assertSame('https://api.test/bot/bot-1', $this->transport->last()['url']);
    }

    public function testAnEmptyReferenceIsRefusedBeforeAnyRequest(): void
    {
        foreach ([
            function (): void { $this->bot->get(''); },
            function (): void { $this->bot->modules(''); },
            function (): void { $this->bot->close(''); },
            function (): void { $this->bot->assign('', 'module-1'); },
        ] as $call) {
            $this->expectedFailure($call, 'bot must be a non-empty string');
        }

        $this->expectedFailure(function (): void { $this->bot->assign('bot-1', ''); }, 'module must be a non-empty string');
        self::assertSame([], $this->transport->requests);
    }

    public function testApiErrorsBecomeABitgenException(): void
    {
        foreach ([[404, 'unknown_bot'], [412, 'unable_to_delete_assigned_bot'], [426, 'bots_quota_exceeded'], [422, 'invalid_include_closed']] as [$status, $code]) {
            $this->transport->willAnswer($status, self::json(['error' => true, 'message' => $code, 'code' => $status]));
            try {
                $this->bot->list(includeClosed: true);
                self::fail('a ' . $status . ' must throw');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testAForeignModelIsRefusedByTheTypeSystem(): void
    {
        $this->transport->willAnswer(200, self::json(self::BOT));
        $module = $this->bot->get('bot-1')->applications[0];
        $sent = count($this->transport->requests);

        self::assertTypeError(fn () => $this->bot->get($module)); // @phpstan-ignore argument.type
        self::assertTypeError(fn () => $this->bot->assign('bot-1', $module->extension)); // @phpstan-ignore argument.type
        self::assertCount($sent, $this->transport->requests);
    }

    private function expectedFailure(callable $call, string $message): void
    {
        try {
            $call();
            self::fail('an empty reference must throw');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }
}
