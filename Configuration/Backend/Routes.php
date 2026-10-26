<?php

// Return point of the "Connect with WebChatAgent" round trip (see Classes/ConnectLink.php).
return [
    // Name = ConnectLink::ROUTE; the path is also checked in Resources/Public/Connect/return.js.
    'webchatagent_connect' => [
        'path' => '/webchatagent/connect',
        // Skips only the CSRF token (it would leave the backend in the return URL); login stays required.
        'access' => 'public',
        'target' => \WebChatAgent\WebChatAgent\Controller\ConnectController::class,
        // After an expired session TYPO3 comes back here once the admin has logged in again.
        'redirect' => [
            'enable' => true,
            'parameters' => ['site' => true, 'wca_chatbot_id' => true, 'wca_state' => true, 'wca_created' => true],
        ],
    ],
];
