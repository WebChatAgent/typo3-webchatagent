<?php

declare(strict_types=1);

namespace WebChatAgent\WebChatAgent\Form;

use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use WebChatAgent\WebChatAgent\ConnectLink;
use WebChatAgent\WebChatAgent\WidgetSettings;

/**
 * Logo, "Connect with WebChatAgent" button, links and a suggested privacy-policy paragraph
 * at the top of the site's "Chat" tab.
 *
 * Shown only while the default server is used: with a white-label server address the
 * tab stays brand-neutral. No own constructor, so it works with the node factories of
 * TYPO3 10/11 (constructor arguments) and 12+ (setData()).
 */
final class ChatInfoElement extends AbstractNode
{
    private const LL = 'LLL:EXT:webchatagent/Resources/Private/Language/locallang_db.xlf:info.';

    public function render(): array
    {
        $result = $this->initializeResultArray();
        $row = $this->data['databaseRow'] ?? [];
        if (WidgetSettings::baseUrl($row['webchatagent_base_url'] ?? '') !== WidgetSettings::DEFAULT_BASE_URL) {
            return $result;
        }

        $chatbotId = WidgetSettings::chatbotId($row['webchatagent_chatbot_id'] ?? '');
        $connectUrl = $chatbotId === ''
            ? $this->connectUrl((string)($this->data['customData']['siteIdentifier'] ?? ''), (string)($row['websiteTitle'] ?? ''))
            : '';

        $hint = '';
        if ($chatbotId !== '') {
            $buttons = $this->button(WidgetSettings::DEFAULT_BASE_URL . '/dashboard/' . $chatbotId, 'openDashboard', 'btn-default', '_blank');
        } elseif ($connectUrl !== '') {
            // _top: the app refuses to load in the backend's module frame.
            $buttons = $this->button($connectUrl, 'connect', 'btn-primary', '_top');
            $hint = '<p style="margin:8px 0 0;font-size:12px">' . htmlspecialchars($this->label('freePlan') . ' ' . $this->label('saveFirst')) . '</p>';
        } else {
            $buttons = $this->button(WidgetSettings::DEFAULT_BASE_URL . '/register', 'register', 'btn-default', '_blank');
        }
        $buttons .= $this->button('https://docs.webchatagent.com/integrations/typo3', 'guide', 'btn-default', '_blank');
        $logo = (string)file_get_contents(GeneralUtility::getFileAbsFileName('EXT:webchatagent/Resources/Public/Icons/Extension.svg'));

        $result['html'] = '<div class="callout callout-info" style="display:flex;gap:16px;align-items:flex-start">'
            . '<img src="data:image/svg+xml;base64,' . base64_encode($logo) . '" width="40" height="40" alt="">'
            . '<div><strong>' . htmlspecialchars($this->label('title')) . '</strong>'
            . '<p style="margin:4px 0 10px">' . htmlspecialchars($this->label($chatbotId !== '' ? 'connected' : 'notConnected')) . '</p>'
            . $buttons . $hint . '</div></div>'
            . $this->privacySection();
        return $result;
    }

    /**
     * Suggested paragraph for the site's own privacy policy, in the backend language.
     * The legal pages it links to exist in German and English only.
     */
    private function privacySection(): string
    {
        $language = strtolower((string)strtok((string)($GLOBALS['LANG']->lang ?? ''), '_-'));
        $privacyUrl = WidgetSettings::DEFAULT_BASE_URL . ($language === 'de' ? '/de/datenschutz' : '/privacy-policy');
        $dpaUrl = WidgetSettings::DEFAULT_BASE_URL . ($language === 'de' ? '/de/customer-avv' : '/customer-avv');
        $provider = $this->link(WidgetSettings::DEFAULT_BASE_URL, 'WebChatAgent')
            . ' (Dominik Weber, Jöllenbecker Str. 143, 33613 Bielefeld, Germany)';

        // Texts are escaped before the links are filled in, so a translation never becomes markup.
        $paragraphs = [
            sprintf($this->text('privacy.provider'), $provider),
            $this->text('privacy.data'),
            $this->text('privacy.model'),
            $this->text('privacy.transfers'),
            $this->text('privacy.storage'),
            $this->text('privacy.legal'),
            sprintf(
                $this->text('privacy.more'),
                $this->link($privacyUrl, $this->label('privacy.privacyLink')),
                'WebChatAgent',
                $this->link($dpaUrl, $this->label('privacy.dpaLink'))
            ),
        ];

        return '<div style="margin-top:16px">'
            . '<strong>' . $this->text('privacy.title') . '</strong>'
            . '<p style="margin:4px 0 8px">' . $this->text('privacy.intro') . '</p>'
            . '<div style="border:1px solid rgba(128,128,128,.4);border-radius:4px;padding:12px 16px">'
            . '<h3>' . $this->text('privacy.heading') . '</h3>'
            . '<p>' . implode('</p><p>', $paragraphs) . '</p></div>'
            . '<p style="margin:8px 0 0;font-size:12px">' . $this->text('privacy.disclaimer') . '</p>'
            . '</div>';
    }

