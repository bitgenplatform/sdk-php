<?php

declare(strict_types=1);

/**
 * The installed package against the documentation server: `php tests/package/smoke.php <port>`, run from a project
 * where **only** the archive is installed — `Bitgen\Sdk` must come from `vendor/`, never from `src/`.
 */

use Bitgen\Sdk\BitgenClient;
use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Model\AuthSession;
use Bitgen\Sdk\Model\CollaborationRole;
use Bitgen\Sdk\Model\CollaborationState;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\OrganizationMode;
use Bitgen\Sdk\Model\TfaMode;
use Bitgen\Sdk\Version;

require __DIR__ . '/vendor/autoload.php';

$port = (int) ($argv[1] ?? 0);
if ($port === 0) {
    fwrite(STDERR, "usage: php smoke.php <port of the documentation server>\n");
    exit(1);
}

function check(string $what, bool $ok, string $saw = ''): void
{
    if ($ok) {
        return;
    }
    fwrite(STDERR, "smoke failed: {$what}" . ($saw !== '' ? " — saw {$saw}" : '') . PHP_EOL);
    exit(1);
}

// the package must come from the archive installed, not from the repository
$origin = (string) (new ReflectionClass(BitgenClient::class))->getFileName();
check('BitgenClient comes from vendor/', str_contains($origin, '/vendor/'), $origin);

$keyed = new BitgenClient(
    apiKey: 'a-long-api-key',
    scope: 'YOUR_ORGANIZATION_SCOPE',
    host: '127.0.0.1',
    port: $port,
    isSsl: false,
);
$signed = new BitgenClient(
    login: 'jean@valjean.fr',
    password: 'A_PASSWORD',
    scope: 'YOUR_ORGANIZATION_SCOPE',
    host: '127.0.0.1',
    port: $port,
    isSsl: false,
);

// a session signs in without a scope: the organizations come with the sign-in, the application chooses one
$choosing = new BitgenClient(login: 'jean@valjean.fr', password: 'A_PASSWORD', host: '127.0.0.1', port: $port, isSsl: false);
try {
    $choosing->customer->list();
    check('a call that needs a scope is refused without one', false);
} catch (InvalidArgumentException $e) {
    check('a call that needs a scope is refused without one', str_starts_with($e->getMessage(), 'This call needs a scope'), $e->getMessage());
}
$offered = $choosing->auth->login()->organizations ?? [];
check('the sign-in answers the organizations', count($offered) === 2, (string) count($offered));
$choosing->useScope($offered[0]->uuid);
check('the organization chosen, the calls go through', $choosing->customer->list()->count === 1);

// account: the whole file of the signed-in person, with the organizations and the invitation awaiting an answer
$me = $signed->account->get();
check('account.get maps the person', $me->account->email !== '', $me->account->email);
check('account.get carries its organizations', count($me->organizations) === 1, (string) count($me->organizations));
$waiting = $me->organizations[0]->collaboration;
check('the invitation awaiting an answer is there', $waiting->state === CollaborationState::WAIT, $waiting->state);
check('the second factor offers its secret', $me->client->tfa !== null);
$links = $signed->account->collaborations();
check('account.collaborations answers a page', $links->count >= 0);
// an account an organization created activates in two calls: the hash and the code of its link answer its uuid, the password opens the session
$activated = $signed->account->activate(code: 'CODE_FROM_THE_EMAIL', hash: 'HASH_FROM_THE_EMAIL');
check('account.activate answers the uuid when it opens no session', $activated instanceof Created && $activated->uuid === 'CUSTOMER_UUID');
$opened = $activated instanceof Created ? $signed->account->activate(hash: 'HASH_FROM_THE_EMAIL', uuid: $activated->uuid, password: 'THEIR_PASSWORD') : null;
check('account.activate then opens the session with the password', $opened instanceof AuthSession && $opened->token !== '');

// organization: the list, one read, the write
$page = $keyed->organization->list(limit: 10);
check('organization.list answers items', $page->items !== []);
$organization = $keyed->organization->get('YOUR_ORGANIZATION_SCOPE');
check('organization.get maps the organization', $organization->mode === OrganizationMode::ENTERPRISE, $organization->mode);
// the two shapes of the address: the text of it in the list, the record of it in the single read
check('the address is text in the list', $page->items[0]->address !== '');
check('the address is a record in the single read', $organization->address !== null && $organization->address->uuid !== '');
// the models of the package are the ones loaded, down the tree
check(
    'the grid of fees comes from the package',
    str_contains((string) (new ReflectionClass($organization->fees))->getFileName(), '/vendor/'),
);
check('organization.create is not offered', !method_exists($keyed->organization, 'create'));

