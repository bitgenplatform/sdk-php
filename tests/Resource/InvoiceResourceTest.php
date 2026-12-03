<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\Invoice;
use Bitgen\Sdk\Model\InvoiceState;
use Bitgen\Sdk\Resource\InvoiceResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InvoiceResourceTest extends TestCase
{
    use ModelShape;
    use TypeErrors;

    private const UUID = '8b2f4c6d-1e3a-4b5c-9d7e-0f1a2b3c4d5e';
    private const TOKEN = 'session-access-token';
    private const LINK = 'https://storage.example.com/invoices/invoice.pdf?signature=abc';

    /** A realistic `GET /invoice` item (contract § 11 duodecies), keys in the order the API sends them */
    public const INVOICE = [
        'uuid' => self::UUID, 'updatedAt' => 1777910170, 'createdAt' => 1777025970, 'state' => 'PAID',
        'data' => [
            'title' => 'Customer invoice', 'emailTemplate' => 'Billing/Invoice/Business/Activation', 'locale' => 'EN',
            'address' => '1 rue de la Paix, 75002 Paris, France',
            'items' => [
                ['label' => 'Subscription', 'amount' => 4200, 'quantity' => 1, 'amountWithoutVat' => 3500, 'serviceCost' => 0, 'vat' => 700],
                ['label' => 'Service', 'amount' => 1174.8, 'quantity' => 2, 'amountWithoutVat' => 979, 'serviceCost' => 12.5, 'vat' => 0.63],
            ],
            'invoice' => ['date' => '24/04/2026', 'number' => 'BTGN-EXAMPLE0001', 'payment' => [['mode' => 'sepa']]],
            'customer' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
            'organization' => ['name' => 'ACME', 'number' => '123456789', 'vat' => 'FR00123456789'],
        ],
        'amount' => 6349.6,
        'somethingNew' => true,
    ];

    private FakeTransport $transport;
    private InvoiceResource $invoices;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->invoices = new InvoiceResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function testListSendsThePageAndMapsTheInvoicesWhole(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 3, 'items' => [self::INVOICE]]));
        $page = $this->invoices->list(offset: 10, limit: 50);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/invoice?offset=10&limit=50', $this->transport->last()['url']);
        self::assertSame(3, $page->count);
        self::assertInstanceOf(Invoice::class, $page->items[0]);
        self::assertSame(InvoiceState::PAID, $page->items[0]->state);
        self::assertSame(4200.0, $page->items[0]->data->items[0]->amount);   // a float, the API having sent 4200
        self::assertSame([
            'uuid' => self::UUID,
            'state' => 'PAID',
            'amount' => 6349.6,
            'data' => [
                'title' => 'Customer invoice',
                'locale' => 'EN',
                'address' => '1 rue de la Paix, 75002 Paris, France',
                'items' => [
                    // json_encode writes a whole float as an integer: 4200.0 reads back as 4200
                    ['label' => 'Subscription', 'amount' => 4200, 'quantity' => 1, 'amountWithoutVat' => 3500, 'serviceCost' => 0, 'vat' => 700],
                    ['label' => 'Service', 'amount' => 1174.8, 'quantity' => 2, 'amountWithoutVat' => 979, 'serviceCost' => 12.5, 'vat' => 0.63],
                ],
                'invoice' => ['date' => '24/04/2026', 'number' => 'BTGN-EXAMPLE0001', 'payment' => [['mode' => 'sepa']]],
                'customer' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
                'organization' => ['name' => 'ACME', 'number' => '123456789', 'vat' => 'FR00123456789'],
            ],
            'createdAt' => 1777025970,
            'updatedAt' => 1777910170,
        ], self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->invoices->list();
        self::assertSame('https://api.test/invoice', $this->transport->last()['url']);
    }

    public function testTheStatesAreTheThreeOfTheApi(): void
    {
        self::assertSame(['PENDING', 'PAID', 'CANCELLED'], InvoiceState::VALUES);
    }

    public function testTheInvoiceOfACustomerHasNoOrganization(): void
    {
        $customer = self::INVOICE;
        unset($customer['data']['organization']);
        $customer['state'] = 'PENDING';
        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [$customer]]));

        $invoice = $this->invoices->list()->items[0];
        self::assertNull($invoice->data->organization);
        self::assertSame(InvoiceState::PENDING, $invoice->state);
        self::assertSame('Jane', $invoice->data->customer->firstname);
    }

    public function testDownloadAnswersTheLinkAloneWithAKeyOrASession(): void
    {
        $this->transport->willAnswer(200, self::json(['url' => self::LINK]));
        self::assertSame(self::LINK, $this->invoices->download(self::UUID));
        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/invoice/' . self::UUID . '/download', $this->transport->last()['url']);

        $this->transport->willAnswer(200, self::json(['count' => 1, 'items' => [self::INVOICE]]));
        $invoice = $this->invoices->list()->items[0];
        $session = new InvoiceResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, self::TOKEN), 'https://api.test', 1000, 'ua'));
        $this->transport->willAnswer(200, self::json(['url' => self::LINK]));
        self::assertSame(self::LINK, $session->download($invoice));
        self::assertSame('https://api.test/invoice/' . self::UUID . '/download', $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);

        $this->transport->willAnswer(200, self::json(['url' => self::LINK]));
        $this->invoices->download('a/b');
        self::assertSame('https://api.test/invoice/a%2Fb/download', $this->transport->last()['url']);
    }

    public function testApiErrorsBecomeBitgenExceptions(): void
    {
        $cases = [
            [404, 'unknown_invoice', fn () => $this->invoices->download(self::UUID)],
            [403, 'invalid_api_key', fn () => $this->invoices->download(self::UUID)],
            [403, 'invoice_download_forbidden', fn () => $this->invoices->download(self::UUID)],
            [412, 'invoice_pdf_not_compiled', fn () => $this->invoices->download(self::UUID)],
            [403, 'forbidden_permission', fn () => $this->invoices->list()],
        ];
        foreach ($cases as [$status, $code, $call]) {
            $this->transport->willAnswer($status, self::json(['error' => true, 'message' => $code, 'code' => $status]));
            try {
                $call();
                self::fail('expected a BitgenException');
            } catch (BitgenException $e) {
                self::assertSame($status, $e->status);
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testAnEmptyOrDotReferenceIsRefusedBeforeAnyRequest(): void
    {
        $cases = [
            ['', 'invoice must be a non-empty uuid, or a model with a non-empty uuid'],
            ['  ', 'invoice must be a non-empty uuid, or a model with a non-empty uuid'],
            ['..', 'invoice must not be "." or ".."'],
        ];
        foreach ($cases as [$invoice, $message]) {
            try {
                $this->invoices->download($invoice);
                self::fail('expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        self::assertTypeError(fn () => $this->invoices->download(42)); // @phpstan-ignore argument.type
        self::assertSame([], $this->transport->requests);
    }
}