    /**
     * Empty when the button cannot be offered: a new, unsaved site, or a route that is
     * unknown until the cache is flushed after an update. The tab then links to signup.
     */
    private function connectUrl(string $identifier, string $title): string
    {
        if ($identifier === '') {
            return '';
        }
        try {
            $request = $this->data['request'] ?? $GLOBALS['TYPO3_REQUEST'];
            $normalizedParams = $request->getAttribute('normalizedParams');
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($identifier);
            $siteUrl = $this->absoluteUrl((string)$site->getBase(), $normalizedParams);
            $languageUrls = [];
            foreach ($site->getLanguages() as $language) {
                $languageUrls[] = $this->absoluteUrl((string)$language->getBase(), $normalizedParams);
            }
            $route = (string)GeneralUtility::makeInstance(UriBuilder::class)
                ->buildUriFromRoute(ConnectLink::ROUTE, ['site' => $identifier], UriBuilder::ABSOLUTE_URL);

            return ConnectLink::url((string)($GLOBALS['LANG']->lang ?? ''), [
                'site' => $siteUrl,
                'hosts' => ConnectLink::hosts($languageUrls),
                'return' => $this->absoluteUrl($this->returnPagePath(), $normalizedParams) . '?to=' . rawurlencode($route),
                'state' => $this->state($identifier),
                'name' => $title,
                'lang' => ConnectLink::language((string)$site->getDefaultLanguage()->getLocale()),
            ]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function returnPagePath(): string
    {
        // Maps to _assets/<hash>/ in composer mode from TYPO3 12 on; works in 10 and 11 too.
        return PathUtility::getAbsoluteWebPath(GeneralUtility::getFileAbsFileName(ConnectLink::RETURN_PAGE));
    }

    /**
     * One state per site in the admin's session; reused so a second tab keeps working.
     */
    private function state(string $identifier): string
    {
        $backendUser = $GLOBALS['BE_USER'];
        $states = ConnectLink::states($backendUser->getSessionData(ConnectLink::SESSION_KEY));
        if (empty($states[$identifier])) {
            $states[$identifier] = ConnectLink::newState();
            $backendUser->setAndSaveSessionData(ConnectLink::SESSION_KEY, $states);
        }
        return $states[$identifier];
    }

    /**
     * Site bases may be relative ("/") or scheme-less ("//example.com/"); they are
     * completed with the backend's own address.
     *
     * @param \TYPO3\CMS\Core\Http\NormalizedParams $normalizedParams
     */
    private function absoluteUrl(string $url, $normalizedParams): string
    {
        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }
        if (strpos($url, '//') === 0) {
            return ($normalizedParams->isHttps() ? 'https:' : 'http:') . $url;
        }
        return rtrim($normalizedParams->getRequestHost(), '/') . '/' . ltrim($url, '/');
    }

    private function button(string $url, string $labelKey, string $style, string $target): string
    {
        return '<a class="btn ' . $style . ' btn-sm" href="' . htmlspecialchars($url) . '" target="' . $target . '" rel="noopener">'
            . htmlspecialchars($this->label($labelKey)) . '</a> ';
    }

    private function label(string $key): string
    {
        return (string)$GLOBALS['LANG']->sL(self::LL . $key);
    }

    private function text(string $key): string
    {
        return htmlspecialchars($this->label($key));
    }

    private function link(string $url, string $label): string
    {
        return '<a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener">' . htmlspecialchars($label) . '</a>';
    }
}
