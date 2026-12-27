<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Account security actions for the signed-in member: sign out of all devices,
 * disconnect Google, Microsoft or Apple, turn two-step verification on or off,
 * and rename or remove a passkey (adding one goes through passkey.php). State
 * changes only; the my-account screen renders the
 * matching buttons (pg_account_security_section). Every action requires a POST
 * with a valid CSRF token, and the Google-only guard is enforced here so the
 * screen cannot be bypassed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_widget_load('account');

// Must be signed in.
if (pg_session_signed_in() == false) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php');
    exit();
}

// Only a POST carrying a valid CSRF token may change anything; anything else
// just returns to the account screen.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));
}
validate_token_field();

$user_id = (int) ($_SESSION['sessionuserid'] ?? 0);
if ($user_id <= 0) {
    go(PATH);
}

$action = (isset($_POST['pg_security_action']) && is_scalar($_POST['pg_security_action'])) ? (string) $_POST['pg_security_action'] : '';

// The account security widget (widgets_account.php): a device row's Sign out
// button carries the device itself, a button holding one name and one value.
if (isset($_POST['pg_revoke_device']) && is_scalar($_POST['pg_revoke_device'])) {
    $action = 'revoke_device';
    $_POST['pg_selector'] = (string) $_POST['pg_revoke_device'];
}

// A passkey row's Rename and Remove buttons in that widget carry the passkey.
foreach (array('passkey_rename', 'passkey_remove') as $passkey_button) {
    if (isset($_POST['pg_' . $passkey_button]) && is_scalar($_POST['pg_' . $passkey_button])) {
        $action = $passkey_button;
        $_POST['passkey_id'] = (string) $_POST['pg_' . $passkey_button];
    }
}

// A widget names the page it was drawn on (return_to, a same-site path);
// every action that leaves the visitor signed in goes back there. The legacy
// section sends none and keeps its destinations.
$back = pg_sw_return_to();
$back_or = function ($url) use ($back) {
    return ($back !== '') ? $back : $url;
};

// Sign out of all devices: revoke every remember-me token for this account,
// clear this browser's cookie, end this session, and send the visitor back to
// sign in. The clearest "sign out everywhere" - the current device included.
if ($action === 'logout_all') {
    // Pinned sessions are the operator's decision and survive this; everything
    // else of this account's goes, including this browser unless it is the
    // pinned one.
    pg_auth_token_revoke_user($user_id, true);
    // Only end THIS browser's session when its own token actually went; a
    // pinned browser stays signed in, which is what pinning means.
    $current_selector = pg_account_current_selector(pg_sign_in_cookie_selector());

    log_activity(pg_log_lang(array('string' => 'user signed out of all devices')), $_SESSION['sessionusername'] ?? '');

    if (($current_selector !== '') && pg_auth_token_pinned($current_selector)) {
        go($back_or(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));
    }

    pg_sign_in_cookie_clear();
    session_unset();
    session_destroy();
    pg_session_end_clear_cache();
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php');
    exit();
}

// Disconnect Google, Microsoft, Apple or another provider of signin.php
// (unlink_<provider>): allowed only while the account keeps another way in.
// An account with no password and no other provider would lock itself out,
// so it is refused here regardless of what the screen offered.
if (strpos($action, 'unlink_') === 0) {
    $unlink_provider = substr($action, 7);
    $unlink_identities = pg_signin_identities($user_id);

    if (isset($unlink_identities[$unlink_provider])) {
        $unlink_label = pg_signin_provider_label($unlink_provider);

        if (!pg_signin_can_remove($user_id, $unlink_provider)) {
            output_error(lang(array(
                'string' => 'This account signs in with {var:1} only. Set a password first with Forgot Password, then you can disconnect {var:1}.',
                'vars'   => $unlink_label)));
        }

        pg_signin_identity_remove($user_id, $unlink_provider);
        log_activity(pg_log_lang(array('string' => 'user disconnected {var:1}', 'vars' => $unlink_label)), $_SESSION['sessionusername'] ?? '');
    }

    go($back_or(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));
}

