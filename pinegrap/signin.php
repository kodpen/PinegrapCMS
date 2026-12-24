<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sign in with Google, Microsoft, Apple and the other providers of
 * includes/fn/signin.php. Google sends people back to google_auth.php, which
 * runs this file.
 *
 * One file, two phases:
 *   ?provider=  START:    plant state, nonce and PKCE in the session, send the
 *                         visitor to the provider. With &connect= (a
 *                         "Connect" button of a signed-in account) the
 *                         identity is tied to that account on the way back
 *                         instead of signing anyone in.
 *   state=      CALLBACK: trade the code for an id_token, find the account by
 *                         the identity, else tie one with the same verified
 *                         e-mail, else open one where the screen allows it,
 *                         then sign in. Microsoft answers with a GET, Apple
 *                         posts its answer (form_post).
 *
 * START shows a page of its own first when Google's button was pressed inside
 * an app's own browser, which Google refuses (includes/fn/signin_in_app.php).
 *
 * The return address to register with each provider is exactly this file's
 * address with no query, google_auth.php's for Google
 * (pg_signin_redirect_uri(); the security settings show it).
 *
 * A sign-in that does not complete, cancelled ones included, ends on its own
 * screen (pg_signin_fail()) that says why, names the address the provider
 * reported when that is the reason, and leads back to the page the button
 * was on; never on the site's error page, which most sites design as their
 * "page not found".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/signin_in_app.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$params = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? $_POST : $_GET;

// ---------------------------------------------------------------------------
// START
// ---------------------------------------------------------------------------
if (!isset($params['state']) && !isset($params['code']) && !isset($params['error'])) {

    // google_auth.php names its provider; the old links to it carry none.
    if (defined('PG_SIGNIN_PROVIDER')) {
        $provider_key = PG_SIGNIN_PROVIDER;
    } else {
        $provider_key = (isset($_GET['provider']) && is_string($_GET['provider'])) ? $_GET['provider'] : '';
    }

    $send_to = (isset($_GET['send_to']) && is_string($_GET['send_to'])) ? $_GET['send_to'] : '';
    $create = (isset($_GET['create']) && is_string($_GET['create'])) ? $_GET['create'] : 'create';

    // The page the button was on, for the way back from the failure screen.
    $back = pg_signin_referer_path(
        isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '',
        isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '');

    // The page about an app's own browser (below) hands that address on.
    if (($back === '') && isset($_GET['back']) && is_string($_GET['back'])) {
        $back = pg_safe_back_url($_GET['back'], '');
    }

    // A "Connect" button (the account page, the panel's own user screen):
    // the provider is tied to the account signed in now instead of signing
    // anyone in. Checked here, and again when the provider answers.
    $connect_user = 0;
    $connect_panel = false;

    if (isset($_GET['connect']) && is_string($_GET['connect'])) {
        $connect_panel = (isset($_GET['from']) && ($_GET['from'] === 'panel'));
        $connect_user = pg_signin_connect_begin($provider_key, $_GET['connect'], $send_to, $connect_panel);
        $create = '0';
    }

    // A button left on a cached page, or an old link to google_auth.php,
    // after the provider was turned off.
    if (!pg_signin_enabled($provider_key)) {
        $known = pg_signin_providers();

        pg_signin_fail(
            isset($known[$provider_key])
                ? lang(array('string' => 'Sign in with {var:1} is not turned on on this site. Please sign in with your account details.', 'vars' => pg_signin_provider_label($provider_key)))
                : lang('This sign-in is not available.'),
            array('signup' => pg_signin_signup_mode($create), 'back' => $back));
    }

    // Google refuses a browser embedded in an app: said here, with the ways
    // on, before the visitor is sent away.
    if (pg_signin_in_app_asks($provider_key, isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', ($connect_user > 0), isset($_GET['anyway']))) {
        pg_signin_in_app_page($provider_key, $send_to, pg_signin_signup_mode($create), $back);
    }

    $start = pg_signin_start($provider_key, $send_to, $create, $back, $connect_user, $connect_panel);

    if (!$start['ok']) {
        pg_signin_fail($start['error'], array('provider' => $provider_key, 'send_to' => $send_to, 'signup' => pg_signin_signup_mode($create), 'back' => $back,
            'connect_user' => $connect_user, 'panel' => $connect_panel));
    }

    // A provider that posts its answer back (Apple's form_post) is a
    // cross-site POST, which a browser sends without a Lax session cookie;
    // the session the state is in would be lost. Same remedy as the payment
    // gateway returns.
    $authorize_params = pg_signin_authorize_params(pg_connect_provider($provider_key));

    if (isset($authorize_params['response_mode']) && ($authorize_params['response_mode'] === 'form_post')) {
        pg_session_cookie_allow_cross_site();
    }

    header('Location: ' . $start['url']);
    exit();
}

// ---------------------------------------------------------------------------
// CALLBACK
// ---------------------------------------------------------------------------
$identity = pg_signin_finish($params);

if (!$identity['ok']) {
    pg_signin_fail($identity['error'], $identity);
}

$label = $identity['label'];
$email = $identity['email'];
$send_to = $identity['send_to'];
$signup_mode = $identity['signup'];

// Block list, checked on the address the provider reported and on the
// stored address of the account the sign-in reaches, before anything is
// matched, tied or opened. Staff reached by the sign-in are let through, as
// with the password and the passkey; members, a new account and a Connect
// are refused.
$reached = pg_signin_reached_account($identity);
$blocked_address = pg_signin_blocked_address($email, ($identity['connect_user'] > 0 || $reached === null) ? '' : $reached['email']);

if (pg_signin_block_refuses($blocked_address !== '', $identity['connect_user'], ($reached !== null) ? $reached['role'] : null)) {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused because the email address is blocked ({var:2})',
        'vars'   => array($label, $blocked_address))), '');
    // The account's own address is on the list, not the one the provider
    // reported: said as the account, not as that address.
    pg_signin_fail(pg_email_address_matches($blocked_address, $email)
        ? lang(array(
            'string' => 'You signed in to {var:1} as {var:2}, but this e-mail address cannot be used on this site.',
            'vars'   => array($label, $email)))
        : lang(array(
            'string' => 'You signed in to {var:1}, but the account on this site it is connected to cannot sign in.',
            'vars'   => $label)), $identity);
}

