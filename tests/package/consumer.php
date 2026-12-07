<?php

declare(strict_types=1);

/**
 * What an integrator writes — analysed by phpstan against the **installed** package (see the `package` job of the
 * CI), never against `src/`. Nothing here runs: the file exists so that a type the package stops exporting, or a
 * signature it changes, fails the analysis.
 */

use Bitgen\Sdk\BitgenClient;
use Bitgen\Sdk\Env;
use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Model\AlertSeverity;
use Bitgen\Sdk\Model\AlertState;
use Bitgen\Sdk\Model\AlertType;
use Bitgen\Sdk\Model\ApikeyDuration;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Model\Collaboration;
use Bitgen\Sdk\Model\CollaborationRole;
use Bitgen\Sdk\Model\Collaborator;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\HubRole;
use Bitgen\Sdk\Model\CustomerNotification;
use Bitgen\Sdk\Model\OrganizationDashboard;
use Bitgen\Sdk\Model\IdentityDocument;
use Bitgen\Sdk\Model\IdentityMode;
use Bitgen\Sdk\Model\IdentityRenewal;
use Bitgen\Sdk\Model\IdentityStep;
use Bitgen\Sdk\Model\IncomeSource;
use Bitgen\Sdk\Model\Me;
use Bitgen\Sdk\Model\Organization;
use Bitgen\Sdk\Model\OrganizationListItem;
use Bitgen\Sdk\Model\Person;
use Bitgen\Sdk\Model\SearchMatch;
use Bitgen\Sdk\Model\TfaMode;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Version;

require __DIR__ . '/vendor/autoload.php';

function keyed(): BitgenClient
{
    return new BitgenClient(apiKey: 'A_KEY', scope: 'ORGANIZATION_UUID', env: Env::SANDBOX);
}

function signedIn(): BitgenClient
{
    return new BitgenClient(login: 'jean@valjean.fr', password: 'A_PASSWORD', scope: 'ORGANIZATION_UUID');
}

/** A session signs in without a scope, and the application chooses among the organizations of the sign-in */
function chosen(): BitgenClient
{
    $client = new BitgenClient(login: 'jean@valjean.fr', password: 'A_PASSWORD');
    $organizations = $client->auth->login()->organizations ?? [];
    foreach ($organizations as $organization) {
        $client->useScope($organization->uuid);
    }

    return $client;
}

function readsItsOwnAccount(): string
{
    $client = signedIn();
    $me = $client->account->get();
    $version = Version::VERSION;

    return $me->account->email . ' ' . $version . ' ' . count($me->organizations);
}

function walksTheOrganizations(): string
{
    $client = keyed();
    $page = $client->organization->list(limit: 50, includeClosed: true);
    $first = $page->items[0] ?? null;
    $name = $first instanceof OrganizationListItem ? $first->name : 'none';

    $one = $client->organization->get('ORGANIZATION_UUID');

    return $name . ' ' . $one->vat;
}

function walksTheCollaborators(): string
{
    $client = keyed();
    $people = $client->collaborator->accounts(strict: true);
    $links = $client->collaborator->collaborations('ORGANIZATION_UUID');
    $link = $client->collaborator->get('ORGANIZATION_UUID', 'COLLABORATION_UUID');
    $added = $client->collaborator->add('ORGANIZATION_UUID', 'CUSTOMER_UUID', [CollaborationRole::EMPLOYEE]);
    $client->collaborator->removeRole('ORGANIZATION_UUID', $link, CollaborationRole::EMPLOYEE);

    return self_describe($people, $links, $link, $added);
}

/**
 * @param Page<Person>        $people
 * @param Page<Collaboration> $links
 */
function self_describe(Page $people, Page $links, Collaboration $link, Created $added): string
{
    $person = $people->items[0] ?? null;
    $first = $links->items[0] ?? null;
    $collaborator = $first === null ? null : $first->collaborator;

    return implode(' ', [
        $person instanceof Person ? $person->login : 'none',
        $collaborator === null ? 'none' : $collaborator->login,
        $link->state,
        $added->uuid,
        (string) $people->count,
    ]);
}

