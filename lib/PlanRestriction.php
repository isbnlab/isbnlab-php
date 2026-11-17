<?php

declare(strict_types=1);

namespace ISBNLab;

/**
 * Reads the headers the API adds when a response leaves out fields that need a
 * higher plan. A book lookup on a Free or Standard plan, for example, returns
 * otherEditions, previousEdition and nextEdition as null and names them here.
 *
 * Pass the headers from a ...WithHttpInfo() call:
 *
 *     [$book, $status, $headers] = $books->getBookByIsbnWithHttpInfo('9780765302304');
 *
 *     PlanRestriction::fields($headers);     // ['otherEditions', 'previousEdition', 'nextEdition']
 *     PlanRestriction::upgradeUrl($headers); // 'https://www.isbnlab.com/pricing'
 */
final class PlanRestriction
{
    public const FIELDS_HEADER = 'X-Plan-Restricted-Fields';
    public const UPGRADE_HEADER = 'X-Plan-Upgrade';

    /**
     * The fields your plan left empty in this response, by their API names
     * (otherEditions), or an empty array when nothing was left out.
     *
     * @param array<string, string|list<string>> $headers
     *
     * @return list<string>
     */
    public static function fields(array $headers): array
    {
        $value = self::header($headers, self::FIELDS_HEADER);
        if (null === $value) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $field): bool => '' !== $field,
        ));
    }

    /**
     * Whether your plan left $field empty in this response.
     *
     * @param array<string, string|list<string>> $headers
     */
    public static function isRestricted(array $headers, string $field): bool
    {
        return in_array($field, self::fields($headers), true);
    }

    /**
     * The page that lists the plans which include the left-out fields, or null
     * when nothing was left out.
     *
     * @param array<string, string|list<string>> $headers
     */
    public static function upgradeUrl(array $headers): ?string
    {
        return self::header($headers, self::UPGRADE_HEADER);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (0 === strcasecmp((string) $key, $name)) {
                $value = trim(is_array($value) ? implode(',', $value) : (string) $value);

                return '' === $value ? null : $value;
            }
        }

        return null;
    }
}
