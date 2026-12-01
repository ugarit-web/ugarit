<?php

declare(strict_types=1);

/**
 * Ugarit Application Localization Configuration Bridge
 *
 * This configuration bridge delegates all localization and language governance
 * directly to the modular Internationalization (i18n) artifact configuration
 * located at `artifacts/i18n/config/i18n.php`.
 *
 * It provides backwards-compatible aliases ensuring existing code expecting
 * `config('locale.*')` continues to function with zero disruption.
 *
 * Primary access: config('i18n.*') / config('l10n.*')
 * Legacy access:  config('locale.*')
 */
$i18nConfigPath = dirname(__DIR__).'/artifacts/i18n/config/i18n.php';
$i18nConfig = file_exists($i18nConfigPath) ? require $i18nConfigPath : [];

return array_merge([
    'locale' => env('APP_LOCALE', env('UGARIT_LOCALE', 'ar')),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', env('UGARIT_FALLBACK_LOCALE', 'en')),
    'faker_locale' => env('APP_FAKER_LOCALE', 'ar_SA'),
    'multilingual' => (bool) env('APP_MULTILINGUAL', true),
    'translatable' => (bool) env('APP_TRANSLATABLE', true),
    'resolver' => env('APP_LOCALE_RESOLVER'),
    'storage' => env('APP_LOCALE_STORAGE', 'id'),
    'default_locale' => env('APP_DEFAULT_LOCALE', env('APP_LOCALE', 'ar')),
    'available_locales' => $i18nConfig['supported_locales'] ?? $i18nConfig['available_locales'] ?? [],
], $i18nConfig);
