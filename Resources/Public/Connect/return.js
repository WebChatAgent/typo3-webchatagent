/**
 * Hop page of the "Connect with WebChatAgent" round trip.
 *
 * webchatagent.com sends the browser here with the chatbot ID and the one-time
 * state. The TYPO3 backend cookie is SameSite=strict, so a jump straight from
 * webchatagent.com would arrive logged out. A link clicked on this page starts
 * on the backend's own site and carries the cookie (same trick as TYPO3's
 * referrer-refresh). Only the extension's own backend route is accepted.
 */
(function () {
  var params = new URLSearchParams(window.location.search);
  var link = document.getElementById('webchatagent-continue');
  var target;
  try {
    target = new URL(params.get('to') || '', window.location.href);
  } catch (e) {
    return;
  }
  var isRoute = /\/webchatagent\/connect$/.test(target.pathname)
    || (/\/index\.php$/.test(target.pathname) && target.searchParams.get('route') === '/webchatagent/connect');
  if (target.origin !== window.location.origin || !isRoute) {
    return;
  }
  ['wca_chatbot_id', 'wca_state', 'wca_created'].forEach(function (key) {
    if (params.has(key)) {
      target.searchParams.set(key, params.get(key));
    }
  });
  link.href = target.href;
  link.click();
})();
