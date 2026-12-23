<?php

namespace App\Support\Documents;

use BackedEnum;
use DateTimeInterface;

/**
 * The conflict rule of spec §6.4, pure and database free. Compares what a document says with what
 * is stored and decides, per field, the default: take the newer print, keep the older, or leave the
 * choice to the user when a date is missing or equal.
 */
final class FieldDiff
{
    /**
     * @param  array<string, mixed>  $current  stored values (raw column values or enums/dates)
     * @param  array<string, mixed>  $incoming  values on the document; null or blank = not on the document
     * @param  array<string, array{doc?: string, issued_on?: ?string}>  $sources  per-field source of the stored value; a field without an entry has no known source
     * @param  list<string>  $fields  fields to consider; others are ignored
     * @return array{changes: list<FieldChange>, confirmed: list<string>} `confirmed` = equal values that the document dates later than their source (their source date moves forward)
     */
    public static function compare(array $current, array $incoming, array $sources, ?string $issuedOn, array $fields): array
    {
        $changes = [];
        $confirmed = [];

        foreach ($fields as $field) {
            $new = self::text($incoming[$field] ?? null);
            if ($new === null) {
                continue; // the document does not carry this field
            }

            $old = self::text($current[$field] ?? null);
            $source = $sources[$field] ?? null;
            $sourceDate = $source['issued_on'] ?? null;

            if ($old !== null && self::same($old, $new)) {
                if ($issuedOn !== null && ($source === null || $sourceDate === null || $issuedOn > $sourceDate)) {
                    $confirmed[] = $field;
                }

                continue;
            }

            $default = match (true) {
                $old === null, $source === null => FieldChange::NEW, // a gap, or a value of unknown origin
                $sourceDate === null, $issuedOn === null, $issuedOn === $sourceDate => null,
                default => $issuedOn > $sourceDate ? FieldChange::NEW : FieldChange::KEEP,
            };

            $changes[] = new FieldChange($field, $old, $new, $default, $source['doc'] ?? null, $sourceDate);
        }

        return ['changes' => $changes, 'confirmed' => $confirmed];
    }

    /** Value as a comparable string; null for "no value". */
    public static function text(mixed $value): ?string
    {
        $text = match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_scalar($value) => (string) $value,
            default => null,
        };

        $text = $text === null ? null : trim($text);

        return $text === '' ? null : $text;
    }

    /** Same text apart from letter case and spacing (OCR and typing differ in both without meaning anything). */
    public static function same(string $a, string $b): bool
    {
        return self::fold($a) === self::fold($b);
    }

    private static function fold(string $text): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim($text)));
    }
}