function answersAnInvitation(): string
{
    $client = signedIn();
    $client->invitation->accept('COLLABORATION_UUID');
    $client->invitation->decline('COLLABORATION_UUID');
    $resent = $client->invitation->resendActivation('jean@valjean.fr');

    return $resent->uuid;
}

/** @return list<string> */
function searches(): array
{
    $client = signedIn();
    $labels = array_map(static fn (SearchMatch $match): string => $match->label, $client->search->accounts('doe'));
    foreach ($client->search->customersDetailed('jane') as $customer) {
        $labels[] = $customer->account->firstname . ' ' . $customer->identity->state;
    }
    foreach (keyed()->search->collaboratorsDetailed('john') as $link) {
        $labels[] = ($link->collaborator === null ? 'none' : $link->collaborator->login) . ' ' . $link->organization->name;
    }
    $found = keyed()->search->findOrganization('ACME', 'name');
    $labels[] = $found === null ? 'none' : $found->id;

    return $labels;
}

/** @return list<string> */
function installs(): array
{
    $client = signedIn();
    $labels = [];
    foreach (keyed()->core->config() as $type => $setting) {
        $labels[] = $type . ' ' . ($setting->provider ?? 'none') . ' ' . count($setting->config);
    }
    $client->core->configure(['AML' => ['enabled' => true, 'provider' => 'scorechain', 'config' => [['name' => 'api_key', 'data' => ['type' => 'password', 'value' => '***']]]]]);
    foreach (keyed()->extension->list()->items as $extension) {
        $labels[] = $extension->name . ' ' . $extension->price->amount . ' ' . $extension->price->cycle;
    }
    foreach (keyed()->extension->installed()->items as $application) {
        $labels[] = $application->state . ' ' . ($application->bot === null ? 'no bot' : $application->bot->login) . ' ' . ($application->endingAt ?? 0);
    }
    $asked = $client->extension->request('EXTENSION_UUID');
    $labels[] = $client->extension->activate($asked->uuid) ?? 'withdrawn';
    $ending = $client->extension->suspend($asked->uuid);
    $labels[] = $ending === null ? 'now' : $ending->ending . ' ' . $ending->endingAt;
    $labels[] = $client->extension->cancel($asked->uuid) === null ? 'now' : 'scheduled';

    return $labels;
}

/** @return list<string> */
function verifies(IdentityStep $step): array
{
    $client = signedIn();
    $labels = [];
    $url = keyed()->identity->survey('CUSTOMER_UUID', ['source_income' => IncomeSource::SALARY, 'net_income' => 'under_15000', 'experience' => 'never', 'ppe' => false]);
    $labels[] = $url ?? 'no page';
    keyed()->identity->upload('CUSTOMER_UUID', ['mode' => IdentityDocument::RESIDENCY, 'residency' => ['data' => 'JVBERi0xLjQK', 'extension' => 'pdf']]);
    $labels[] = keyed()->identity->renew('CUSTOMER_UUID', IdentityMode::KYC) === IdentityRenewal::RESET ? 'reset' : 'requested';
    $labels[] = implode(',', $client->identity->document('CUSTOMER_UUID', IdentityDocument::RESIDENCY));
    $client->identity->validate('CUSTOMER_UUID', 'residency');
    $client->identity->reject('CUSTOMER_UUID', 'identity', 'expired');
    $client->identity->request('CUSTOMER_UUID', 'residency', 'too old');
    $labels[] = ($step->selected ?? 'none') . ' ' . $step->status . ' ' . ($step->submittedAt ?? 0) . ' ' . $step->attempts;
    foreach ($step->history as $review) {
        $labels[] = $review->action . ' ' . ($review->reason ?? '') . ' ' . $review->at . ' ' . $review->by;
    }

    return $labels;
}

