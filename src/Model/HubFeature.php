<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** A feature of the plan of a hub: what it is, and its value — a quota, a rate, a yes or no */
final readonly class HubFeature
{
    /**
     * @param array<string, string> $label       `['fr' => …, 'en' => …]`
     * @param array<string, string> $description `['fr' => …, 'en' => …]`
     * @param mixed                 $data        a number, true or false, or a text such as `'30+'` — the value of the plan, or of the
     *                                           feature when the plan does not override it
     */
    public function __construct(
        public array $label,
        public array $description,
        public mixed $data,
        public bool $isHidden,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Localized::of($data['label'] ?? null),
            Localized::of($data['description'] ?? null),
            self::value($data['data'] ?? null),
            Cast::bool($data, 'isHidden'),
        );
    }

    /**
     * The plan of the hub overrides a feature with the value itself; otherwise the API answers the feature as stored,
     * the JSON of `{ type, value }` as a string — its `value` taken here
     */
    private static function value(mixed $data): mixed
    {
        if (!is_string($data)) {
            return $data;
        }
        $decoded = json_decode($data, true);

        return is_array($decoded) && !array_is_list($decoded) && array_key_exists('value', $decoded) ? $decoded['value'] : $data;
    }
}
