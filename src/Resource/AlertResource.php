<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Alert;
use Bitgen\Sdk\Model\AlertInspection;
use Bitgen\Sdk\Model\AlertSeverity;
use Bitgen\Sdk\Model\AlertState;
use Bitgen\Sdk\Model\AlertType;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\TransactionAlert;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use Bitgen\Sdk\Support\UserId;
use InvalidArgumentException;

/**
 * `/alert` — the compliance alerts of the organization (`$client->alert`). Listing takes an API key or a session;
 * inspecting and acting on an alert take the session of its compliance — with real effects: an alert closed
 * unblocks the customer, an escalation or a request emails, a report files a declaration.
 */
class AlertResource
{
    private const TRACFIN_REF_LENGTH = 100;

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The alerts of the organization of the scope, newest first, filtered; bots are left out. `$status`
     * `AlertState::OPEN` answers every active alert.
     *
     * @return Page<Alert>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(
        ?string $status = null,
        ?string $severity = null,
        ?string $type = null,
        string|Created|Customer|Account|UserSummary|OrderUser|null $user = null,
        ?int $offset = null,
        ?int $limit = null,
    ): Page {
        $query = [
            'status' => $status === null ? null : Enum::ensure($status, AlertState::VALUES, 'status'),
            'severity' => $severity === null ? null : Enum::ensure($severity, AlertSeverity::VALUES, 'severity'),
            'type' => $type === null ? null : Enum::ensure($type, AlertType::VALUES, 'type'),
            'user' => $user === null ? null : UserId::resolve($user),
            'offset' => $offset,
            'limit' => $limit,
        ];

        return Page::fromArray(Cast::answer($this->http->get('/alert', $query)), Alert::fromArray(...));
    }

    /**
     * The alert, the customer and the context — for the compliance, with a session
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function inspect(string|Alert|TransactionAlert $alert): AlertInspection
    {
        $this->http->requireSession('$client->alert->inspect()');

        return AlertInspection::fromArray(Cast::answer($this->http->get($this->path($alert) . '/inspect')));
    }

    /**
     * Closes an active alert (`RESOLVED`): the customer is unblocked
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function proceed(string|Alert|TransactionAlert $alert, ?string $reason = null): void
    {
        $this->act('proceed', $alert, $reason);
    }

    /**
     * Dismisses an alert still `OPEN` (`DISMISSED`): the customer is unblocked
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function ignore(string|Alert|TransactionAlert $alert, ?string $reason = null): void
    {
        $this->act('ignore', $alert, $reason);
    }

    /**
     * Hands the alert to a compliance administrator of the hierarchy, or to the owner — who is emailed
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function escalate(string|Alert|TransactionAlert $alert, ?string $reason = null): void
    {
        $this->act('escalate', $alert, $reason);
    }

    /**
     * Asks the hierarchy — compliance administrator, administrator, or the owner — for its opinion, by email
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function request(string|Alert|TransactionAlert $alert, ?string $reason = null): void
    {
        $this->act('request', $alert, $reason);
    }

    /**
     * Files a declaration to TRACFIN (`DECLARATED`): its document is produced and emailed to the person
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function report(string|Alert|TransactionAlert $alert, ?string $reason = null): void
    {
        $this->act('report', $alert, $reason);
    }

    /**
     * Records the reference TRACFIN gave the declaration of the alert (`CONFIRMED`)
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client has no session — nothing was sent
     */
    public function confirmDeclaration(string|Alert|TransactionAlert $alert, string $tracfinRef): void
    {
        $this->http->requireSession('$client->alert->confirmDeclaration()');
        if (Text::isBlank($tracfinRef) || mb_strlen($tracfinRef, 'UTF-8') > self::TRACFIN_REF_LENGTH) {
            throw new InvalidArgumentException(sprintf('tracfinRef must be a non-empty string of at most %d characters', self::TRACFIN_REF_LENGTH));
        }
        $this->http->patch($this->path($alert) . '/declaration', ['tracfinRef' => $tracfinRef]);
    }

    private function act(string $action, string|Alert|TransactionAlert $alert, ?string $reason): void
    {
        $this->http->requireSession('$client->alert->' . $action . '()');
        $this->http->patch($this->path($alert), $reason === null ? ['action' => $action] : ['action' => $action, 'reason' => $reason]);
    }

    private function path(string|Alert|TransactionAlert $alert): string
    {
        $uuid = is_string($alert) ? $alert : $alert->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('alert must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return '/alert/' . Path::segment($uuid, 'alert');
    }
}
