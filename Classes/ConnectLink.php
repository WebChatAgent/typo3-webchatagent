<?php

declare(strict_types=1);

namespace WebChatAgent\WebChatAgent;

/**
 * Link of the "Connect with WebChatAgent" button and the checks of its round trip.
 *
 * The app creates or picks a chatbot for the site and sends the browser back to the
 * extension's hop page (Resources/Public/Connect/webchatagent-return.html) with the
 * chatbot ID and the one-time state; the hop page forwards to the backend route.
 * Free of TYPO3 APIs (PHP 7.2) so Tests/selfcheck.php covers it.
 */
final class ConnectLink
{
    /** Also written out in Configuration/Backend/Routes.php and Resources/Public/Connect/return.js. */
    public const ROUTE = 'webchatagent_connect';
    public const RETURN_PAGE = 'EXT:webchatagent/Resources/Public/Connect/webchatagent-return.html';
    /** Backend session key: [site identifier => state] */
    public const SESSION_KEY = 'webchatagent_connect';

    /** Languages of the WebChatAgent app besides English, which has no URL prefix. */
    private const APP_LANGUAGES = ['de', 'es', 'fr', 'it', 'nl', 'ru'];

    /**
     * @param array<string, string> $parameters site, return, state and the optional name, lang, hosts
     */
    public static function url(string $backendLanguage, array $parameters): string
    {
        // "default" is English in TYPO3; "pt_BR" and the like have no app language.
        $language = strtolower((string)strtok($backendLanguage, '_-'));
        $prefix = in_array($language, self::APP_LANGUAGES, true) ? $language . '/' : '';
        $parameters += ['utm_source' => 'typo3', 'utm_medium' => 'extension', 'utm_campaign' => 'connect'];
        return WidgetSettings::DEFAULT_BASE_URL . '/' . $prefix . 'connect/typo3?'
            . http_build_query(array_filter($parameters, 'strlen'), '', '&', PHP_QUERY_RFC3986);
    }

    public static function newState(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * [site identifier => state] from the backend session data (anything else counts as empty).
     *
     * @param mixed $sessionData
     * @return array<string, string>
     */
    public static function states($sessionData): array
    {
        return is_array($sessionData) ? $sessionData : [];
    }

    /**
     * Hosts of the site's language bases, for the chatbot's allowed websites. The app
     * normalizes them (www, main host) and shows them before the admin connects.
     *
     * @param string[] $baseUrls
     */
    public static function hosts(array $baseUrls): string
    {
        $hosts = array_map(function (string $url): string {
            return (string)parse_url($url, PHP_URL_HOST);
        }, $baseUrls);
        return implode(',', array_unique(array_filter($hosts, 'strlen')));
    }

    /**
     * Two-letter language of a locale such as "de_DE.UTF-8" or "en-US"; empty when unusable.
     */
    public static function language(string $locale): string
    {
        $language = strtolower(substr($locale, 0, 2));
        return preg_match('/^[a-z]{2}$/', $language) === 1 ? $language : '';
    }
}
