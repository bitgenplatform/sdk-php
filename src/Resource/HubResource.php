<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\HubMember;
use Bitgen\Sdk\Model\HubOrganization;
use Bitgen\Sdk\Model\HubRole;
use Bitgen\Sdk\Model\HubSubscription;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationHubBrief;
use Bitgen\Sdk\Model\OrganizationHubDetails;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\UserOrganization;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use Bitgen\Sdk\Support\UserId;
use InvalidArgumentException;

/**
 * `/hub` — the hubs of the signed-in person (`$client->hub`): a hub gathers organizations, and its administrators hold
 * every right in each of them. Every call needs a session, an API key is refused before any request. Opening and
 * closing a hub is for BITGEN only; an organization joins a hub through `$client->organization->update()`, which checks
 * both sides.
 *
 * @phpstan-import-type UserRef from UserId
 */
class HubResource
{
    private const NAME_LENGTH = 255;

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The hubs the person is a member of — closed ones with `$includeClosed`
     *
     * @return Page<OrganizationHubBrief>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null): Page
    {
        $this->http->requireSession('$client->hub->list()');

        return Page::fromArray(
            Cast::answer($this->http->get('/hub', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed])),
            OrganizationHubBrief::fromArray(...),
        );
    }

    /**
     * One hub, read by one of its administrators
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function get(string|OrganizationHubBrief|OrganizationHubDetails $hub): OrganizationHubBrief
    {
        $this->http->requireSession('$client->hub->get()');

        return OrganizationHubBrief::fromArray(Cast::answer($this->http->get(self::path($hub))));
    }

    /**
     * Renames a hub — an administrator of it
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function update(string|OrganizationHubBrief|OrganizationHubDetails $hub, string $name): void
    {
        $this->http->requireSession('$client->hub->update()');
        if (Text::isBlank($name) || mb_strlen($name, 'UTF-8') > self::NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf('name must be a non-empty string of at most %d characters', self::NAME_LENGTH));
        }
        $this->http->put(self::path($hub), ['name' => $name]);
    }

    /**
     * The active members of a hub, and their roles
     *
     * @return Page<HubMember>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function members(string|OrganizationHubBrief|OrganizationHubDetails $hub, ?int $offset = null, ?int $limit = null): Page
    {
        $this->http->requireSession('$client->hub->members()');

        return Page::fromArray(
            Cast::answer($this->http->get(self::path($hub) . '/memberships', ['offset' => $offset, 'limit' => $limit])),
            HubMember::fromArray(...),
        );
    }

    /**
     * One membership
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function member(string|OrganizationHubBrief|OrganizationHubDetails $hub, string|HubMember $membership): HubMember
    {
        $this->http->requireSession('$client->hub->member()');

        return HubMember::fromArray(Cast::answer($this->http->get(self::membershipPath($hub, $membership))));
    }

    /**
     * Makes a person — by uuid or email — a member of a hub: the owner of the hub only. An administrator holds every
     * right in each organization of the hub; naming an owner is for BITGEN only
     *
     * @param UserRef      $member
     * @param list<string> $roles  `HubRole` values
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function addMember(string|OrganizationHubBrief|OrganizationHubDetails $hub, string|Created|Customer|Account|UserSummary|OrderUser $member, array $roles): Created
    {
        $this->http->requireSession('$client->hub->addMember()');
        $body = ['member' => UserId::resolve($member), 'roles' => self::roles($roles)];

        return Created::fromArray(Cast::answer($this->http->post(self::path($hub) . '/memberships', $body)));
    }

    /**
     * Replaces the roles of a member — the owner of the hub only
     *
     * @param list<string> $roles `HubRole` values
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function updateMember(string|OrganizationHubBrief|OrganizationHubDetails $hub, string|HubMember $membership, array $roles): void
    {
        $this->http->requireSession('$client->hub->updateMember()');
        $body = ['roles' => self::roles($roles)];
        $this->http->put(self::membershipPath($hub, $membership), $body);
    }

    /**
     * Removes a member from a hub — the owner of the hub only; the last owner stays
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function removeMember(string|OrganizationHubBrief|OrganizationHubDetails $hub, string|HubMember $membership): void
    {
        $this->http->requireSession('$client->hub->removeMember()');
        $this->http->delete(self::membershipPath($hub, $membership));
    }

    /**
     * The organizations of a hub — closed ones with `$includeClosed`
     *
     * @return Page<HubOrganization>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function organizations(string|OrganizationHubBrief|OrganizationHubDetails $hub, ?int $offset = null, ?int $limit = null, ?bool $includeClosed = null): Page
    {
        $this->http->requireSession('$client->hub->organizations()');

        return Page::fromArray(
            Cast::answer($this->http->get(self::path($hub) . '/organizations', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed])),
            HubOrganization::fromArray(...),
        );
    }

    /**
     * Takes an organization out of a hub, at once: the administrators of the hub lose their rights on it, and it goes
     * back to its own subscription — without one, what needs a plan answers `426 subscription_required`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function detach(
        string|OrganizationHubBrief|OrganizationHubDetails $hub,
        string|Organization|OrganizationListItem|UserOrganization|HubOrganization $organization,
    ): void {
        $this->http->requireSession('$client->hub->detach()');
        $uuid = is_string($organization) ? $organization : $organization->uuid;
        $this->http->delete(self::path($hub) . '/organizations/' . Path::segment($uuid, 'organization'));
    }

    /**
     * The plan of a hub and its subscription, `label` and `description` decoded into `['fr' => …, 'en' => …]`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function subscription(string|OrganizationHubBrief|OrganizationHubDetails $hub): HubSubscription
    {
        $this->http->requireSession('$client->hub->subscription()');

        return HubSubscription::fromArray(Cast::answer($this->http->get('/subscription/hub/' . self::segment($hub))));
    }

    /** @throws InvalidArgumentException */
    private static function segment(string|OrganizationHubBrief|OrganizationHubDetails $hub): string
    {
        return Path::segment(is_string($hub) ? $hub : $hub->uuid, 'hub');
    }

    /** @throws InvalidArgumentException */
    private static function path(string|OrganizationHubBrief|OrganizationHubDetails $hub): string
    {
        return '/hub/' . self::segment($hub);
    }

    /** @throws InvalidArgumentException */
    private static function membershipPath(string|OrganizationHubBrief|OrganizationHubDetails $hub, string|HubMember $membership): string
    {
        return self::path($hub) . '/memberships/' . Path::segment(is_string($membership) ? $membership : $membership->uuid, 'membership');
    }

    /**
     * A non-empty list of `HubRole` values, each sent once
     *
     * @param array<mixed> $roles
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    private static function roles(array $roles): array
    {
        $unique = [];
        foreach ($roles as $role) {
            if (!is_string($role) || !in_array($role, HubRole::VALUES, true)) {
                $unique = [];
                break;
            }
            $unique[$role] = $role;
        }
        if ($unique === []) {
            throw new InvalidArgumentException('roles must be a non-empty list of ROLE_HUB_ADMIN or ROLE_HUB_OWNER');
        }

        return array_values($unique);
    }
}
