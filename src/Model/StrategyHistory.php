<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The curve of a strategy, its performance, the same window on BTC to compare against, and the figures of
 * the moment. The curve is refreshed at most every five minutes; the previous one is served when it cannot
 * be rebuilt. EUR amounts are strings.
 */
final readonly class StrategyHistory
{
    /**
     * @param list<StrategyDistribution> $distribution the weight of each asset of the universe, the largest first
     */
    public function __construct(
        /** Value of the positions over time — each curve starts when the strategy was created */
        public History $history,
        /** Return over each window: it accounts for what went in and out, so a purchase does not read as a gain */
        public StrategyRatios $performance,
        /** Move of BTC over the same windows */
        public StrategyRatios $benchmark,
        /** What the positions are worth now, in EUR: an asset with no price of its own is left out */
        public string $value,
        /** Cost of the positions, in EUR — the figure that compares to the ceiling */
        public string $engaged,
        /** `value` less the cost of the priced positions */
        public string $unrealised,
        public string $realisedGains,
        public int $trades,
        public array $distribution,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            History::fromArray(Cast::object($data, 'history')),
            StrategyRatios::fromArray(Cast::object($data, 'performance')),
            StrategyRatios::fromArray(Cast::object($data, 'benchmark')),
            Cast::string($data, 'value'),
            Cast::string($data, 'engaged'),
            Cast::string($data, 'unrealised'),
            Cast::string($data, 'realisedGains'),
            Cast::int($data, 'trades'),
            Cast::objects($data, 'distribution', StrategyDistribution::fromArray(...)),
        );
    }
}
