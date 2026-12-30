<?php
/**
 * Language System Functions
 * Provides multi-language support for the application
 */

// Current language
$currentLanguage = null;
$translations = [];

/** Erlaubte Sprachen. Nur diese Werte dürfen in Dateipfade (lang/{code}.php), sonst wäre das Cookie ein Include beliebiger Dateien. */
const SUPPORTED_LANGUAGES = ['de', 'en'];

/** Sprachcode aus Cookie, Sitzung oder URL: nur ein erlaubter Wert, sonst Deutsch */
function languageCode($value): string
{
    return is_string($value) && in_array($value, SUPPORTED_LANGUAGES, true) ? $value : 'de';
}

/**
 * Initialize language system
 */
function initLanguage() {
    global $currentLanguage, $translations;

    // Get language from cookie, session, or default to German
    if (isset($_GET['lang']) && in_array($_GET['lang'], SUPPORTED_LANGUAGES, true)) {
        $lang = $_GET['lang'];
        setcookie('language', $lang, time() + (365 * 24 * 60 * 60), '/');
        $_SESSION['language'] = $lang;
    } elseif (isset($_SESSION['language'])) {
        $lang = $_SESSION['language'];
    } elseif (isset($_COOKIE['language'])) {
        $lang = $_COOKIE['language'];
    } else {
        // Default to German
        $lang = 'de';
    }

    $lang = languageCode($lang);
    $currentLanguage = $lang;

    // Load base language file, then merge any supplemental files (lang/{code}_*.php)
    $baseLangFile = __DIR__ . "/../lang/{$lang}.php";
    $fallbackFile  = __DIR__ . "/../lang/de.php";

    $translations = file_exists($baseLangFile)
        ? require $baseLangFile
        : require $fallbackFile;

    // Merge supplemental files (e.g. lang/de_hostdesk.php, lang/en_webspace.php)
    $supplements = glob(__DIR__ . "/../lang/{$lang}_*.php") ?: [];
    foreach ($supplements as $file) {
        $extra = require $file;
        if (is_array($extra)) {
            $translations = _langMerge($translations, $extra);
        }
    }
}

/**
 * Deep-merge two translation arrays (right wins on scalar conflicts)
 */
function _langMerge(array $base, array $override): array {
    foreach ($override as $key => $value) {
        if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
            $base[$key] = _langMerge($base[$key], $value);
        } else {
            $base[$key] = $value;
        }
    }
    return $base;
}

/**
 * Get current language
 * @return string Language code (de, en)
 */
function getCurrentLanguage() {
    global $currentLanguage;
    return $currentLanguage ?? 'de';
}

/**
 * Set current language
 * @param string $lang Language code
 */
function setLanguage($lang) {
    global $currentLanguage;
    if (in_array($lang, SUPPORTED_LANGUAGES, true)) {
        $currentLanguage = $lang;
        $_SESSION['language'] = $lang;
        setcookie('language', $lang, time() + (365 * 24 * 60 * 60), '/');
    }
}

/**
 * Translate a key
 * @param string $key Translation key (dot notation supported)
 * @param array $params Parameters to replace in translation
 * @return string Translated text
 */
function t($key, $params = []) {
    global $translations;

    // Support dot notation (e.g., 'nav.home')
    $keys = explode('.', $key);
    $value = $translations;

    foreach ($keys as $k) {
        if (isset($value[$k])) {
            $value = $value[$k];
        } else {
            // Return key if translation not found
            return $key;
        }
    }

    // Replace parameters
    if (!empty($params)) {
        foreach ($params as $paramKey => $paramValue) {
            $value = str_replace(':' . $paramKey, $paramValue, $value);
        }
    }

    return $value;
}

/**
 * Get all available languages
 * @return array
 */
function getAvailableLanguages() {
    return [
        'de' => [
            'code' => 'de',
            'name' => 'Deutsch',
            'flag' => '🇩🇪'
        ],
        'en' => [
            'code' => 'en',
            'name' => 'English',
            'flag' => '🇬🇧'
        ]
    ];
}

/**
 * Get current language name
 * @return string
 */
function getCurrentLanguageName() {
    $languages = getAvailableLanguages();
    $current = getCurrentLanguage();
    return $languages[$current]['name'] ?? 'Deutsch';
}

/**
 * Get current language flag
 * @return string
 */
function getCurrentLanguageFlag() {
    $languages = getAvailableLanguages();
    $current = getCurrentLanguage();
    return $languages[$current]['flag'] ?? '🇩🇪';
}

// Initialize language on script load
initLanguage();