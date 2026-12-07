<?php

declare(strict_types=1);

// Documentation server for DocsTest: realistic answers, route by route, for the examples of README.md and readme/**.
// `php -S 127.0.0.1:<port> tests/server/docs.php` — grows with every resource.

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/** @return array<string, mixed> */
function ticker(float $price, float $marketcap, int $rank, float $change): array
{
    return ['price' => $price, 'marketcap' => $marketcap, 'rank' => $rank, 'percentChange24h' => $change];
}

/** @return array<string, list<array{int, float}>> */
function history(float $current): array
{
    $now = 1_700_000_000;
    $series = static fn (int $points, int $step): array => array_map(static fn (int $i): array => [$now - ($points - 1 - $i) * $step, round($current * (0.9 + $i / $points / 10), 2)], range(0, $points - 1));

    return ['d' => $series(24, 3600), 'w' => $series(7, 86400), 'm' => $series(30, 86400), 'y' => $series(12, 2592000), 'all' => $series(24, 2592000)];
}

/** @return array<string, mixed> */
function asset(string $uuid, string $iso, string $label, string $contract, int $baseUnit, int $gasUnit, string $caip2, string $family, float $price, float $marketcap, int $rank, float $change): array
{
    return [
        'uuid' => $uuid, 'state' => 'AVAILABLE', 'iso' => $iso, 'label' => $label, 'contractAddress' => $contract,
        'baseUnit' => $baseUnit, 'gasUnit' => $gasUnit, 'logo' => null, 'data' => '{}',
        'fees' => ['low' => null, 'medium' => null, 'high' => null, 'computed' => ['gas' => (string) $gasUnit, 'native' => '0.000021']],
        'ticker' => ticker($price, $marketcap, $rank, $change), 'history' => history($price),
        'network' => ['uuid' => 'net-' . strtolower($iso), 'state' => 'ENABLED', 'caip2' => $caip2, 'label' => $label, 'gasBase' => 1, 'data' => '{}', 'type' => ['uuid' => 'type-' . $family, 'code' => $family, 'label' => $family, 'data' => '{}']],
    ];
}