// Sign out one device: revoke a single token belonging to this account. If it
// is the current browser's own token, end this session too - identical to
// signing out here.
if ($action === 'revoke_device') {
    $selector = (isset($_POST['pg_selector']) && is_scalar($_POST['pg_selector'])) ? (string) $_POST['pg_selector'] : '';
    if (preg_match('/^[a-f0-9]{24}$/', $selector)) {
        $owner_id = (int) db_value("SELECT user_id FROM auth_tokens WHERE selector = '" . escape($selector) . "'");

        // Only this account's own token; a stale or foreign selector is ignored.
        if ($owner_id === $user_id) {
            // A pinned session cannot be signed out from here - if a member
            // could release it themselves, pinning would mean nothing.
            if (pg_auth_token_pinned($selector)) {
                output_error(lang('This device was locked by the site owner and cannot be signed out here.'));
            }

            pg_auth_token_revoke($selector);
            log_activity(pg_log_lang(array('string' => 'user signed out one device')), $_SESSION['sessionusername'] ?? '');

            $current_selector = pg_account_current_selector(pg_sign_in_cookie_selector());
            if (($current_selector !== '') && hash_equals($selector, $current_selector)) {
                pg_sign_in_cookie_clear();
                session_unset();
                session_destroy();
                pg_session_end_clear_cache();
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php');
                exit();
            }
        }
    }
    go($back_or(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));
}

// The link that proves the account's address (includes/fn/confirm_address.php),
// mailed to the stored address. The page comes back at the button, which
// says the same whether or not a mail went.
if ($action === 'confirm_address') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    $confirm_place = (isset($_POST['place']) && in_array($_POST['place'], array('address', 'requests', 'privacy', 'preferences'), true)) ? $_POST['place'] : 'address';
    pg_confirm_address_request($user_id, $confirm_place);
    go(strtok($back_or(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)), '#') . '#pg-confirm-address-' . $confirm_place);
}

