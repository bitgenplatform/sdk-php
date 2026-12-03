<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * The account of the signed-in person: everything `Account` carries, plus the organizations they work in —
 * invitations awaiting an answer included —, the state of their security, and the session in use. Carries a
 * `uuid`: accepted wherever a customer is expected.
 */
final readonly class Me
{
    /**
     * @param list<CustomerBusiness>  $business      the businesses of the person, each with its KYB file
     * @param list<UserOrganization>  $organizations empty when the person works nowhere
     */
    public function __construct(
        public string $uuid,
        public Identity $identity,
        public array $business,
        public array $organizations,
        /** The same fields as `Customer::$account`, with `address` reduced to `{ uuid, address }` */
        public CustomerAccount $account,
        public AccountNotifications $notifications,
        public MeClient $client,
        public CustomerSetup $setup,
        public MeSession $session,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'uuid'),
            Identity::fromArray(Cast::object($data, 'identity')),
            Cast::objects($data, 'business', CustomerBusiness::fromArray(...)),
            Cast::objects($data, 'organizations', UserOrganization::fromArray(...)),
            CustomerAccount::fromArray(Cast::object($data, 'account')),
            AccountNotifications::fromArray(Cast::object($data, 'notifications')),
            MeClient::fromArray(Cast::object($data, 'client')),
            CustomerSetup::fromArray(Cast::object($data, 'setup')),
            MeSession::fromArray(Cast::object($data, 'session')),
        );
    }
}
