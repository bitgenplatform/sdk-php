<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * Every strategy of the organization that is not `CLOSED`, as one position: the same curves, and the totals.
 * With no live strategy, `$strategies` is `0`, the totals are `'0.00'` and the curves are flat at zero.
 * EUR amounts are strings.
 */
final readonly class AutotradingPortfolio
{
    public function __construct(
        public History $history,
        public StrategyRatios $performance,
        public StrategyRatios $benchmark,
        /** How many strategies the totals cover */
        public int $strategies,
        /** The sum of the values of the strategies, in EUR */
        public string $value,
        public string $engaged,
        public string $unrealised,
        public string $realisedGains,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            History::fromArray(Cast::object($data, 'history')),
            StrategyRatios::fromArray(Cast::object($data, 'performance')),
            StrategyRatios::fromArray(Cast::object($data, 'benchmark')),
            Cast::int($data, 'strategies'),
            Cast::string($data, 'value'),
            Cast::string($data, 'engaged'),
            Cast::string($data, 'unrealised'),
            Cast::string($data, 'realisedGains'),
        );
    }
}