// A "Connect": the identity is tied to the account that pressed the button;
// nothing below (matching, opening an account, signing in) applies.
if ($identity['connect_user'] > 0) {
    pg_signin_connect_finish($identity);
}

$user_id = pg_signin_match_user($identity);

// The identity or the address belongs to a disabled account: neither signed
// in, tied, nor opened again as a second account. The answer names no
// account state.
if (!$user_id && pg_signin_reaches_disabled($identity)) {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused because the account is disabled ({var:2})',
        'vars'   => array($label, ($email !== '') ? $email : $identity['subject']))), '');
    // A provider that reported no address (Microsoft sends none unless the
    // application asks for the optional claim) is not named "as ".
    pg_signin_fail(($email !== '')
        ? lang(array(
            'string' => 'You signed in to {var:1} as {var:2}, but this e-mail address cannot be used on this site.',
            'vars'   => array($label, $email)))
        : lang(array(
            'string' => 'You signed in to {var:1}, but the account on this site it is connected to cannot sign in.',
            'vars'   => $label)), $identity);
}

if (!$user_id && !$identity['email_verified']) {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused for an unknown account without a verified e-mail address ({var:2})',
        'vars'   => array($label, ($email !== '') ? $email : $identity['subject']))), '');
    pg_signin_fail(lang(array(
        'string' => 'Sorry, {var:1} did not confirm the e-mail address of this account, so it cannot be used to sign in here. Please sign in with your account details.',
        'vars'   => $label)), $identity);
}

// The verified address belongs to an account here that is tied to another
// person at this provider: it is not taken over, and a second account with
// the same address is not opened beside it. An account whose address only
// folds to it (accents) is neither tied nor doubled either: the sign-up
// forms count it as the same address too.
$address_refusal = $user_id ? '' : pg_signin_address_refusal($email, pg_signin_address_accounts($email));

