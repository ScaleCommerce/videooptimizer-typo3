<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Backend\Input;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Keeps what an editor typed into a module form for exactly one redirect, so a validation or API error does not
 * wipe the form (post/redirect/get). The values live in the backend user session under one key, are limited to the
 * known plain-text fields of each form, and are handed out once ({@see take()} removes them). Form tokens, files and
 * anything else never enter the draft.
 */
final class FormDraft
{
    private const SESSION_KEY = 'videooptimizer.formDraft';
    private const MAX_VALUE_LENGTH = 20000;

    /** Fields that may be kept, per form. */
    private const FIELDS = [
        'create' => ['name', 'description', 'codec', 'resolutions', 'encodingQuality'],
        'updateLibrary' => ['name', 'description', 'codecs', 'resolutions', 'encodingQuality', 'loadedCodecs', 'loadedResolutions'],
        'ingest' => ['sourceUrl', 'title', 'tags', 'metadata'],
        'upload' => ['title', 'tags', 'metadata'],
        'updateVideo' => ['title', 'tags', 'metadata'],
        'uploadSubtitle' => ['language', 'kind', 'isDefault'],
        'createSubtitleLanguage' => ['code', 'label'],
    ];

    /**
     * Remember the submitted values of one form instance (e.g. the library or video it belongs to).
     *
     * @param array<string, mixed> $values the request's values; only the known fields survive
     */
    public static function remember(mixed $user, string $form, string $instance, array $values): void
    {
        if (!$user instanceof BackendUserAuthentication || !isset(self::FIELDS[$form])) {
            return;
        }
        $kept = [];
        foreach (self::FIELDS[$form] as $field) {
            $value = $values[$field] ?? null;
            if (is_array($value)) {
                $value = array_values(array_filter($value, 'is_string'));
                $kept[$field] = array_map(static fn(string $item): string => mb_substr($item, 0, 200), array_slice($value, 0, 50));
            } elseif (is_scalar($value)) {
                $kept[$field] = mb_substr((string)$value, 0, self::MAX_VALUE_LENGTH);
            }
        }
        $user->setAndSaveSessionData(self::SESSION_KEY, ['form' => $form, 'instance' => $instance, 'values' => $kept]);
    }

    /**
     * The remembered values when they belong to this form instance (and removes them); otherwise an empty array.
     * A draft of another form stays until its own page is shown or the next draft replaces it.
     *
     * @return array<string, string|list<string>>
     */
    public static function take(mixed $user, string $form, string $instance): array
    {
        if (!$user instanceof BackendUserAuthentication) {
            return [];
        }
        $draft = $user->getSessionData(self::SESSION_KEY);
        if (!is_array($draft) || ($draft['form'] ?? null) !== $form || ($draft['instance'] ?? null) !== $instance) {
            return [];
        }
        $user->setAndSaveSessionData(self::SESSION_KEY, null);

        return is_array($draft['values'] ?? null) ? $draft['values'] : [];
    }
}
