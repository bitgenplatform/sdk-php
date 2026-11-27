<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Asset;
use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Asset as AssetModel;
use Bitgen\Sdk\Model\AssetRef;
use Bitgen\Sdk\Model\AutotradingPortfolio;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Strategy;
use Bitgen\Sdk\Model\StrategyAllocation;
use Bitgen\Sdk\Model\StrategyClosing;
use Bitgen\Sdk\Model\StrategyFrequency;
use Bitgen\Sdk\Model\StrategyHistory;
use Bitgen\Sdk\Model\StrategyJournalEntry;
use Bitgen\Sdk\Model\StrategyNotifyMode;
use Bitgen\Sdk\Model\StrategyRisk;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Amount;
use Bitgen\Sdk\Support\AssetId;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * `/extension/autotrading` — the module the organization installs to invest for its own account
 * (`$client->autotrading`). The organization does not describe the orders to place: it sets a frame — a
 * strategy — and the engine decides on its own when to buy and when to sell. The decision itself stays
 * closed: no signal and no rationale is exposed.
 *
 * The bot assigned to the module holds the funds: its EUR account pays for the purchases
 * (`$client->bot`, `$client->bank`). `create()` and `update()` need the module installed, enabled and
 * served by a bot; the reads and `pause()` / `resume()` / `close()` answer whatever the state of the
 * module, so a strategy can always be read and closed.
 *
 * **Every EUR amount of this resource is a string**, in and out. On a write a number is accepted and sent
 * as a decimal string, as everywhere in the SDK.
 */
class AutotradingResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Creates a `RUNNING` strategy, due for its first pass straight away
     *
     * @param array<array-key, string|AssetModel|AssetRef>|null $assets the universe, 15 at most, each asset by uuid or ISO code — absent or empty, the engine picks in the whole catalogue; the keys of the array are dropped
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function create(
        string $name,
        string|int|float $capital,
        string $risk,
        string $frequency,
        ?array $assets = null,
        string|int|float|null $installment = null,
        ?string $endDate = null,
        ?string $allocation = null,
        ?bool $reinvest = null,
        ?string $closing = null,
        ?string $notifyMode = null,
        ?bool $stopLoss = null,
        string|int|float|null $stopLossPercent = null,
        ?bool $takeProfit = null,
        string|int|float|null $takeProfitPercent = null,
        ?bool $trailingStop = null,
        string|int|float|null $trailingStopPercent = null,
        ?bool $orderLimits = null,
        string|int|float|null $maxOrderPercent = null,
        string|int|float|null $minOrderAmount = null,
        ?bool $autoPause = null,
        string|int|float|null $autoPauseLoss = null,
        string|int|float|null $autoPauseStreak = null,
    ): Created {
        $body = $this->frame(
            $name, $capital, $risk, $frequency, $assets, $installment, $endDate, $allocation, $reinvest,
            $closing, $notifyMode, $stopLoss, $stopLossPercent, $takeProfit, $takeProfitPercent,
            $trailingStop, $trailingStopPercent, $orderLimits, $maxOrderPercent, $minOrderAmount,
            $autoPause, $autoPauseLoss, $autoPauseStreak,
        );

        return Created::fromArray(Cast::answer($this->http->post('/extension/autotrading/strategy', $body)));
    }

    /**
     * The strategies of the organization, the most recent first — the closed ones with `$includeClosed`
     *
     * @return Page<Strategy>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?bool $includeClosed = null, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/extension/autotrading/strategies', ['includeClosed' => $includeClosed, 'offset' => $offset, 'limit' => $limit])),
            Strategy::fromArray(...),
        );
    }

    /**
     * One strategy, by uuid or by model
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Strategy|Created $strategy): Strategy
    {
        return Strategy::fromArray(Cast::answer($this->http->get('/extension/autotrading/strategy/' . $this->segment($strategy))));
    }

    /**
     * Replaces the frame of the strategy, field for field: send the whole frame every time — a call without
     * `$assets` puts the strategy back on the whole catalogue, one without `$stopLoss` switches the stop loss off
     *
     * @param array<array-key, string|AssetModel|AssetRef>|null $assets the universe, 15 at most, each asset by uuid or ISO code
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function update(
        string|Strategy|Created $strategy,
        string $name,
        string|int|float $capital,
        string $risk,
        string $frequency,
        ?array $assets = null,
        string|int|float|null $installment = null,
        ?string $endDate = null,
        ?string $allocation = null,
        ?bool $reinvest = null,
        ?string $closing = null,
        ?string $notifyMode = null,
        ?bool $stopLoss = null,
        string|int|float|null $stopLossPercent = null,
        ?bool $takeProfit = null,
        string|int|float|null $takeProfitPercent = null,
        ?bool $trailingStop = null,
        string|int|float|null $trailingStopPercent = null,
        ?bool $orderLimits = null,
        string|int|float|null $maxOrderPercent = null,
        string|int|float|null $minOrderAmount = null,
        ?bool $autoPause = null,
        string|int|float|null $autoPauseLoss = null,
        string|int|float|null $autoPauseStreak = null,
    ): void {
        $body = $this->frame(
            $name, $capital, $risk, $frequency, $assets, $installment, $endDate, $allocation, $reinvest,
            $closing, $notifyMode, $stopLoss, $stopLossPercent, $takeProfit, $takeProfitPercent,
            $trailingStop, $trailingStopPercent, $orderLimits, $maxOrderPercent, $minOrderAmount,
            $autoPause, $autoPauseLoss, $autoPauseStreak,
        );

        $this->http->put('/extension/autotrading/strategy/' . $this->segment($strategy), $body);
    }

    /**
     * Stops the passes and leaves the positions as they are — the state the strategy already has changes nothing
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function pause(string|Strategy|Created $strategy): void
    {
        $this->transition($strategy, 'PAUSE');
    }

    /**
     * Starts the passes again and clears what had paused the strategy: its losing run and its mark of the day
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function resume(string|Strategy|Created $strategy): void
    {
        $this->transition($strategy, 'RESUME');
    }

    /**
     * Closes the strategy: it settles position by position, following its closing mode, then reaches `CLOSED` on its own
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function close(string|Strategy|Created $strategy): void
    {
        $this->transition($strategy, 'CLOSE');
    }

    /**
     * The curve of the strategy, its performance, the same window on BTC, and the figures of the moment
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function history(string|Strategy|Created $strategy): StrategyHistory
    {
        return StrategyHistory::fromArray(Cast::answer($this->http->get('/extension/autotrading/strategy/' . $this->segment($strategy) . '/history')));
    }

    /**
     * What the strategy did, the most recent first — paginated inside a window of ten thousand lines
     *
     * @return Page<StrategyJournalEntry>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function journal(string|Strategy|Created $strategy, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/extension/autotrading/strategy/' . $this->segment($strategy) . '/journal', ['offset' => $offset, 'limit' => $limit])),
            StrategyJournalEntry::fromArray(...),
        );
    }

    /**
     * Every strategy of the organization that is not `CLOSED`, as one position: the same curves, and the totals
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function portfolio(): AutotradingPortfolio
    {
        return AutotradingPortfolio::fromArray(Cast::answer($this->http->get('/extension/autotrading/portfolio')));
    }

    /**
     * The frame as the API reads it: enumerated values checked, amounts and percentages as strings, assets
     * by uuid or ISO code. Only the four first fields are required; the switches command their values.
     *
     * @param array<array-key, string|AssetModel|AssetRef>|null $assets
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function frame(
        string $name,
        string|int|float $capital,
        string $risk,
        string $frequency,
        ?array $assets,
        string|int|float|null $installment,
        ?string $endDate,
        ?string $allocation,
        ?bool $reinvest,
        ?string $closing,
        ?string $notifyMode,
        ?bool $stopLoss,
        string|int|float|null $stopLossPercent,
        ?bool $takeProfit,
        string|int|float|null $takeProfitPercent,
        ?bool $trailingStop,
        string|int|float|null $trailingStopPercent,
        ?bool $orderLimits,
        string|int|float|null $maxOrderPercent,
        string|int|float|null $minOrderAmount,
        ?bool $autoPause,
        string|int|float|null $autoPauseLoss,
        string|int|float|null $autoPauseStreak,
    ): array {
        return self::compact([
            'name' => $name,
            'capital' => Amount::normalize($capital),
            'risk' => Enum::ensure($risk, StrategyRisk::VALUES, 'risk'),
            'frequency' => Enum::ensure($frequency, StrategyFrequency::VALUES, 'frequency'),
            // An explicit empty list is sent as is: the API reads it, like an absent one, as the whole catalogue
            // array_values: a caller's array_filter() leaves gaps in the keys, and json_encode would then send an object
            'assets' => $assets === null ? null : array_values(array_map(static fn (string|AssetModel|AssetRef $asset): string => AssetId::resolve($asset), $assets)),
            'installment' => self::amount($installment),
            'endDate' => $endDate,
            // Only `AUTO` is accepted: the bot alone spreads the capital over the universe
            'allocation' => $allocation === null ? null : Enum::ensure($allocation, [StrategyAllocation::AUTO], 'allocation'),
            'reinvest' => $reinvest,
            'closing' => $closing === null ? null : Enum::ensure($closing, StrategyClosing::VALUES, 'closing'),
            'notifyMode' => $notifyMode === null ? null : Enum::ensure($notifyMode, StrategyNotifyMode::VALUES, 'notifyMode'),
            'stopLoss' => $stopLoss,
            'stopLossPercent' => self::amount($stopLossPercent),
            'takeProfit' => $takeProfit,
            'takeProfitPercent' => self::amount($takeProfitPercent),
            'trailingStop' => $trailingStop,
            'trailingStopPercent' => self::amount($trailingStopPercent),
            'orderLimits' => $orderLimits,
            'maxOrderPercent' => self::amount($maxOrderPercent),
            'minOrderAmount' => self::amount($minOrderAmount),
            'autoPause' => $autoPause,
            'autoPauseLoss' => self::amount($autoPauseLoss),
            'autoPauseStreak' => self::amount($autoPauseStreak),
        ]);
    }

    /** @throws InvalidArgumentException */
    private function transition(string|Strategy|Created $strategy, string $action): void
    {
        $this->http->patch('/extension/autotrading/strategy/' . $this->segment($strategy), ['action' => $action]);
    }

    /** @throws InvalidArgumentException */
    private function segment(string|Strategy|Created $strategy): string
    {
        return Path::segment(is_string($strategy) ? $strategy : $strategy->uuid, 'strategy');
    }

    /** @throws InvalidArgumentException */
    private static function amount(string|int|float|null $value): ?string
    {
        return $value === null ? null : Amount::normalize($value);
    }

    /**
     * Drops the fields the caller left out — `null` only: an explicit empty list of assets is a choice and is sent
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function compact(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }
}
