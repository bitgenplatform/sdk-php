<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/** What the organization lets its customers do and receive, under `global` of its configuration */
final readonly class OrganizationConfigGlobal
{
    /**
     * @param array<string, bool>  $users_notifications the emails sent to the customers, by `CustomerNotification` — true
     *                                                  for the ones the API reads as on: `true`, `1`, `"1"`, `"true"`,
     *                                                  `"on"`, `"yes"`
     * @param array<string, mixed> $apps_access         which BITGEN applications the organization shows: kept for the
     *                                                  BITGEN interface, the API does not read it
     */
    public function __construct(
        /** The domain of the interface of the organization, or null */
        public ?string $domain,
        /** Whether the customers may move funds themselves — read as the API reads it: on for `true`, `1`, `"1"`, `"true"`, `"on"`, `"yes"`, off otherwise */
        public bool $user_can_actions,
        public array $users_notifications,
        public array $apps_access,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $notifications = [];
        foreach (Cast::object($data, 'users_notifications') as $name => $value) {
            $notifications[$name] = self::isOn($value);
        }

        return new self(
            Cast::nullableString($data, 'domain'),
            self::isOn($data['user_can_actions'] ?? null),
            $notifications,
            Cast::object($data, 'apps_access'),
        );
    }

    /** A switch of the configuration as the API reads it: a boolean filter — `true`, `1`, and `1`, `true`, `on`, `yes` as text */
    private static function isOn(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
