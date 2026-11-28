<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * One line of what a strategy did. Every line about an asset carries the position held **after** the
 * operation; the lines that only say what the strategy became — a pause, a rest, a closing — carry no
 * quantity. A sale fired by a guard rail writes two lines for the same order: the `guard`, which carries the
 * reason, and the `sell`, which carries the amounts — both carry the order.
 */
final readonly class StrategyJournalEntry
{
    public function __construct(
        /** Epoch seconds */
        public ?int $date,
        /** `StrategyJournalEvent` lists the known values */
        public ?string $event,
        /**
         * What the line is about, when it has one: an exit reason on a `guard` (`StrategyExitReason`),
         * `daily_loss` or `losing_streak` on a `paused`, `end_date` or `capital_consumed` on a `closing`,
         * the closing mode on a `closed` (`StrategyClosing`), an idle reason on an `idle`
         * (`StrategyIdleReason`), and `order_refused`, `sale_not_executed`, `buy_not_converted`, `insufficient_funds` or
         * `daily_buy_limit_exceeded` on a `failed`
         */
        public ?string $reason,
        /** ISO code of the asset of the line */
        public ?string $asset,
        /** EUR for a `buy`, asset units for a `sell` */
        public ?string $amount,
        /** Position held in that asset after the operation */
        public ?string $quantity,
        /** Money of the settlement, in EUR: what a purchase cost, what a sale brought in */
        public ?string $cash,
        /** The order behind the line, read through `$client->trading` — `null` on a line that has no order */
        public ?string $order,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::nullableInt($data, 'date'),
            Cast::nullableString($data, 'event'),
            Cast::nullableString($data, 'reason'),
            Cast::nullableString($data, 'asset'),
            Cast::nullableString($data, 'amount'),
            Cast::nullableString($data, 'quantity'),
            Cast::nullableString($data, 'cash'),
            Cast::nullableString($data, 'order'),
        );
    }
}
