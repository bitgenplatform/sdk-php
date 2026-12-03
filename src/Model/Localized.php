<?php

declare(strict_types=1);

namespace Bitgen\Sdk\Model;

/**
 * A text in two languages. The API stores it as the JSON of `{ fr, en }`, and some answers give that JSON as a string:
 * decoded here. A text that is not that JSON is the same in both languages.
 *
 * @internal
 */
final class Localized
{
    /** @return array<string, string> */
    public static function of(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
                return ['fr' => $value, 'en' => $value];
            }
            $value = $decoded;
        }
        if (!is_array($value) || array_is_list($value)) {
            return [];
        }
        $texts = [];
        foreach ($value as $language => $text) {
            if (is_string($text)) {
                $texts[(string) $language] = $text;
            }
        }

        return $texts;
    }

    private function __construct()
    {
    }
}
