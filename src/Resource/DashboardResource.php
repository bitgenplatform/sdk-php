<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\CustomerDashboard;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\OrganizationDashboard;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * The figures of a home screen (`$client->dashboard`): the dashboard of an organization and the one of a customer.
 * Both take an API key or a session.
 */
class DashboardResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The dashboard of the organization of the scope — of the customers the caller sees in it. A signed-in customer
     * — below the employee role — receives their own dashboard instead: a `CustomerDashboard`.
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function organization(): OrganizationDashboard|CustomerDashboard
    {
        $answer = Cast::answer($this->http->get('/crypto/overview'));

        return array_key_exists('accounts', $answer) ? CustomerDashboard::fromArray($answer) : OrganizationDashboard::fromArray($answer);
    }

    /**
     * The dashboard of one customer of the organization
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function customer(string|Created|Customer|Account|UserSummary|OrderUser $user): CustomerDashboard
    {
        $uuid = is_string($user) ? $user : $user->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('user must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return CustomerDashboard::fromArray(Cast::answer($this->http->get('/crypto/overview/' . Path::segment($uuid, 'user'))));
    }
}
