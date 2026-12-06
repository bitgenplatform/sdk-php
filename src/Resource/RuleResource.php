<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Rule;
use Bitgen\Sdk\Model\RuleImport;
use Bitgen\Sdk\Model\RuleImportFile;
use Bitgen\Sdk\Page;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * `/intelligence/rule` — the compliance rules of the organization (`$client->rule`), the knowledge its analysis reads.
 * A key or a session: `intelligence.read` lists and reads, `intelligence.write` creates, changes and imports.
 */
class RuleResource
{
    /** `label` is a `varchar(150)` column */
    private const LABEL_MAX = 150;
    /** The analysis reads at most 20 000 characters of rules, 16 of them per rule besides its label and its content */
    private const KNOWLEDGE_MAX = 20000;
    private const KNOWLEDGE_PER_RULE = 16;
    /** `weight` is a signed integer column */
    private const WEIGHT_MIN = -2147483648;
    private const WEIGHT_MAX = 2147483647;
    /** What the API accepts in one import, and what a request may carry through the proxy */
    private const FILES_MAX = 10;
    private const FILE_MAX_BYTES = 5 * 1024 * 1024;
    private const BODY_MAX_BYTES = 20 * 1024 * 1024;
    private const STATES = ['ENABLED', 'DISABLED'];
    private const FIELDS = 'label, content, weight, kindAffinity, state and pinned';

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * The rules of the organization of the scope, the heaviest first. `$state` is `RuleState::ENABLED` or
     * `RuleState::DISABLED`.
     *
     * @return Page<Rule>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function list(?string $state = null, ?bool $pinned = null, ?int $offset = null, ?int $limit = null): Page
    {
        $query = [
            'state' => $state === null ? null : Enum::ensure($state, self::STATES, 'state'),
            'pinned' => $pinned,
            'offset' => $offset,
            'limit' => $limit,
            'organization' => $this->http->scope(),
        ];

        return Page::fromArray(Cast::answer($this->http->get('/intelligence/rule', $query)), Rule::fromArray(...));
    }

    /**
     * One rule of the organization
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function get(string|Rule|Created $rule): Rule
    {
        return Rule::fromArray(Cast::answer($this->http->get($this->path($rule))));
    }

    /**
     * Creates a rule in the organization of the scope. Not given: `weight` 100, `kindAffinity` empty (every kind),
     * `state` `ENABLED`, `pinned` false.
     *
     * @param list<string>|null $kindAffinity the kinds of operations the rule applies to
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function create(
        string $label,
        string $content,
        ?int $weight = null,
        ?array $kindAffinity = null,
        ?string $state = null,
        ?bool $pinned = null,
    ): Created {
        $body = self::fields($label, $content, $weight, $kindAffinity, $state, $pinned);
        $body['organization'] = $this->http->scope();

        return Created::fromArray(Cast::answer($this->http->post('/intelligence/rule', $body)));
    }

    /**
     * Changes the fields given, and only them — at least one
     *
     * @param list<string>|null $kindAffinity the kinds of operations the rule applies to
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function update(
        string|Rule|Created $rule,
        ?string $label = null,
        ?string $content = null,
        ?int $weight = null,
        ?array $kindAffinity = null,
        ?string $state = null,
        ?bool $pinned = null,
    ): void {
        $path = $this->path($rule);
        $body = self::fields($label, $content, $weight, $kindAffinity, $state, $pinned);
        if ($body === []) {
            throw new InvalidArgumentException('update needs at least one of ' . self::FIELDS);
        }
        $this->http->put($path, $body);
    }

    /**
     * Queues PDFs whose rules BITGEN extracts — each a string (base64 or a `data:` URI) or a `RuleImportFile`
     *
     * @param list<string|RuleImportFile> $files 1 to 10 PDF
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function import(array $files): RuleImport
    {
        $body = ['files' => self::files($files), 'organization' => $this->http->scope()];
        if (strlen(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) > self::BODY_MAX_BYTES) {
            throw new InvalidArgumentException('the import is larger than the 20 MiB a request may carry: split it into several imports');
        }

        return RuleImport::fromArray(Cast::answer($this->http->post('/intelligence/rule/bulk', $body)));
    }

    /**
     * The fields of a rule to send, each checked — those not given are left out
     *
     * @param list<string>|null $kindAffinity
     *
     * @return array<string, mixed>
     */
    private static function fields(?string $label, ?string $content, ?int $weight, ?array $kindAffinity, ?string $state, ?bool $pinned): array
    {
        $body = [];
        if ($label !== null) {
            $body['label'] = self::text($label, 'label', self::LABEL_MAX);
        }
        if ($content !== null) {
            $body['content'] = self::text($content, 'content', null);
        }
        if ($weight !== null) {
            $body['weight'] = self::weight($weight);
        }
        if ($kindAffinity !== null) {
            $body['kindAffinity'] = self::kinds($kindAffinity);
        }
        if ($state !== null) {
            $body['state'] = Enum::ensure($state, self::STATES, 'state');
        }
        if ($pinned !== null) {
            $body['pinned'] = $pinned;
        }
        if (self::length($label) + self::length($content) + self::KNOWLEDGE_PER_RULE > self::KNOWLEDGE_MAX) {
            throw new InvalidArgumentException(sprintf(
                'label and content must not exceed %d characters together: the analysis reads at most %d characters of rules',
                self::KNOWLEDGE_MAX - self::KNOWLEDGE_PER_RULE,
                self::KNOWLEDGE_MAX,
            ));
        }

        return $body;
    }