// Two-step verification (includes/fn/mfa.php). Each action returns to the
// profile page, which is where pg_account_security_section() prints the
// controls; a refused code is reported through that page's form messages.
if (strpos($action, 'mfa_') === 0) {

    $mfa_back = $back_or(pg_mfa_account_url());
    $mfa_messages = new liveform('my_account_profile');
    $mfa_username = (string) ($_SESSION['sessionusername'] ?? '');
    $mfa_code = (isset($_POST['code']) && is_scalar($_POST['code'])) ? (string) $_POST['code'] : '';

    // An operator signed in as this person cannot change the person's
    // second factor; the screen offers nothing to press in that mode either.
    if (!empty($_SESSION['software']['logged_in_as_different_user'])) {
        output_error(lang('Two-step verification cannot be changed while signed in as another user.'));
    }

    // Before the 8.40 upgrade there is nothing to act on.
    if (!pg_mfa_table_exists()) {
        go($mfa_back);
    }

    // New recovery codes for an account whose second factor is its passkeys
    // are asked for with the password and an e-mailed code, not a TOTP code.
    $mfa_recovery_proof = ($action === 'mfa_recovery_regenerate')
        ? pg_mfa_recovery_proof(pg_mfa_enabled($user_id), pg_mfa_has_passkey($user_id))
        : '';

    // Setting up a key, or checking a TOTP code, needs the key readable.
    // Turning it off (with a recovery code), dropping an unfinished setup and
    // new codes proved by e-mail do not, so a site that lost ENCRYPTION_KEY
    // can still get out of it.
    if (in_array($action, array('mfa_begin', 'mfa_confirm', 'mfa_recovery_regenerate'), true)
        && ($mfa_recovery_proof !== 'email') && !pg_mfa_available()) {
        output_error(lang('Two-step verification cannot be turned on because the site has no encryption key. Please ask the site owner.'));
    }

    if ($action === 'mfa_begin') {
        if (!pg_mfa_enabled($user_id)) {
            pg_mfa_begin_setup($user_id);
        }
        go($mfa_back);
    }

    if ($action === 'mfa_cancel_setup') {
        db("UPDATE user_mfa SET pending_secret = '', pending_at = 0
            WHERE user_id = '" . $user_id . "' AND enabled_at = 0");
        db("DELETE FROM user_mfa WHERE user_id = '" . $user_id . "' AND enabled_at = 0 AND totp_secret = ''");
        go($mfa_back);
    }

    if ($action === 'mfa_codes_seen') {
        unset($_SESSION['software']['mfa_codes_show']);
        go($mfa_back);
    }

    // Everything below checks a code, and every check is an attempt.
    // Turning it off counts its attempt in pg_mfa_self_disable_check().
    if (in_array($action, array('mfa_confirm', 'mfa_recovery_regenerate'), true)
        && pg_mfa_attempt_blocked($user_id)) {
        log_activity(pg_log_lang(array('string' => 'access denied (too many two-step verification attempts)')), $mfa_username);
        output_error(lang('Too many attempts. Please wait a few minutes and try again.'));
    }

    if ($action === 'mfa_confirm') {
        $codes = pg_mfa_confirm_setup($user_id, $mfa_code);

        if ($codes === false) {
            $mfa_messages->add_error(lang('That code was not accepted. Each code works once: wait for the next one, and check the time on your phone.'));
            go($mfa_back);
        }

        pg_mfa_attempt_clear($user_id);

        // None when a passkey account kept its codes (pg_mfa_setup_keeps_codes()).
        if ($codes) {
            $_SESSION['software']['mfa_codes_show'] = $codes;
        }

        go($mfa_back);
    }

    if (($action === 'mfa_recovery_regenerate') && ($mfa_recovery_proof === 'email')) {
        // The proofs of adding a passkey: the password (none for a
        // Google-only account), then the code e-mailed for this purpose.
        $mfa_refused = pg_mfa_reauth_refusal($user_id, $mfa_username,
            (isset($_POST['current_password']) && is_scalar($_POST['current_password'])) ? (string) $_POST['current_password'] : '',
            '');

        // A locked name or address is answered as on the sign-in forms:
        // 429 with the error page.
        if ($mfa_refused === 'locked') {
            pg_login_throttle_guard($mfa_username);
        }

        if ($mfa_refused === '') {
            $mfa_refused = pg_passkey_email_code_check($_SESSION['software']['passkey_email_code'], $user_id,
                (isset($_POST['email_code']) && is_scalar($_POST['email_code'])) ? (string) $_POST['email_code'] : '',
                time(), 'recovery');
        }

        if ($mfa_refused !== '') {
            $mfa_messages->add_error(pg_mfa_reauth_message($mfa_refused));
            go($mfa_back);
        }

        pg_mfa_attempt_clear($user_id);
        $_SESSION['software']['mfa_codes_show'] = pg_mfa_recovery_regenerate($user_id);
        log_activity(pg_log_lang(array('string' => 'user created new two-step recovery codes')), $mfa_username);
        go($mfa_back);
    }

    if ($action === 'mfa_recovery_regenerate') {
        if (!pg_mfa_verify_totp($user_id, $mfa_code)) {
            $mfa_messages->add_error(lang('That code was not accepted. Each code works once: wait for the next one, and check the time on your phone.'));
            go($mfa_back);
        }

        pg_mfa_attempt_clear($user_id);
        $_SESSION['software']['mfa_codes_show'] = pg_mfa_recovery_regenerate($user_id);
        log_activity(pg_log_lang(array('string' => 'user created new two-step recovery codes')), $mfa_username);
        go($mfa_back);
    }

    if ($action === 'mfa_disable') {
        // The password (none for a Google-only account) and a code.
        $mfa_refused = pg_mfa_self_disable_check($user_id, $mfa_username,
            (isset($_POST['current_password']) && is_scalar($_POST['current_password'])) ? (string) $_POST['current_password'] : '',
            $mfa_code);

        if ($mfa_refused !== '') {
            $mfa_messages->add_error($mfa_refused);
            go($mfa_back);
        }

        pg_mfa_disable($user_id);
        unset($_SESSION['software']['mfa_codes_show']);
        log_activity(pg_log_lang(array('string' => 'user turned off two-step verification')), $mfa_username);
        go($mfa_back);
    }

    go($mfa_back);
}

// Passkeys (includes/fn/passkeys.php): rename one, or remove one after the
// proofs the account has. Each action returns to where the two-step actions
// do; a refused proof is reported through that page's form messages.
if (strpos($action, 'passkey_') === 0) {

    $passkey_back = $back_or(pg_mfa_account_url());
    $passkey_messages = new liveform('my_account_profile');
    $passkey_username = (string) ($_SESSION['sessionusername'] ?? '');
    $passkey_id = (isset($_POST['passkey_id']) && is_scalar($_POST['passkey_id'])) ? (int) $_POST['passkey_id'] : 0;

    // An operator signed in as this person cannot change how the person signs
    // in; the screen offers nothing to press in that mode either.
    if (!empty($_SESSION['software']['logged_in_as_different_user'])) {
        output_error(lang('Passkeys cannot be changed while signed in as another user.'));
    }

    // Before the upgrade, or for a passkey that is not this account's (a
    // stale page, another account's id), there is nothing to act on.
    if (!pg_passkeys_table_exists() || ($passkey_id <= 0) || (pg_passkey_name_of($user_id, $passkey_id) === null)) {
        go($passkey_back);
    }

    if ($action === 'passkey_rename') {
        $passkey_name = pg_passkey_rename($user_id, $passkey_id,
            (isset($_POST['name']) && is_scalar($_POST['name'])) ? (string) $_POST['name'] : '');

        if ($passkey_name !== null) {
            log_activity(pg_log_lang(array('string' => 'user renamed a passkey ({var:1})', 'vars' => $passkey_name)), $passkey_username);
        }

        go($passkey_back);
    }

    if ($action === 'passkey_remove') {
        // The password (none for a Google-only account) and, while two-step
        // verification is on, a code; no e-mailed code, which only adding
        // asks for. An account with neither has its session alone to show.
        $passkey_proofs = pg_passkey_reauth_fields(
            db_value("SELECT user_password_algo FROM user WHERE user_id = '" . $user_id . "'"),
            pg_mfa_table_exists() && pg_mfa_enabled($user_id));

        if ($passkey_proofs['password'] || $passkey_proofs['code']) {
            $passkey_refusal = pg_mfa_reauth_refusal($user_id, $passkey_username,
                (isset($_POST['current_password']) && is_scalar($_POST['current_password'])) ? (string) $_POST['current_password'] : '',
                (isset($_POST['code']) && is_scalar($_POST['code'])) ? (string) $_POST['code'] : '');

            // A locked name or address is answered as on the sign-in forms:
            // 429 with the error page.
            if ($passkey_refusal === 'locked') {
                pg_login_throttle_guard($passkey_username);
            }

            if ($passkey_refusal !== '') {
                $passkey_messages->add_error(pg_mfa_reauth_message($passkey_refusal));
                go($passkey_back);
            }
        }

        $passkey_name = pg_passkey_remove($user_id, $passkey_id);

        if ($passkey_name !== null) {
            log_activity(pg_log_lang(array('string' => 'user removed a passkey ({var:1})', 'vars' => $passkey_name)), $passkey_username);
        }

        go($passkey_back);
    }

    go($passkey_back);
}

// Unknown or missing action.
go($back_or(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));
