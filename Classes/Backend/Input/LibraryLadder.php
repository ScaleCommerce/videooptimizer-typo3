<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Backend\Input;

use ScaleCommerce\VideoOptimizer\Api\EncodingOptions;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerClient;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerException;

/**
 * Codecs and resolutions of a library edit. The API takes whole lists and deletes the files of every
 * option missing from them, from all videos of the library. So a list is only sent when the editor
 * changed it, and then merged with what the library has now.
 */
final class LibraryLadder
{
    /** Form group => field of the API. */
    private const FIELDS = ['codecs' => 'codec', 'resolutions' => 'resolutions'];

    /**
     * @param array<string, string> $payload fields to send with the update
     * @param array<string, list<string>> $removed group => options whose files the update deletes
     * @param list<string> $empty groups that would end up without any option
     * @param list<string> $locked resolutions the plan does not include and a fixed list cannot take
     * @param bool $fromAll the library had no stored resolutions and gets a fixed list
     * @param array<string, array<string, string>> $labels group => key => label of the catalog
     */
    private function __construct(
        public readonly array $payload = [],
        public readonly array $removed = [],
        public readonly array $empty = [],
        public readonly bool $gone = false,
        public readonly array $locked = [],
        public readonly bool $fromAll = false,
        private readonly array $labels = [],
    ) {
    }

    /**
     * @param array<string, list<string>|null> $loaded group => options the form was loaded with (null: not sent by the form)
     * @param array<string, list<string>> $selected group => options the editor submitted
     * @throws VideoOptimizerException when the current state cannot be read; nothing may be saved then
     */
    public static function prepare(VideoOptimizerClient $client, string $libraryId, array $loaded, array $selected): self
    {
        $changed = array_filter(
            array_keys(self::FIELDS),
            static fn(string $group): bool => isset($loaded[$group]) && !self::same($loaded[$group], $selected[$group] ?? []),
        );
        if ($changed === []) {
            return new self();
        }

        $library = $client->getLibraryFresh($libraryId);
        if ($library === []) {
            return new self(gone: true);
        }
        try {
            $encodings = $client->listEncodingsFresh();
        } catch (VideoOptimizerException $exception) {
            // Without stored resolutions "all of them" is only known from the catalog.
            if (in_array('resolutions', $changed, true) && self::keys($library['resolutions'] ?? '') === []) {
                throw $exception;
            }
            $encodings = ['codecs' => [], 'resolutions' => []];
        }

        $payload = $removed = $empty = $locked = $labels = [];
        $fromAll = false;
        foreach ($changed as $group) {
            $options = EncodingOptions::normalize($encodings[$group]);
            $catalog = array_column($options, 'key');
            $labels[$group] = array_column($options, 'label', 'key');
            $current = self::stored($library, $group, $catalog);
            if ($group === 'resolutions' && $current === []) {
                throw new VideoOptimizerException('The list of resolutions is not available.');
            }
            $result = self::merge($current, $loaded[$group] ?? [], $selected[$group] ?? []);
            if ($result === []) {
                $empty[] = $group;
                continue;
            }
            if (self::same($result, $current)) {
                continue;
            }
            // Without stored resolutions nothing counts as stored: the API answers 400 for every locked one.
            if ($group === 'resolutions' && self::keys($library['resolutions'] ?? '') === []) {
                $allowed = self::keys($library['available_resolutions'] ?? [])
                    ?: array_column(array_filter($options, static fn(array $option): bool => $option['available']), 'key');
                $locked = array_values(array_diff($result, $allowed));
                $fromAll = true;
            }
            // Catalog order first; options the catalog does not know follow.
            $payload[self::FIELDS[$group]] = implode(',', [...array_intersect($catalog, $result), ...array_diff($result, $catalog)]);
            $gone = array_values(array_diff($current, $result));
            if ($gone !== []) {
                $removed[$group] = $gone;
            }
        }

        return new self($empty === [] && $locked === [] ? $payload : [], $removed, $empty, locked: $locked, fromAll: $fromAll, labels: $labels);
    }

    /**
     * @param list<string> $keys
     * @return string the options as the form names them
     */
    public function names(string $group, array $keys): string
    {
        return implode(', ', array_map(fn(string $key): string => $this->labels[$group][$key] ?? $key, $keys));
    }

    /**
     * The options a library uses. No stored resolutions means all of them, no stored codec means h264.
     *
     * @param array<mixed> $library
     * @param list<string> $catalog all keys of this group
     * @return list<string>
     */
    public static function stored(array $library, string $group, array $catalog): array
    {
        $keys = self::keys($library[self::FIELDS[$group]] ?? '');
        if ($keys !== []) {
            return $keys;
        }

        return $group === 'codecs' ? ['h264'] : $catalog;
    }

    /**
     * @return list<string> the keys of a comma separated string or a list of values
     */
    public static function keys(mixed $value): array
    {
        $values = is_array($value) ? array_filter($value, 'is_scalar') : explode(',', is_scalar($value) ? (string)$value : '');

        return array_values(array_unique(array_filter(array_map(static fn(mixed $key): string => trim((string)$key), $values), static fn(string $key): bool => $key !== '')));
    }

    /**
     * Apply the editor's changes (loaded => selected) to the current state.
     *
     * @param list<string> $current
     * @param list<string> $loaded
     * @param list<string> $selected
     * @return list<string>
     */
    public static function merge(array $current, array $loaded, array $selected): array
    {
        $kept = array_filter($current, static fn(string $key): bool => !in_array($key, $loaded, true) || in_array($key, $selected, true));

        return array_values(array_unique([...$kept, ...array_diff($selected, $loaded)]));
    }

    /** Names the removals; a confirmation is only valid for exactly these. */
    public function signature(): string
    {
        $parts = [];
        foreach ($this->removed as $group => $keys) {
            sort($keys);
            $parts[] = $group . ':' . implode(',', $keys);
        }

        return implode(';', $parts);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function same(array $a, array $b): bool
    {
        return array_diff($a, $b) === [] && array_diff($b, $a) === [];
    }
}
