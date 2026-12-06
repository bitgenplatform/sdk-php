<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Tests\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Http\SessionCredentials;
use Bitgen\Sdk\Model\BusinessActivity;
use Bitgen\Sdk\Model\CryptoExperience;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\Identity;
use Bitgen\Sdk\Model\IdentityDocument;
use Bitgen\Sdk\Model\IdentityDocumentType;
use Bitgen\Sdk\Model\IdentityMode;
use Bitgen\Sdk\Model\IdentityRenewal;
use Bitgen\Sdk\Model\IdentityStep;
use Bitgen\Sdk\Model\IncomeSource;
use Bitgen\Sdk\Model\NetIncome;
use Bitgen\Sdk\Resource\IdentityResource;
use Bitgen\Sdk\Tests\Http\FakeTransport;
use Bitgen\Sdk\Tests\ModelShape;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** `$client->identity` (contract § 11 decies): questionnaire, documents, renewal, review */
final class IdentityResourceTest extends TestCase
{
    use ModelShape;

    private const TOKEN = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    private const USER = '3c9e7a51-2b4d-4f6a-8e1c-5d7b9a0f2e48';
    private const KYB = '8f2a6c4e-1d3b-4e5f-9a7c-0b2d4f6a8c1e';
    private const OFFICER = '6a1d3f5b-7c9e-4b2a-8d0f-2e4c6a8b0d1f';
    private const PNG = ['data' => 'iVBORw0KGgo=', 'extension' => 'png'];
    private const PDF = ['data' => 'JVBERi0xLjQ=', 'extension' => 'pdf'];
    private const KYC_ANSWERS = ['source_income' => IncomeSource::SALARY, 'net_income' => NetIncome::FROM_25000_TO_40000, 'experience' => CryptoExperience::NEVER, 'ppe' => false];
    private const FILE_MESSAGE = 'document.%s must be a file: [data, extension], data in base64';

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function identity(bool $signedIn): IdentityResource
    {
        $credentials = $signedIn ? new SessionCredentials(null, null, false, self::TOKEN) : 'a-long-api-key';

        return new IdentityResource(new HttpClient($this->transport, 'org-uuid', $credentials, 'https://api.test', 1000, 'ua'));
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $this->transport->last()['body'], true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    /** @param callable(): mixed $call */
    private function refused(callable $call, string $message): void
    {
        $sent = count($this->transport->requests);
        try {
            $call();
            self::fail('expected an InvalidArgumentException: ' . $message);
        } catch (InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
        self::assertCount($sent, $this->transport->requests, 'nothing was sent');
    }

    public function testSurveySendsTheAnswersAsGivenAndAnswersThePageOfTheProvider(): void
    {
        $this->transport->willAnswer(201, self::json(['url' => 'https://verify.example.com/session/1']));
        self::assertSame('https://verify.example.com/session/1', $this->identity(false)->survey(self::USER, self::KYC_ANSWERS));
        self::assertSame('POST', $this->transport->last()['method']);
        self::assertSame('https://api.test/identity/survey/' . self::USER, $this->transport->last()['url']);
        self::assertSame(self::KYC_ANSWERS, $this->lastBody());
        self::assertSame('a-long-api-key', $this->transport->last()['headers']['Api-key']);

        // a KYB file by the model of the file, no page: null
        $kyb = Identity::fromArray(['uuid' => self::KYB, 'state' => 'CREATED', 'mode' => 'KYB', 'data' => [], 'form' => []]);
        $this->transport->willAnswer(201, self::json(['url' => null]));
        self::assertNull($this->identity(true)->survey($kyb, ['activity' => BusinessActivity::NONE]));
        self::assertSame('https://api.test/identity/survey/' . self::KYB, $this->transport->last()['url']);
        self::assertSame(['activity' => 'none'], $this->lastBody());

        $this->transport->willAnswer(423, self::json(['error' => true, 'message' => 'identity_blocked', 'code' => 423]));
        try {
            $this->identity(false)->survey(self::USER, self::KYC_ANSWERS);
            self::fail('expected a BitgenException');
        } catch (BitgenException $e) {
            self::assertSame(423, $e->status);
            self::assertSame('identity_blocked', $e->errorCode);
        }
    }

    public function testSurveyRefusesAYesOrNoAnswerThatIsNotABoolean(): void
    {
        // the API reads "false" as true: a person would be declared politically exposed
        foreach (['european_residency', 'ppe', 'ppp'] as $flag) {
            foreach (['false', 0, 1, null] as $bad) {
                $this->refused(fn () => $this->identity(false)->survey(self::USER, [$flag => $bad] + self::KYC_ANSWERS), sprintf('answers.%s must be true or false', $flag));
            }
        }

        $this->transport->willAnswer(201, self::json(['url' => null]));
        $this->identity(false)->survey(self::USER, ['european_residency' => true, 'ppp' => true] + self::KYC_ANSWERS);
        self::assertSame(['european_residency' => true, 'ppp' => true] + self::KYC_ANSWERS, $this->lastBody());
        // no answer at all is sent as an object: the API names what is missing
        $this->transport->willAnswer(201, self::json(['url' => null]));
        $this->identity(false)->survey(self::USER, []);
        self::assertSame('{}', $this->transport->last()['body']);
    }

    public function testUploadSendsTheDocumentAsGiven(): void
    {
        $documents = [
            [self::USER, ['mode' => IdentityDocument::IDENTITY, 'documentType' => IdentityDocumentType::PASSPORT, 'passport' => self::PNG]],
            [self::USER, ['mode' => IdentityDocument::IDENTITY, 'documentType' => IdentityDocumentType::ID, 'recto' => self::PNG, 'verso' => self::PNG]],
            [self::USER, ['mode' => IdentityDocument::RESIDENCY, 'residency' => self::PDF]],
            [self::KYB, ['mode' => IdentityDocument::KBIS, 'kbis' => self::PDF]],
            [self::KYB, ['mode' => IdentityDocument::STATUS, 'status' => self::PDF]],
            [self::KYB, ['mode' => IdentityDocument::DOMICILIATION, 'domiciliation' => self::PDF]],
            [self::KYB, ['mode' => IdentityDocument::RBE, 'rbe' => self::PDF]],
            // what the API judges goes through: an unknown document or type, the content and the extension
            [self::USER, ['mode' => 'selfie']],
            [self::USER, ['mode' => 'identity', 'documentType' => 'driving_licence']],
            [self::USER, ['mode' => 'residency', 'residency' => ['data' => 'not base64!', 'extension' => 'exe']]],
        ];
        foreach ($documents as [$identity, $document]) {
            $this->transport->willAnswer(201, '[]');
            $this->identity(false)->upload($identity, $document);
            self::assertSame('POST', $this->transport->last()['method']);
            self::assertSame('https://api.test/identity/documents/' . $identity, $this->transport->last()['url']);
            self::assertSame($document, $this->lastBody());
        }
    }

    public function testUploadRefusesAFileTheApiCouldNotReadBeforeAnyRequest(): void
    {
        $cases = [
            [['residency' => self::PDF], 'document.mode must be a non-empty string'],
            [['mode' => ' ', 'residency' => self::PDF], 'document.mode must be a non-empty string'],
            [['mode' => 12, 'residency' => self::PDF], 'document.mode must be a non-empty string'],
            [['mode' => 'identity', 'passport' => self::PNG], 'document.documentType must be a non-empty string'],
            [['mode' => 'identity', 'documentType' => 'passport'], sprintf(self::FILE_MESSAGE, 'passport')],
            [['mode' => 'identity', 'documentType' => 'passport', 'passport' => 'iVBORw0KGgo='], sprintf(self::FILE_MESSAGE, 'passport')],
            [['mode' => 'identity', 'documentType' => 'id', 'recto' => self::PNG], sprintf(self::FILE_MESSAGE, 'verso')],
            [['mode' => 'identity', 'documentType' => 'id', 'verso' => self::PNG], sprintf(self::FILE_MESSAGE, 'recto')],
            [['mode' => 'residency', 'residency' => true], sprintf(self::FILE_MESSAGE, 'residency')],
            [['mode' => 'residency', 'residency' => ['data' => '', 'extension' => 'pdf']], sprintf(self::FILE_MESSAGE, 'residency')],
            [['mode' => 'residency', 'residency' => ['data' => 'JVBERi0xLjQ=']], sprintf(self::FILE_MESSAGE, 'residency')],
            [['mode' => 'residency', 'residency' => ['data' => 'JVBERi0xLjQ=', 'extension' => 7]], sprintf(self::FILE_MESSAGE, 'residency')],
            [['mode' => 'residency'], sprintf(self::FILE_MESSAGE, 'residency')],
            [['mode' => 'kbis'], sprintf(self::FILE_MESSAGE, 'kbis')],
            [['mode' => 'status'], sprintf(self::FILE_MESSAGE, 'status')],
            [['mode' => 'domiciliation'], sprintf(self::FILE_MESSAGE, 'domiciliation')],
            [['mode' => 'rbe'], sprintf(self::FILE_MESSAGE, 'rbe')],
            [['mode' => 'status', 'status' => [self::PDF]], sprintf(self::FILE_MESSAGE, 'status')],
            [['mode' => 'domiciliation', 'domiciliation' => null], sprintf(self::FILE_MESSAGE, 'domiciliation')],
            [['mode' => 'rbe', 'rbe' => ['data' => ' ', 'extension' => 'pdf']], sprintf(self::FILE_MESSAGE, 'rbe')],
            // a file sent beside the one of the document is checked too
            [['mode' => 'kbis', 'kbis' => self::PDF, 'rbe' => 'x'], sprintf(self::FILE_MESSAGE, 'rbe')],
        ];
        foreach ($cases as [$document, $message]) {
            $this->refused(fn () => $this->identity(false)->upload(self::USER, $document), $message);
        }
    }

    public function testRenewAnswersWhatWasDone(): void
    {
        $this->transport->willAnswer(200, self::json(['status' => 'reset']));
        self::assertSame(IdentityRenewal::RESET, $this->identity(false)->renew(self::USER, IdentityMode::KYC));
        self::assertSame('PATCH', $this->transport->last()['method']);
        self::assertSame('https://api.test/identity/renew/' . self::USER . '/KYC', $this->transport->last()['url']);

        $customer = Customer::fromArray(['uuid' => self::USER]);
        $this->transport->willAnswer(200, self::json(['status' => 'requested']));
        self::assertSame(IdentityRenewal::REQUESTED, $this->identity(true)->renew($customer, IdentityMode::KYB));
        self::assertSame('https://api.test/identity/renew/' . self::USER . '/KYB', $this->transport->last()['url']);

        foreach (['kyc', 'KYX', ''] as $bad) {
            $this->refused(fn () => $this->identity(false)->renew(self::USER, $bad), 'mode must be KYC or KYB');
        }
        $this->refused(fn () => $this->identity(false)->renew(' ', 'KYC'), 'user must be a non-empty uuid, or a model with a non-empty uuid');
    }

    public function testDocumentAnswersTheFilesInBase64(): void
    {
        $this->transport->willAnswer(200, self::json(['data' => ['cmVjdG8=', 'dmVyc28=']]));
        self::assertSame(['cmVjdG8=', 'dmVyc28='], $this->identity(true)->document(self::USER, IdentityDocument::IDENTITY));
        self::assertSame('GET', $this->transport->last()['method']);
        self::assertSame('https://api.test/identity/documents/' . self::USER . '/identity', $this->transport->last()['url']);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testTheReviewSendsTheActionAndItsReason(): void
    {
        $calls = [
            ['validate', [self::USER, 'identity'], ['action' => 'validate']],
            ['validate', [self::USER, 'identity', 'checked by hand'], ['action' => 'validate', 'reason' => 'checked by hand']],
            ['validate', [self::USER, 'identity', ''], ['action' => 'validate', 'reason' => '']],
            ['reject', [self::USER, 'identity', 'expired passport'], ['action' => 'reject', 'reason' => 'expired passport']],
            ['request', [self::KYB, 'kbis', 'older than three months'], ['action' => 'request', 'reason' => 'older than three months']],
        ];
        foreach ($calls as [$name, $args, $body]) {
            $this->transport->willAnswer(200, '[]');
            $this->identity(true)->{$name}(...$args);
            self::assertSame('PATCH', $this->transport->last()['method']);
            self::assertSame('https://api.test/identity/documents/' . $args[0] . '/' . $args[1], $this->transport->last()['url']);
            self::assertSame($body, $this->lastBody(), $name);
        }
        foreach (['reject', 'request'] as $name) {
            foreach (['', '   '] as $bad) {
                $this->refused(fn () => $this->identity(true)->{$name}(self::USER, 'identity', $bad), 'reason must be a non-empty string');
            }
        }
    }

    public function testReadingAndReviewingNeedASession(): void
    {
        $identity = $this->identity(false);
        $calls = [
            'document' => fn () => $identity->document(self::USER, 'identity'),
            'validate' => fn () => $identity->validate(self::USER, 'identity'),
            'reject' => fn () => $identity->reject(self::USER, 'identity', 'a reason'),
            'request' => fn () => $identity->request(self::USER, 'identity', 'a reason'),
        ];
        foreach ($calls as $name => $call) {
            $this->refused($call, '$client->identity->' . $name . '() needs a session: give a login and a password, or a token, in the configuration');
        }
    }

    public function testTheQuestionnaireTheDocumentsAndTheRenewalTakeASessionToo(): void
    {
        $identity = $this->identity(true);
        $this->transport->willAnswer(201, self::json(['url' => null]));
        $identity->survey(self::USER, self::KYC_ANSWERS);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        $this->transport->willAnswer(201, '[]');
        $identity->upload(self::USER, ['mode' => 'residency', 'residency' => self::PDF]);
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
        $this->transport->willAnswer(200, self::json(['status' => 'reset']));
        $identity->renew(self::USER, 'KYC');
        self::assertSame('Bearer ' . self::TOKEN, $this->transport->last()['headers']['Authorization']);
    }

    public function testIdentifiersAreEncodedAsPathSegments(): void
    {
        $identity = $this->identity(true);
        $this->transport->willAnswer(201, self::json(['url' => null]));
        $identity->survey('a/b', ['activity' => 'none']);
        self::assertSame('https://api.test/identity/survey/a%2Fb', $this->transport->last()['url']);
        $this->transport->willAnswer(201, '[]');
        $identity->upload('a?b', ['mode' => 'rbe', 'rbe' => self::PDF]);
        self::assertSame('https://api.test/identity/documents/a%3Fb', $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(['status' => 'reset']));
        $identity->renew('a/b', 'KYC');
        self::assertSame('https://api.test/identity/renew/a%2Fb/KYC', $this->transport->last()['url']);
        $this->transport->willAnswer(200, self::json(['data' => []]));
        $identity->document('a/b', 'x/y');
        self::assertSame('https://api.test/identity/documents/a%2Fb/x%2Fy', $this->transport->last()['url']);
        $this->transport->willAnswer(200, '[]');
        $identity->validate('a/b', 'x/y');
        self::assertSame('https://api.test/identity/documents/a%2Fb/x%2Fy', $this->transport->last()['url']);

        foreach (['', '.', '..'] as $bad) {
            foreach ([
                fn () => $identity->survey($bad, ['activity' => 'none']),
                fn () => $identity->upload($bad, ['mode' => 'rbe', 'rbe' => self::PDF]),
                fn () => $identity->renew($bad, 'KYC'),
                fn () => $identity->document(self::USER, $bad),
                fn () => $identity->reject(self::USER, $bad, 'a reason'),
                fn () => $identity->document($bad, 'kbis'),
            ] as $call) {
                try {
                    $call();
                    self::fail('expected an InvalidArgumentException');
                } catch (InvalidArgumentException) {
                }
            }
        }
        $this->refused(fn () => $identity->survey(' ', ['activity' => 'none']), 'identity must be a non-empty uuid, or a model with a non-empty uuid');
        $this->refused(fn () => $identity->document(self::USER, '..'), 'document must not be "." or ".."');
        $this->refused(fn () => $identity->validate(self::USER, ''), 'step must be a non-empty string');
    }

    public function testAStepCarriesTheChosenDocumentAndTheDecisionsTaken(): void
    {
        $step = IdentityStep::fromArray([
            'status' => 'IN_PROGRESS', 'submittedAt' => 1796154520, 'selected' => 'passport', 'attempts' => 2,
            'history' => [
                ['action' => 'reject', 'reason' => 'blurred', 'at' => 1796154521, 'by' => self::OFFICER],
                ['action' => 'request', 'reason' => 'send it again', 'at' => 1796154522, 'by' => self::OFFICER, 'extra' => true],
                'not an object',
            ],
        ]);
        // field for field and in order, written by hand — `extra` must not appear
        self::assertSame([
            'status' => 'IN_PROGRESS',
            'submittedAt' => 1796154520,
            'selected' => 'passport',
            'history' => [
                ['action' => 'reject', 'reason' => 'blurred', 'at' => 1796154521, 'by' => self::OFFICER],
                ['action' => 'request', 'reason' => 'send it again', 'at' => 1796154522, 'by' => self::OFFICER],
            ],
            'attempts' => 2,
        ], self::shapeOf($step));

        // a step never reviewed: no choice, no decision
        self::assertSame(
            ['status' => 'CREATED', 'submittedAt' => null, 'selected' => null, 'history' => [], 'attempts' => 0],
            self::shapeOf(IdentityStep::fromArray(['status' => 'CREATED', 'submittedAt' => null])),
        );
        self::assertSame(
            [null],
            array_map(fn ($review) => $review->reason, IdentityStep::fromArray(['status' => 'VALIDATED', 'submittedAt' => 1, 'history' => [['action' => 'validate', 'reason' => null, 'at' => 2, 'by' => 'system']]])->history),
        );
    }

    public function testAStepBuiltAsBeforeStillWorks(): void
    {
        // the fields added come last, with a default: an integrator who builds a step keeps working
        $step = new IdentityStep('PENDING', 1796154520);
        self::assertNull($step->selected);
        self::assertSame([], $step->history);
        self::assertSame(0, $step->attempts);
        self::assertSame(3, (new IdentityStep('REJECTED', null, null, [], 3))->attempts);
    }

    public function testEveryPublicMethodIsCovered(): void
    {
        $methods = array_map(
            fn (\ReflectionMethod $method) => $method->getName(),
            array_filter((new \ReflectionClass(IdentityResource::class))->getMethods(\ReflectionMethod::IS_PUBLIC), fn (\ReflectionMethod $method) => !$method->isConstructor()),
        );
        sort($methods);
        self::assertSame(['document', 'reject', 'renew', 'request', 'survey', 'upload', 'validate'], $methods);
    }
}
