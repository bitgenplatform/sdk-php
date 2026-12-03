<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** The plan of a hub and its subscription — `label` and `description` decoded into `['fr' => …, 'en' => …]` */
final readonly class HubSubscription
{
    /**
     * @param array<string, string> $label
     * @param array<string, string> $description
     * @param list<HubFeature>      $features
     */
    public function __construct(
        public array $label,
        public array $description,
        /** Euros before VAT, every `cycle` */
        public float $price,
        /** Euros before VAT, once */
        public float $setupFee,
        /** `monthly`, `yearly`… */
        public string $cycle,
        public array $features,
        public HubEnrollment $enrollment,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Localized::of($data['label'] ?? null),
            Localized::of($data['description'] ?? null),
            Cast::float($data, 'price'),
            Cast::float($data, 'setupFee'),
            Cast::string($data, 'cycle'),
            Cast::objects($data, 'features', HubFeature::fromArray(...)),
            HubEnrollment::fromArray(Cast::object($data, 'enrollment')),
        );
    }
}