if ($address_refusal === 'connected') {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused: the account with the address {var:2} is connected to another {var:1} account',
        'vars'   => array($label, $email))), '');
    pg_signin_fail(lang(array(
        'string' => 'You signed in to {var:1} as {var:2}. The account on this site with that address is already connected to another {var:1} account, so this one cannot sign in to it. Please sign in with your password, or ask the site owner to disconnect the other {var:1} account from yours.',
        'vars'   => array($label, $email))), $identity);
}

if ($address_refusal === 'in_use') {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused: {var:2} differs from the address of an existing account only in accents or similar letters, so it was not tied to that account',
        'vars'   => array($label, $email))), '');
    pg_signin_fail(lang(array(
        'string' => 'You signed in to {var:1} as {var:2}, but an account on this site already uses an e-mail address written almost the same way, so this {var:1} account cannot sign in to it or open a new one. If that account is yours, sign in with your password and connect {var:1} from your account page.',
        'vars'   => array($label, $email))), $identity);
}

// Nobody matched and this screen may not open an account (the staff login,
// or a site that publishes no entrance page). The address is named: an
// account here with another address is the usual reason.
if (!$user_id && ($signup_mode === 'none')) {
    log_activity(pg_log_lang(array(
        'string' => '{var:1} sign-in refused for an unknown account ({var:2})',
        'vars'   => array($label, $email))), '');
    pg_signin_fail(lang(array(
        'string' => 'You signed in to {var:1} as {var:2}, but no account on this site uses that address, and accounts cannot be opened from this screen. If your account here has another e-mail address, sign in with your password, or ask the site owner to change the e-mail address of your account to {var:2}.',
        'vars'   => array($label, $email))), $identity);
}

// Membership: the identity is handed to the membership form, which still
// checks the membership number against the member list.
if (!$user_id && ($signup_mode === 'membership')) {
    $_SESSION['software']['google_membership_pending'] = array(
        'provider'   => $identity['provider'],
        'label'      => $label,
        'sub'        => $identity['subject'],
        'email'      => $email,
        'first_name' => $identity['first_name'],
        'last_name'  => $identity['last_name'],
        'time'       => time(),
    );

    header('Location: ' . URL_SCHEME . HOSTNAME
        . pg_signin_membership_landing(pg_signin_membership_page_url(), PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php', $send_to));
    exit();
}

if (!$user_id) {
    $user_id = pg_signin_create_member($identity);

    if ($user_id) {
        pg_signin_opened_mark($user_id);

        log_activity(pg_log_lang(array(
            'string' => 'member account opened with {var:1} ({var:2})',
            'vars'   => array($label, $email))), '');

        // The welcome e-mail of the site's live registration widget, as
        // for a sign-up through the form.
        pg_account_email_send_welcome($user_id, 'registration', 0);
    }
}

if (!$user_id) {
    pg_signin_fail(lang(array('string' => 'Sorry, we could not sign you in with {var:1}. Please try again.', 'vars' => $label)), $identity);
}

$username = db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user_id . "'");

// An account whose password the address tie removed lands on its account
// page, which says so once; through the second step too, which carries the
// landing on.
$send_to = pg_signin_address_tie_notice($label, $send_to);

// The button has no remember-me box: the device is kept while the site's
// Remember Me is on, and only for the browser session when it is off, as
// for the password and the passkey.
$remember = (REMEMBER_ME == TRUE);

// A provider is not a second factor: an account that has one (or whose
// role requires one) is asked for it here exactly as after a password.
list($step_origin, $step_return) = pg_signin_step_origin($signup_mode, $identity['back']);
pg_mfa_gate($user_id, $username, $send_to, $remember, $step_origin, $step_return);
pg_device_limit_gate($user_id, $username, $send_to, $remember);

pg_session_sign_in($user_id, $username);

// The operator's notice of a new member, as for a sign-up through the form.
pg_signin_opened_notice($user_id);

pg_login_set_device_cookie($user_id, $remember);

if (REMEMBER_ME == TRUE) {
    setcookie('software[remember_me]', 'true', time() + 315360000, '/');
}

log_activity(pg_log_lang(array('string' => 'user signed in with {var:1}', 'vars' => $label)), $username);

require_once(dirname(__FILE__) . '/connect_user_to_order.php');
connect_user_to_order();

$landing = pg_safe_back_url($send_to, '');

if ($landing !== '') {
    go($landing);
}

send_user_to_login_home();
exit();