/** @return list<string> */
function readsTheDashboards(): array
{
    $labels = [];
    $board = keyed()->dashboard->organization();
    if ($board instanceof OrganizationDashboard) {
        $labels[] = $board->aum->total . ' ' . $board->clients->new . ' ' . $board->alerts->count . ' ' . count($board->capital->m);
        foreach ($board->transactions as $operation) {
            $labels[] = $operation->action . ' ' . ($operation->value ?? 0.0) . ' ' . $operation->date;
        }
    }
    $customer = keyed()->dashboard->customer('CUSTOMER_UUID');
    $labels[] = $customer->accounts->staking . ' ' . ($customer->assets[0]->label ?? '');

    return $labels;
}

function managesTheKeys(): string
{
    $created = signedIn()->apikeys->create('backend', ['PERMISSION_NAME'], ApikeyDuration::THREE_MONTHS);
    keyed()->apikeys->revoke('3f6c2a9e-8b14-4d27-9e05-c1a7b4d3e812');
    keyed()->apikeys->revoke(keyed()->apikeys->get('3f6c2a9e-8b14-4d27-9e05-c1a7b4d3e812'));

    return $created->apiKey . ' ' . $created->name;
}

function readsTheInvoices(): string
{
    $page = keyed()->invoice->list(offset: 0, limit: 50);
    $first = $page->items[0] ?? null;
    if ($first === null) {
        return '';
    }
    $organization = $first->data->organization === null ? '' : $first->data->organization->name;

    return keyed()->invoice->download($first) . ' ' . $first->amount . ' ' . $first->data->items[0]->vat . ' ' . $organization . ' ' . $first->data->invoice->payment[0]->mode;
}

function actsOnTheAlerts(): ?string
{
    $page = signedIn()->alert->list(status: AlertState::OPEN, severity: AlertSeverity::CRITICAL, type: AlertType::AML, limit: 50);
    $alert = $page->items[0] ?? null;
    if ($alert === null) {
        return null;
    }
    $context = signedIn()->alert->inspect($alert)->context;
    signedIn()->alert->report($alert, reason: 'Suspicion confirmed');
    signedIn()->alert->confirmDeclaration($alert, 'TRACFIN_REFERENCE');

    return $context->last_event_at;
}

function governsTheRules(): string
{
    $page = keyed()->rule->list(state: \Bitgen\Sdk\Model\RuleState::ENABLED, pinned: true, offset: 0, limit: 50);
    $rule = $page->items[0] ?? null;
    if ($rule === null) {
        return '';
    }
    $created = keyed()->rule->create($rule->label, $rule->content, weight: $rule->weight, kindAffinity: $rule->kindAffinity, state: \Bitgen\Sdk\Model\RuleState::DISABLED, pinned: false);
    keyed()->rule->update($created, pinned: true);
    $hub = $rule->organization?->hub->name ?? 'no hub';
    $import = keyed()->rule->import(['BASE64_OF_THE_PDF', new \Bitgen\Sdk\Model\RuleImportFile('policy.pdf', 'BASE64_OF_THE_PDF')]);

    return keyed()->rule->get($created)->state . ' ' . $hub . ' ' . $import->count . ' ' . implode(',', $import->jobs);
}

function governsTheCustomers(Created $customer): string
{
    signedIn()->customer->freeze($customer);
    signedIn()->customer->unfreeze($customer);
    signedIn()->customer->address($customer, address: '35 rue du Bac, 75007 Paris');
    signedIn()->customer->update($customer, lastname: 'Valjean', phoneZone: '+33', phoneNumber: '0612345678', fin: 'FR123');
    signedIn()->customer->update($customer, phoneNumber: 612345678);
    $strict = signedIn()->customer->list(strict: true);
    $links = keyed()->customer->collaborations($customer, includeRevoked: true);
    $config = signedIn()->organization->config();
    signedIn()->organization->configure(['global' => ['users_notifications' => [CustomerNotification::BANK_CREDITED => true]]]);
    $first = $links->items[0] ?? null;
    $sent = $config->global->users_notifications[CustomerNotification::BANK_CREDITED] ?? false;

    return implode(' ', [
        $first === null ? 'no link' : $first->organization->name,
        $config->global->user_can_actions ? 'customers act' : 'customers wait',
        $sent ? 'emailed' : 'silent',
        $config->interface->color ?? 'no color',
        $strict->count . ' customers',
    ]);
}

