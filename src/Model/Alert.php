<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A compliance alert of the organization (`AlertResource::list()`): the alert of a transaction, and a risk profile */
final readonly class Alert
{
    /**
     * @param mixed                $factors      the elements that weighed in the analysis
     * @param array<string, mixed> $sources      the observations analysed
     * @param mixed                $history      the actions taken on the alert
     * @param mixed                $user         the customer
     * @param mixed                $assignee     the compliance officer
     * @param mixed                $organization the organization
     * @param mixed                $risk_profile the risk profile of the customer in the organization, `null` when none
     */
    public function __construct(
        public string $uuid,
        /** One of `AlertState::VALUES` */
        public string $state,
        /** One of `AlertSeverity::VALUES` */
        public string $severity,
        /** One of `AlertType::VALUES` */
        public string $type,
        public string $description,
        /** Confidence of the analysis, 0–100 */
        public float $confidence,
        /** Suggested action */
        public ?string $recommendation,
        public mixed $factors,
        public array $sources,
        public mixed $history,
        /** Groups the alerts of a same incident */
        public ?string $incidentKey,
        public int $createdAt,
        public int $updatedAt,
        public mixed $user,
        public mixed $assignee,
        public mixed $organization,
        public mixed $risk_profile,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Cast::string($data, 'state'),
            Cast::string($data, 'severity'),
            Cast::string($data, 'type'),
            Cast::string($data, 'description'),
            Cast::float($data, 'confidence'),
            Cast::nullableString($data, 'recommendation'),
            Cast::raw($data, 'factors'),
            Cast::object($data, 'sources'),
            Cast::raw($data, 'history'),
            Cast::nullableString($data, 'incidentKey'),
            Cast::int($data, 'createdAt'),
            Cast::int($data, 'updatedAt'),
            Cast::raw($data, 'user'),
            Cast::raw($data, 'assignee'),
            Cast::raw($data, 'organization'),
            Cast::raw($data, 'risk_profile'),
        );
    }
}