// collaborators: the two collections, one link, the roles
$people = $keyed->collaborator->accounts();
check('collaborator.accounts answers people', $people->items !== []);
check('a person carries isAvailable', $people->items[0]->isAvailable === true);
$collaborators = $keyed->collaborator->list();
check('collaborator.list answers collaborators', $collaborators->items !== []);
$link = $keyed->collaborator->get('YOUR_ORGANIZATION_SCOPE', 'COLLABORATION_UUID');
check('collaborator.get maps the link', $link->roles !== [], implode(',', $link->roles));
$attached = $keyed->collaborator->add('YOUR_ORGANIZATION_SCOPE', 'CUSTOMER_UUID', [CollaborationRole::EMPLOYEE]);
check('collaborator.add answers a uuid', $attached->uuid !== '');
$keyed->collaborator->removeRole('YOUR_ORGANIZATION_SCOPE', $link, CollaborationRole::EMPLOYEE);

// invitations: answered in session, sent again with a key
$signed->invitation->accept($waiting);
$keyed->invitation->resend('COLLABORATION_UUID');
$resent = $keyed->invitation->resendActivation('CUSTOMER_UUID');
check('invitation.resendActivation answers the customer', $resent->uuid === 'CUSTOMER_UUID', $resent->uuid);

// search: suggestions, a detailed search, a lookup, and what is found nowhere
$matches = $signed->search->customers('jane');
check('search.customers answers suggestions', ($matches[0] ?? null)?->label === 'jane.doe@example.com', (string) ($matches[0] ?? null)?->label);
$links = $keyed->search->collaboratorsDetailed('john');
check('search.collaboratorsDetailed answers whole people, with a key', ($links[0] ?? null)?->collaborator?->login !== null);
$found = $keyed->search->findOrganization('ACME', 'name');
check('search.findOrganization answers the match', $found?->label === 'ACME', (string) $found?->label);
check('search.findOrganization answers null on an empty list', $keyed->search->findOrganization('unknown-organization', 'name') === null);
try {
    $keyed->search->customers('jane');
    check('a key is refused on search.customers', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the search', str_contains($e->getMessage(), '$client->search->customers()'), $e->getMessage());
}

// applications: the connectors of the organization, the store, an extension asked for, its course
$custody = $keyed->core->config()['CUSTODY'] ?? null;
check('core.config answers the settings by type, the secrets masked', $custody?->config[0]->data->value === '***', (string) json_encode($custody));
$signed->core->configure(['AML' => ['enabled' => true, 'provider' => 'scorechain', 'config' => []]]);
check('extension.list answers the store', ($keyed->extension->list()->items[0] ?? null)?->name === 'auto-trading');
check('extension.installed answers the applications', ($keyed->extension->installed()->items[0] ?? null)?->bot?->uuid === 'BOT_UUID');
check('extension.request answers the application', $signed->extension->request('EXTENSION_UUID')->uuid === 'APPLICATION_UUID');
check('extension.suspend answers the end scheduled', $signed->extension->suspend('APPLICATION_UUID')?->ending === 'SUSPEND');
check('extension.cancel answers null when it applies at once', $signed->extension->cancel('APPLICATION_UUID') === null);
try {
    $keyed->extension->request('EXTENSION_UUID');
    check('a key is refused on extension.request', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the request', str_contains($e->getMessage(), '$client->extension->request()'), $e->getMessage());
}

// identity: the questionnaire, a document, the renewal, and the review with a session
check('identity.survey answers the page of the provider', $keyed->identity->survey('CUSTOMER_UUID', ['source_income' => 'salary', 'net_income' => 'under_15000', 'experience' => 'never']) === 'https://example.com/verification/SESSION_ID');
$keyed->identity->upload('CUSTOMER_UUID', ['mode' => 'residency', 'residency' => ['data' => 'JVBERi0xLjQK', 'extension' => 'pdf']]);
check('identity.renew answers what was done', $keyed->identity->renew('CUSTOMER_UUID', 'KYC') === 'reset');
check('identity.document answers the files in base64', $signed->identity->document('CUSTOMER_UUID', 'residency') === ['JVBERi0xLjQK']);
$signed->identity->validate('CUSTOMER_UUID', 'residency');
try {
    $keyed->identity->document('CUSTOMER_UUID', 'residency');
    check('a key is refused on identity.document', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the read', str_contains($e->getMessage(), '$client->identity->document()'), $e->getMessage());
}
try {
    $keyed->identity->upload('CUSTOMER_UUID', ['mode' => 'residency', 'residency' => 'JVBERi0xLjQK']);
    check('a file that is not an array is refused', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the file', str_contains($e->getMessage(), 'document.residency'), $e->getMessage());
}

// dashboard: the organization, and a customer
$organization = $keyed->dashboard->organization();
check('dashboard.organization answers the organization', $organization instanceof \Bitgen\Sdk\Model\OrganizationDashboard && $organization->clients->active === 12);
check('dashboard.customer answers the balances', $signed->dashboard->customer('CUSTOMER_UUID')->accounts->euro === 126.15);

// invoice: the page, mapped whole, and the link to the PDF
$invoices = $keyed->invoice->list(limit: 50);
check('invoice.list maps the invoice', $invoices->count === 1 && $invoices->items[0]->data->invoice->number === 'BTGN-4F7K2M9QX1ZD', (string) $invoices->count);
check('invoice.download answers the link', str_starts_with($signed->invoice->download($invoices->items[0]), 'https://example.com/invoices/'));

// alert: listed, inspected and acted on with a session; a key is refused before any request
$alerts = $signed->alert->list(status: \Bitgen\Sdk\Model\AlertState::OPEN, limit: 50);
check('alert.list maps the alert', $alerts->count === 1 && $alerts->items[0]->severity === 'WARNING', (string) $alerts->count);
check('alert.inspect maps the context', $signed->alert->inspect($alerts->items[0])->context->related_alerts_count === 2);
$signed->alert->proceed($alerts->items[0], 'Checked');
$signed->alert->confirmDeclaration('ALERT_UUID', 'TRACFIN_REFERENCE');
try {
    $keyed->alert->report('ALERT_UUID');
    check('a key is refused on alert.report', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names alert.report', str_contains($e->getMessage(), 'alert->report() needs a session'), $e->getMessage());
}

// rule: listed, read, created, changed and imported with a key; an update with no field is refused before any request
$rules = $keyed->rule->list(state: \Bitgen\Sdk\Model\RuleState::ENABLED, limit: 50);
check('rule.list maps the rule', $rules->count === 1 && $rules->items[0]->weight === 200 && $rules->items[0]->kindAffinity === ['KYC', 'KYB'], (string) $rules->count);
check('rule.get reads a rule by model', $keyed->rule->get($rules->items[0])->organization?->name === 'ACME');
$rule = $keyed->rule->create('High-risk countries', 'Refuse a customer of a jurisdiction the FATF calls to act against.', weight: 200, kindAffinity: ['KYC'], pinned: true);
check('rule.create answers the uuid', $rule->uuid === 'RULE_UUID', $rule->uuid);
$keyed->rule->update($rule, state: \Bitgen\Sdk\Model\RuleState::DISABLED);
$import = $keyed->rule->import(['BASE64_OF_THE_PDF', new \Bitgen\Sdk\Model\RuleImportFile('aml-policy.pdf', 'data:application/pdf;base64,BASE64_OF_THE_PDF')]);
check('rule.import maps the answer', $import->status === 'queued' && $import->count === 2 && $import->jobs[1] === 'SECOND_JOB_UUID');
try {
    $keyed->rule->update('RULE_UUID');
    check('an update with no field is refused', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the fields', str_contains($e->getMessage(), 'update needs at least one of'), $e->getMessage());
}

// customer: frozen, unfrozen and its address written with a session; its links read with a key
$signed->customer->freeze('CUSTOMER_UUID');
$signed->customer->unfreeze('CUSTOMER_UUID');
$signed->customer->address('CUSTOMER_UUID', address: '35 rue du Bac, 75007 Paris');
$links = $keyed->customer->collaborations('CUSTOMER_UUID', includeRevoked: true);
check('customer.collaborations maps the links', $links->count === 1 && $links->items[0]->organization->name === 'ACME', (string) $links->count);
try {
    $keyed->customer->freeze('CUSTOMER_UUID');
    check('a key is refused on customer.freeze', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names customer.freeze', str_contains($e->getMessage(), 'customer->freeze() needs a session'), $e->getMessage());
}

// organization: the configuration read and changed with a session
$config = $signed->organization->config();
check('organization.config maps the known keys', $config->global->user_can_actions && $config->interface->color === '#1A1145', $config->state);
$signed->organization->configure(['interface' => ['color' => '#000000']]);

// hub: read and written with a session, the subscription decoded; a key is refused before any request
$hubs = $signed->hub->list();
check('hub.list maps the hubs', $hubs->count === 1 && $hubs->items[0]->name === 'ACME Group', (string) $hubs->count);
$signed->hub->update($hubs->items[0], 'ACME Holding');
$members = $signed->hub->members('HUB_UUID');
check('hub.members reduces the address', $members->items[0]->member->account->address?->address === '8 rue de la Paix, 75002 Paris');
check('hub.addMember answers the membership', $signed->hub->addMember('HUB_UUID', 'paul@acme.fr', [\Bitgen\Sdk\Model\HubRole::ADMIN])->uuid === 'MEMBERSHIP_UUID');
$signed->hub->removeMember('HUB_UUID', 'MEMBERSHIP_UUID');
$signed->hub->detach('HUB_UUID', $signed->hub->organizations('HUB_UUID')->items[0]);
$subscription = $signed->hub->subscription('HUB_UUID');
check('hub.subscription decodes the texts', ($subscription->label['en'] ?? '') === 'Growth offer' && ($subscription->features[0]->label['fr'] ?? '') === 'Utilisateurs CRM');
try {
    $keyed->hub->list();
    check('a key is refused on hub.list', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names hub.list', str_contains($e->getMessage(), 'hub->list() needs a session'), $e->getMessage());
}

// transaction and custody: the decisions of the compliance, with a session; a key is refused before any request
$signed->transaction->validate('TRANSACTION_UUID');
$signed->transaction->seize('TRANSACTION_UUID', iban: 'FR7630006000011234567890189', beneficiary: 'Trésor public', reference: 'SEIZURE');
$signed->custody->freeze('CUSTOMER_UUID', 'ETH');
try {
    $keyed->transaction->validate('TRANSACTION_UUID');
    check('a key is refused on transaction.validate', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names transaction.validate', str_contains($e->getMessage(), 'transaction->validate() needs a session'), $e->getMessage());
}

// apikeys: created with a session — the secret masked in a dump —, revoked, and named by uuid only
$created = $signed->apikeys->create('backend', ['PERMISSION_NAME'], \Bitgen\Sdk\Model\ApikeyDuration::ONE_YEAR);
check('apikeys.create answers the secret', $created->apiKey === 'NEW_API_KEY_SECRET', $created->name);
check('a dump masks the secret', !str_contains(print_r($created, true), 'NEW_API_KEY_SECRET'));
$keyed->apikeys->revoke('3f6c2a9e-8b14-4d27-9e05-c1a7b4d3e812');
try {
    $keyed->apikeys->get('NEW_API_KEY_SECRET');
    check('a secret is refused as the name of a key', false);
} catch (InvalidArgumentException $e) {
    check('the refusal never echoes the secret', !str_contains($e->getMessage(), 'NEW_API_KEY_SECRET'), $e->getMessage());
}

// what a key may not do is refused before any request
try {
    $keyed->account->tfa(TfaMode::DISABLED, '123456');
    check('a key is refused on account.tfa', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names the call', str_contains($e->getMessage(), 'needs a session'), $e->getMessage());
}
try {
    $keyed->apikeys->create('backend', ['PERMISSION_NAME'], \Bitgen\Sdk\Model\ApikeyDuration::ONE_YEAR);
    check('a key is refused on apikeys.create', false);
} catch (InvalidArgumentException $e) {
    check('the refusal names apikeys.create', str_contains($e->getMessage(), 'apikeys->create() needs a session'), $e->getMessage());
}

// an error of the API surfaces as a BitgenException
try {
    $keyed->organization->get('unknown-organization');
    check('an unknown organization is refused', false);
} catch (BitgenException $e) {
    check('the error carries its code', $e->errorCode !== '', $e->errorCode);
}

printf(
    "package smoke OK (account, customer, organization, collaborator, invitation, search, applications, identity, dashboard, apikeys, invoice, alert, hub, rule, transaction, custody) — bitgen/sdk %s from %s%s",
    Version::VERSION,
    dirname($origin, 3),
    PHP_EOL
);
