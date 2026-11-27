<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\StrategyAllocation;
use Bitgen\Sdk\Model\StrategyClosing;
use Bitgen\Sdk\Model\StrategyExitReason;
use Bitgen\Sdk\Model\StrategyFrequency;
use Bitgen\Sdk\Model\StrategyIdleReason;
use Bitgen\Sdk\Model\StrategyJournalEvent;
use Bitgen\Sdk\Model\StrategyNotifyMode;
use Bitgen\Sdk\Model\StrategyRisk;
use Bitgen\Sdk\Model\StrategyState;
use Bitgen\Sdk\Model\WebhookEventName;
use Bitgen\Sdk\Resource\AutotradingResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AutotradingResourceTest extends TestCase
{
    use TypeErrors;

    private const STRATEGY = 'strategy-1';

    /** @var array<string, mixed> */
    private const GUARDS = [
        'stopLoss' => true, 'stopLossPercent' => '10',
        'takeProfit' => true, 'takeProfitPercent' => '25',
        'trailingStop' => false, 'trailingStopPercent' => '8',
        'orderLimits' => true, 'maxOrderPercent' => '25', 'minOrderAmount' => '10',
        'autoPause' => true, 'autoPauseLoss' => '5', 'autoPauseStreak' => '3',
    ];

    /** A realistic `GET /extension/autotrading/strategy/{strategy}` body (contract § 11 ter) */
    private const BODY = [
        'uuid' => self::STRATEGY, 'updatedAt' => 1701100800, 'createdAt' => 1701100800, 'state' => 'RUNNING',
        'organization' => ['uuid' => 'org-uuid', 'state' => 'ENABLED', 'name' => 'ACME'],
        'bot' => [
            'uuid' => 'bot-1', 'state' => 'ENABLED', 'login' => 'bot_xTsIUym8872s@org-uuid',
            'account' => ['firstname' => 'Bot-xTsIUym8872s', 'lastname' => null, 'fin' => null],
        ],
        'name' => 'Large cap momentum', 'assets' => ['BTC', 'ETH'], 'capital' => '250.00', 'installment' => null,
        'allocation' => 'AUTO', 'allocations' => [], 'reinvest' => true, 'risk' => 'DYNAMIC', 'frequency' => 'AUTO',
        'endDate' => null, 'closing' => 'SELL_ALL', 'guards' => self::GUARDS, 'notifyMode' => 'THRESHOLDS',
        'closedAt' => null, 'nextRunAt' => 1701174600, 'idleReason' => null, 'losingStreak' => 0,
        'realisedGains' => '0.00', 'trades' => 2, 'engaged' => '150.00',
        'somethingNew' => true,
    ];

    /** @var array<string, mixed> */
    private const CURVES = [
        'history' => [
            'd' => [[1701165600, 160.95], [1701169200, 162.12], [1701172800, 162.81]],
            'w' => [[1701100800, 0], [1701129600, 158.6], [1701172800, 162.81]],
            'm' => [[1701100800, 0], [1701129600, 158.6], [1701172800, 162.81]],
            'y' => [[1701100800, 0], [1701172800, 162.81]],
            'all' => [[1701100800, 0], [1701172800, 162.81]],
        ],
        'performance' => ['d' => 1.16, 'w' => 8.54, 'm' => 8.54, 'y' => 8.54, 'all' => 8.54],
        'benchmark' => ['d' => 0.04, 'w' => 0.47, 'm' => 0.47, 'y' => null, 'all' => null],
    ];

    private FakeTransport $transport;
    private AutotradingResource $autotrading;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->autotrading = new AutotradingResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private static function sentBody(FakeTransport $transport): array
    {
        $body = $transport->last()['body'];
        self::assertIsString($body);
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function testCreateSendsTheWholeFrameWithAmountsAsStrings(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::STRATEGY]));
        $created = $this->autotrading->create(
            name: 'Large cap momentum',
            capital: '250.00',
            risk: StrategyRisk::DYNAMIC,
            frequency: StrategyFrequency::AUTO,
            assets: ['BTC', 'ETH'],
            allocation: StrategyAllocation::AUTO,
            reinvest: true,
            closing: StrategyClosing::SELL_ALL,
            notifyMode: StrategyNotifyMode::THRESHOLDS,
            // every numeric value differs from the others: a swapped argument between create() and frame() shows up
            stopLoss: true,
            stopLossPercent: '11',
            takeProfit: true,
            takeProfitPercent: '26',
            trailingStop: false,
            trailingStopPercent: '9',
            orderLimits: true,
            maxOrderPercent: '31',
            minOrderAmount: '13',
            autoPause: true,
            autoPauseLoss: '6',
            autoPauseStreak: '4',
        );

        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/extension/autotrading/strategy', $this->transport->last()['url']);
        self::assertSame(self::STRATEGY, $created->uuid);
        self::assertSame([
            'name' => 'Large cap momentum', 'capital' => '250.00', 'risk' => 'DYNAMIC', 'frequency' => 'AUTO',
            'assets' => ['BTC', 'ETH'], 'allocation' => 'AUTO', 'reinvest' => true, 'closing' => 'SELL_ALL',
            'notifyMode' => 'THRESHOLDS', 'stopLoss' => true, 'stopLossPercent' => '11', 'takeProfit' => true,
            'takeProfitPercent' => '26', 'trailingStop' => false, 'trailingStopPercent' => '9',
            'orderLimits' => true, 'maxOrderPercent' => '31', 'minOrderAmount' => '13', 'autoPause' => true,
            'autoPauseLoss' => '6', 'autoPauseStreak' => '4',
        ], self::sentBody($this->transport));
    }

    public function testCreateNormalizesNumbersAndLeavesAbsentFieldsOut(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::STRATEGY]));
        $this->autotrading->create(name: 'Minimal', capital: 250, risk: StrategyRisk::DCA, frequency: StrategyFrequency::MONTHLY, installment: 50);

        self::assertSame(
            ['name' => 'Minimal', 'capital' => '250', 'risk' => 'DCA', 'frequency' => 'MONTHLY', 'installment' => '50'],
            self::sentBody($this->transport),
        );
    }

    public function testAnEmptyUniverseIsSentAsAChoice(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::STRATEGY]));
        $this->autotrading->create(name: 'Open', capital: '250', risk: StrategyRisk::BALANCED, frequency: StrategyFrequency::AUTO, assets: []);

        self::assertSame([], self::sentBody($this->transport)['assets']);
    }

    public function testTheUniverseIsSentAsAJsonArrayWhateverTheKeysOfTheCaller(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::STRATEGY]));
        // array_filter() keeps the keys: without array_values() the body would carry a JSON object
        $filtered = array_filter(['BTC', 'XRP', 'ETH'], static fn (string $iso): bool => $iso !== 'XRP');
        $this->autotrading->create(name: 'Open', capital: '250', risk: StrategyRisk::BALANCED, frequency: StrategyFrequency::AUTO, assets: array_values($filtered));

        $body = $this->transport->last()['body'];
        self::assertIsString($body);
        self::assertStringContainsString('"assets":["BTC","ETH"]', $body);

        $this->transport->willAnswer(201, self::json(['uuid' => self::STRATEGY]));
        $this->autotrading->create(name: 'Open', capital: '250', risk: StrategyRisk::BALANCED, frequency: StrategyFrequency::AUTO, assets: $filtered);

        $second = $this->transport->last()['body'];
        self::assertIsString($second);
        self::assertStringContainsString('"assets":["BTC","ETH"]', $second);
    }

    public function testEnumeratedValuesAreRefusedBeforeAnyRequest(): void
    {
        $cases = [
            [['risk' => 'AGGRESSIVE'], 'risk must be PRUDENT, BALANCED, DYNAMIC, OFFENSIVE or DCA'],
            [['frequency' => 'HOURLY'], 'frequency must be AUTO, DAILY, WEEKLY or MONTHLY'],
            [['closing' => 'SELL'], 'closing must be SELL_ALL or KEEP'],
            [['notifyMode' => 'ALWAYS'], 'notifyMode must be EVERY_ORDER, THRESHOLDS, DAILY or NEVER'],
            [['allocation' => StrategyAllocation::MANUAL], 'allocation must be AUTO'],
        ];

        foreach ($cases as [$override, $message]) {
            try {
                $this->autotrading->create(
                    name: 'Bad',
                    capital: '250',
                    risk: $override['risk'] ?? StrategyRisk::DYNAMIC,
                    frequency: $override['frequency'] ?? StrategyFrequency::AUTO,
                    allocation: $override['allocation'] ?? null,
                    closing: $override['closing'] ?? null,
                    notifyMode: $override['notifyMode'] ?? null,
                );
                self::fail('expected an InvalidArgumentException for ' . $message);
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }

        try {
            $this->transport->last();
            self::fail('a request was sent although every call was refused');
        } catch (\LogicException $e) {
            self::assertSame('no request was sent', $e->getMessage());   // the SDK refuses before the transport
        }
    }

    public function testListSendsTheExactQueryAndMapsStrategies(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::BODY]]));
        $page = $this->autotrading->list(includeClosed: true, offset: 0, limit: 50);

        self::assertSame('https://api.test/extension/autotrading/strategies?includeClosed=true&offset=0&limit=50', $this->transport->last()['url']);
        self::assertSame(1, $page->count);
        self::assertSame(StrategyState::RUNNING, $page->items[0]->state);
        self::assertSame('150.00', $page->items[0]->engaged);

        $this->autotrading->list();
        self::assertSame('https://api.test/extension/autotrading/strategies', $this->transport->last()['url']);
        $this->autotrading->list(includeClosed: false);
        self::assertSame('https://api.test/extension/autotrading/strategies?includeClosed=false', $this->transport->last()['url']);
    }

    public function testGetMapsTheStrategyAndAcceptsAModel(): void
    {
        $this->transport->willAnswer(200, self::json(self::BODY));
        $strategy = $this->autotrading->get(self::STRATEGY);

        self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1', $this->transport->last()['url']);
        self::assertSame(['BTC', 'ETH'], $strategy->assets);
        self::assertSame([], $strategy->allocations);
        self::assertSame(StrategyAllocation::AUTO, $strategy->allocation);
        self::assertNull($strategy->installment);
        self::assertNull($strategy->idleReason);
        self::assertSame('8', $strategy->guards->trailingStopPercent);
        self::assertFalse($strategy->guards->trailingStop);
        self::assertSame('ACME', $strategy->organization->name);
        self::assertNull($strategy->organization->hub);
        self::assertSame('bot_xTsIUym8872s@org-uuid', $strategy->bot->login);
        self::assertNull($strategy->bot->account->lastname);
        self::assertSame(1701174600, $strategy->nextRunAt);

        $this->transport->willAnswer(200, self::json(self::BODY));
        $this->autotrading->get($strategy);
        self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1', $this->transport->last()['url']);
    }

    public function testAnEmptyStrategyIsRefusedBeforeAnyRequest(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->autotrading->get('');
    }

    public function testUpdateSendsTheWholeFrame(): void
    {
        $this->transport->willAnswer(200, self::json([]));
        $this->autotrading->update(
            self::STRATEGY,
            name: 'Large cap momentum',
            capital: '400.00',
            risk: StrategyRisk::DYNAMIC,
            frequency: StrategyFrequency::AUTO,
            assets: ['BTC', 'ETH'],
            stopLoss: true,
            stopLossPercent: '8',
        );

        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1', $this->transport->last()['url']);
        self::assertSame('400.00', self::sentBody($this->transport)['capital']);
        self::assertSame('8', self::sentBody($this->transport)['stopLossPercent']);
    }

    public function testUpdateSendsEveryFieldInTheSlotItWasGiven(): void
    {
        $this->transport->willAnswer(200, self::json([]));
        $this->autotrading->update(
            self::STRATEGY,
            name: 'Every field',
            capital: '401.00',
            risk: StrategyRisk::DCA,
            frequency: StrategyFrequency::WEEKLY,
            assets: ['BTC'],
            installment: '41.00',
            endDate: '2027-01-15',
            allocation: StrategyAllocation::AUTO,
            reinvest: false,
            closing: StrategyClosing::KEEP,
            notifyMode: StrategyNotifyMode::DAILY,
            // distinct values again: this call has its own argument list to frame()
            stopLoss: true,
            stopLossPercent: '12',
            takeProfit: false,
            takeProfitPercent: '27',
            trailingStop: true,
            trailingStopPercent: '7',
            orderLimits: false,
            maxOrderPercent: '32',
            minOrderAmount: '14',
            autoPause: false,
            autoPauseLoss: '8',
            autoPauseStreak: '2',
        );

        self::assertSame([
            'name' => 'Every field', 'capital' => '401.00', 'risk' => 'DCA', 'frequency' => 'WEEKLY',
            'assets' => ['BTC'], 'installment' => '41.00', 'endDate' => '2027-01-15', 'allocation' => 'AUTO',
            'reinvest' => false, 'closing' => 'KEEP', 'notifyMode' => 'DAILY',
            'stopLoss' => true, 'stopLossPercent' => '12', 'takeProfit' => false, 'takeProfitPercent' => '27',
            'trailingStop' => true, 'trailingStopPercent' => '7', 'orderLimits' => false,
            'maxOrderPercent' => '32', 'minOrderAmount' => '14', 'autoPause' => false,
            'autoPauseLoss' => '8', 'autoPauseStreak' => '2',
        ], self::sentBody($this->transport));
    }

    public function testPauseResumeAndCloseSendTheirAction(): void
    {
        foreach (['pause' => 'PAUSE', 'resume' => 'RESUME', 'close' => 'CLOSE'] as $call => $action) {
            $this->transport->willAnswer(200, self::json([]));
            $this->autotrading->{$call}(self::STRATEGY);

            self::assertSame('PATCH', $this->transport->last()['method']);
            self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1', $this->transport->last()['url']);
            self::assertSame(['action' => $action], self::sentBody($this->transport));
        }
    }

    public function testHistoryMapsTheCurvesAndTheDistribution(): void
    {
        $this->transport->willAnswer(200, self::json(self::CURVES + [
            'value' => '162.81', 'engaged' => '150.00', 'unrealised' => '12.81', 'realisedGains' => '0.00', 'trades' => 2,
            'distribution' => [
                ['asset' => 'ETH', 'amount' => '101.58', 'percent' => 62.39],
                ['asset' => 'BTC', 'amount' => '61.23', 'percent' => 37.61],
            ],
        ]));
        $history = $this->autotrading->history(self::STRATEGY);

        self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1/history', $this->transport->last()['url']);
        self::assertSame('162.81', $history->value);
        self::assertSame('12.81', $history->unrealised);
        self::assertSame(1.16, $history->performance->d);
        self::assertNull($history->benchmark->all);
        self::assertSame([1701172800, 162.81], $history->history->all[1]);
        self::assertSame('ETH', $history->distribution[0]->asset);
        self::assertSame(100.0, $history->distribution[0]->percent + $history->distribution[1]->percent);
    }

    public function testJournalMapsTheLinesAndPaginates(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 2, 'items' => [
            ['date' => 1701104400, 'event' => 'buy', 'reason' => null, 'asset' => 'ETH', 'amount' => '95.00', 'quantity' => '0.05', 'cash' => '95.00', 'order' => 'order-1'],
            ['date' => 1701104400, 'event' => 'guard', 'reason' => 'trailing_stop', 'asset' => 'BTC', 'amount' => null, 'quantity' => null, 'cash' => null, 'order' => 'order-1'],
        ]]));
        $page = $this->autotrading->journal(self::STRATEGY, offset: 10, limit: 50);

        self::assertSame('https://api.test/extension/autotrading/strategy/strategy-1/journal?offset=10&limit=50', $this->transport->last()['url']);
        self::assertSame(StrategyJournalEvent::BUY, $page->items[0]->event);
        self::assertSame('95.00', $page->items[0]->cash);
        self::assertSame(StrategyExitReason::TRAILING_STOP, $page->items[1]->reason);
        self::assertNull($page->items[1]->quantity);
    }

    public function testPortfolioMapsTheTotals(): void
    {
        $this->transport->willAnswer(200, self::json(self::CURVES + [
            'strategies' => 1, 'value' => '162.81', 'engaged' => '150.00', 'unrealised' => '12.81', 'realisedGains' => '0.00',
        ]));
        $portfolio = $this->autotrading->portfolio();

        self::assertSame('https://api.test/extension/autotrading/portfolio', $this->transport->last()['url']);
        self::assertSame(1, $portfolio->strategies);
        self::assertSame('162.81', $portfolio->value);
        self::assertSame(0.47, $portfolio->benchmark->w);
        self::assertSame(8.54, $portfolio->performance->all);
    }

    public function testAManualAllocationIsReadAsAMapOfWeights(): void
    {
        $this->transport->willAnswer(200, self::json(['allocation' => 'MANUAL', 'allocations' => ['BTC' => '60', 'ETH' => '40']] + self::BODY));
        $strategy = $this->autotrading->get(self::STRATEGY);

        self::assertSame(StrategyAllocation::MANUAL, $strategy->allocation);
        self::assertSame(['BTC' => '60', 'ETH' => '40'], $strategy->allocations);
    }

    public function testACurveNotComputedYetReadsAsEmptySeriesAndNullRatios(): void
    {
        $this->transport->willAnswer(200, self::json([
            'history' => [], 'performance' => [], 'benchmark' => [],
            'value' => '0.00', 'engaged' => '0.00', 'unrealised' => '0.00', 'realisedGains' => '0.00',
            'trades' => 0, 'distribution' => [],
        ]));
        $history = $this->autotrading->history(self::STRATEGY);

        self::assertSame([], $history->history->d);
        self::assertSame([], $history->history->all);
        self::assertNull($history->performance->d);
        self::assertNull($history->benchmark->all);
        self::assertSame([], $history->distribution);
    }

    public function testApiErrorsBecomeABitgenException(): void
    {
        foreach ([[404, 'unknown_strategy'], [412, 'autotrading_bot_not_assigned'], [412, 'capital_below_engaged'], [416, 'invalid_capital'], [422, 'invalid_include_closed']] as [$status, $code]) {
            $this->transport->willAnswer($status, self::json(['error' => true, 'message' => $code, 'code' => $status]));
            try {
                $this->autotrading->list(includeClosed: true);
                self::fail('a ' . $status . ' must throw');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testTheTwoEventsOfTheResourceAreInTheCatalogue(): void
    {
        self::assertContains(WebhookEventName::AITRADING_SETUP, WebhookEventName::VALUES);
        self::assertContains(WebhookEventName::AITRADING_ACTION, WebhookEventName::VALUES);
        self::assertSame('bot_unavailable', StrategyIdleReason::BOT_UNAVAILABLE);
    }
}
