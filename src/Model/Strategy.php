<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * A strategy of the automated-trading module: the frame the organization sets, the state it is in, and its
 * figures of the moment. The organization does not describe the orders to place — the engine decides on its
 * own when to buy and when to sell, and the decision itself stays closed.
 *
 * **Every EUR amount is a string**: `$capital`, `$installment`, the values of `$guards`, `$engaged`,
 * `$realisedGains`. The numbers are `$trades` and `$losingStreak`.
 */
final readonly class Strategy
{
    /**
     * @param list<string>          $assets      the universe, as ISO codes — empty when the engine picks in the whole catalogue
     * @param array<string, string> $allocations the weights of the universe — empty while the bot spreads the capital itself
     */
    public function __construct(
        public string $uuid,
        /** Epoch seconds — follows the frame: a change of `$state` leaves it as it is */
        public int $updatedAt,
        /** Epoch seconds */
        public int $createdAt,
        /** `StrategyState` lists the known values: `RUNNING`, `PAUSED`, `CLOSING`, `CLOSED` */
        public string $state,
        public OrganizationSummary $organization,
        /** The bot that holds the funds */
        public UserSummary $bot,
        public string $name,
        public array $assets,
        /** Ceiling of the strategy, in EUR: never gone past, whatever the balance of the bot */
        public string $capital,
        /** Amount of one due date, in EUR — `null` outside `DCA` */
        public ?string $installment,
        /** `StrategyAllocation` lists the known values */
        public string $allocation,
        public array $allocations,
        /** Whether the gains go back to work */
        public bool $reinvest,
        /** `StrategyRisk` lists the known values */
        public string $risk,
        /** `StrategyFrequency` lists the known values */
        public string $frequency,
        /** Last day of the strategy, epoch seconds — `null` when it has none */
        public ?int $endDate,
        /** `StrategyClosing` lists the known values */
        public string $closing,
        public StrategyGuards $guards,
        /** `StrategyNotifyMode` lists the known values */
        public string $notifyMode,
        /** Epoch seconds — `null` while the strategy is open */
        public ?int $closedAt,
        /** When its next pass is due, epoch seconds */
        public ?int $nextRunAt,
        /** `StrategyIdleReason` lists the known values — `null` when the strategy runs normally */
        public ?string $idleReason,
        /** Losing sales in a row, reset by a winning sale and by a resume */
        public int $losingStreak,
        /** Gains of the sales already settled, in EUR, losses included: negative when the strategy is behind */
        public string $realisedGains,
        /** Orders settled since the strategy started */
        public int $trades,
        /** Cost of the positions it holds, in EUR: this is what compares to `$capital` */
        public string $engaged,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'updatedAt'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            OrganizationSummary::fromArray(Cast::object($data, 'organization')),
            UserSummary::fromArray(Cast::object($data, 'bot')),
            Cast::string($data, 'name'),
            Cast::strings($data, 'assets'),
            Cast::string($data, 'capital'),
            Cast::nullableString($data, 'installment'),
            Cast::string($data, 'allocation'),
            Cast::stringMap($data, 'allocations'),
            Cast::bool($data, 'reinvest'),
            Cast::string($data, 'risk'),
            Cast::string($data, 'frequency'),
            Cast::nullableInt($data, 'endDate'),
            Cast::string($data, 'closing'),
            StrategyGuards::fromArray(Cast::object($data, 'guards')),
            Cast::string($data, 'notifyMode'),
            Cast::nullableInt($data, 'closedAt'),
            Cast::nullableInt($data, 'nextRunAt'),
            Cast::nullableString($data, 'idleReason'),
            Cast::int($data, 'losingStreak'),
            Cast::string($data, 'realisedGains'),
            Cast::int($data, 'trades'),
            Cast::string($data, 'engaged'),
        );
    }
}
