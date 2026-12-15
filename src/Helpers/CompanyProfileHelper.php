<?php

namespace NextDeveloper\CRM\Helpers;

/**
 * The enriched company profile stored in crm_accounts.company_profile (leo4#1470).
 *
 * The panel writes it through PATCH /crm/accounts/{id} after an AI (analyze-customer) or LeadOcean enrichment.
 * The helper output is free text and its casing varies between runs, so the stored value is normalised to one shape:
 *
 *   { industry: string[], sector_focus: string[], is_startup: bool|null, target_markets: string[], services: string[],
 *     enriched_at: string|null, enriched_by: { source?, helper?, model? } }
 *
 * Unknown keys are dropped so the column cannot be used to store arbitrary data.
 */
class CompanyProfileHelper
{
    public const LIST_FIELDS = ['industry', 'sector_focus', 'target_markets', 'services'];

    public const ENRICHED_BY_FIELDS = ['source', 'helper', 'model'];

    /** Longest value kept for one list entry or provenance field. */
    private const MAX_TEXT = 200;

    /** Most entries kept per list. */
    private const MAX_ITEMS = 50;

    /**
     * @param  mixed  $value  the PATCH value: an array, a JSON string or null
     * @return array|null null clears the profile
     */
    public static function normalize($value): ?array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (!is_array($value)) {
            return null;
        }

        // Same key order as the panel's CompanyProfile.
        $profile = [
            'industry' => self::normalizeList($value['industry'] ?? []),
            'sector_focus' => self::normalizeList($value['sector_focus'] ?? []),
            'is_startup' => self::normalizeBool($value['is_startup'] ?? null),
            'target_markets' => self::normalizeList($value['target_markets'] ?? []),
            'services' => self::normalizeList($value['services'] ?? []),
        ];

        $profile['enriched_at'] = self::normalizeText($value['enriched_at'] ?? null) ?: now()->toIso8601String();

        $enrichedBy = [];
        $by = is_array($value['enriched_by'] ?? null) ? $value['enriched_by'] : [];

        foreach (self::ENRICHED_BY_FIELDS as $field) {
            $text = self::normalizeText($by[$field] ?? null);

            if ($text !== null) {
                $enrichedBy[$field] = $text;
            }
        }

        $profile['enriched_by'] = $enrichedBy;

        return $profile;
    }

    /**
     * @return array<int, string> trimmed, non-empty, de-duplicated case-insensitively (first spelling wins)
     */
    private static function normalizeList($value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        if (!is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            $text = self::normalizeText($item);

            if ($text !== null && !array_key_exists(mb_strtolower($text), $items)) {
                $items[mb_strtolower($text)] = $text;
            }

            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
        }

        return array_values($items);
    }

    private static function normalizeBool($value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                'yes', 'true', '1' => true,
                'no', 'false', '0' => false,
                default => null,
            };
        }

        if (is_int($value)) {
            return $value === 1 ? true : ($value === 0 ? false : null);
        }

        return null;
    }

    private static function normalizeText($value): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, self::MAX_TEXT);
    }
}
