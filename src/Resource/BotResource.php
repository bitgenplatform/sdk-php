<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Bot;
use Bitgen\Sdk\Model\BotApplication;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Path;
use InvalidArgumentException;

/**
 * `/bot` — the technical customers the organization runs for its own account, and the modules they serve
 * (`$client->bot`). A bot is left out of the assets under management and of the customer count, it does not
 * appear among the customers or in the journal of transactions, and it cannot sign in.
 *
 * `list()` and `get()` answer the identity of a bot and its modules, and nothing more: the details of the
 * account behind it are read through `$client->customer`.
 */
class BotResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Creates a bot in the organization — takes nothing: the platform writes the login, the name and a validated identity
     *
     * @throws BitgenException the API answered an error, or no HTTP answer was received
     */
    public function create(): Created
    {
        return Created::fromArray(Cast::answer($this->http->post('/bot')));
    }

    /**
     * The bots of the organization, each with the modules it serves — the closed ones with `$includeClosed`
     *
     * @return Page<Bot>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?bool $includeClosed = null, ?int $offset = null, ?int $limit = null): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/bot', ['includeClosed' => $includeClosed, 'offset' => $offset, 'limit' => $limit])),
            Bot::fromArray(...),
        );
    }

    /**
     * One bot, by uuid or by model — a closed bot stays readable; the same fields as `list()`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Bot|Created $bot): Bot
    {
        return Bot::fromArray(Cast::answer($this->http->get('/bot/' . $this->segment($bot))));
    }

    /**
     * Attaches the bot to a module. A module is served by one bot at most; attaching the same bot again changes nothing
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function assign(string|Bot|Created $bot, string|BotApplication $module): void
    {
        $this->http->patch('/bot/' . $this->segment($bot) . '/assign/' . $this->moduleSegment($module));
    }

    /**
     * Detaches the bot from a module — a module it does not serve changes nothing
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function detach(string|Bot|Created $bot, string|BotApplication $module): void
    {
        $this->http->delete('/bot/' . $this->segment($bot) . '/assign/' . $this->moduleSegment($module));
    }

    /**
     * The modules this bot serves — not paginated: `count` is the length of the list
     *
     * @return Page<BotApplication>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function modules(string|Bot|Created $bot): Page
    {
        return Page::fromArray(
            Cast::answer($this->http->get('/bot/' . $this->segment($bot) . '/assign')),
            BotApplication::fromArray(...),
        );
    }

    /**
     * Closes the bot. It must serve no module and hold no open position
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function close(string|Bot|Created $bot): void
    {
        $this->http->delete('/bot/' . $this->segment($bot));
    }

    private function segment(string|Bot|Created $bot): string
    {
        return Path::segment(is_string($bot) ? $bot : $bot->uuid, 'bot');
    }

    private function moduleSegment(string|BotApplication $module): string
    {
        return Path::segment(is_string($module) ? $module : $module->uuid, 'module');
    }
}
