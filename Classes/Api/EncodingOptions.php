<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Api;

/**
 * Shapes the entries of `GET /encodings` for forms: add-ons the organization has not unlocked
 * (`available: false`) stay visible but must not be selectable.
 */
final class EncodingOptions
{
    /**
     * Choices for the edit form of a library: everything offered plus everything in use, so nothing
     * stored is missing from the form. Options in use stay selectable, because a disabled checkbox
     * is not submitted and would count as removed.
     *
     * @param list<array{key: string, label: string, available: bool, addon: bool}> $catalog
     * @param list<string> $allowed the library's own allowlist; empty: the catalog decides
     * @param list<string> $stored
     * @param list<string> $selected
     * @return list<array{key: string, label: string, available: bool, addon: bool, selected: bool}>
     */
    public static function editChoices(array $catalog, array $allowed, array $stored, array $selected): array
    {
        $known = array_column($catalog, null, 'key');
        $choices = [];
        foreach (array_unique([...array_column($catalog, 'key'), ...$allowed, ...$stored, ...$selected]) as $key) {
            $key = (string)$key;
            $option = $known[$key] ?? ['key' => $key, 'label' => $key, 'available' => false, 'addon' => false];
            $inUse = in_array($key, $stored, true) || in_array($key, $selected, true);
            $option['available'] = $inUse || ($allowed !== [] ? in_array($key, $allowed, true) : $option['available']);
            $choices[] = $option + ['selected' => in_array($key, $selected, true)];
        }

        return $choices;
    }

    /**
     * @param array<mixed> $options entries of `codecs` / `resolutions`
     * @return list<array{key: string, label: string, available: bool, addon: bool}>
     */
    public static function normalize(array $options): array
    {
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !is_string($option['key'] ?? null) || trim($option['key']) === '') {
                continue;
            }
            $key = trim($option['key']);
            $label = is_string($option['label'] ?? null) ? trim($option['label']) : '';
            $result[] = [
                'key' => $key,
                'label' => $label !== '' ? $label : $key,
                'available' => ($option['available'] ?? true) !== false,
                'addon' => ($option['access'] ?? '') === 'addon',
            ];
        }

        return $result;
    }
}
