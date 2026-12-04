<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Apikey;
use Bitgen\Sdk\Model\ApikeyDuration;
use Bitgen\Sdk\Model\ApikeyLog;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\CreatedApikey;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * `/organization/{organization}/apikeys` — the keys of the organization and the journal of their calls
 * (`$client->apikeys`). Reading and revoking take an API key or a session, creating a session only.
 * `{organization}` is always the scope.
 */
class ApikeysResource
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
    private const NAME_LENGTH = 255;

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The keys of the organization — the `REVOKED` ones with `$includeRevoked`
     *
     * @return Page<Apikey>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?bool $includeRevoked = null, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/organization/' . $this->organization() . '/apikeys', ['includeRevoked' => $includeRevoked, 'offset' => $offset, 'limit' => $limit])),
            Apikey::fromArray(...),
        );
    }

    /**
     * One key, by uuid or by model
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Apikey $apikey): Apikey
    {
        return Apikey::fromArray(Cast::answer($this->http->get('/organization/' . $this->organization() . '/apikeys/' . self::apikey($apikey))));
    }

    /**
     * The calls made with a key: path, inputs (personal data masked), status, error
     *
     * @return Page<ApikeyLog>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function logs(string|Apikey $apikey, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/organization/' . $this->organization() . '/apikeys/' . self::apikey($apikey) . '/logs', ['offset' => $offset, 'limit' => $limit])),
            ApikeyLog::fromArray(...),
        );
    }

    /**
     * Creates a key, with a session: a name, the permissions it carries — each one the person holds in the
     * organization, never `all` — and how long it is valid, one of `ApikeyDuration::VALUES`. Answers its secret,
     * given this once only.
     *
     * @param list<string> $permissions
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function create(string $name, array $permissions, string $duration): CreatedApikey
    {
        $this->http->requireSession('$client->apikeys->create()');
        if (Text::isBlank($name) || mb_strlen($name, 'UTF-8') > self::NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf('name must be a non-empty string of at most %d characters', self::NAME_LENGTH));
        }
        self::ensurePermissions($permissions);
        Enum::ensure($duration, ApikeyDuration::VALUES, 'duration');

        return CreatedApikey::fromArray(Cast::answer($this->http->post(
            '/organization/' . $this->organization() . '/apikeys',
            ['name' => $name, 'permissions' => $permissions, 'duration' => $duration],
        )));
    }

    /**
     * Revokes a key, by uuid or by model: it is refused from the next call on. A key may revoke itself
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function revoke(string|Apikey $apikey): void
    {
        $this->http->delete('/organization/' . $this->organization() . '/apikeys/' . self::apikey($apikey));
    }

    /** The scope of the key, as the `{organization}` path segment */
    private function organization(): string
    {
        return Path::segment($this->http->scope(), 'scope');
    }

    /**
     * A caller without static analysis may pass anything: a list of non-empty strings only
     *
     * @param array<mixed> $permissions
     */
    private static function ensurePermissions(array $permissions): void
    {
        if ($permissions === [] || !array_is_list($permissions)) {
            throw new InvalidArgumentException('permissions must be a non-empty list of non-empty strings');
        }
        foreach ($permissions as $permission) {
            if (!is_string($permission) || Text::isBlank($permission)) {
                throw new InvalidArgumentException('permissions must be a non-empty list of non-empty strings');
            }
        }
    }

    /** The uuid of a key — never the key itself, which the API would accept and journal in the path */
    private static function apikey(string|Apikey $apikey): string
    {
        $uuid = $apikey instanceof Apikey ? $apikey->uuid : $apikey;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('apikey must be a non-empty uuid, or a model with a non-empty uuid');
        }
        if (preg_match(self::UUID, $uuid) !== 1) {
            throw new InvalidArgumentException('apikey must be the uuid of the key, never its secret');
        }

        return $uuid;
    }
}
