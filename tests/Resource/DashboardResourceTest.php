<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\CustomerDashboard;
use Bitgen\Sdk\Model\DashboardAction;
use Bitgen\Sdk\Model\OrganizationDashboard;
use Bitgen\Sdk\Resource\DashboardResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** `$client->dashboard` (contract § 11 undecies): the dashboard of an organization and of a customer */
final class DashboardResourceTest extends TestCase
{
    use ModelShape;

    private const TOKEN = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    private const USER = '3c9e7a51-2b4d-4f6a-8e1c-5d7b9a0f2e48';
    private const HISTORY = ['d' => [[1796150000, 3861.54]], 'w' => [[1796150001, 3861.55]], 'm' => [[1796150002, 3861.56]], 'y' => [[1796150003, 3861.57]], 'all' => [[1796150004, 3861.58]]];
    private const ALERT = [
        'uuid' => 'alert-uuid', 'updatedAt' => 1796140001, 'createdAt' => 1796140000, 'state' => 'OPEN',
        'organization' => ['uuid' => 'org-uuid', 'name' => 'ACME'], 'user' => ['uuid' => 'user-uuid'], 'assignee' => null,
        'severity' => 'WARNING', 'type' => 'KYT', 'description' => 'A deposit from a mixer', 'confidence' => 82,
        'recommendation' => 'Freeze the wallet', 'factors' => ['mixer'], 'sources' => ['observation' => ['kind' => 'deposit']],
        'history' => [], 'incidentKey' => 'incident-1',
    ];
    /** A realistic `GET /crypto/overview` — no value is the default of its type, and what no model keeps */
    private const ORGANIZATION_BOARD = [
        'at' => 1796150000,
        'aum' => ['total' => 3861.54, 'month' => 2.5],
        'clients' => ['active' => 9, 'new' => 1],
        'performance' => ['value' => -4.51, 'market' => 14.65],
        'staking' => ['revenues' => 374.42, 'apy' => 3.1],
        'capital' => self::HISTORY,
        'assets' => [['label' => 'Ethereum', 'value' => 62.5], ['label' => 'Euro', 'value' => 37.5]],
        'alerts' => ['count' => 2, 'items' => [self::ALERT]],
        'transactions' => [
            ['name' => 'Jane Doe', 'action' => 'deposit', 'asset' => 'EUR', 'amount' => 500, 'value' => 500, 'date' => 1796140000],
            ['name' => '', 'action' => 'claim', 'asset' => 'ETH', 'amount' => 0.002, 'value' => null, 'date' => 1796130000],
        ],
        'somethingNew' => true,
    ];
    private const CUSTOMER_BOARD = [
        'accounts' => ['euro' => 120.5, 'crypto' => 980.12, 'staking' => 12.3],
        'capital' => self::HISTORY,
        'assets' => [['label' => 'Euro', 'value' => 100]],
    ];

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function dashboard(bool $signedIn): DashboardResource
    {
        $credentials = $signedIn ? new SessionCredentials(null, null, false, self::TOKEN) : 'a-long-api-key';

        return new DashboardResource(new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua'));
    }

    public function testTheOrganizationDashboardIsMappedWhole(): void
    {
        $this->transport->willAnswer(200, self::json(self::ORGANIZATION_BOARD));
        $board = $this->dashboard(false)->organization();

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/crypto/overview', $this->transport->last()['url']);
        self::assertSame('a-long-api-key', $this->transport->last()['headers']['Api-key']);
        self::assertInstanceOf(OrganizationDashboard::class, $board);
        // field for field and in order, written by hand — `somethingNew` of the body must not appear
        self::assertSame([
            'at' => 1796150000,
            'aum' => ['total' => 3861.54, 'month' => 2.5],
            'clients' => ['active' => 9, 'new' => 1],
            'performance' => ['value' => -4.51, 'market' => 14.65],
            'staking' => ['revenues' => 374.42, 'apy' => 3.1],
            'capital' => self::HISTORY,
            'assets' => [['label' => 'Ethereum', 'value' => 62.5], ['label' => 'Euro', 'value' => 37.5]],
            'alerts' => ['count' => 2, 'items' => [[
                'uuid' => 'alert-uuid', 'state' => 'OPEN', 'severity' => 'WARNING', 'type' => 'KYT', 'description' => 'A deposit from a mixer',
                'confidence' => 82, 'recommendation' => 'Freeze the wallet', 'factors' => ['mixer'], 'sources' => ['observation' => ['kind' => 'deposit']],
                'history' => [], 'incidentKey' => 'incident-1', 'createdAt' => 1796140000, 'updatedAt' => 1796140001,
                'user' => ['uuid' => 'user-uuid'], 'assignee' => null, 'organization' => ['uuid' => 'org-uuid', 'name' => 'ACME'],
            ]]],
            'transactions' => [
                ['name' => 'Jane Doe', 'action' => DashboardAction::DEPOSIT, 'asset' => 'EUR', 'amount' => 500, 'value' => 500, 'date' => 1796140000],
                ['name' => '', 'action' => DashboardAction::CLAIM, 'asset' => 'ETH', 'amount' => 0.002, 'value' => null, 'date' => 1796130000],
            ],
        ], self::shapeOf($board));
        // integers of the body are read as floats: JSON alone would not tell 500 from 500.0
        self::assertSame(500.0, $board->transactions[0]->amount);
        self::assertSame(500.0, $board->transactions[0]->value);
        self::assertNull($board->transactions[1]->value);
        self::assertSame(82.0, $board->alerts->items[0]->confidence);
    }

    public function testTheOrganizationDashboardOfAPersonBelowAnEmployeeIsTheirOwn(): void
    {
        $this->transport->willAnswer(200, self::json(self::CUSTOMER_BOARD));
        $board = $this->dashboard(true)->organization();

        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        self::assertInstanceOf(CustomerDashboard::class, $board);
        self::assertSame(12.3, $board->accounts->staking);
    }

    public function testTheCustomerDashboardIsMappedWhole(): void
    {
        $this->transport->willAnswer(200, self::json(self::CUSTOMER_BOARD));
        $board = $this->dashboard(false)->customer(self::USER);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/crypto/overview/' . self::USER, $this->transport->last()['url']);
        self::assertSame([
            'accounts' => ['euro' => 120.5, 'crypto' => 980.12, 'staking' => 12.3],
            'capital' => self::HISTORY,
            'assets' => [['label' => 'Euro', 'value' => 100]],
        ], self::shapeOf($board));
        self::assertSame(100.0, $board->assets[0]->value);

        $this->transport->willAnswer(200, self::json(self::CUSTOMER_BOARD));
        $this->dashboard(true)->customer(Customer::fromArray(['uuid' => self::USER]));
        self::assertSame('https://api.test/crypto/overview/' . self::USER, $this->transport->last()['url']);
    }

    public function testAnEmptyDashboardHasNoShareAndNoOperation(): void
    {
        $this->transport->willAnswer(200, self::json(['accounts' => ['euro' => 0, 'crypto' => 0, 'staking' => 0], 'capital' => self::HISTORY, 'assets' => []]));
        $board = $this->dashboard(false)->customer(self::USER);
        self::assertSame([], $board->assets);
        self::assertSame(0.0, $board->accounts->euro);
    }

    public function testAnUnknownCustomerSurfacesAsTheApiSaysIt(): void
    {
        $this->transport->willAnswer(404, self::json(['error' => true, 'message' => 'unknown_overview', 'code' => 404]));
        try {
            $this->dashboard(false)->customer(self::USER);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(404, $e->status);
            self::assertSame('unknown_overview', $e->errorCode);
        }
    }

    public function testThePersonIsAPathSegmentAndAnEmptyOneIsRefused(): void
    {
        $this->transport->willAnswer(200, self::json(self::CUSTOMER_BOARD));
        $this->dashboard(false)->customer('a/b');
        self::assertSame('https://api.test/crypto/overview/a%2Fb', $this->transport->last()['url']);

        $sent = count($this->transport->requests);
        foreach (['', ' ', '.', '..'] as $bad) {
            try {
                $this->dashboard(false)->customer($bad);
                self::fail('expected an InvalidArgumentException for "' . $bad . '"');
            } catch (InvalidArgumentException) {
            }
        }
        try {
            $this->dashboard(false)->customer(Customer::fromArray(['uuid' => '']));
            self::fail('expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('user must be a non-empty uuid, or a model with a non-empty uuid', $e->getMessage());
        }
        self::assertCount($sent, $this->transport->requests);
    }
}
