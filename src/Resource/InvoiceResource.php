<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Invoice;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * `/invoice` — the invoices of the organization (`$client->invoice`), with an API key or a session. Creating,
 * settling or sending one again is for BITGEN only.
 */
class InvoiceResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The invoices of the organization of the scope. With a session, what the person sees depends on their role: all
     * of them from compliance administrator up, those of the customers below, their own for a customer.
     *
     * @return Page<Invoice>
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function list(?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(Cast::answer($this->http->get('/invoice', ['offset' => $offset, 'limit' => $limit])), Invoice::fromArray(...));
    }

    /**
     * A link to the PDF of an invoice, valid 150 seconds: open it at once, never store it
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function download(string|Invoice $invoice): string
    {
        $uuid = $invoice instanceof Invoice ? $invoice->uuid : $invoice;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('invoice must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return Cast::string(Cast::answer($this->http->get('/invoice/' . Path::segment($uuid, 'invoice') . '/download')), 'url');
    }
}