$assets = [
    'btc' => asset('asset-btc', 'BTC', 'Bitcoin', '', 8, 250, 'bip122:000000000019d6689c085ae165831e93', 'UTXO', 61230.4, 1.2e12, 1, -1.2),
    'eth' => asset('asset-eth', 'ETH', 'Ethereum', '', 18, 21000, 'eip155:1', 'EVM', 2031.5, 2.44e11, 2, 0.8),
    'usdc' => asset('asset-usdc', 'USDC', 'USD Coin', '0xa0b86991c6218b36c1d19d4a2e9eb0ce3606eb48', 6, 65000, 'eip155:1', 'EVM', 0.92, 3.3e10, 6, 0.0),
    'sol' => asset('asset-sol', 'SOL', 'Solana', '', 9, 5000, 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp', 'SOLANA', 128.4, 5.6e10, 5, 2.1),
];

$answer = static function (int $status, mixed $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
};
$error = static function (int $status, string $code) use ($answer): void {
    $answer($status, ['error' => true, 'message' => $code, 'code' => $status]);
};
$lookup = static function (string $key) use ($assets): ?array {
    $key = strtolower($key);
    foreach ($assets as $iso => $asset) {
        if ($key === $iso || $key === $asset['uuid']) {
            return $asset;
        }
    }

    return null;
};

/** @return array<string, mixed> */
function identity(string $mode): array
{
    $form = $mode === 'KYB'
        ? ['activity' => 'software', 'submittedAt' => 1699000000, 'score' => 8]
        : ['european_residency' => true, 'ppe' => false, 'ppp' => false, 'source_income' => 'salary', 'net_income' => '30k-50k', 'experience' => 'beginner', 'submittedAt' => 1699000000, 'score' => 12];
    $steps = $mode === 'KYB' ? ['info', 'kbis', 'status', 'domiciliation', 'rbe'] : ['info', 'selfie', 'identity', 'residency'];

    return [
        'uuid' => 'identity-' . strtolower($mode), 'state' => 'VALIDATED', 'mode' => $mode, 'form' => $form,
        'data' => ['steps' => array_combine($steps, array_fill(0, count($steps), ['status' => 'VALIDATED', 'submittedAt' => 1699000000])), 'notifications' => true, 'verificationUrl' => null, 'hosted' => false],
        'validatedAt' => 1699003600, 'expiresAt' => 1730539600, 'renewalNotifiedAt' => null,
    ];
}

/** @return array<string, mixed> */
function customerAccount(): array
{
    return ['email' => 'jean@valjean.fr', 'firstname' => 'Jean', 'lastname' => 'Valjean', 'fin' => null, 'birthdate' => 315532800, 'phoneNumber' => 612345678, 'phoneZone' => '+33', 'address' => ['uuid' => 'address-1', 'state' => 'VALIDATED', 'address' => '1 rue de Paris, 75001 Paris'], 'referralCode' => 'JEAN42'];
}

/** @return array<string, mixed> */
function setup(): array
{
    return ['theme' => 'light', 'currency' => 'EUR', 'locale' => 'FR', 'choosenOrganization' => 'CUSTOMER', 'needActivation' => false, 'notify' => true, 'onboarding' => true];
}

$customer = [
    'uuid' => 'CUSTOMER_UUID', 'state' => 'ENABLED', 'isAvailable' => true, 'createdAt' => 1699000000, 'login' => 'jean@valjean.fr', 'canLogin' => true,
    'account' => customerAccount(), 'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => false, 'isValid' => true],
    'action' => ['setup' => setup()], 'identity' => identity('KYC'), 'business' => [],
    'collaborations' => ['collaborator' => [['uuid' => 'collaboration-1', 'state' => 'ENABLED', 'roles' => ['ROLE_USER'], 'organization' => 'ACME', 'organizationUuid' => 'YOUR_ORGANIZATION_SCOPE', 'manager' => 'MANAGER_UUID']], 'manager' => []],
    'alert' => [],
];
$account = ['uuid' => 'CUSTOMER_UUID', 'identity' => identity('KYC'), 'business' => [], 'account' => array_merge(customerAccount(), ['address' => ['uuid' => 'address-1', 'address' => '1 rue de Paris, 75001 Paris']]), 'notifications' => ['login' => true, 'newsletter' => false], 'setup' => setup()];
$bankAccount = ['uuid' => 'bank-1', 'message' => 'BTGN-4242', 'iban' => null, 'bank' => null, 'bic' => null, 'balance' => 150.0, 'history' => history(150.0), 'pending' => ['in' => 0, 'out' => 0]];
$operations = [
    ['txId' => 'op-1', 'amount' => 150.0, 'direction' => 'DEPOSIT', 'date' => 1701000000, 'info' => null],
    ['txId' => 'op-2', 'amount' => 25.0, 'direction' => 'PURCHASE', 'date' => 1701003600, 'info' => 'ETH'],
];

/**
 * @param array<string, mixed> $asset
 *
 * @return array<string, mixed>
 */
function wallet(string $uuid, array $asset, string $address, string $balance, ?string $tag = null): array
{
    return ['uuid' => $uuid, 'state' => 'CREATED', 'type' => 'USER', 'address' => $address, 'addressLegacy' => null, 'tag' => $tag, 'balance' => $balance, 'asset' => ['uuid' => $asset['uuid'], 'iso' => $asset['iso'], 'label' => $asset['label']]];
}

$wallets = ['eth' => wallet('wallet-eth', $assets['eth'], '0xabc0000000000000000000000000000000000001', '0.5'), 'btc' => wallet('wallet-btc', $assets['btc'], 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh', '0.01')];
$portfolio = ['uuid' => 'custody-1', 'type' => 'USER', 'history' => history(1628.0)];

/**
 * @param array<string, mixed> $asset
 *
 * @return array<string, mixed>
 */
function order(string $uuid, string $side, string $state, string $amount, ?string $reference, ?float $received, ?float $price, ?float $fee, ?int $completedAt, array $asset): array
{
    return [
        'uuid' => $uuid, 'state' => $state, 'side' => $side, 'amount' => $amount, 'reference' => $reference, 'received' => $received, 'executedPrice' => $price, 'fee' => $fee,
        'completedAt' => $completedAt, 'createdAt' => 1701000000, 'user' => ['uuid' => 'CUSTOMER_UUID', 'login' => 'jean@valjean.fr'], 'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'name' => 'ACME'],
        'asset' => ['uuid' => $asset['uuid'], 'iso' => $asset['iso'], 'label' => $asset['label']],
    ];
}

$orders = [
    'ORDER_UUID' => order('ORDER_UUID', 'BUY', 'DONE', '25.00', 'order-42', 0.0123, 2031.5, 0.25, 1701003600, $assets['eth']),
    'order-2' => order('order-2', 'SELL', 'DONE', '0.01', null, 20.06, 2031.5, 0.25, 1701007200, $assets['eth']),
];

/**
 * @param array<string, mixed> $asset
 *
 * @return array<string, mixed>
 */
function assetRef(array $asset): array
{
    return ['uuid' => $asset['uuid'], 'iso' => $asset['iso'], 'label' => $asset['label']];
}

$owner = ['uuid' => 'CUSTOMER_UUID', 'state' => 'ENABLED', 'login' => 'jean@valjean.fr', 'account' => ['firstname' => 'Jean', 'lastname' => 'Valjean', 'fin' => null]];
$organization = ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'name' => 'ACME', 'hub' => null];

/**
 * @param array<string, mixed> $owner
 * @param array<string, mixed> $organization
 *
 * @return array<string, mixed>
 */
function transaction(string $uuid, string $state, string $source, string $direction, string $asset, float $amount, ?float $eurValue, ?string $reference, bool $credited, array $owner, array $organization): array
{
    return [
        'uuid' => $uuid, 'state' => $state, 'source' => $source, 'direction' => $direction, 'asset' => $asset, 'amount' => $amount, 'eurValue' => $eurValue, 'reference' => $reference,
        'credited' => $credited, 'silent' => false, 'data' => [], 'createdAt' => 1701000000, 'updatedAt' => 1701003600,
        'owner' => $owner, 'assignee' => null, 'organization' => $organization, 'alert' => null,
    ];
}

$transactions = [
    'transaction-1' => transaction('transaction-1', 'PENDING', 'BANK', 'OUT', 'EUR', 50.0, null, null, false, $owner, $organization),
    'transaction-2' => transaction('transaction-2', 'PENDING', 'CUSTODY', 'OUT', 'ETH', 0.5, 1015.75, 'withdraw-42', false, $owner, $organization),
    'transaction-3' => transaction('transaction-3', 'COMPLETED', 'BANK', 'IN', 'EUR', 150.0, null, 'BANK-TRANSFER-REF-42', true, $owner, $organization),
];

/**
 * @param array<string, mixed>|null $asset
 * @param list<array{string, string, string, mixed}> $fields
 *
 * @return array<string, mixed>
 */
function core(string $uuid, string $name, string $label, string $type, ?array $asset, array $fields, string $state = 'ENABLED'): array
{
    $config = [];
    foreach ($fields as [$fieldName, $fr, $en, $value]) {
        $config[] = ['name' => $fieldName, 'label' => ['fr' => $fr, 'en' => $en], 'data' => ['type' => is_bool($value) ? 'bool' : 'string', 'value' => $value]];
    }

    return ['uuid' => $uuid, 'state' => $state, 'name' => $name, 'label' => $label, 'type' => $type, 'asset' => $asset === null ? null : assetRef($asset), 'config' => $config];
}

$stakingFields = static fn (string $connector, string $apr, string $minDeposit): array => [
    ['connector', 'Connecteur', 'Connector', $connector], ['apr', 'Taux annuel', 'Annual rate', $apr], ['min_deposit', 'Dépôt minimum', 'Minimum deposit', $minDeposit],
    ['deposit_locked_period', 'Blocage du dépôt', 'Deposit lock-up', 'D@3'], ['rewards_locked_period', 'Blocage des revenus', 'Rewards lock-up', 'D@7'], ['unstake_locked_period', 'Blocage de sortie', 'Unstake lock-up', 'D@21'],
    ['can_choose_withdrawal', 'Retrait partiel', 'Partial withdrawal', true], ['can_choose_rewards', 'Revenus partiels', 'Partial rewards', true], ['min_rewards_eur', 'Revenus minimum (EUR)', 'Minimum rewards (EUR)', '5'],
];
$cores = [
    'CORE_UUID' => core('CORE_UUID', 'figment_sol', 'Figment SOL', 'STAKING', $assets['sol'], $stakingFields('figment', '6.5', '1')),
    'core-bitgen-eth' => core('core-bitgen-eth', 'bitgen_eth', 'BITGEN ETH', 'STAKING', $assets['eth'], $stakingFields('bitgen', '3.2', '0.1')),
    'core-bank' => core('core-bank', 'manual_bank', 'Manual bank', 'RAMP', null, [['iban', 'IBAN', 'IBAN', 'FR76…']]),
    'core-exchange' => core('core-exchange', 'exchange', 'Exchange', 'TRADING', null, [['api_key', 'Clé API', 'API key', '']]),
    'core-custodian' => core('core-custodian', 'custodian', 'Custodian', 'CUSTODY', null, [['vault', 'Coffre', 'Vault', 'main']]),
];

$movement = [
    'uuid' => 'MOVEMENT_UUID', 'state' => 'COMPLETED', 'kind' => 'STAKE', 'provider' => 'figment_sol', 'amount' => '2', 'createdAt' => 1701000000, 'updatedAt' => 1701003600,
    'staking' => ['uuid' => 'POSITION_UUID', 'state' => 'ENABLED', 'amount' => '2', 'error' => null, 'data' => ['rewards' => '0.0123', 'lastRewardAt' => 1701090000], 'createdAt' => 1701000000, 'updatedAt' => 1701090000, 'core' => ['uuid' => 'CORE_UUID', 'name' => 'figment_sol', 'label' => 'Figment SOL']],
    'owner' => $owner, 'asset' => assetRef($assets['sol']), 'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'name' => 'ACME'],
];
$stakingOperations = [
    ['txId' => 'stk-op-1', 'movement' => 'MOVEMENT_UUID', 'asset' => 'SOL', 'kind' => 'STAKE', 'amount' => '2', 'price' => 128.4, 'value' => 256.8, 'event' => 'validated', 'provider' => 'figment_sol', 'date' => 1701003600],
    ['txId' => 'stk-op-2', 'movement' => 'MOVEMENT_UUID', 'asset' => 'SOL', 'kind' => 'REWARD', 'amount' => '0.0123', 'price' => 130.0, 'value' => 1.6, 'event' => 'reward', 'provider' => 'figment_sol', 'date' => 1701090000],
];
$stakingPortfolio = ['uuid' => 'staking-1', 'balances' => ['capital' => 256.8, 'revenues' => 1.6], 'histories' => ['capital' => history(256.8), 'revenues' => history(1.6)]];

/** @return array<string, mixed> */
function webhookType(string $uuid, string $name, string $fr, string $en, string $state = 'ENABLED'): array
{
    return ['uuid' => $uuid, 'state' => $state, 'name' => $name, 'label' => json_encode(['fr' => $fr, 'en' => $en], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'data' => '{}'];
}

$webhookTypes = [
    'WEBHOOK_UUID' => webhookType('WEBHOOK_UUID', 'custody.sent', 'Crypto envoyée', 'Crypto sent'),
    'webhook-2' => webhookType('webhook-2', 'bank.credited', 'Compte crédité', 'Account credited'),
    'webhook-3' => webhookType('webhook-3', 'trading.buy', 'Achat', 'Purchase'),
    'webhook-4' => webhookType('webhook-4', 'user.created', 'Client créé', 'Customer created'),
    'webhook-5' => webhookType('webhook-5', 'organization.created', 'Organisation créée', 'Organization created', 'ARCHIVED'),
];
$subscriptions = [
    'secret' => 'whsec_9f2c6b1e4d8a7c3b5e0f1a2d4c6b8e9a', 'endpoint' => 'https://example.com/bitgen',
    'items' => [
        ['uuid' => 'SUBSCRIBER_UUID', 'state' => 'ENABLED', 'updatedAt' => 1701000000, 'webhook' => $webhookTypes['WEBHOOK_UUID']],
        ['uuid' => 'subscriber-2', 'state' => 'ARCHIVED', 'updatedAt' => 1700000000, 'webhook' => $webhookTypes['webhook-5']],
    ],
];
$deliveries = [
    ['date' => 1701000000, 'webhook' => 'custody.sent', 'url' => 'https://example.com/bitgen', 'status' => 'SENT', 'http_code' => 204, 'duration_ms' => 87, 'attempts' => 1, 'payload' => ['delivery_id' => 'delivery-1', 'timestamp' => 1701000000, 'event' => 'custody.sent', 'data' => ['wallet' => 'wallet-eth', 'amount' => '0.5']], 'error' => null],
    ['date' => 1701003600, 'webhook' => 'custody.sent', 'url' => 'https://example.com/bitgen', 'status' => 'FAILED', 'http_code' => null, 'duration_ms' => null, 'attempts' => 1, 'payload' => ['delivery_id' => 'delivery-2', 'timestamp' => 1701003600, 'event' => 'custody.sent', 'data' => []], 'error' => 'connection refused'],
];

$apikeys = [
    '3f6c2a9e-8b14-4d27-9e05-c1a7b4d3e812' => [
        'uuid' => '3f6c2a9e-8b14-4d27-9e05-c1a7b4d3e812', 'state' => 'ENABLED', 'name' => 'backend', 'permissions' => ['customer.read', 'customer.write', 'bank.read', 'custody.read', 'custody.write', 'trading.read', 'trading.write'], 'expireAt' => 1735689600, 'createdAt' => 1699000000,
        'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'name' => 'ACME', 'hub' => null, 'owner' => ['uuid' => 'owner-1', 'login' => 'ceo@acme.fr', 'firstname' => 'Anne', 'lastname' => 'Martin']],
    ],
];
$apikeyLogs = [
    ['date' => 1701000000, 'path' => 'GET /custody/CUSTOMER_UUID', 'payload' => '{"user":"CUSTOMER_UUID"}', 'status' => 200, 'error' => null],
    ['date' => 1701000060, 'path' => 'PUT /bank/CUSTOMER_UUID', 'payload' => '{"amount":"50.00","iban":"****"}', 'status' => 416, 'error' => '{"error":true,"message":"requested_amount_error","code":416}'],
];

$botModule = [
    'uuid' => 'MODULE_UUID', 'createdAt' => 1701100000, 'state' => 'ENABLED',
    'extension' => ['uuid' => 'EXTENSION_UUID', 'state' => 'ENABLED', 'name' => 'auto-trading', 'category' => 'AI', 'label' => ['fr' => 'IA trading bot', 'en' => 'AI trading bot']],
];
$bots = [
    'BOT_UUID' => [
        'uuid' => 'BOT_UUID', 'createdAt' => 1701100000, 'state' => 'ENABLED', 'isAvailable' => true,
        'login' => 'bot_xTsIUym8872s@YOUR_ORGANIZATION_SCOPE', 'applications' => [$botModule],
    ],
];

$strategyGuards = [
    'stopLoss' => true, 'stopLossPercent' => '10',
    'takeProfit' => true, 'takeProfitPercent' => '25',
    'trailingStop' => false, 'trailingStopPercent' => '8',
    'orderLimits' => true, 'maxOrderPercent' => '25', 'minOrderAmount' => '10',
    'autoPause' => true, 'autoPauseLoss' => '5', 'autoPauseStreak' => '3',
];
$strategies = [
    'STRATEGY_UUID' => [
        'uuid' => 'STRATEGY_UUID', 'updatedAt' => 1701100800, 'createdAt' => 1701100800, 'state' => 'RUNNING',
        'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'name' => 'ACME', 'hub' => null],
        'bot' => [
            'uuid' => 'BOT_UUID', 'state' => 'ENABLED', 'login' => 'bot_xTsIUym8872s@YOUR_ORGANIZATION_SCOPE',
            'account' => ['firstname' => 'Bot-xTsIUym8872s', 'lastname' => null, 'fin' => null],
        ],
        'name' => 'Large cap momentum', 'assets' => ['BTC', 'ETH'], 'capital' => '250.00', 'installment' => null,
        'allocation' => 'AUTO', 'allocations' => [], 'risk' => 'DYNAMIC', 'frequency' => 'AUTO',
        'endDate' => null, 'closing' => 'SELL_ALL', 'guards' => $strategyGuards, 'notifyMode' => 'THRESHOLDS',
        'closedAt' => null, 'nextRunAt' => 1701174600, 'idleReason' => null, 'losingStreak' => 0,
        'realisedGains' => '0.00', 'trades' => 2, 'engaged' => '150.00',
    ],
];
$strategyCurves = [
    'history' => [
        'd' => [[1701165600, 160.95], [1701169200, 162.12], [1701172800, 162.81]],
        'w' => [[1701100800, 0], [1701129600, 158.6], [1701172800, 162.81]],
        'm' => [[1701100800, 0], [1701129600, 158.6], [1701172800, 162.81]],
        'y' => [[1701100800, 0], [1701172800, 162.81]],
        'all' => [[1701100800, 0], [1701172800, 162.81]],
    ],
    'performance' => ['d' => 1.16, 'w' => 8.54, 'm' => 8.54, 'y' => 8.54, 'all' => 8.54],
    'benchmark' => ['d' => 0.04, 'w' => 0.47, 'm' => 0.47, 'y' => null, 'all' => null],
];
$strategyJournal = [
    ['date' => 1701104400, 'event' => 'buy', 'reason' => null, 'asset' => 'ETH', 'amount' => '95.00', 'quantity' => '0.05', 'cash' => '95.00', 'order' => 'ORDER_UUID'],
    ['date' => 1701104400, 'event' => 'guard', 'reason' => 'trailing_stop', 'asset' => 'BTC', 'amount' => null, 'quantity' => null, 'cash' => null, 'order' => 'ORDER_UUID'],
];

$fees = [
    'deposit' => ['percent' => -1, 'fiat' => -1], 'transaction' => ['percent' => -1, 'fiat' => -1],
    'staking' => ['percent' => -1, 'fiat' => -1], 'custody' => ['percent' => -1, 'fiat' => -1],
    'exit' => ['percent' => -1, 'fiat' => -1],
];
$hubBrief = ['uuid' => 'hub-1', 'state' => 'ENABLED', 'name' => 'HUB', 'options' => []];
$hubDetails = ['uuid' => 'hub-1', 'updatedAt' => 1_700_000_000, 'createdAt' => 1_700_000_000, 'state' => 'ENABLED', 'isAvailable' => true, 'name' => 'HUB', 'options' => []];
$owner = ['uuid' => 'CUSTOMER_UUID', 'login' => 'jean@valjean.fr', 'firstname' => 'Jean', 'lastname' => 'Valjean'];
$organizationCore = [
    'name' => 'ACME', 'registrationNumber' => '834477747', 'vat' => 'FR23834477747',
    'options' => ['canMandate' => false, 'openApi' => true], 'mode' => 'enterprise', 'fees' => $fees, 'owner' => $owner,
];
$organizationFull = array_merge([
    'uuid' => 'YOUR_ORGANIZATION_SCOPE', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED',
    'address' => ['uuid' => 'address-2', 'address' => '470 Prom. des Anglais, 06200 Nice'], 'hub' => $hubDetails,
], $organizationCore);
$organizationListed = array_merge([
    'uuid' => 'YOUR_ORGANIZATION_SCOPE', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED',
    'address' => '470 Prom. des Anglais, 06200 Nice', 'hub' => $hubBrief,
], $organizationCore);
$collaborationLink = [
    'uuid' => 'COLLABORATION_UUID', 'state' => 'WAIT',
    'invitation' => ['state' => 'SENT', 'email' => 'jean@valjean.fr', 'firstname' => 'Jean', 'lastname' => 'Valjean'],
    'roles' => ['ROLE_ADMIN'], 'mandate' => 'NONE', 'mandatedAt' => null,
];
// the keys in the order the API answers them: `organizations` and `client` sit before `setup`
$me = [
    'uuid' => $account['uuid'],
    'identity' => $account['identity'],
    'business' => $account['business'],
    'organizations' => [array_merge($organizationFull, ['collaboration' => $collaborationLink])],
    'account' => $account['account'],
    'notifications' => $account['notifications'],
    'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => false, 'isValid' => true, 'tfa' => ['secret' => 'CX23AO5GUQ7QRUJ67MVV', 'qrc' => 'otpauth://totp/BITGEN:account']],
    'setup' => $account['setup'],
    'session' => ['accessToken' => 'A_SESSION_TOKEN', 'sessionStartAt' => 1_700_000_000, 'sessionEndAt' => 1_700_003_600, 'rememberMe' => false, 'data' => []],
];
unset($me['organizations'][0]['createdAt']);
$collaborationFull = [
    'uuid' => 'COLLABORATION_UUID', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED',
    'collaborator' => ['uuid' => 'CUSTOMER_UUID', 'state' => 'ENABLED', 'login' => 'jean@valjean.fr', 'bot' => false],
    'manager' => ['uuid' => 'MANAGER_UUID', 'state' => 'ENABLED', 'login' => 'manager@acme.fr', 'bot' => false],
    'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED', 'hub' => $hubBrief, 'name' => 'ACME', 'mode' => 'enterprise', 'owner' => $owner],
    'invitation' => null, 'roles' => ['ROLE_EMPLOYEE'], 'mandate' => 'NONE', 'mandatedAt' => null,
];
// `GET /config/{organization}`: the configuration of an organization, every key the API knows
$configuration = [
    'uuid' => 'CONFIGURATION_UUID', 'state' => 'CREATED',
    'data' => [
        'global' => [
            'domain' => 'app.acme.fr', 'user_can_actions' => true,
            'users_notifications' => ['identity_validated' => true, 'identity_step_rejected' => true, 'identity_step_requested' => true, 'identity_renewed' => true, 'identity_expiring' => true, 'bank_credited' => false, 'custody_received' => true, 'trading_sell_credited' => false],
            'apps_access' => ['bitgen_cgp' => true],
        ],
        'interface' => ['logo' => 'data:image/png;base64,iVBORw0=', 'color' => '#1A1145', 'textColor' => '#FFFFFF'],
    ],
];
$personDoc = [
    'uuid' => 'CUSTOMER_UUID', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED', 'isAvailable' => true, 'login' => 'jean@valjean.fr',
    'account' => customerAccount(), 'client' => ['roles' => ['ROLE_USER'], 'hasTfa' => false, 'hasPhishing' => false, 'isValid' => true],
    'action' => ['setup' => setup()], 'identity' => identity('KYC'), 'canLogin' => true, 'bot' => false,
    'collaborations' => [
        'collaborator' => [['uuid' => 'COLLABORATION_UUID', 'state' => 'WAIT', 'roles' => ['ROLE_EMPLOYEE'], 'organization' => 'ACME', 'organizationUuid' => 'YOUR_ORGANIZATION_SCOPE', 'manager' => 'MANAGER_UUID']],
        'manager' => [['uuid' => 'COLLABORATION_UUID', 'state' => 'WAIT', 'mandate' => 'NONE', 'mandatedUntil' => null, 'account' => 'jean@valjean.fr', 'organizationUuid' => 'YOUR_ORGANIZATION_SCOPE', 'roles' => ['ROLE_EMPLOYEE']]],
    ],
];
$collaboratorDoc = $personDoc;
unset($collaboratorDoc['isAvailable']);

$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== ''));

