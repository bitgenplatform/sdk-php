<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\CollaborationMatch;
use Bitgen\Sdk\Model\CustomerMatch;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationHubBrief;
use Bitgen\Sdk\Model\Person;
use Bitgen\Sdk\Model\SearchMatch;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * Finds people, hubs and organizations from a few characters typed (`$client->search`). Each domain answers
 * twice: suggestions (`SearchMatch`, a uuid and the text that names it), and the same search in detail. A
 * search of a single character answers an empty list; at most five matches come per criterion, in no set order.
 *
 * Only the organization searches and `collaboratorsDetailed()` take an API key: the other methods need a
 * session, and refuse a key before any request.
 */
class SearchResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Customers whose email holds the text
     *
     * @return list<SearchMatch>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function customers(string $query): array
    {
        $this->http->requireSession('$client->search->customers()');

        return $this->matches('/bff/search/customer', $query);
    }

    /**
     * Customers whose email or uuid holds the text, read in full
     *
     * @return list<CustomerMatch>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function customersDetailed(string $query): array
    {
        $this->http->requireSession('$client->search->customersDetailed()');

        return array_map(CustomerMatch::fromArray(...), $this->items('/bff/search/customer/grid', $query));
    }

    /**
     * Collaborators whose email holds the text — one suggestion per person
     *
     * @return list<SearchMatch>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function collaborators(string $query): array
    {
        $this->http->requireSession('$client->search->collaborators()');

        return $this->matches('/bff/search/collaborator', $query);
    }

    /**
     * The active links of the people whose email or uuid holds the text — one match per link, with an API key too
     *
     * @return list<CollaborationMatch>
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function collaboratorsDetailed(string $query): array
    {
        return array_map(CollaborationMatch::fromArray(...), $this->items('/bff/search/collaborator/grid', $query));
    }

    /**
     * Every person whose email holds the text, customers and collaborators alike
     *
     * @return list<SearchMatch>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function accounts(string $query): array
    {
        $this->http->requireSession('$client->search->accounts()');

        return $this->matches('/bff/search/accounts', $query);
    }

    /**
     * Every person whose email or uuid holds the text, read in full with the links they hold
     *
     * @return list<Person>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function accountsDetailed(string $query): array
    {
        $this->http->requireSession('$client->search->accountsDetailed()');

        return array_map(Person::fromArray(...), $this->items('/bff/search/accounts/grid', $query));
    }

    /**
     * The hubs of the caller whose name holds the text
     *
     * @return list<SearchMatch>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function hubs(string $query): array
    {
        $this->http->requireSession('$client->search->hubs()');

        return $this->matches('/bff/search/hub', $query);
    }

    /**
     * The hubs of the caller whose name or uuid holds the text, read in full
     *
     * @return list<OrganizationHubBrief>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException the client carries an API key — nothing was sent
     */
    public function hubsDetailed(string $query): array
    {
        $this->http->requireSession('$client->search->hubsDetailed()');

        return array_map(OrganizationHubBrief::fromArray(...), $this->items('/bff/search/hub/grid', $query));
    }

    /**
     * The organizations of the caller whose name holds the text — with an API key, its own organization only
     *
     * @return list<SearchMatch>
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function organizations(string $query): array
    {
        return $this->matches('/bff/search/organization', $query);
    }

    /**
     * The organizations of the caller whose name, uuid, registration number or VAT number holds the text, read in full
     *
     * @return list<Organization>
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function organizationsDetailed(string $query): array
    {
        return array_map(Organization::fromArray(...), $this->items('/bff/search/organization/grid', $query));
    }

    /**
     * The customer whose uuid — or, with `$by = 'login'`, whose email — is the value given; `null` when none is
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function findCustomer(string $value, string $by = 'uuid'): ?SearchMatch
    {
        $this->http->requireSession('$client->search->findCustomer()');

        return $this->find('customer', $value, $by);
    }

    /**
     * The collaborator whose uuid — or, with `$by = 'login'`, whose email — is the value given; `null` when none is
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function findCollaborator(string $value, string $by = 'uuid'): ?SearchMatch
    {
        $this->http->requireSession('$client->search->findCollaborator()');

        return $this->find('collaborator', $value, $by);
    }

    /**
     * The hub of the caller whose uuid — or, with `$by = 'name'`, whose name — is the value given; `null` when none is
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function findHub(string $value, string $by = 'uuid'): ?SearchMatch
    {
        $this->http->requireSession('$client->search->findHub()');

        return $this->find('hub', $value, $by);
    }

    /**
     * The organization of the caller whose uuid, name, registration number or VAT number is the value given —
     * `$by` is one of `uuid`, `name`, `registrationNumber`, `vat`; `null` when none is
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function findOrganization(string $value, string $by = 'uuid'): ?SearchMatch
    {
        return $this->find('organization', $value, $by);
    }

    /**
     * @return list<SearchMatch>
     *
     * @throws BitgenException
     */
    private function matches(string $path, string $query): array
    {
        return array_map(SearchMatch::fromArray(...), $this->items($path, $query));
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws BitgenException
     */
    private function items(string $path, string $query): array
    {
        return Cast::answerList($this->http->get($path, ['search' => $query]));
    }

    /**
     * The API answers an empty list, not an object, when nothing is found
     *
     * @throws BitgenException
     * @throws InvalidArgumentException
     */
    private function find(string $domain, string $value, string $by): ?SearchMatch
    {
        $path = '/bff/loadby/' . $domain . '/' . Path::segment($value, 'value') . '/' . Path::segment($by, 'by');
        $answer = $this->http->get($path);

        return $answer === [] ? null : SearchMatch::fromArray(Cast::answer($answer));
    }
}
