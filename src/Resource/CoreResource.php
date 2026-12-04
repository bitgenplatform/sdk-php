<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Asset;
use Bitgen\Sdk\Model\AssetRef;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Core;
use Bitgen\Sdk\Model\CoreSetting;
use Bitgen\Sdk\Model\CoreState;
use Bitgen\Sdk\Model\CoreType;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\UserOrganization;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\AssetId;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * The connectors of the platform, and the ones an organization uses (`$client->core`). `list()` and `get()` read
 * the catalogue; `config()` reads the configuration of an organization, `configure()` changes it — with a session only.
 */
class CoreResource
{
    /** The value a configuration reads in place of a secret, and that keeps it as it is when sent back */
    private const MASK = '***';

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The connectors matching the filters — not paginated: `count` is everything that matches
     *
     * @param string|null                $type  `IDENTITY`, `AML`, `TRADING`, `CUSTODY`, `STAKING` or `RAMP` — a `CoreType` constant
     * @param string|Asset|AssetRef|null $asset only the connectors attached to this asset (the `STAKING` ones): uuid, ISO code or model
     * @param string|null                $state `ENABLED` or `DISABLED` — a `CoreState` constant
     *
     * @return Page<Core>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?string $type = null, string|Asset|AssetRef|null $asset = null, ?string $state = null): Page
    {
        $query = [
            'type' => $type === null ? null : Enum::ensure($type, CoreType::VALUES, 'type'),
            'asset' => $asset === null ? null : AssetId::resolve($asset),
            'state' => $state === null ? null : Enum::ensure($state, CoreState::VALUES, 'state'),
        ];

        return Page::fromArray(Cast::answer($this->http->get('/applications/core', $query)), Core::fromArray(...));
    }

    /**
     * One connector, by uuid or by model
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Core $core): Core
    {
        return Core::fromArray(Cast::answer($this->http->get('/applications/core/' . Path::segment($core instanceof Core ? $core->uuid : $core, 'core'))));
    }

    /**
     * The connectors an organization uses, by type (`CoreType`), the secrets read as `***` — the scope of the
     * client when none is given. An organization that never configured anything answers `[]`.
     *
     * @return array<string, CoreSetting>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function config(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): array
    {
        $settings = [];
        foreach (Cast::asObject($this->http->get('/applications/' . $this->organization($organization) . '/core')) as $type => $setting) {
            $settings[$type] = CoreSetting::fromArray(Cast::asObject($setting));
        }

        return $settings;
    }

    /**
     * Changes the connectors of an organization, type by type — the types left out are kept, `enabled: false` takes
     * one off. Changing a provider emails a DORA report to the owner of the organization, and every call uses the
     * new one at once. The `password` values sent never appear in an error. Needs a session.
     *
     * @param array<string, array<string, mixed>> $settings by `CoreType`: `['CUSTODY' => ['enabled' => true, 'provider' => 'fireblocks', 'config' => [['name' => 'apiKey', 'data' => ['type' => 'password', 'value' => '***']], …]]]`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function configure(array $settings, string|Organization|OrganizationListItem|UserOrganization|null $organization = null): void
    {
        $this->http->requireSession('$client->core->configure()');
        if (!self::isKeyed($settings)) {
            throw new InvalidArgumentException('$settings must be keyed by connector type');
        }
        $this->http->put('/applications/' . $this->organization($organization) . '/core', $settings, self::secretsOf(self::asSent($settings)));
    }

    /**
     * The settings as they travel: objects — the models of the SDK among them — read as the JSON they are sent as, so
     * that their secrets are found too
     *
     * @param array<string, array<string, mixed>> $settings
     *
     * @return array<mixed>
     */
    private static function asSent(array $settings): array
    {
        $decoded = json_decode(json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Keyed by name — empty included, sent as `{}`
     *
     * @param array<mixed> $value
     */
    private static function isKeyed(array $value): bool
    {
        return $value === [] || !array_is_list($value);
    }

    /** @throws InvalidArgumentException */
    private function organization(string|Organization|OrganizationListItem|UserOrganization|null $organization): string
    {
        return Path::segment(match (true) {
            $organization === null => $this->http->scope(),
            is_string($organization) => $organization,
            default => $organization->uuid,
        }, 'organization');
    }

    /**
     * The values of the `password` fields sent, so that no error ever carries them back — the fields in a list, as the
     * catalogue gives them, or by name, which the API reads too
     *
     * @param array<mixed> $settings
     *
     * @return list<string>
     */
    private static function secretsOf(array $settings): array
    {
        $secrets = [];
        foreach ($settings as $setting) {
            $fields = is_array($setting) && is_array($setting['config'] ?? null) ? $setting['config'] : [];
            foreach ($fields as $field) {
                $data = is_array($field) && is_array($field['data'] ?? null) ? $field['data'] : [];
                $value = $data['value'] ?? null;
                if (($data['type'] ?? null) === 'password' && is_string($value) && $value !== '' && $value !== self::MASK) {
                    $secrets[] = $value;
                }
            }
        }

        return $secrets;
    }
}
