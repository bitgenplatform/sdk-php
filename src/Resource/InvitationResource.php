<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Collaboration;
use Bitgen\Sdk\Model\CollaborationLink;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\InvitationAction;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\UserId;
use InvalidArgumentException;

/**
 * Invitations received and sent (`$client->invitation`). One is opened when an organization attaches an
 * account that **already exists**: the link waits, BITGEN emails the person, and they accept or decline. An
 * account created from scratch has no invitation — it joins the organization by activating itself.
 *
 * These methods take the **link**, not the invitation: the `collaboration` of an organization of
 * `$client->account->get()`, or a `CollaborationState::WAIT` link of `$client->collaborator->list()`.
 */
class InvitationResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Accepts one's own invitation: the link becomes active, **the invitation is destroyed**, and whoever is
     * responsible for the person is emailed. Needs a session: an API key never answers an invitation.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function accept(string|Collaboration|CollaborationLink $collaboration): void
    {
        $this->http->requireSession('$client->invitation->accept()');
        $this->http->patch($this->path($collaboration), ['action' => InvitationAction::ACCEPT]);
    }

    /**
     * Declines one's own invitation: the link is revoked, the invitation destroyed, and nobody is emailed.
     * Needs a session, like accepting.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function decline(string|Collaboration|CollaborationLink $collaboration): void
    {
        $this->http->requireSession('$client->invitation->decline()');
        $this->http->patch($this->path($collaboration), ['action' => InvitationAction::DECLINE]);
    }

    /**
     * Emails the invitation again to the person invited — open to whoever is responsible for the link and to
     * the compliance of the organization
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function resend(string|Collaboration|CollaborationLink $collaboration): void
    {
        $this->http->post($this->path($collaboration) . '/resend');
    }

    /**
     * Emails the **activation** link again, for an account the organization created and that never activated —
     * the other half of the subject, for the accounts born without an invitation
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function resendActivation(string|Created|Customer|Account|UserSummary|OrderUser $user): Created
    {
        $path = '/customer/' . Path::segment(UserId::resolve($user), 'user') . '/resend-activation';

        return Created::fromArray(Cast::answer($this->http->patch($path)));
    }

    /** @throws InvalidArgumentException */
    private function path(string|Collaboration|CollaborationLink $collaboration): string
    {
        $value = is_string($collaboration) ? $collaboration : $collaboration->uuid;

        return '/invitation/' . Path::segment($value, 'collaboration');
    }
}