function runsItsHubs(): string
{
    $hubs = signedIn()->hub->list(includeClosed: true);
    $hub = $hubs->items[0] ?? null;
    if ($hub === null) {
        return 'no hub';
    }
    signedIn()->hub->update($hub, 'ACME Holding');
    $member = signedIn()->hub->addMember($hub, 'paul@acme.fr', [HubRole::ADMIN]);
    signedIn()->hub->updateMember($hub, $member->uuid, [HubRole::ADMIN]);
    $first = signedIn()->hub->members($hub)->items[0] ?? null;
    signedIn()->hub->removeMember($hub, $member->uuid);
    $organization = signedIn()->hub->organizations($hub)->items[0] ?? null;
    if ($organization !== null) {
        signedIn()->hub->detach($hub, $organization);
    }
    $subscription = signedIn()->hub->subscription($hub);

    return implode(' ', [
        $first?->member->account->address === null ? 'no address' : $first->member->account->address->address,
        $subscription->label['en'] ?? '',
        (string) $subscription->price,
        (string) ($subscription->features[0]->label['en'] ?? ''),
        (string) $subscription->enrollment->nextAt,
    ]);
}

function decidesForTheCompliance(Created $customer): void
{
    $client = signedIn();
    $client->transaction->validate('TRANSACTION_UUID');
    $client->transaction->freeze('TRANSACTION_UUID');
    $client->transaction->fail('TRANSACTION_UUID', iban: 'FR7630006000011234567890189');
    $client->transaction->seize('TRANSACTION_UUID', iban: 'FR7630006000011234567890189', beneficiary: 'Trésor public', reference: 'SEIZURE');
    $client->transaction->seize('TRANSACTION_UUID', address: '0xabc', tag: '1');
    $client->transaction->escalate('TRANSACTION_UUID');
    $client->custody->freeze($customer, 'ETH');
    $client->custody->resync($customer, 'ETH');
}

function writesItsSecurity(): void
{
    $client = signedIn();
    $client->account->password('OLD_PASSWORD', 'NEW_PASSWORD');
    $client->account->tfa(TfaMode::DISABLED, '123456');
    $client->account->phishing('blue horse battery');
}

/** An activation answers the session it opened, or the uuid with which the password is set next */
function activatesAnAccount(): string
{
    $client = signedIn();
    $activated = $client->account->activate(code: 'CODE', hash: 'HASH');
    if ($activated instanceof AuthSession) {
        return $client->auth->use($activated->token)->token;
    }
    $opened = $client->account->activate(hash: 'HASH', uuid: $activated->uuid, password: 'THEIR_PASSWORD');

    return $opened instanceof AuthSession ? $opened->token : $opened->uuid;
}

function catchesTheErrors(): string
{
    try {
        keyed()->collaborator->list();
    } catch (BitgenException $e) {
        return $e->errorCode . ' ' . $e->status;
    }

    return 'no error';
}

/** The models of the lot carry the fields an integrator reads */
function readsTheModels(Me $me, Organization $organization, Collaborator $collaborator): string
{
    $tfa = $me->client->tfa;
    $link = $collaborator->collaborations->collaborator[0] ?? null;

    return implode(' ', [
        $tfa === null ? 'tfa off' : $tfa->secret,
        $me->session->rememberMe ? 'week' : 'hour',
        $organization->options->openApi ? 'api' : 'no api',
        $organization->fees->exit->percent > 0 ? 'fees' : 'free',
        $collaborator->bot ? 'robot' : 'person',
        $link === null ? 'none' : $link->organization,
    ]);
}
