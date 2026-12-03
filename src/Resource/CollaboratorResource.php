<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Collaboration;
use Bitgen\Sdk\Model\CollaborationLink;
use Bitgen\Sdk\Model\CollaborationRole;
use Bitgen\Sdk\Model\Collaborator;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\Person;
use Bitgen\Sdk\Model\UserOrganization;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * The people of an organization and the roles they hold (`$client->collaborator`). A **collaboration** is the
 * link between a person and an organization: it carries roles, someone responsible for them, a state, and
 * sometimes the invitation that opened it. `list()` and `accounts()` answer the people with their links, the
 * other methods work on one link at a time; a link in `CollaborationState::WAIT` is an invitation under way,
 * and `$client->invitation` is what answers it.
 */
class CollaboratorResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The collaborators reachable: the people who hold a role above the plain customer one. A signed-in person
     * reads every organization they administer at once; `$strict` bounds the answer to the scope of the client,
     * and to what the caller may see in it.
     *
     * @param string|null $manager only the people this collaborator is responsible for (uuid)
     *
     * @return Page<Collaborator>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null, ?bool $strict = null, ?string $manager = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/user', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed, 'strict' => $strict, 'manager' => $manager])),
            Collaborator::fromArray(...),
        );
    }

    /**
     * Every person reachable, the customers of the organization included — same parameters as `list()`
     *
     * @param string|null $manager only the people this collaborator is responsible for (uuid)
     *
     * @return Page<Person>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function accounts(?int $offset = null, ?int $limit = null, ?bool $includeClosed = null, ?bool $strict = null, ?string $manager = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/accounts', ['offset' => $offset, 'limit' => $limit, 'includeClosed' => $includeClosed, 'strict' => $strict, 'manager' => $manager])),
            Person::fromArray(...),
        );
    }

    /**
     * The **active** links of one organization — neither the ones awaiting an answer, nor the revoked ones
     *
     * @return Page<Collaboration>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function collaborations(string|Organization|OrganizationListItem|UserOrganization $organization, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/organization/' . self::organization($organization) . '/collaborations', ['offset' => $offset, 'limit' => $limit])),
            Collaboration::fromArray(...),
        );
    }

    /**
     * One link, by uuid or by model. The rights are judged on the organization **of the link**, which the
     * organization given is not compared to.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        string|Collaboration|CollaborationLink $collaboration,
    ): Collaboration {
        $path = '/organization/' . self::organization($organization) . '/collaborations/' . self::collaboration($collaboration);

        return Collaboration::fromArray(Cast::answer($this->http->get($path)));
    }

    /**
     * Attaches a person to an organization. **The link is active at once, with nothing to accept**:
     * invitations are opened by the creation of a customer on an account that already exists. On a link that
     * already exists, exactly one role is accepted, and it is added to those in place.
     *
     * @param string       $collaborator who is attached: their uuid, or their email
     * @param list<string> $roles        roles of the link — see `CollaborationRole`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function add(string|Organization|OrganizationListItem|UserOrganization $organization, string $collaborator, array $roles): Created
    {
        $body = ['collaborator' => $collaborator, 'roles' => self::roles($roles)];

        return Created::fromArray(Cast::answer($this->http->post('/organization/' . self::organization($organization) . '/collaborations', $body)));
    }

    /**
     * Adds a role and names who is responsible, on a link that already exists — and brings back to life a link
     * that was revoked. At least one of `$role` and `$manager` is needed.
     *
     * @param string      $collaborator the person whose link is changed
     * @param string|null $role         a role to add to those in place — see `CollaborationRole`
     * @param string|null $manager      who becomes responsible for them (uuid)
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function assign(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        string $collaborator,
        ?string $role = null,
        ?string $manager = null,
    ): Created {
        $body = self::compact([
            'collaborator' => $collaborator,
            'role' => $role === null ? null : Enum::ensure($role, CollaborationRole::VALUES, 'role'),
            'manager' => $manager,
        ]);
        $path = '/organization/' . self::organization($organization) . '/collaborations/assign';

        return Created::fromArray(Cast::answer($this->http->post($path, $body)));
    }

    /**
     * Replaces the roles of a link, and who is responsible for it. At least one of the two is needed.
     *
     * @param list<string>|null $roles   replaces the roles of the link — see `CollaborationRole`
     * @param string|null       $manager who becomes responsible — `none` detaches whoever was
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function update(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        string|Collaboration|CollaborationLink $collaboration,
        ?array $roles = null,
        ?string $manager = null,
    ): void {
        $body = self::compact(['roles' => $roles === null ? null : self::roles($roles), 'manager' => $manager]);
        $path = '/organization/' . self::organization($organization) . '/collaborations/' . self::collaboration($collaboration);
        $this->http->put($path, $body);
    }

    /**
     * Revokes a link. When the person was responsible for others, `$rebalanceTo` names who takes over.
     *
     * @param string|null $rebalanceTo who takes over the people this collaborator was responsible for (uuid)
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function remove(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        string|Collaboration|CollaborationLink $collaboration,
        ?string $rebalanceTo = null,
    ): void {
        $path = '/organization/' . self::organization($organization) . '/collaborations/' . self::collaboration($collaboration);
        $this->http->delete($path, self::compact(['rebalanceTo' => $rebalanceTo]));
    }

    /**
     * Takes one role off the link. A role the link does not carry changes nothing, and **taking the last one
     * revokes the link**.
     *
     * @param string $role one of `CollaborationRole::VALUES`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function removeRole(
        string|Organization|OrganizationListItem|UserOrganization $organization,
        string|Collaboration|CollaborationLink $collaboration,
        string $role,
    ): void {
        $path = '/organization/' . self::organization($organization) . '/collaborations/' . self::collaboration($collaboration)
            . '/roles/' . Path::segment(Enum::ensure($role, CollaborationRole::VALUES, 'role'), 'role');
        $this->http->delete($path);
    }

    /** @throws InvalidArgumentException */
    private static function organization(string|Organization|OrganizationListItem|UserOrganization $organization): string
    {
        return Path::segment(is_string($organization) ? $organization : $organization->uuid, 'organization');
    }

    /** @throws InvalidArgumentException */
    private static function collaboration(string|Collaboration|CollaborationLink $collaboration): string
    {
        return Path::segment(is_string($collaboration) ? $collaboration : $collaboration->uuid, 'collaboration');
    }

    /**
     * Every role given is one of the platform's, refused before any request otherwise
     *
     * @param list<string> $roles
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    private static function roles(array $roles): array
    {
        return array_map(static fn (string $role): string => Enum::ensure($role, CollaborationRole::VALUES, 'role'), $roles);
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
}
