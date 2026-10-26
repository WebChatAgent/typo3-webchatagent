<?php

declare(strict_types=1);

namespace WebChatAgent\WebChatAgent\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\RouteRedirect;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WebChatAgent\WebChatAgent\ConnectLink;
use WebChatAgent\WebChatAgent\WidgetSettings;

/**
 * Target of the connect round trip (backend route webchatagent_connect, see ConnectLink).
 *
 * The route is "public" only towards the CSRF token, which would otherwise travel to
 * webchatagent.com in the return URL; a backend login is still required. The one-time
 * state of the admin's session is the guard instead. Dependencies via makeInstance:
 * SiteWriter only exists from TYPO3 13 on.
 */
final class ConnectController
{
    private const LL = 'LLL:EXT:webchatagent/Resources/Private/Language/locallang_db.xlf:connect.';

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $parameters = $request->getQueryParams();
        $identifier = (string)($parameters['site'] ?? '');
        $backendUser = $GLOBALS['BE_USER'];

        if (!$backendUser->isAdmin()) {
            $this->flash($this->label('noAdmin'), false);
            return $this->redirectToSite($request, '');
        }

        $states = ConnectLink::states($backendUser->getSessionData(ConnectLink::SESSION_KEY));
        $expected = (string)($states[$identifier] ?? '');
        $chatbotId = WidgetSettings::chatbotId($parameters['wca_chatbot_id'] ?? '');
        $siteExists = $this->siteExists($identifier);
        if ($expected === '' || !hash_equals($expected, (string)($parameters['wca_state'] ?? '')) || $chatbotId === '' || !$siteExists) {
            $this->flash($this->label('failed'), false);
            return $this->redirectToSite($request, $siteExists ? $identifier : '');
        }

        unset($states[$identifier]);
        $backendUser->setAndSaveSessionData(ConnectLink::SESSION_KEY, $states);

        try {
            $this->saveChatbotId($identifier, $chatbotId);
        } catch (\Throwable $e) {
            $this->flash($this->label('writeFailed'), false);
            return $this->redirectToSite($request, $identifier);
        }

        $message = $this->label('success');
        if (isset($parameters['wca_created'])) {
            $message .= ' ' . $this->label('reading');
        }
        $this->flash($message . ' ' . sprintf($this->label('gitHint'), 'config/sites/' . $identifier . '/config.yaml'), true);
        return $this->redirectToSite($request, $identifier);
    }

    private function saveChatbotId(string $identifier, string $chatbotId): void
    {
        $siteConfiguration = GeneralUtility::makeInstance(SiteConfiguration::class);
        // write() drops every key missing from the array, so pass the whole configuration.
        $configuration = $siteConfiguration->load($identifier);
        $configuration['webchatagent_chatbot_id'] = $chatbotId;
        $writer = class_exists(SiteWriter::class) ? GeneralUtility::makeInstance(SiteWriter::class) : $siteConfiguration;
        $writer->write($identifier, $configuration, true);

        // TYPO3 10 ignores a failed file write; read the file back to be sure.
        if (WidgetSettings::chatbotId($siteConfiguration->load($identifier)['webchatagent_chatbot_id'] ?? '') !== $chatbotId) {
            throw new \RuntimeException('The site configuration was not saved.', 1792140100);
        }
    }

    private function siteExists(string $identifier): bool
    {
        try {
            GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($identifier);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Opens the site in the Sites module, inside the backend frame. After an expired
     * session the login already put this request into the content frame.
     */
    private function redirectToSite(ServerRequestInterface $request, string $identifier): ResponseInterface
    {
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        if ($identifier === '') {
            return new RedirectResponse((string)$uriBuilder->buildUriFromRoute('main'));
        }

        $major = GeneralUtility::makeInstance(Typo3Version::class)->getMajorVersion();
        if ($major >= 12) {
            $route = 'site_configuration.edit';
            $routeParameters = ['site' => $identifier];
        } else {
            $route = 'site_configuration';
            $routeParameters = ['action' => 'edit', 'site' => $identifier];
        }
        if ($request->getHeaderLine('Sec-Fetch-Dest') === 'iframe') {
            return new RedirectResponse((string)$uriBuilder->buildUriFromRoute($route, $routeParameters));
        }
        if ($major < 11) {
            return new RedirectResponse((string)$uriBuilder->buildUriFromRoute('main', [
                'module' => $route,
                'modParams' => http_build_query($routeParameters, '', '&', PHP_QUERY_RFC3986),
            ]));
        }
        return new RedirectResponse((string)$uriBuilder->buildUriWithRedirect('main', [], RouteRedirect::create($route, $routeParameters)));
    }

    private function flash(string $message, bool $success): void
    {
        if (class_exists(ContextualFeedbackSeverity::class)) {
            $severity = $success ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::ERROR;
        } else {
            $severity = $success ? FlashMessage::OK : FlashMessage::ERROR;
        }
        $flashMessage = GeneralUtility::makeInstance(FlashMessage::class, $message, 'WebChatAgent', $severity, true);
        GeneralUtility::makeInstance(FlashMessageService::class)->getMessageQueueByIdentifier()->addMessage($flashMessage);
    }

    private function label(string $key): string
    {
        return (string)$GLOBALS['LANG']->sL(self::LL . $key);
    }
}
