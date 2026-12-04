<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Application;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Extension;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\ScheduledEnding;
use Bitgen\Sdk\Model\UserOrganization;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * The extensions of the BITGEN store, and the ones an organization installed (`$client->extension`). Reading takes
 * an API key; asking for an extension and changing its course need a session, and refuse a key before any request.
 *
 * These calls cost money: a paid extension asked for is invoiced, and taking one up again may invoice a new period.
 */
class ExtensionResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The catalogue — the disabled extensions are listed too
     *
     * @return Page<Extension>
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function list(): Page
    {
        return Page::fromArray(Cast::answer($this->http->get('/applications/extensions')), Extension::fromArray(...));
    }

    /**
     * One extension of the catalogue, by uuid or by model
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Extension $extension): Extension
    {
        $path = '/applications/extensions/' . Path::segment(self::uuid($extension), 'extension');

        return Extension::fromArray(Cast::answer($this->http->get($path)));
    }

    /**
     * The extensions an organization installed — the scope of the client when none is given
     *
     * @return Page<Application>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function installed(string|Organization|OrganizationListItem|UserOrganization|null $organization = null): Page
    {
        $path = '/applications/' . $this->organization($organization) . '/apps';

        return Page::fromArray(Cast::answer($this->http->get($path)), Application::fromArray(...));
    }

    /**
     * Asks for an extension: a free one is active at once, a paid one waits in `PENDING` for its invoice to be paid
     * and BITGEN to validate it. Answers the uuid of the installed application. Needs a session.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function request(string|Extension $extension, string|Organization|OrganizationListItem|UserOrganization|null $organization = null): Created
    {
        $this->http->requireSession('$client->extension->request()');
        $body = ['extension' => self::uuid($extension)];

        return Created::fromArray(Cast::answer($this->http->post('/applications/' . $this->organization($organization) . '/extension', $body)));
    }

    /**
     * Takes an application up again, or withdraws a pause or a cancellation still to come. Answers the state after
     * taking it up — `ENABLED`, or `PENDING` while a new period awaits payment — and `null` when a scheduled end
     * was withdrawn. Needs a session.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function activate(string|Application $application): ?string
    {
        $this->http->requireSession('$client->extension->activate()');

        return Cast::nullableString(Cast::asObject($this->http->patch($this->path($application) . '/activate')), 'state');
    }

    /**
     * Pauses an application: at the end of the period paid when one runs (answered), at once otherwise (`null`).
     * Needs a session.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function suspend(string|Application $application): ?ScheduledEnding
    {
        $this->http->requireSession('$client->extension->suspend()');

        return self::ending($this->http->patch($this->path($application) . '/suspend'));
    }

    /**
     * Cancels an application: at the end of the period paid when one runs (answered), at once otherwise (`null`).
     * Needs a session.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function cancel(string|Application $application): ?ScheduledEnding
    {
        $this->http->requireSession('$client->extension->cancel()');

        return self::ending($this->http->patch($this->path($application) . '/cancel'));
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

    /** @throws InvalidArgumentException */
    private function path(string|Application $application): string
    {
        return '/applications/extensions/' . Path::segment(is_string($application) ? $application : $application->uuid, 'application');
    }

    /** @throws InvalidArgumentException */
    private static function uuid(string|Extension $extension): string
    {
        $uuid = is_string($extension) ? $extension : $extension->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('extension must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return $uuid;
    }

    /** The API answers an empty list when the end applied at once */
    private static function ending(mixed $answer): ?ScheduledEnding
    {
        return $answer === [] ? null : ScheduledEnding::fromArray(Cast::answer($answer));
    }
}
