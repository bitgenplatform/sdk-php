<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The active compliance alerts a dashboard counts */
final readonly class DashboardAlerts
{
    /**
     * @param list<TransactionAlert> $items
     */
    public function __construct(
        public int $count,
        /** The three latest */
        public array $items,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::int($data, 'count'), Cast::objects($data, 'items', TransactionAlert::fromArray(...)));
    }
}
