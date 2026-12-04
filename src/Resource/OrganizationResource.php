<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationConfig;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\OrganizationMode;
use Bitgen\Sdk\Model\UserOrganization;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * The organizations of the caller (`$client->organization`). A signed-in person works in every organization
 * they collaborate in and reads them all here; a client built on an API key knows only its own, the one its
 * scope names. The organization a call acts on is **the one given**, not the scope: pass it, or leave it out
 * to act on the scope.
 */
class OrganizationResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The organizations of the caller — the closed ones with `$includeClosed`
     *
     * @return Page<OrganizationListItem>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/organization', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed])),
            OrganizationListItem::fromArray(...),
        );
    }

    /**
     * One organization, by uuid or by model — the scope of the client when nothing is given
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): Organization
    {
        return Organization::fromArray(Cast::answer($this->http->get('/organization/' . $this->organization($organization))));
    }

    /**
     * Changes an organization. Everything is optional, and a field left out keeps its value; `$owner` **hands
     * the ownership over** to someone else, which may take a seat in the plan of the organization.
     *
     * @param string|null $mode    one of `OrganizationMode::VALUES`
     * @param string|null $address rewrites the address of the organization
     * @param array{canMandate?: bool, openApi?: bool}|null $options options BITGEN knows — the others are dropped
     * @param string|null $hub     attaches the organization to that hub
     * @param string|null $owner   who receives its ownership
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function update(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        ?string $name = null,
        ?string $registrationNumber = null,
        ?string $vat = null,
        ?string $mode = null,
        ?string $address = null,
        ?array $options = null,
        ?string $hub = null,
        ?string $owner = null,
    ): void {
        $body = self::compact([
            'name' => $name,
            'registrationNumber' => $registrationNumber,
            'vat' => $vat,
            'mode' => $mode === null ? null : Enum::ensure($mode, OrganizationMode::VALUES, 'mode'),
            'address' => $address,
            'options' => $options,
            'hub' => $hub,
            'owner' => $owner,
        ]);
        $this->http->put('/organization/' . $this->organization($organization), $body);
    }

    /**
     * Closes an organization, **revokes every API key it had** and detaches it from its hub. Refused while a
     * collaborator is still attached: take them off first.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function close(string|Organization|OrganizationListItem|UserOrganization $organization): void
    {
        $this->http->delete('/organization/' . $this->organization($organization));
    }

    /**
     * The configuration of an organization: what its customers may do and receive, and its look — the scope of the
     * client when nothing is given. Needs a session.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function config(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): OrganizationConfig
    {
        $this->http->requireSession('$client->organization->config()');

        return OrganizationConfig::fromArray(Cast::answer($this->http->get('/config/' . $this->organization($organization))));
    }

    /**
     * Changes the configuration of an organization: what is sent is merged into it, key by key, and what is left
     * out is kept. It applies to the customers at once. Needs a session.
     *
     * @param array<mixed> $settings keyed by name: `['global' => ['user_can_actions' => true, 'users_notifications' => [CustomerNotification::BANK_CREDITED => true]], 'interface' => ['color' => '#1A1145']]`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function configure(array $settings, string|Organization|OrganizationListItem|UserOrganization|null $organization = null): void
    {
        $this->http->requireSession('$client->organization->configure()');
        self::checkSettings($settings);
        $this->http->patch('/config/' . $this->organization($organization), $settings);
    }

    /** @throws InvalidArgumentException */
    private function organization(string|Organization|OrganizationListItem|UserOrganization|null $organization): string
    {
        $value = match (true) {
            $organization === null => $this->http->scope(),
            is_string($organization) => $organization,
            default => $organization->uuid,
        };

        return Path::segment($value, 'organization');
    }

    /**
     * The entries that were given: a null value — or an empty array — is not sent
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function compact(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * The known keys keep their shape: the API merges what it receives into the configuration as it is, so a
     * `global` sent as a string would wipe out every setting under it
     *
     * @param array<mixed> $settings
     *
     * @throws InvalidArgumentException
     */
    private static function checkSettings(array $settings): void
    {
        if (!self::isKeyed($settings)) {
            throw new InvalidArgumentException('settings must be an array keyed by name: [\'global\' => …, \'interface\' => …]');
        }
        foreach (['global' => ['domain'], 'interface' => ['logo', 'color', 'textColor']] as $branch => $texts) {
            if (!array_key_exists($branch, $settings)) {
                continue;
            }
            $value = $settings[$branch];
            if (!is_array($value) || !self::isKeyed($value)) {
                throw new InvalidArgumentException(sprintf('settings.%s must be an array keyed by name', $branch));
            }
            foreach ($texts as $key) {
                if (isset($value[$key]) && !is_string($value[$key])) {
                    throw new InvalidArgumentException(sprintf('settings.%s.%s must be a string or null', $branch, $key));
                }
            }
        }
        if (isset($settings['global']) && is_array($settings['global'])) {
            self::checkGlobal($settings['global']);
        }
    }

    /**
     * @param array<mixed> $global
     *
     * @throws InvalidArgumentException
     */
    private static function checkGlobal(array $global): void
    {
        if (!self::isFlag($global['user_can_actions'] ?? null)) {
            throw new InvalidArgumentException('settings.global.user_can_actions must be true, false or null');
        }
        if (array_key_exists('apps_access', $global) && (!is_array($global['apps_access']) || !self::isKeyed($global['apps_access']))) {
            throw new InvalidArgumentException('settings.global.apps_access must be an array keyed by name');
        }
        if (!array_key_exists('users_notifications', $global)) {
            return;
        }
        $notifications = $global['users_notifications'];
        if (!is_array($notifications) || !self::isKeyed($notifications)) {
            throw new InvalidArgumentException('settings.global.users_notifications must be an array keyed by email');
        }
        foreach ($notifications as $name => $value) {
            if (!self::isFlag($value)) {
                throw new InvalidArgumentException(sprintf('settings.global.users_notifications.%s must be true, false or null', $name));
            }
        }
    }

    /** A switch of the configuration: only `true` turns it on, `false` and `null` keep it off */
    private static function isFlag(mixed $value): bool
    {
        return $value === null || is_bool($value);
    }

    /**
     * An array keyed by name — `[]` too, which changes nothing; a list would land in the configuration as keys
     * `0`, `1`…
     *
     * @param array<mixed> $value
     */
    private static function isKeyed(array $value): bool
    {
        return $value === [] || !array_is_list($value);
    }
}
