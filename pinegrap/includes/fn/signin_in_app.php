<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Continue with Google" pressed inside an app's own browser. A link opened
 * in Instagram, Facebook, TikTok and the like shows in a browser embedded in
 * the app, and Google refuses a sign-in from one on a page of its own
 * ("Access blocked", disallowed_useragent) that leads nowhere. signin.php
 * asks here before it sends the visitor away and shows a page that names the
 * ways on.
 *
 * The user agent is a hint, so the page never refuses: it always carries the
 * link on to the provider, and a browser that is not recognised goes there
 * as before.
 *
 * Loaded by signin.php alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether a user agent is the browser embedded in an app.
 *
 * Read from the marks the apps add, and from "; wv)", which Android WebView
 * carries in every app that keeps its default user agent. A link an app
 * opens in Chrome Custom Tabs or SFSafariViewController carries neither, and
 * needs none: the providers accept those.
 *
 * An embedded browser on an iPhone that adds no mark of its own is not
 * recognised: its user agent is the one a site opened from the home screen
 * sends too.
 *
 * @param mixed $user_agent the User-Agent header
 * @return bool
 */
function pg_signin_in_app_browser($user_agent)
{
    // The link previews of the same companies ("WhatsApp/2.23") are no
    // browsers and do not start like one.
    if (!is_string($user_agent) || (strpos($user_agent, 'Mozilla/') !== 0)) {
        return false;
    }

    return (bool) preg_match('~; wv\)'
        . '|\bInstagram \d|\bBarcelona \d'
        . '|\bFBAN/|\bFBAV/|\bFB_IAB/'
        . '|\bBytedanceWebview/|\bmusical_ly|\btrill_\d|\bTikTok[ /]\d'
        . '|\bTwitter for iP|\bTwitterAndroid\b'
        . '|\bLinkedInApp\b'
        . '|\bWhatsApp/\d'
        . '|\bMicroMessenger/'
        . '|\bSnapchat/|\[Pinterest/|\bTelegram-Android/|\bLine/\d|\bNAVER\(inapp|\bKAKAOTALK\b~i', $user_agent);
}

/**
 * Whether a provider refuses a sign-in from an embedded browser, by its own
 * documentation. Google's OAuth 2.0 policies forbid embedded user agents;
 * Microsoft and Apple document no such refusal.
 *
 * @param mixed $provider_key
 * @return bool
 */
function pg_signin_in_app_refuses($provider_key)
{
    return ($provider_key === 'google');
}

/**
 * Whether the page is shown before the visitor is sent to the provider.
 *
 * A "Connect" goes on: its link holds a token of this browser session, so
 * the advice to open the page in the phone's browser would not work for it.
 *
 * @param mixed $provider_key
 * @param mixed $user_agent the User-Agent header
 * @param bool  $connecting a "Connect" button of a signed-in account
 * @param bool  $anyway     the visitor chose to go on
 * @return bool
 */
function pg_signin_in_app_asks($provider_key, $user_agent, $connecting, $anyway)
{
    return !$connecting && !$anyway && pg_signin_in_app_refuses($provider_key) && pg_signin_in_app_browser($user_agent);
}

/**
 * The address of the page's link on to the provider.
 *
 * @param string $url  the provider's sign-in address on this site (pg_signin_url())
 * @param string $back path of the page the button was on, '' when not known
 * @return string
 */
function pg_signin_in_app_anyway_url($url, $back)
{
    $query = array('anyway' => '1');

    // The next request comes from this page, so its Referer no longer names
    // the page the button was on.
    if ((string) $back !== '') {
        $query['back'] = (string) $back;
    }

    return $url . ((strpos($url, '?') === false) ? '?' : '&') . http_build_query($query);
}

/**
 * Shows the page and ends the request.
 *
 * @param string $provider_key
 * @param string $send_to where a sign-in lands
 * @param string $signup  pg_signin_signup_mode()
 * @param string $back    path of the page the button was on, '' when not known
 */
function pg_signin_in_app_page($provider_key, $send_to, $signup, $back)
{
    $label = pg_signin_provider_label($provider_key);
    $title = lang('Open this page in your browser');
    $form_url = pg_safe_back_url($back, '');

    if ($form_url === '') {
        list($script) = pg_signin_step_origin($signup, '');
        $form_url = pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/' . $script, pg_safe_back_url($send_to, ''));
    }

    $message = lang(array(
        'string' => 'This page seems to be open inside an app, and {var:1} does not accept a sign-in there. Open the app\'s menu and choose "Open in browser" to sign in with {var:1} in your phone\'s own browser, or stay here and use your e-mail address and password.',
        'vars'   => $label));

    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
    }

    echo output_header_secure(array('title' => $title))
        . pg_signin_failure_card($title, $message, array(
            array('url' => $form_url, 'label' => lang('Use e-mail and password'), 'primary' => true),
            array(
                'url'   => pg_signin_in_app_anyway_url(pg_signin_url($provider_key, $send_to, $signup), $back),
                'label' => lang(array('string' => 'Continue with {var:1} anyway', 'vars' => $label)),
            ),
        ), true)
        . output_footer_secure();
    exit();
}
