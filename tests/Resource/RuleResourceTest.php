<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Rule;
use Bitgen\Sdk\Model\RuleImport;
use Bitgen\Sdk\Model\RuleImportFile;
use Bitgen\Sdk\Model\RuleState;
use Bitgen\Sdk\Resource\RuleResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use Bitgen\Sdk\Tests\TypeErrors;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleResourceTest extends TestCase
{
    use ModelShape;
    use TypeErrors;

    private const UUID = '7a3c5e91-0b2d-4f68-9c1e-2d4f6a8b0c13';
    private const TOKEN = 'session-access-token';
    private const PDF = 'JVBERi0xLjcK';
    private const TOO_LONG = 'label and content must not exceed 19984 characters together: the analysis reads at most 20000 characters of rules';
    private const TOO_LARGE = 'the import is larger than the 20 MiB a request may carry: split it into several imports';

    /** A realistic `GET /intelligence/rule/{uuid}` (contract § 11 quindecies), keys in the order the API sends them */
    public const RULE = [
        'uuid' => self::UUID, 'updatedAt' => 1796154600, 'createdAt' => 1796154520, 'state' => 'ENABLED',
        'organization' => ['uuid' => 'org-uuid', 'hub' => ['uuid' => 'hub-uuid', 'name' => 'Partners'], 'name' => 'ACME'], 'hub' => null,
        'label' => 'High-risk countries', 'content' => 'Refuse a customer resident in a country of the FATF black list.', 'weight' => 200, 'pinned' => true,
        'kindAffinity' => ['KYC', 'KYB'],
        'somethingNew' => true,
    ];

    private FakeTransport $transport;
    private RuleResource $rules;
    private RuleResource $session;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->rules = new RuleResource(new HttpClient($this->transport, 'org-uuid', 'k', 'https://api.test', 1000, 'ua'));
        $this->session = new RuleResource(new HttpClient($this->transport, 'org-uuid', new SessionCredentials(null, null, false, self::TOKEN), 'https://api.test', 1000, 'ua'));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    private function refused(string $message, callable $call): void
    {
        $before = count($this->transport->requests);
        try {
            $call();
            self::fail('expected an InvalidArgumentException: ' . $message);
        } catch (InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
        self::assertCount($before, $this->transport->requests, $message);
    }

    public function testListSendsTheFiltersAndTheScopeAndMapsTheRulesWhole(): void
    {
        $this->transport->willAnswer(200, self::json(['count' => 77, 'items' => [self::RULE]]));
        $page = $this->rules->list(state: RuleState::DISABLED, pinned: false, offset: 0, limit: 50);

        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/intelligence/rule?state=DISABLED&pinned=false&offset=0&limit=50&organization=org-uuid', $this->transport->last()['url']);
        self::assertSame(77, $page->count);
        self::assertInstanceOf(Rule::class, $page->items[0]);
        self::assertSame([
            'uuid' => self::UUID,
            'updatedAt' => 1796154600,
            'createdAt' => 1796154520,
            'state' => 'ENABLED',
            'organization' => ['uuid' => 'org-uuid', 'hub' => ['uuid' => 'hub-uuid', 'name' => 'Partners'], 'name' => 'ACME'],
            'hub' => null,
            'label' => 'High-risk countries',
            'content' => 'Refuse a customer resident in a country of the FATF black list.',
            'weight' => 200,
            'pinned' => true,
            'kindAffinity' => ['KYC', 'KYB'],
        ], self::shapeOf($page->items[0]));

        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->session->list(pinned: true);
        self::assertSame('https://api.test/intelligence/rule?pinned=true&organization=org-uuid', $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        $this->transport->willAnswer(200, self::json(['count' => 0, 'items' => []]));
        $this->rules->list();
        self::assertSame('https://api.test/intelligence/rule?organization=org-uuid', $this->transport->last()['url']);
    }

    public function testTheStatesAreTheValuesOfTheApi(): void
    {
        self::assertSame(['ENABLED', 'DISABLED', 'PENDING'], RuleState::VALUES);
    }

    public function testGetReadsTheRuleByUuidByModelOrByTheCreatedOfCreate(): void
    {
        $pending = ['uuid' => self::UUID, 'updatedAt' => 1, 'createdAt' => 1, 'state' => 'PENDING', 'organization' => ['uuid' => 'org-uuid', 'hub' => null, 'name' => 'ACME'],
            'hub' => ['uuid' => 'hub-uuid', 'name' => 'Partners'], 'label' => 'policy.pdf', 'content' => '', 'weight' => 0, 'pinned' => false, 'kindAffinity' => []];
        $this->transport->willAnswer(200, self::json($pending));
        $rule = $this->rules->get(self::UUID);
        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/intelligence/rule/' . self::UUID, $this->transport->last()['url']);
        self::assertSame(RuleState::PENDING, $rule->state);
        self::assertNull($rule->organization?->hub);
        self::assertSame('Partners', $rule->hub?->name);
        self::assertSame([], $rule->kindAffinity);

        $this->transport->willAnswer(200, self::json(self::RULE));
        $this->rules->get($rule);
        self::assertSame('https://api.test/intelligence/rule/' . self::UUID, $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(['uuid' => 'a/b'] + self::RULE));
        $this->rules->get(new Created('a/b'));
        self::assertSame('https://api.test/intelligence/rule/a%2Fb', $this->transport->last()['url']);
    }

    public function testCreatePostsTheFieldsGivenAndTheScope(): void
    {
        $this->transport->willAnswer(201, self::json(['uuid' => self::UUID]));
        self::assertSame(self::UUID, $this->rules->create('L', 'C')->uuid);
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/intelligence/rule', $this->transport->last()['url']);
        self::assertSame(['label' => 'L', 'content' => 'C', 'organization' => 'org-uuid'], $this->lastBody());

        $this->transport->willAnswer(201, self::json(['uuid' => self::UUID]));
        $this->session->create(str_repeat('l', 149) . '😀', 'C', weight: -5, kindAffinity: [], state: RuleState::DISABLED, pinned: false);
        self::assertSame(['label' => str_repeat('l', 149) . '😀', 'content' => 'C', 'weight' => -5, 'kindAffinity' => [], 'state' => 'DISABLED', 'pinned' => false, 'organization' => 'org-uuid'], $this->lastBody());
        $this->transport->willAnswer(201, self::json(['uuid' => self::UUID]));
        $this->rules->create('L', 'C', weight: 2147483647, kindAffinity: ['KYC', 'tx'], state: RuleState::ENABLED, pinned: true);
        self::assertSame(['label' => 'L', 'content' => 'C', 'weight' => 2147483647, 'kindAffinity' => ['KYC', 'tx'], 'state' => 'ENABLED', 'pinned' => true, 'organization' => 'org-uuid'], $this->lastBody());
        $this->transport->willAnswer(201, self::json(['uuid' => self::UUID]));
        $this->rules->create('L', 'C', weight: -2147483648);
        self::assertSame(-2147483648, $this->lastBody()['weight']);
    }

    public function testTheAnalysisReadsTwentyThousandCharactersOfRules(): void
    {
        foreach ([
            fn () => $this->rules->create('L', str_repeat('c', 19983)),
            fn () => $this->rules->create(str_repeat('😀', 150), str_repeat('😀', 19834)),
            fn () => $this->rules->update(self::UUID, content: str_repeat('c', 19984)),
            fn () => $this->rules->update(self::UUID, label: str_repeat('l', 150), content: str_repeat('c', 19834)),
        ] as $call) {
            $this->transport->willAnswer(201, self::json(['uuid' => self::UUID]));
            $call();
        }
        $this->refused(self::TOO_LONG, fn () => $this->rules->create('L', str_repeat('c', 19984)));
        $this->refused(self::TOO_LONG, fn () => $this->rules->create(str_repeat('😀', 150), str_repeat('😀', 19835)));
        $this->refused(self::TOO_LONG, fn () => $this->rules->update(self::UUID, content: str_repeat('c', 19985)));
        $this->refused(self::TOO_LONG, fn () => $this->rules->update(self::UUID, label: str_repeat('l', 150), content: str_repeat('c', 19835)));
    }

    public function testUpdatePutsOnlyTheFieldsGiven(): void
    {
        $this->transport->willAnswer(200, '[]');
        $this->rules->update(self::UUID, pinned: false);
        self::assertSame('PUT', $this->transport->last()['method']);
        self::assertSame('https://api.test/intelligence/rule/' . self::UUID, $this->transport->last()['url']);
        self::assertSame(['pinned' => false], $this->lastBody());
        $this->transport->willAnswer(200, '[]');
        $this->session->update(Rule::fromArray(self::RULE), state: RuleState::DISABLED);
        self::assertSame(['state' => 'DISABLED'], $this->lastBody());
        $this->transport->willAnswer(200, '[]');
        $this->rules->update(self::UUID, 'L', 'C', 0, ['AML'], 'ENABLED', true);
        self::assertSame(['label' => 'L', 'content' => 'C', 'weight' => 0, 'kindAffinity' => ['AML'], 'state' => 'ENABLED', 'pinned' => true], $this->lastBody());
        $this->transport->willAnswer(200, '[]');
        $this->rules->update(self::UUID, kindAffinity: []);
        self::assertSame('{"kindAffinity":[]}', $this->transport->last()['body']);
    }

    public function testBadFieldsAreRefusedBeforeAnyRequest(): void
    {
        $label = 'label must be a non-empty string of at most 150 characters';
        foreach (['', '  ', "\u{00A0}", str_repeat('l', 151), str_repeat('l', 150) . '😀'] as $bad) {
            $this->refused($label, fn () => $this->rules->create($bad, 'C'));
            $this->refused($label, fn () => $this->rules->update(self::UUID, label: $bad));
        }
        foreach (['', " \n"] as $bad) {
            $this->refused('content must be a non-empty string', fn () => $this->rules->create('L', $bad));
        }
        foreach ([2147483648, -2147483649, PHP_INT_MAX] as $bad) {
            $this->refused('weight must be a whole number from -2147483648 to 2147483647', fn () => $this->rules->update(self::UUID, weight: $bad));
        }
        foreach ([[''], [' '], ['KYC', 5], [null], ['a' => 'KYC'], [1 => 'KYC']] as $bad) {
            $this->refused('kindAffinity must be a list of non-empty strings', fn () => $this->rules->update(self::UUID, kindAffinity: $bad)); // @phpstan-ignore argument.type
        }
        foreach (['PENDING', 'enabled', '', 'OPEN'] as $bad) {
            $this->refused('state must be ENABLED or DISABLED', fn () => $this->rules->update(self::UUID, state: $bad));
            $this->refused('state must be ENABLED or DISABLED', fn () => $this->rules->list(state: $bad));
        }
        $this->refused('update needs at least one of label, content, weight, kindAffinity, state and pinned', fn () => $this->rules->update(self::UUID));
        foreach (['', ' '] as $bad) {
            $this->refused('rule must be a non-empty uuid, or a model with a non-empty uuid', fn () => $this->rules->get($bad));
            $this->refused('rule must be a non-empty uuid, or a model with a non-empty uuid', fn () => $this->rules->update(new Created($bad), pinned: true));
        }
        $this->refused('rule must not be "." or ".."', fn () => $this->rules->get('..'));
        self::assertTypeError(fn () => $this->rules->update(self::UUID, weight: 1.5)); // @phpstan-ignore argument.type
        self::assertTypeError(fn () => $this->rules->update(self::UUID, pinned: 'true')); // @phpstan-ignore argument.type
        self::assertSame([], $this->transport->requests);
    }

    public function testImportPostsThePdfsTheirPrefixTakenOffAndTheScope(): void
    {
        $answer = ['status' => 'queued', 'count' => 2, 'jobs' => ['job-1', 'job-2']];
        $this->transport->willAnswer(201, self::json($answer));
        $import = $this->rules->import([self::PDF]);
        self::assertInstanceOf(RuleImport::class, $import);
        self::assertSame($answer, self::shapeOf($import));
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/intelligence/rule/bulk', $this->transport->last()['url']);
        self::assertSame(['files' => [self::PDF], 'organization' => 'org-uuid'], $this->lastBody());

        $this->transport->willAnswer(201, self::json($answer));
        $this->session->import(['data:application/pdf;base64,' . self::PDF, new RuleImportFile('policy.pdf', 'data:application/pdf;name=p.pdf;base64,' . self::PDF), ' ' . self::PDF . "\n"]);
        self::assertSame(['files' => [self::PDF, ['name' => 'policy.pdf', 'content' => self::PDF], ' ' . self::PDF . "\n"], 'organization' => 'org-uuid'], $this->lastBody());
        $this->transport->willAnswer(201, self::json($answer));
        $this->rules->import(array_map(static fn (int $i) => new RuleImportFile("p$i.pdf", self::PDF), range(0, 9)));
        self::assertCount(10, $this->lastBody()['files']);
        $this->transport->willAnswer(201, self::json($answer));
        $this->rules->import([new RuleImportFile(str_repeat('n', 149) . '😀', self::PDF), new RuleImportFile('bulk-0.pdf ', self::PDF)]);
        /** @var list<array{name: string}> $files */
        $files = $this->lastBody()['files'];
        self::assertSame(str_repeat('n', 149) . '😀', $files[0]['name']);
    }

    public function testBadFilesAreRefusedBeforeAnyRequest(): void
    {
        foreach ([[], array_fill(0, 11, self::PDF), [1 => self::PDF], ['a' => self::PDF]] as $bad) {
            $this->refused('files must be a list of 1 to 10 PDF', fn () => $this->rules->import($bad)); // @phpstan-ignore argument.type
        }
        foreach (['', " \n ", 'data:application/pdf;base64,', 'data:;base64, '] as $bad) {
            $this->refused('files[1] is empty', fn () => $this->rules->import([self::PDF, $bad]));
        }
        $this->refused('files[0] is empty', fn () => $this->rules->import([new RuleImportFile('a.pdf', '')]));
        foreach ([5, null, ['x'], new Created('x')] as $bad) {
            $this->refused('files[0] must be a PDF in base64, a data: URI, or a RuleImportFile', fn () => $this->rules->import([$bad])); // @phpstan-ignore argument.type
        }
        $this->refused('files[0] is a data: URI that is not in base64', fn () => $this->rules->import(['data:application/pdf,%25PDF']));
        foreach (['', '  ', str_repeat('n', 151), str_repeat('n', 150) . '😀'] as $bad) {
            $this->refused('files[0]->name must be a non-empty string of at most 150 characters', fn () => $this->rules->import([new RuleImportFile($bad, self::PDF)]));
        }
        $this->refused('files[1]: two files are named a.pdf — a file without a name is named bulk-<its rank>.pdf',
            fn () => $this->rules->import([new RuleImportFile('a.pdf', self::PDF), new RuleImportFile('a.pdf', self::PDF)]));
        $this->refused('files[1]: two files are named bulk-0.pdf — a file without a name is named bulk-<its rank>.pdf',
            fn () => $this->rules->import([self::PDF, new RuleImportFile('bulk-0.pdf', self::PDF)]));
    }

    public function testAPdfOfFiveMebibytesPassesOneByteMoreIsRefused(): void
    {
        $largest = str_repeat('A', 6990507) . '=';
        foreach ([[$largest], ['data:application/pdf;base64,' . substr($largest, 0, 1000) . "\n" . substr($largest, 1000)], [str_repeat('A', 6990506) . '=='], [str_repeat('A', 6990508) . '==']] as $files) {
            $this->transport->willAnswer(201, self::json(['status' => 'queued', 'count' => 1, 'jobs' => ['j']]));
            $this->rules->import($files);
        }
        $this->refused('files[0] is larger than 5 MiB', fn () => $this->rules->import([str_repeat('A', 6990508)]));
        $this->refused('files[1] is larger than 5 MiB', fn () => $this->rules->import([self::PDF, new RuleImportFile('big.pdf', str_repeat('A', 6990509) . '==')]));
    }

    public function testARequestIsAtMostTwentyMebibytesMeasuredAsItIsSent(): void
    {
        $full = str_repeat('A', 6990504);
        $limit = 20 * 1024 * 1024;
        $sent = fn (array $files) => $this->sentWhole($files);
        $overhead = strlen(self::json(['files' => [$full, $full, ''], 'organization' => 'org-uuid']));
        $fits = str_repeat('A', $limit - $overhead);
        $sent([$full, $full, $fits]);
        $this->refused(self::TOO_LARGE, fn () => $this->rules->import([$full, $full, $fits . 'A']));
        // 122 characters of wrapper and name for 150 taken off: under the limit in characters, 72 bytes over it in UTF-8
        $this->refused(self::TOO_LARGE, fn () => $this->rules->import([$full, $full, new RuleImportFile(str_repeat('é', 100), substr($fits, 150))]));
        unset($fits);
        // an accent is sent as is, never escaped: a body of exactly 20 MiB holding one passes
        $named = ['files' => [$full, $full, ['name' => str_repeat('é', 100), 'content' => '']], 'organization' => 'org-uuid'];
        $sent([$full, $full, new RuleImportFile(str_repeat('é', 100), str_repeat('A', $limit - strlen(json_encode($named, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))))]);
        // a slash is sent as is, never escaped: a body of exactly 20 MiB holding them passes
        $sent([$full, $full, str_repeat('/', $limit - $overhead)]);
    }

    /**
     * Imports `$files`, asserts a body of exactly 20 MiB went out, then forgets it: the fake transport keeps every body
     *
     * @param array<mixed> $files
     */
    private function sentWhole(array $files): void
    {
        $this->transport->willAnswer(201, self::json(['status' => 'queued', 'count' => 3, 'jobs' => ['a', 'b', 'c']]));
        $this->rules->import($files); // @phpstan-ignore argument.type
        self::assertSame(20 * 1024 * 1024, strlen((string) $this->transport->last()['body']));
        $this->transport->requests = [];
    }

    public function testApiErrorsBecomeBitgenExceptions(): void
    {
        $cases = [
            [404, 'unknown_rule', fn () => $this->rules->get(self::UUID)],
            [404, 'rule_not_found', fn () => $this->rules->update(self::UUID, pinned: true)],
            [422, 'rule_extraction_in_progress', fn () => $this->rules->get(self::UUID)],
            [400, 'invalid_rule_state', fn () => $this->rules->list()],
            [400, 'required_index_missing::label', fn () => $this->rules->create('0', 'C')],
            [422, 'invalid_file_type', fn () => $this->rules->import([self::PDF])],
            [403, 'forbidden_permission', fn () => $this->session->create('L', 'C')],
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
}
