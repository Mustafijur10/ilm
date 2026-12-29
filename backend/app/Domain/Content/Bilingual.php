<?php

namespace App\Domain\Content;

/** Texts that staff write in both languages, kept as {"en": "...", "bn": "..."}. */
final class Bilingual
{
    /**
     * The text in the language of the request, or the other one when it is missing.
     *
     * @param  array{en?: string|null, bn?: string|null}|null  $text
     */
    public static function say(?array $text): ?string
    {
        $first = app()->getLocale();

        return ($text[$first] ?? null) ?: ($text[$first === 'en' ? 'bn' : 'en'] ?? null) ?: null;
    }

    /** @return array<string, list<mixed>> */
    public static function rules(string $field, int $max, bool $required = false): array
    {
        return [
            $field => ['present', 'array:en,bn'],
            "{$field}.en" => [$required ? 'required' : 'nullable', 'string', "max:{$max}"],
            "{$field}.bn" => [$required ? 'required' : 'nullable', 'string', "max:{$max}"],
        ];
    }
}
