<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What `RuleResource::import()` answers: the import is queued, the rules come later */
final readonly class RuleImport
{
    /** @param list<string> $jobs the identifiers of the extraction tasks, one per file: no call reads them */
    public function __construct(
        /** `queued` */
        public string $status,
        /** The number of files queued — not of rules */
        public int $count,
        public array $jobs,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'status'), Cast::int($data, 'count'), Cast::strings($data, 'jobs'));
    }
}
