<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The guard rails of a strategy, switch by switch, with the value each one uses. The platform applies them
 * without ever asking the engine: the three first sell a position, `autoPause` pauses the strategy, and
 * `orderLimits` bounds the purchases — a sale is bounded by the sale minimum of the platform.
 *
 * Percentages and EUR amounts are strings.
 */
final readonly class StrategyGuards
{
    public function __construct(
        public bool $stopLoss,
        /** Fall from the cost that sells, as a percentage */
        public string $stopLossPercent,
        public bool $takeProfit,
        /** Gain over the cost that sells, as a percentage */
        public string $takeProfitPercent,
        public bool $trailingStop,
        /** Fall under the highest point that sells, as a percentage */
        public string $trailingStopPercent,
        public bool $orderLimits,
        /** Largest purchase, as a percentage of the ceiling */
        public string $maxOrderPercent,
        /** Floor of a purchase, in EUR */
        public string $minOrderAmount,
        public bool $autoPause,
        /** Daily loss that pauses, as a percentage of the ceiling */
        public string $autoPauseLoss,
        /** Losing sales in a row that pauses */
        public string $autoPauseStreak,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::bool($data, 'stopLoss'),
            Cast::string($data, 'stopLossPercent'),
            Cast::bool($data, 'takeProfit'),
            Cast::string($data, 'takeProfitPercent'),
            Cast::bool($data, 'trailingStop'),
            Cast::string($data, 'trailingStopPercent'),
            Cast::bool($data, 'orderLimits'),
            Cast::string($data, 'maxOrderPercent'),
            Cast::string($data, 'minOrderAmount'),
            Cast::bool($data, 'autoPause'),
            Cast::string($data, 'autoPauseLoss'),
            Cast::string($data, 'autoPauseStreak'),
        );
    }
}
