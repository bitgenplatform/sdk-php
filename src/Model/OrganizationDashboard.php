<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The dashboard of an organization — of the customers the caller sees in it */
final readonly class OrganizationDashboard
{
    /**
     * @param list<DashboardShare>     $assets
     * @param list<DashboardOperation> $transactions
     */
    public function __construct(
        /** When the figures were computed, epoch seconds */
        public int $at,
        public DashboardAum $aum,
        public DashboardClients $clients,
        public DashboardPerformance $performance,
        public DashboardStaking $staking,
        /** The value under management over time, in euros */
        public History $capital,
        public array $assets,
        public DashboardAlerts $alerts,
        /** The four latest operations, newest first */
        public array $transactions,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::int($data, 'at'),
            DashboardAum::fromArray(Cast::object($data, 'aum')),
            DashboardClients::fromArray(Cast::object($data, 'clients')),
            DashboardPerformance::fromArray(Cast::object($data, 'performance')),
            DashboardStaking::fromArray(Cast::object($data, 'staking')),
            History::fromArray(Cast::object($data, 'capital')),
            Cast::objects($data, 'assets', DashboardShare::fromArray(...)),
            DashboardAlerts::fromArray(Cast::object($data, 'alerts')),
            Cast::objects($data, 'transactions', DashboardOperation::fromArray(...)),
        );
    }
}