    private static function text(string $value, string $name, ?int $max): string
    {
        if (Text::isBlank($value) || ($max !== null && self::length($value) > $max)) {
            throw new InvalidArgumentException($max === null
                ? sprintf('%s must be a non-empty string', $name)
                : sprintf('%s must be a non-empty string of at most %d characters', $name, $max));
        }

        return $value;
    }

    private static function length(?string $value): int
    {
        return $value === null ? 0 : mb_strlen($value, 'UTF-8');
    }

    private static function weight(int $weight): int
    {
        if ($weight < self::WEIGHT_MIN || $weight > self::WEIGHT_MAX) {
            throw new InvalidArgumentException(sprintf('weight must be a whole number from %d to %d', self::WEIGHT_MIN, self::WEIGHT_MAX));
        }

        return $weight;
    }

    /**
     * @param array<mixed> $kinds
     *
     * @return list<string>
     */
    private static function kinds(array $kinds): array
    {
        if (!array_is_list($kinds)) {
            throw new InvalidArgumentException('kindAffinity must be a list of non-empty strings');
        }
        foreach ($kinds as $kind) {
            if (!is_string($kind) || Text::isBlank($kind)) {
                throw new InvalidArgumentException('kindAffinity must be a list of non-empty strings');
            }
        }

        /** @var list<string> $kinds */
        return $kinds;
    }

    /**
     * The files of an import, checked one by one: what the API refuses, refused before any request
     *
     * @param array<mixed> $files
     *
     * @return list<string|array{name: string, content: string}>
     */
    private static function files(array $files): array
    {
        if (!array_is_list($files) || $files === [] || count($files) > self::FILES_MAX) {
            throw new InvalidArgumentException(sprintf('files must be a list of 1 to %d PDF', self::FILES_MAX));
        }
        $names = [];
        $out = [];
        foreach ($files as $index => $file) {
            $named = $file instanceof RuleImportFile;
            $name = $named ? $file->name : sprintf('bulk-%d.pdf', $index);
            $content = self::pdf($named ? $file->content : $file, $index);
            if (Text::isBlank($name) || self::length($name) > self::LABEL_MAX) {
                throw new InvalidArgumentException(sprintf('files[%d]->name must be a non-empty string of at most %d characters', $index, self::LABEL_MAX));
            }
            if (isset($names[$name])) {
                throw new InvalidArgumentException(sprintf('files[%d]: two files are named %s — a file without a name is named bulk-<its rank>.pdf', $index, $name));
            }
            $names[$name] = true;
            $out[] = $named ? ['name' => $name, 'content' => $content] : $content;
        }

        return $out;
    }

    /** A PDF in base64, its `data:` prefix taken off, neither empty nor larger than 5 MiB once decoded */
    private static function pdf(mixed $value, int $index): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('files[%d] must be a PDF in base64, a data: URI, or a RuleImportFile', $index));
        }
        $content = $value;
        if (preg_match('/^data:([^,]*),/', $value, $uri) === 1) {
            if (!str_ends_with($uri[1], ';base64')) {
                throw new InvalidArgumentException(sprintf('files[%d] is a data: URI that is not in base64', $index));
            }
            $content = substr($value, strlen($uri[0]));
        }
        $digits = (string) preg_replace('/\s/', '', $content);
        if ($digits === '') {
            throw new InvalidArgumentException(sprintf('files[%d] is empty', $index));
        }
        $padding = str_ends_with($digits, '==') ? 2 : (str_ends_with($digits, '=') ? 1 : 0);
        if (intdiv(strlen($digits) * 3, 4) - $padding > self::FILE_MAX_BYTES) {
            throw new InvalidArgumentException(sprintf('files[%d] is larger than 5 MiB', $index));
        }

        return $content;
    }

    private function path(string|Rule|Created $rule): string
    {
        $uuid = is_string($rule) ? $rule : $rule->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('rule must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return '/intelligence/rule/' . Path::segment($uuid, 'rule');
    }
}
