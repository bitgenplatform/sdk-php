<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Resource;

use Bitgen\Sdk\Exception\BitgenException;
use Bitgen\Sdk\Http\HttpClient;
use Bitgen\Sdk\Model\Account;
use Bitgen\Sdk\Model\Cast;
use Bitgen\Sdk\Model\Created;
use Bitgen\Sdk\Model\Customer;
use Bitgen\Sdk\Model\Identity;
use Bitgen\Sdk\Model\IdentityMode;
use Bitgen\Sdk\Model\OrderUser;
use Bitgen\Sdk\Model\UserSummary;
use Bitgen\Sdk\Support\Enum;
use Bitgen\Sdk\Support\Path;
use Bitgen\Sdk\Support\Text;
use InvalidArgumentException;

/**
 * The verification of a person (KYC) or of a business (KYB) (`$client->identity`): the questionnaire, the documents,
 * the renewal — with a key or a session — and the review of the documents by the compliance of the organization,
 * with a session only.
 *
 * A file is given as the uuid of a person or one of their models — their KYC file — or as the uuid of a file or an
 * `Identity` — a KYC file, or the KYB file of a business (`$business->identity`).
 */
class IdentityResource
{
    /** The fields of a document that carry a file */
    private const FILE_FIELDS = ['passport', 'recto', 'verso', 'residency', 'kbis', 'status', 'domiciliation', 'rbe'];
    /** The documents made of one file, carried by the field of their name */
    private const SINGLE_FILE = ['residency', 'kbis', 'status', 'domiciliation', 'rbe'];
    /** The answers of the KYC questionnaire the API reads as true or false */
    private const FLAGS = ['european_residency', 'ppe', 'ppp'];

    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Answers the questionnaire of a file still `CREATED` or `IN_PROGRESS`. Answers the page of the verification
     * provider to send the person to, or `null` when there is none: the documents are then sent with `upload()`.
     *
     * @param array<string, mixed> $answers KYC: `source_income`, `net_income`, `experience`, and `european_residency`,
     *                                      `ppe`, `ppp` as booleans; KYB: `activity`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function survey(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, array $answers): ?string
    {
        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $answers) && !is_bool($answers[$flag])) {
                throw new InvalidArgumentException(sprintf('answers.%s must be true or false', $flag));
            }
        }

        return Cast::nullableString(Cast::asObject($this->http->post('/identity/survey/' . self::target($identity), $answers)), 'url');
    }

    /**
     * Sends one document of a file — once every document is sent, the file awaits the decision of the compliance.
     * Each file is `['data' => <base64>, 'extension' => 'png'|'jpg'|'jpeg'|'pdf']`.
     *
     * @param array<string, mixed> $document `mode` names the document (`IdentityDocument`), a field of the same name
     *                                       carries its file — `documentType` and `passport`, or `recto` and `verso`,
     *                                       for `identity`
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function upload(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, array $document): void
    {
        self::checkUpload($document);
        $this->http->post('/identity/documents/' . self::target($identity), $document);
    }

    /**
     * Renews a file `VALIDATED` or `EXPIRED`. With a key, or by the compliance, the file starts again at once
     * (`reset`) and the person is no longer verified; by the person themselves, only in the 30 days before it
     * expires — otherwise the compliance is asked (`requested`). Answers one of `IdentityRenewal::VALUES`.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid — nothing was sent
     */
    public function renew(string|Created|Customer|Account|UserSummary|OrderUser $user, string $mode): string
    {
        Enum::ensure($mode, IdentityMode::VALUES, 'mode');
        $uuid = is_string($user) ? $user : $user->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('user must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return Cast::string(Cast::answer($this->http->patch('/identity/renew/' . Path::segment($uuid, 'user') . '/' . $mode)), 'status');
    }

    /**
     * The files of a document, in base64 — one, two for an identity card. Compliance of the organization, session only.
     *
     * @return list<string>
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function document(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, string $document): array
    {
        $this->http->requireSession('$client->identity->document()');

        return Cast::strings(Cast::answer($this->http->get(self::documents($identity) . '/' . Path::segment($document, 'document'))), 'data');
    }

    /**
     * Validates a step `PENDING`; the file is validated with its last step. Compliance of the organization, session only.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function validate(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, string $step, ?string $reason = null): void
    {
        $this->http->requireSession('$client->identity->validate()');
        $this->review($identity, $step, $reason === null ? ['action' => 'validate'] : ['action' => 'validate', 'reason' => $reason]);
    }

    /**
     * Rejects a step — and with it the whole file, until the compliance asks for the step again. Session only.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function reject(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, string $step, string $reason): void
    {
        $this->http->requireSession('$client->identity->reject()');
        $this->review($identity, $step, ['action' => 'reject', 'reason' => self::reason($reason)]);
    }

    /**
     * Asks for a step again: the person sends it anew, a rejected file is reopened. Session only.
     *
     * @throws BitgenException          the API answered an error, or no HTTP answer was received
     * @throws InvalidArgumentException an argument is invalid, or the client carries an API key — nothing was sent
     */
    public function request(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, string $step, string $reason): void
    {
        $this->http->requireSession('$client->identity->request()');
        $this->review($identity, $step, ['action' => 'request', 'reason' => self::reason($reason)]);
    }

    /**
     * @param array<string, string> $body
     *
     * @throws InvalidArgumentException
     */
    private function review(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity, string $step, array $body): void
    {
        $this->http->patch(self::documents($identity) . '/' . Path::segment($step, 'step'), $body);
    }

    /** @throws InvalidArgumentException */
    private static function target(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity): string
    {
        $uuid = is_string($identity) ? $identity : $identity->uuid;
        if (Text::isBlank($uuid)) {
            throw new InvalidArgumentException('identity must be a non-empty uuid, or a model with a non-empty uuid');
        }

        return Path::segment($uuid, 'identity');
    }

    /** @throws InvalidArgumentException */
    private static function documents(string|Created|Customer|Account|UserSummary|OrderUser|Identity $identity): string
    {
        return '/identity/documents/' . self::target($identity);
    }

    /** @throws InvalidArgumentException */
    private static function reason(string $reason): string
    {
        if (Text::isBlank($reason)) {
            throw new InvalidArgumentException('reason must be a non-empty string');
        }

        return $reason;
    }

    /**
     * A file the API cannot read answers an error 500: every file is checked before the request
     *
     * @param array<string, mixed> $document
     *
     * @throws InvalidArgumentException
     */
    private static function checkUpload(array $document): void
    {
        $mode = self::text($document, 'mode');
        $required = in_array($mode, self::SINGLE_FILE, true) ? [$mode] : [];
        if ($mode === 'identity') {
            $required = match (self::text($document, 'documentType')) {
                'passport' => ['passport'],
                'id' => ['recto', 'verso'],
                default => [],
            };
        }
        foreach (self::FILE_FIELDS as $field) {
            if ((array_key_exists($field, $document) || in_array($field, $required, true)) && !self::isFile($document[$field] ?? null)) {
                throw new InvalidArgumentException(sprintf('document.%s must be a file: [data, extension], data in base64', $field));
            }
        }
    }

    /**
     * @param array<string, mixed> $document
     *
     * @throws InvalidArgumentException
     */
    private static function text(array $document, string $key): string
    {
        $value = $document[$key] ?? null;
        if (!is_string($value) || Text::isBlank($value)) {
            throw new InvalidArgumentException(sprintf('document.%s must be a non-empty string', $key));
        }

        return $value;
    }

    private static function isFile(mixed $file): bool
    {
        return is_array($file)
            && is_string($file['data'] ?? null) && !Text::isBlank($file['data'])
            && is_string($file['extension'] ?? null) && !Text::isBlank($file['extension']);
    }
}
