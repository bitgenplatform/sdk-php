<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The customers a dashboard counts */
final readonly class DashboardClients
{
    public function __construct(
        public int $active,
        /** Created this month */
        public int $new,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::int($data, 'active'), Cast::int($data, 'new'));
    }
}