if ($method === 'POST' && $segments === ['customer']) {
    $answer(201, ['uuid' => 'CUSTOMER_UUID']);
} elseif ($method === 'GET' && $segments === ['customer']) {
    $answer(200, ['count' => 1, 'items' => [$customer]]);
} elseif (in_array($method, ['POST', 'PATCH'], true) && $segments === ['account', 'login']) {
    // A sign-in: the account with its session, or the second factor to come for an account that carries one
    $body = json_decode((string) file_get_contents('php://input'), true);
    $login = is_array($body) ? ($body['login'] ?? null) : null;
    if ($method === 'POST' && $login === 'tfa@example.com') {
        $answer(202, ['token' => 'A_TFA_TOKEN', 'checker' => 'tfa', 'isAuth' => false]);
    } else {
        $remember = is_array($body) && ($body['remember'] ?? false) === true;
        // the organizations of the user: the one the examples work in, and an invitation awaiting an answer
        $organizations = [
            array_merge($me['organizations'][0], ['collaboration' => array_merge($collaborationLink, ['state' => 'ENABLED', 'invitation' => null])]),
            array_merge($me['organizations'][0], ['uuid' => 'ANOTHER_ORGANIZATION_SCOPE', 'name' => 'Globex']),
        ];
        $answer(202, array_merge($account, [
            'organizations' => $organizations,
            'session' => [
                'accessToken' => 'A_SESSION_TOKEN',
                'sessionStartAt' => 1_700_000_000,
                'sessionEndAt' => 1_700_000_000 + ($remember ? 604800 : 3600),
                'rememberMe' => $remember,
                'data' => [],
            ],
        ]));
    }
} elseif ($method === 'DELETE' && $segments === ['account', 'login', 'logout']) {
    $answer(202, []);
} elseif (in_array($method, ['POST', 'PATCH'], true) && $segments === ['account', 'security', 'password']) {
    $answer(202, []);
} elseif ($method === 'POST' && $segments === ['account', 'register']) {
    $answer(201, ['uuid' => 'CUSTOMER_UUID']);
} elseif ($method === 'PATCH' && $segments === ['account', 'register']) {
    // An activation opens a session — but an account an organization created, activated with the hash and the code
    // of its link, answers its uuid alone: the password is set next
    $body = json_decode((string) file_get_contents('php://input'), true);
    $createdByAnOrganization = is_array($body) && isset($body['hash'], $body['code']);
    $answer(202, $createdByAnOrganization ? ['uuid' => 'CUSTOMER_UUID'] : array_merge($me, ['uuid' => 'CUSTOMER_UUID']));
} elseif ($method === 'GET' && $segments === ['account']) {
    $answer(200, $me);
} elseif (in_array($method, ['PUT', 'DELETE'], true) && $segments === ['account']) {
    $answer(200, []);
} elseif ($method === 'GET' && $segments === ['account', 'collaborations']) {
    $answer(200, ['count' => 1, 'items' => [$collaborationFull]]);
} elseif ($method === 'PUT' && count($segments) === 2 && $segments[0] === 'account' && in_array($segments[1], ['address', 'password', 'tfa', 'phishing'], true)) {
    $answer(200, []);
} elseif ($method === 'PATCH' && count($segments) === 3 && $segments[0] === 'account' && in_array($segments[1], ['freeze', 'unfreeze'], true)) {
    $answer(200, []);
} elseif ($method === 'PUT' && count($segments) === 3 && $segments[0] === 'account' && $segments[1] === 'address') {
    $answer(200, []);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'account' && $segments[2] === 'collaborations') {
    $answer(200, ['count' => 1, 'items' => [$collaborationFull]]);
} elseif (count($segments) === 2 && $segments[0] === 'config' && in_array($method, ['GET', 'PATCH'], true)) {
    $method === 'GET' ? $answer(200, $configuration) : $answer(200, []);
} elseif ($method === 'GET' && $segments === ['user']) {
    $answer(200, ['count' => 1, 'items' => [$collaboratorDoc]]);
} elseif ($method === 'GET' && $segments === ['accounts']) {
    $answer(200, ['count' => 1, 'items' => [$personDoc]]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'bff' && $segments[1] === 'search') {
    // the suggestions of `$client->search`: a uuid and the text that names it
    $labels = [
        'customer' => ['CUSTOMER_UUID', 'jane.doe@example.com'], 'collaborator' => ['COLLABORATOR_UUID', 'john.smith@acme.com'],
        'accounts' => ['CUSTOMER_UUID', 'jane.doe@example.com'], 'hub' => ['HUB_UUID', 'ACME Group'], 'organization' => ['ORGANIZATION_UUID', 'ACME'],
    ];
    [$id, $label] = $labels[$segments[2]] ?? ['UUID', 'label'];
    $answer(200, [['id' => $id, 'label' => $label]]);
} elseif ($method === 'GET' && count($segments) === 4 && $segments[0] === 'bff' && $segments[1] === 'search' && $segments[3] === 'grid') {
    // the same searches in detail: each match read in full
    $customerMatch = $customer;
    unset($customerMatch['alert']);
    $matchedPerson = $personDoc;
    unset($matchedPerson['collaborations']);
    $collaborationMatch = array_merge($collaborationFull, ['isAvailable' => true, 'collaborator' => $matchedPerson, 'manager' => null, 'organization' => $organizationFull]);
    $grids = [
        'customer' => [$customerMatch], 'collaborator' => [$collaborationMatch], 'accounts' => [$personDoc],
        'hub' => [['uuid' => 'HUB_UUID', 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []]], 'organization' => [$organizationFull],
    ];
    $answer(200, $grids[$segments[2]] ?? []);
} elseif ($method === 'GET' && count($segments) === 5 && $segments[0] === 'bff' && $segments[1] === 'loadby') {
    // a lookup by exact value: an object, or an empty list when nothing is found
    $value = rawurldecode($segments[3]);
    $labels = ['customer' => 'jane.doe@example.com', 'collaborator' => 'john.smith@acme.com', 'hub' => 'ACME Group', 'organization' => 'ACME'];
    $answer(200, str_starts_with($value, 'unknown') ? [] : ['id' => strtoupper($segments[2]) . '_UUID', 'label' => $labels[$segments[2]] ?? $value]);
} elseif ($method === 'POST' && $segments === ['organization']) {
    $answer(201, ['uuid' => 'ORGANIZATION_UUID']);
} elseif ($method === 'GET' && $segments === ['organization']) {
    $answer(200, ['count' => 1, 'items' => [$organizationListed]]);
} elseif ($segments[0] === 'organization' && ($segments[1] ?? '') === 'unknown-organization') {
    // an organization the scope does not reach: what the API answers, so the examples and the package journey see a refusal
    $error(404, 'unknown_organization');
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'organization') {
    $answer(200, array_merge($organizationFull, ['uuid' => rawurldecode($segments[1])]));
} elseif (in_array($method, ['PUT', 'DELETE'], true) && count($segments) === 2 && $segments[0] === 'organization') {
    $answer(200, []);
} elseif ($method === 'POST' && count($segments) === 4 && $segments[0] === 'organization' && $segments[2] === 'collaborations' && $segments[3] === 'assign') {
    $answer(201, ['uuid' => 'COLLABORATION_UUID']);
} elseif ($method === 'POST' && count($segments) === 3 && $segments[0] === 'organization' && $segments[2] === 'collaborations') {
    $answer(201, ['uuid' => 'COLLABORATION_UUID']);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'organization' && $segments[2] === 'collaborations') {
    $answer(200, ['count' => 1, 'items' => [$collaborationFull]]);
} elseif ($method === 'GET' && count($segments) === 4 && $segments[0] === 'organization' && $segments[2] === 'collaborations') {
    $answer(200, $collaborationFull);
} elseif (in_array($method, ['PUT', 'DELETE'], true) && $segments[0] === 'organization' && ($segments[2] ?? '') === 'collaborations') {
    $answer(200, []);
} elseif ($method === 'PATCH' && count($segments) === 2 && $segments[0] === 'invitation') {
    $answer(202, []);
} elseif ($method === 'POST' && count($segments) === 3 && $segments[0] === 'invitation' && $segments[2] === 'resend') {
    $answer(201, []);
} elseif ($method === 'PATCH' && count($segments) === 3 && $segments[0] === 'customer' && $segments[2] === 'resend-activation') {
    $answer(200, ['uuid' => 'CUSTOMER_UUID']);
} elseif (count($segments) === 2 && $segments[0] === 'account') {
    $method === 'PUT' ? $answer(200, []) : $answer(200, $account);
} elseif ($method === 'POST' && $segments === ['bank']) {
    $answer(201, ['uuid' => 'deposit-1']);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'bank') {
    $answer(200, $bankAccount);
} elseif ($method === 'PUT' && count($segments) === 2 && $segments[0] === 'bank') {
    $answer(200, ['transaction' => 'transaction-1']);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'bank' && $segments[2] === 'operations') {
    $answer(200, ['count' => count($operations), 'items' => $operations]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'custody') {
    $answer(200, array_values($wallets));
} elseif ($method === 'PUT' && count($segments) === 2 && $segments[0] === 'custody') {
    $answer(200, ['transaction' => 'transaction-2']);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'custody' && $segments[2] === 'portfolio') {
    $answer(200, $portfolio);
} elseif ($method === 'PATCH' && ((count($segments) === 3 && $segments[0] === 'custody') || (count($segments) === 2 && $segments[0] === 'transaction'))) {
    // the compliance acts on a wallet, or decides on a transaction
    $answer(200, []);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'custody') {
    $asset = $lookup(rawurldecode($segments[2]));
    if ($asset === null) {
        $error(404, 'unknown_asset');
    } else {
        $iso = strtolower(is_string($asset['iso']) ? $asset['iso'] : '');
        $answer(200, ($wallets[$iso] ?? wallet('wallet-' . $iso, $asset, 'address-' . $iso, '0')) + ['history' => history(1015.75)]);
    }
} elseif ($method === 'POST' && $segments === ['trading']) {
    $answer(201, ['tunnel' => 'ORDER_UUID', 'state' => 'REGISTERED']);
} elseif ($method === 'GET' && $segments === ['trading', 'orders']) {
    $answer(200, ['count' => count($orders), 'items' => array_values($orders)]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'trading') {
    $order = $orders[rawurldecode($segments[1])] ?? null;
    if ($order === null) {
        $error(404, 'unknown_order');
    } else {
        $answer(200, $order);
    }
} elseif ($method === 'GET' && $segments === ['transaction']) {
    $answer(200, ['count' => count($transactions), 'items' => array_values($transactions)]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'transaction') {
    $key = rawurldecode($segments[1]);
    $found = $transactions[$key] ?? null;
    foreach ($transactions as $transaction) {
        if ($transaction['reference'] === $key) {
            $found = $transaction;
        }
    }
    $found === null ? $error(404, 'unknown_transaction') : $answer(200, $found);
} elseif ($method === 'GET' && $segments === ['alert']) {
    // the compliance alerts of the organization
    $answer(200, ['count' => 1, 'items' => [['uuid' => 'ALERT_UUID', 'updatedAt' => 1701010800, 'createdAt' => 1701007200, 'state' => 'OPEN', 'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'hub' => null, 'name' => 'ACME'], 'user' => ['uuid' => 'CUSTOMER_UUID', 'account' => ['email' => 'jean@valjean.fr', 'firstname' => 'Jean', 'lastname' => 'Valjean', 'fin' => null], 'bot' => false], 'assignee' => null, 'severity' => 'WARNING', 'type' => 'SUSPICIOUS_ACTIVITY', 'description' => 'Two on-chain withdrawals to a new address within a minute', 'confidence' => 72, 'recommendation' => 'Ask the customer about the destination of the funds', 'factors' => ['velocity', 'new counterparty'], 'sources' => ['observation' => ['source' => 'custody', 'transaction' => 'WITHDRAWAL_TRANSACTION_UUID']], 'history' => [], 'incidentKey' => 'INCIDENT_KEY', 'risk_profile' => null]]]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'alert' && $segments[2] === 'inspect') {
    $answer(200, ['alert' => ['uuid' => 'ALERT_UUID', 'updatedAt' => 1701010800, 'createdAt' => 1701007200, 'state' => 'OPEN', 'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'state' => 'ENABLED', 'hub' => null, 'name' => 'ACME'], 'user' => ['uuid' => 'CUSTOMER_UUID', 'account' => ['email' => 'jean@valjean.fr', 'firstname' => 'Jean', 'lastname' => 'Valjean', 'fin' => null], 'bot' => false], 'assignee' => null, 'severity' => 'WARNING', 'type' => 'SUSPICIOUS_ACTIVITY', 'description' => 'Two on-chain withdrawals to a new address within a minute', 'confidence' => 72, 'recommendation' => 'Ask the customer about the destination of the funds', 'factors' => ['velocity', 'new counterparty'], 'sources' => ['observation' => ['source' => 'custody', 'transaction' => 'WITHDRAWAL_TRANSACTION_UUID']], 'history' => [], 'incidentKey' => 'INCIDENT_KEY'], 'user' => ['uuid' => 'CUSTOMER_UUID', 'bot' => false, 'identity_state' => 'VALIDATED', 'age' => 32, 'risk_profile' => null], 'context' => ['events_count' => 67, 'related_alerts_count' => 2, 'last_event_at' => '2023-11-26T13:00:00+00:00']]);
} elseif ($method === 'PATCH' && $segments[0] === 'alert' && in_array(count($segments), [2, 3], true)) {
    // an action of the compliance, or the reference of a declaration
    $answer(200, []);
} elseif ($segments[0] === 'intelligence' && ($segments[1] ?? '') === 'rule') {
    // the compliance rules of the organization: the rule of the documentation, its creation, a change, an import
    $ruleDoc = [
        'uuid' => 'RULE_UUID', 'updatedAt' => 1701010800, 'createdAt' => 1701007200, 'state' => 'ENABLED',
        'organization' => ['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'hub' => null, 'name' => 'ACME'], 'hub' => null,
        'label' => 'High-risk countries', 'content' => 'Refuse to enter into a relationship with a customer resident in a jurisdiction the FATF calls to act against.',
        'weight' => 200, 'pinned' => true, 'kindAffinity' => ['KYC', 'KYB'],
    ];
    $rest = array_slice($segments, 2);
    if ($method === 'GET' && $rest === []) {
        $answer(200, ['count' => 1, 'items' => [$ruleDoc]]);
    } elseif ($method === 'POST' && $rest === []) {
        $answer(201, ['uuid' => 'RULE_UUID']);
    } elseif ($method === 'POST' && $rest === ['bulk']) {
        $answer(201, ['status' => 'queued', 'count' => 2, 'jobs' => ['FIRST_JOB_UUID', 'SECOND_JOB_UUID']]);
    } elseif (count($rest) === 1 && $rest[0] !== 'RULE_UUID') {
        $error(404, 'unknown_rule');
    } elseif ($method === 'GET' && count($rest) === 1) {
        $answer(200, $ruleDoc);
    } elseif ($method === 'PUT' && count($rest) === 1) {
        $answer(200, []);
    } else {
        $error(404, 'unknown_route');
    }
} elseif ($segments[0] === 'hub' || array_slice($segments, 0, 2) === ['subscription', 'hub']) {
    // the hubs of the person: a hub, its members, its organizations, its subscription — the canonical ACME Group
    $hubDoc = ['uuid' => 'HUB_UUID', 'state' => 'ENABLED', 'name' => 'ACME Group', 'options' => []];
    $memberDoc = [
        'uuid' => 'MEMBERSHIP_UUID', 'createdAt' => 1_698_796_800, 'state' => 'ENABLED',
        'member' => ['uuid' => 'MANAGER_UUID', 'state' => 'ENABLED', 'login' => 'marie@acme.fr', 'account' => ['email' => 'marie@acme.fr', 'firstname' => 'Marie', 'lastname' => 'Dupont', 'fin' => null, 'phoneNumber' => 612345678, 'phoneZone' => '+33', 'address' => ['uuid' => 'ADDRESS_UUID', 'state' => 'CREATED', 'address' => '8 rue de la Paix, 75002 Paris']], 'bot' => false],
        'hub' => $hubDoc, 'roles' => ['ROLE_HUB_OWNER'],
    ];
    $text = static fn (string $fr, string $en): string => json_encode(['fr' => $fr, 'en' => $en], JSON_THROW_ON_ERROR);
    match (true) {
        $segments[0] === 'subscription' => $answer(200, [
            'label' => $text('Offre Growth', 'Growth offer'), 'description' => $text('Pour une organisation en croissance', 'For a growing organization'),
            'price' => 350, 'setupFee' => 0, 'cycle' => 'monthly',
            'features' => [['label' => $text('Utilisateurs CRM', 'CRM users'), 'description' => $text("Nombre d'utilisateurs du CRM", 'Number of CRM users'), 'data' => 20, 'isHidden' => false]],
            'enrollment' => ['state' => 'ENABLED', 'startedAt' => 1_698_796_800, 'nextAt' => 1_701_388_800],
        ]),
        $method === 'GET' && count($segments) === 1 => $answer(200, ['count' => 1, 'items' => [$hubDoc]]),
        $method === 'GET' && count($segments) === 2 => $answer(200, $hubDoc),
        $method === 'GET' && ($segments[2] ?? '') === 'memberships' && count($segments) === 3 => $answer(200, ['count' => 1, 'items' => [$memberDoc]]),
        $method === 'GET' && ($segments[2] ?? '') === 'memberships' => $answer(200, $memberDoc),
        $method === 'POST' && ($segments[2] ?? '') === 'memberships' => $answer(201, ['uuid' => 'MEMBERSHIP_UUID']),
        $method === 'GET' && ($segments[2] ?? '') === 'organizations' => $answer(200, ['count' => 1, 'items' => [['uuid' => 'YOUR_ORGANIZATION_SCOPE', 'createdAt' => 1_698_796_800, 'state' => 'ENABLED', 'name' => 'ACME', 'owner' => ['uuid' => 'MANAGER_UUID', 'login' => 'marie@acme.fr', 'firstname' => 'Marie', 'lastname' => 'Dupont']]]]),
        default => $answer(200, []),
    };
} elseif ($method === 'GET' && $segments === ['invoice']) {
    // the invoices of the organization
    $answer(200, ['count' => 1, 'items' => [['uuid' => 'INVOICE_UUID', 'updatedAt' => 1698800000, 'createdAt' => 1698796800, 'state' => 'PENDING', 'data' => ['title' => 'Customer invoice', 'emailTemplate' => 'Billing/Invoice/Business/Renewal', 'locale' => 'EN', 'address' => '12 rue de Rivoli, 75004 Paris, France', 'items' => [['label' => 'Subscription: Growth', 'amount' => 420, 'quantity' => 1, 'amountWithoutVat' => 350, 'serviceCost' => 0, 'vat' => 70]], 'invoice' => ['date' => '01/11/2023', 'number' => 'BTGN-4F7K2M9QX1ZD', 'payment' => [['mode' => 'sepa']]], 'customer' => ['firstname' => 'Marie', 'lastname' => 'Dupont', 'email' => 'marie@acme.fr'], 'organization' => ['name' => 'ACME', 'number' => '123456789', 'vat' => 'FR00123456789']], 'amount' => 420]]]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'invoice' && $segments[2] === 'download') {
    // the link to the PDF of an invoice, valid 150 seconds
    rawurldecode($segments[1]) === 'INVOICE_UUID' ? $answer(200, ['url' => 'https://example.com/invoices/INVOICE_UUID.pdf?signature=SIGNATURE']) : $error(404, 'unknown_invoice');
} elseif ($method === 'GET' && $segments === ['crypto', 'overview']) {
    // the dashboard of the organization of the scope
    $answer(200, ['at' => 1701003600, 'aum' => ['total' => 48210.37, 'month' => 4.12], 'clients' => ['active' => 12, 'new' => 2], 'performance' => ['value' => 3.42, 'market' => 5.1], 'staking' => ['revenues' => 1.63, 'apy' => 3.1], 'capital' => ['d' => [[1700996400, 48102.4], [1701000000, 48190.05], [1701003600, 48210.37]], 'w' => [[1700996400, 48102.4], [1701000000, 48190.05], [1701003600, 48210.37]], 'm' => [[1700996400, 48102.4], [1701000000, 48190.05], [1701003600, 48210.37]], 'y' => [[1700996400, 48102.4], [1701000000, 48190.05], [1701003600, 48210.37]], 'all' => [[1700996400, 48102.4], [1701000000, 48190.05], [1701003600, 48210.37]]], 'assets' => [['label' => 'Ethereum', 'value' => 61.42], ['label' => 'Bitcoin', 'value' => 30.15], ['label' => 'Euro', 'value' => 8.43]], 'alerts' => ['count' => 0, 'items' => []], 'transactions' => [['name' => 'Jean Valjean', 'action' => 'buy', 'asset' => 'ETH', 'amount' => 0.02437, 'value' => 50.0, 'date' => 1701003600], ['name' => 'Jean Valjean', 'action' => 'stake', 'asset' => 'ETH', 'amount' => 0.5, 'value' => null, 'date' => 1699318800]]]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'crypto' && $segments[1] === 'overview') {
    // the dashboard of a customer
    $answer(200, ['accounts' => ['euro' => 126.15, 'crypto' => 1120.18, 'staking' => 1017.38], 'capital' => ['d' => [[1700996400, 2240.12], [1701000000, 2262.89], [1701003600, 2263.71]], 'w' => [[1700996400, 2240.12], [1701000000, 2262.89], [1701003600, 2263.71]], 'm' => [[1700996400, 2240.12], [1701000000, 2262.89], [1701003600, 2263.71]], 'y' => [[1700996400, 2240.12], [1701000000, 2262.89], [1701003600, 2263.71]], 'all' => [[1700996400, 2240.12], [1701000000, 2262.89], [1701003600, 2263.71]]], 'assets' => [['label' => 'Ethereum', 'value' => 67.38], ['label' => 'Bitcoin', 'value' => 27.05], ['label' => 'Euro', 'value' => 5.57]]]);
} elseif ($segments[0] === 'identity' && in_array($segments[1] ?? '', ['survey', 'documents', 'renew'], true)) {
    // the verification of a person or a business: questionnaire, documents, review, renewal
    match (true) {
        $method === 'POST' && $segments[1] === 'survey' && count($segments) === 3 => $answer(201, ['url' => 'https://example.com/verification/SESSION_ID']),
        $method === 'POST' && $segments[1] === 'documents' && count($segments) === 3 => $answer(201, []),
        $method === 'GET' && $segments[1] === 'documents' && count($segments) === 4 => $answer(200, ['data' => ['JVBERi0xLjQK']]),
        $method === 'PATCH' && $segments[1] === 'documents' && count($segments) === 4 => $answer(200, []),
        $method === 'PATCH' && $segments[1] === 'renew' && count($segments) === 4 => $answer(200, ['status' => 'reset']),
        default => $error(404, 'not_found'),
    };
} elseif ($segments[0] === 'applications' && ($segments[1] ?? '') === 'extensions') {
    // the store of extensions, and the course of an installed one
    $extension = [
        'uuid' => 'EXTENSION_UUID', 'state' => 'ENABLED', 'name' => 'auto-trading', 'category' => 'AI',
        'label' => ['fr' => 'Trading automatique', 'en' => 'Automated trading'], 'description' => ['fr' => 'Un robot qui investit', 'en' => 'A bot that invests'],
        'config' => ['version' => '1.0.0', 'url' => 'www.bitgen.com', 'access' => '/autotrading', 'logo' => 'data:image/svg+xml;base64,PHN2Zy8+', 'banner' => 'data:image/png;base64,iVBORw0='],
        'price' => ['setup' => 0, 'amount' => 350, 'cycle' => 'monthly', 'by' => 'organization'],
    ];
    $action = $segments[3] ?? null;
    if ($method === 'GET' && count($segments) === 2) {
        $answer(200, ['count' => 1, 'items' => [$extension]]);
    } elseif ($method === 'GET' && count($segments) === 3) {
        $answer(200, array_merge($extension, ['uuid' => rawurldecode($segments[2])]));
    } elseif ($method === 'PATCH' && $action === 'activate') {
        $answer(200, ['state' => 'ENABLED']);
    } elseif ($method === 'PATCH' && $action === 'suspend') {
        $answer(200, ['ending' => 'SUSPEND', 'endingAt' => 1_702_000_000]);
    } elseif ($method === 'PATCH' && $action === 'cancel') {
        $answer(200, []);
    } else {
        $error(404, 'not_found');
    }
} elseif (count($segments) === 3 && $segments[0] === 'applications' && $segments[1] !== 'core' && in_array($segments[2], ['core', 'apps', 'extension'], true)) {
    // what an organization installed: its connectors, and its extensions
    $settings = [
        'CUSTODY' => ['enabled' => true, 'provider' => 'fireblocks', 'config' => [
            ['name' => 'apiKey', 'data' => ['type' => 'password', 'value' => '***']],
            ['name' => 'webhook_receiver', 'data' => ['type' => 'webhook', 'value' => 'https://api.bitgen.com/custody/webhooks/TOKEN']],
        ]],
        'AML' => ['enabled' => true, 'provider' => 'scorechain', 'config' => [
            ['name' => 'api_key', 'data' => ['type' => 'password', 'value' => '***']],
            ['name' => 'threshold', 'data' => ['type' => 'int', 'value' => 50]],
        ]],
        'STAKING' => ['enabled' => true, 'provider' => null, 'config' => []],
    ];
    $application = [
        'uuid' => 'APPLICATION_UUID', 'createdAt' => 1_700_000_000, 'state' => 'ENABLED', 'mode' => 'APP',
        'extension' => ['uuid' => 'EXTENSION_UUID', 'state' => 'ENABLED'],
        'bot' => ['uuid' => 'BOT_UUID', 'state' => 'ENABLED', 'login' => 'bot_xTsIUym8872s@YOUR_ORGANIZATION_SCOPE', 'bot' => true],
        'nextPaymentAt' => 1_702_592_000, 'ending' => null, 'endingAt' => null, 'config' => '{}', 'token' => null,
    ];
    match (true) {
        $method === 'GET' && $segments[2] === 'core' => $answer(200, $settings),
        $method === 'PUT' && $segments[2] === 'core' => $answer(200, []),
        $method === 'GET' && $segments[2] === 'apps' => $answer(200, ['count' => 1, 'items' => [$application]]),
        $method === 'POST' && $segments[2] === 'extension' => $answer(201, ['uuid' => 'APPLICATION_UUID']),
        default => $error(404, 'not_found'),
    };
} elseif ($method === 'GET' && $segments === ['applications', 'core']) {
    $query = [];
    parse_str((string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_QUERY), $query);
    $wanted = isset($query['asset']) && is_string($query['asset']) ? $lookup($query['asset']) : null;
    if (isset($query['asset']) && $wanted === null) {
        $error(404, 'unknown_asset');
    } else {
        $items = array_values(array_filter($cores, static fn (array $core): bool => (!isset($query['type']) || $core['type'] === $query['type'])
            && (!isset($query['state']) || $core['state'] === $query['state'])
            && ($wanted === null || (is_array($core['asset']) ? $core['asset']['uuid'] : null) === $wanted['uuid'])));
        $answer(200, ['count' => count($items), 'items' => $items]);
    }
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'applications' && $segments[1] === 'core') {
    $core = $cores[rawurldecode($segments[2])] ?? null;
    $core === null ? $error(404, 'unknown_core') : $answer(200, $core);
} elseif ($method === 'POST' && $segments === ['staking']) {
    $answer(201, ['uuid' => 'MOVEMENT_UUID']);
} elseif ($method === 'GET' && $segments === ['staking']) {
    $answer(200, ['count' => 1, 'items' => [$movement]]);
} elseif ($method === 'GET' && $segments === ['staking', 'movements']) {
    $answer(200, ['count' => 0, 'items' => []]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'staking') {
    rawurldecode($segments[1]) === 'MOVEMENT_UUID' ? $answer(200, $movement) : $error(404, 'unknown_staking_movement');
} elseif ($method === 'PUT' && count($segments) === 3 && $segments[0] === 'staking' && in_array($segments[2], ['rewards', 'unstake'], true)) {
    $answer(200, []);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'staking' && $segments[2] === 'operations') {
    $answer(200, ['count' => count($stakingOperations), 'items' => $stakingOperations]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'staking' && $segments[2] === 'portfolio') {
    $answer(200, $stakingPortfolio);
} elseif ($method === 'POST' && count($segments) === 4 && $segments[0] === 'webhook' && $segments[1] === 'security' && $segments[3] === 'activate') {
    $answer(201, []);
} elseif ($method === 'PATCH' && count($segments) === 3 && $segments[0] === 'webhook' && $segments[1] === 'security') {
    $answer(200, []);
} elseif ($method === 'PATCH' && count($segments) === 4 && $segments[0] === 'webhook' && $segments[1] === 'security' && $segments[3] === 'regenerate') {
    $answer(200, []);
} elseif ($method === 'GET' && $segments === ['webhook']) {
    $answer(200, ['count' => count($webhookTypes), 'items' => array_values($webhookTypes)]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'webhook') {
    $type = $webhookTypes[rawurldecode($segments[1])] ?? null;
    $type === null ? $error(404, 'unknown_webhook') : $answer(200, $type);
} elseif ($method === 'POST' && $segments === ['webhooks']) {
    $answer(201, ['uuid' => 'SUBSCRIBER_UUID']);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'webhooks') {
    $answer(200, $subscriptions);
} elseif ($method === 'DELETE' && count($segments) === 2 && $segments[0] === 'webhooks') {
    $answer(200, []);
} elseif ($method === 'POST' && count($segments) === 2 && $segments[0] === 'webhooks') {
    $answer(201, []);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'webhooks' && $segments[2] === 'logs') {
    $answer(200, ['count' => count($deliveries), 'items' => $deliveries]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'organization' && $segments[2] === 'apikeys') {
    $answer(200, ['count' => count($apikeys), 'items' => array_values($apikeys)]);
} elseif ($method === 'POST' && count($segments) === 3 && $segments[0] === 'organization' && $segments[2] === 'apikeys') {
    $answer(201, ['apiKey' => 'NEW_API_KEY_SECRET', 'name' => 'backend']);
} elseif ($method === 'DELETE' && count($segments) === 4 && $segments[0] === 'organization' && $segments[2] === 'apikeys') {
    isset($apikeys[rawurldecode($segments[3])]) ? $answer(200, []) : $error(404, 'unknown_apikey');
} elseif ($method === 'GET' && count($segments) === 4 && $segments[0] === 'organization' && $segments[2] === 'apikeys') {
    $key = $apikeys[rawurldecode($segments[3])] ?? null;
    $key === null ? $error(404, 'unknown_apikey') : $answer(200, $key);
} elseif ($method === 'GET' && count($segments) === 5 && $segments[0] === 'organization' && $segments[2] === 'apikeys' && $segments[4] === 'logs') {
    $answer(200, ['count' => count($apikeyLogs), 'items' => $apikeyLogs]);
} elseif ($method === 'POST' && $segments === ['bot']) {
    $answer(201, ['uuid' => 'BOT_UUID']);
} elseif ($method === 'GET' && $segments === ['bot']) {
    $answer(200, ['count' => count($bots), 'items' => array_values($bots)]);
} elseif ($method === 'GET' && count($segments) === 3 && $segments[0] === 'bot' && $segments[2] === 'assign') {
    $answer(200, ['count' => 1, 'items' => [$botModule]]);
} elseif (in_array($method, ['PATCH', 'DELETE'], true) && count($segments) === 4 && $segments[0] === 'bot' && $segments[2] === 'assign') {
    $answer(200, ['uuid' => rawurldecode($segments[1])]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'bot') {
    $bot = $bots[rawurldecode($segments[1])] ?? null;
    $bot === null ? $error(404, 'unknown_bot') : $answer(200, $bot);
} elseif ($method === 'DELETE' && count($segments) === 2 && $segments[0] === 'bot') {
    $answer(200, ['uuid' => rawurldecode($segments[1])]);
} elseif ($method === 'POST' && $segments === ['extension', 'autotrading', 'strategy']) {
    $answer(201, ['uuid' => 'STRATEGY_UUID']);
} elseif ($method === 'GET' && $segments === ['extension', 'autotrading', 'strategies']) {
    $answer(200, ['count' => count($strategies), 'items' => array_values($strategies)]);
} elseif ($method === 'GET' && $segments === ['extension', 'autotrading', 'portfolio']) {
    $answer(200, $strategyCurves + ['strategies' => 1, 'value' => '162.81', 'engaged' => '150.00', 'unrealised' => '12.81', 'realisedGains' => '0.00']);
} elseif ($method === 'GET' && count($segments) === 5 && $segments[0] === 'extension' && $segments[1] === 'autotrading' && $segments[4] === 'history') {
    $answer(200, $strategyCurves + [
        'value' => '162.81', 'engaged' => '150.00', 'unrealised' => '12.81', 'realisedGains' => '0.00', 'trades' => 2,
        'distribution' => [
            ['asset' => 'ETH', 'amount' => '101.58', 'percent' => 62.39],
            ['asset' => 'BTC', 'amount' => '61.23', 'percent' => 37.61],
        ],
    ]);
} elseif ($method === 'GET' && count($segments) === 5 && $segments[0] === 'extension' && $segments[1] === 'autotrading' && $segments[4] === 'journal') {
    $answer(200, ['count' => count($strategyJournal), 'items' => $strategyJournal]);
} elseif ($method === 'GET' && count($segments) === 4 && $segments[0] === 'extension' && $segments[1] === 'autotrading' && $segments[2] === 'strategy') {
    $strategy = $strategies[rawurldecode($segments[3])] ?? null;
    $strategy === null ? $error(404, 'unknown_strategy') : $answer(200, $strategy);
} elseif (in_array($method, ['PUT', 'PATCH'], true) && count($segments) === 4 && $segments[0] === 'extension' && $segments[1] === 'autotrading' && $segments[2] === 'strategy') {
    $answer(200, []);
} elseif ($method === 'GET' && $segments === ['asset']) {
    $answer(200, ['count' => count($assets), 'items' => array_values($assets)]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'asset') {
    $asset = $lookup(rawurldecode($segments[1]));
    if ($asset === null) {
        $error(404, 'unknown_asset');
    } else {
        $answer(200, $asset);
    }
} elseif ($method === 'GET' && $segments === ['ticker']) {
    $answer(200, ['count' => count($assets), 'items' => array_map(static fn (array $a): array => ['iso' => $a['iso'], 'ticker' => $a['ticker']], array_values($assets))]);
} elseif ($method === 'GET' && count($segments) === 2 && $segments[0] === 'ticker') {
    $asset = $lookup(rawurldecode($segments[1]));
    if ($asset === null) {
        $error(404, 'unknown_asset');
    } else {
        $answer(200, ['iso' => $asset['iso'], 'ticker' => $asset['ticker'], 'history' => $asset['history']]);
    }
} else {
    http_response_code(500);
    echo 'Internal Server Error';
}
