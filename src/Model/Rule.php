<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * A compliance rule of the organization (`RuleResource`): a piece of regulatory knowledge the analysis of the
 * operations of the customers reads. Timestamps are epoch seconds.
 */
final readonly class Rule
{
    /**
     * @param list<string> $kindAffinity the kinds of operations the rule applies to, uppercase — the analysis looks
     *                                   today for `KYC`, `KYB`, `AML`, `KYT`, `TX`, `MICA`; empty: every kind
     */
    public function __construct(
        public string $uuid,
        public int $updatedAt,
        public int $createdAt,
        /** One of `RuleState::VALUES` — `PENDING` while an import extracts the rule: its label is the name of the file, its content empty */
        public string $state,
        /** The organization the rule belongs to */
        public ?RuleOrganization $organization,
        /** Never set on a rule of the organization */
        public ?OrganizationHub $hub,
        /** At most 150 characters */
        public string $label,
        public string $content,
        /** The heavier rules are read first by the analysis, and listed first */
        public int $weight,
        /** Offered to every analysis of the organization, not only to those it matches by meaning */
        public bool $pinned,
        public array $kindAffinity,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $organization = Cast::nullableObject($data, 'organization');
        $hub = Cast::nullableObject($data, 'hub');

        return new self(
            Cast::string($data, 'uuid'),
            Cast::int($data, 'updatedAt'),
            Cast::int($data, 'createdAt'),
            Cast::string($data, 'state'),
            $organization === null ? null : RuleOrganization::fromArray($organization),
            $hub === null ? null : OrganizationHub::fromArray($hub),
            Cast::string($data, 'label'),
            Cast::string($data, 'content'),
            Cast::int($data, 'weight'),
            Cast::bool($data, 'pinned'),
            Cast::strings($data, 'kindAffinity'),
        );
    }
}
