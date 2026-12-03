<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The dashboard of one customer */
final readonly class CustomerDashboard
{
    /**
     * @param list<DashboardShare> $assets
     */
    public function __construct(
        public DashboardAccounts $accounts,
        /** The value of the accounts over time, in euros */
        public History $capital,
        public array $assets,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            DashboardAccounts::fromArray(Cast::object($data, 'accounts')),
            History::fromArray(Cast::object($data, 'capital')),
            Cast::objects($data, 'assets', DashboardShare::fromArray(...)),
        );
    }
}
