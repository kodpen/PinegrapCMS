<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Confirm my address": a member proves the e-mail address of their account
 * with a link mailed to it. The link is the reset link (user.token). Opened
 * in the session that asked for it, by the account it was asked for, it
 * proves the address and changes nothing else; opened anywhere else it is
 * the "Forgot password" way, a new password (set_password.php).
 *
 * The session keeps the hash of the token it asked for in
 * $_SESSION['software']['confirm_address'] (user, hash, done).
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The account signed in in this session by its own person: 0 for a visitor
 * and for an operator signed in as somebody else.
 *
 * @return int
 */
function pg_confirm_address_session_user()
{
    if (!empty($_SESSION['software']['logged_in_as_different_user']) || !pg_session_signed_in()) {
        return 0;
    }

    return (int) $_SESSION['sessionuserid'];
}

/**
 * The signed-in account while its address waits for a proof: null for any
 * other account, a proven one (1, counted at the upgrade, included) and a
 * site without the column.
 *
 * @param int $user_id
 * @return array|null user_id, user_email, user_username, user_role, …
 */
function pg_confirm_address_account($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !pg_user_email_verified_at_column() || ($user_id !== pg_confirm_address_session_user())) {
        return null;
    }

    $row = db_item("SELECT user_id, user_email, user_username, user_role, user_email_verified_at FROM user WHERE user_id = '" . $user_id . "'" . pg_user_enabled_sql());

    return (is_array($row) && ((int) $row['user_email_verified_at'] === 0) && (trim((string) $row['user_email']) !== '')) ? $row : null;
}

/**
 * The session's note of the link it asked for: a hash, never the token.
 *
 * @param int    $user_id
 * @param string $hash
 * @param bool   $done the link proved the address
 * @return void
 */
function pg_confirm_address_remember($user_id, $hash, $done = false)
{
    $_SESSION['software']['confirm_address'] = array('user' => (int) $user_id, 'hash' => (string) $hash, 'done' => (bool) $done);
}

/**
 * Stores a new link on the account, in place of any earlier one, and notes
 * it in the session.
 *
 * @param int    $user_id
 * @param string $hash pg_password_reset_new_token()
 * @return bool
 */
function pg_confirm_address_store($user_id, $hash)
{
    if (!db("UPDATE user SET token = '" . $hash . "', token_timestamp = UNIX_TIMESTAMP() WHERE user_id = '" . (int) $user_id . "'")) {
        return false;
    }

    pg_confirm_address_remember($user_id, $hash);

    return true;
}

/**
 * A site path in the language spoken; the software directory stays as it is.
 *
 * @param string $path
 * @return string
 */
function pg_confirm_address_path($path)
{
    if (!function_exists('pg_tr_active') || !pg_tr_active()) {
        return $path;
    }

    pg_tr_load();

    return html_entity_decode(pg_tr_rewrite_url($path, pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * The link of a token: the site's set password page, else the built-in one,
 * on the configured host, as for every link that leaves the request.
 *
 * @param string $token
 * @param bool   $translate lead to the page in the language spoken; false
 *                          for a designed e-mail, which pg_tr_email() does
 * @return string
 */
function pg_confirm_address_link($token, $translate = true)
{
    $path = pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY);

    return pg_set_password_link_url(URL_SCHEME . HOSTNAME_SETTING, $translate ? pg_confirm_address_path($path) : $path, $token);
}

/**
 * What the link does, a sentence for each way it can go. Staff keep their
 * passkeys and providers (pg_set_password_proof_removes()).
 *
 * @param int $role user.user_role
 * @return string[] here, elsewhere
 */
function pg_confirm_address_outcomes($role)
{
    return array(
        lang('Opened in the browser where you are signed in now, the link confirms your address and nothing else changes.'),
        pg_set_password_proof_removes(true, 0, $role)
            ? lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.')
            : lang('Opened anywhere else, it asks you for a new password and signs out every device.'),
    );
}

/**
 * Mails the link to the address stored on the account. Answers nothing: the
 * screen says the same whether or not a mail went.
 *
 * @param int $user_id the signed-in account
 * @return void
 */
function pg_confirm_address_send($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    $account = pg_confirm_address_account($user_id);

    if ($account === null) {
        return;
    }

    $token = pg_password_reset_new_token();

    if (!pg_confirm_address_store($user_id, $token['hash'])) {
        return;
    }

    list($subject, $body) = pg_outside_mail_account_lang($account['user_role'], function () use ($account, $token) {
        return array(
            lang('Confirm your address'),
            lang(array('string' => 'You asked to confirm {var:1}, the address of your account on {var:2}. Open the link below:', 'vars' => array($account['user_email'], ORGANIZATION_NAME))) . "\n\n"
            . pg_confirm_address_link($token['token']) . "\n\n"
            . implode("\n\n", pg_confirm_address_outcomes($account['user_role'])) . "\n\n"
            . lang('The link works for 24 hours. If you did not ask for it, you can ignore this e-mail.') . "\n");
    });

    // The body holds a live link: kept out of the failure log and notice.
    email(array(
        'to'                 => $account['user_email'],
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $subject,
        'body'               => $body,
        'source'             => 'account',
        'queue'              => true,
        'secret'             => true));

    log_activity(pg_log_lang(array('string' => 'User asked for the e-mail that confirms the address of their account.')), $account['user_username']);
}

/**
 * The button's post (account_security.php, which checked the form token):
 * the limits of "Forgot password", the mail, and the answer for the place
 * the button stood in.
 *
 * @param int    $user_id the signed-in account
 * @param string $place   pg_confirm_address_block()
 * @return void
 */
function pg_confirm_address_request($user_id, $place)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    $account = pg_confirm_address_account($user_id);

    if ($account !== null) {
        pg_password_reset_guard($account['user_email'], lang('Too many e-mails were asked for this address. Please wait a while and try again.'));
        pg_confirm_address_send($user_id);
    }

    $_SESSION['software']['confirm_address_said'] = (string) $place;
}

/**
 * Follows a link of the set password screen as far as this session may:
 * 'proven' when the session asked for this link and the account it asked
 * for is signed in (the link is spent, the address stamped), 'again' when
 * that link is opened a second time, 'password' for everybody else, who
 * chooses a new password; that way nothing is written here.
 *
 * @param string $token
 * @return string proven | again | password
 */
function pg_confirm_address_prove($token)
{
    $asked = $_SESSION['software']['confirm_address'] ?? null;
    $hash = hash('sha256', (string) $token);

    if (!is_array($asked) || !hash_equals((string) $asked['hash'], $hash)) {
        return 'password';
    }

    $user_id = pg_confirm_address_session_user();

    if (($user_id <= 0) || ($user_id !== (int) $asked['user']) || !pg_user_email_verified_at_column()) {
        return 'password';
    }

    $row = db_item("SELECT user_id, user_username, token, token_timestamp, user_email_verified_at FROM user WHERE user_id = '" . $user_id . "'");

    if (is_array($row) && !empty($asked['done']) && ((int) $row['user_email_verified_at'] > 0)) {
        return 'again';
    }

    // Used, replaced by a newer one, ended by a changed address or password,
    // or older than a day: the set password screen says so.
    if (!is_array($row) || !hash_equals((string) $row['token'], $hash) || (((int) $row['token_timestamp'] + 86400) < time())) {
        unset($_SESSION['software']['confirm_address']);

        return 'password';
    }

    // The write names the token it spends: of two requests of one link only
    // one changes the row.
    db("UPDATE user SET token = NULL, token_timestamp = 0 WHERE user_id = '" . $user_id . "' AND token = '" . $hash . "'");

    if (mysqli_affected_rows(db::$con) < 1) {
        return 'password';
    }

    pg_user_email_verified_stamp($user_id);
    pg_confirm_address_remember($user_id, $hash, true);
    log_activity(pg_log_lang(array('string' => 'User confirmed the address of their account.')), $row['user_username']);

    return 'proven';
}

/**
 * Called by the set password screens before they draw the form for a link:
 * goes to My Account with the notice when the link proved the address, and
 * returns otherwise. A page drawn in the background or fetched ahead by the
 * browser is no visit.
 *
 * @param string $token
 * @return void
 */
function pg_confirm_address_open($token)
{
    if (((string) $token === '') || pg_seo_rendering()
        || (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET')
        || (stripos(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false)
        || (pg_confirm_address_prove($token) === 'password')) {
        return;
    }

    $form = new liveform('my_account');
    $form->add_notice(lang('Your e-mail address is now confirmed.'));

    go(pg_confirm_address_path(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)));
}

/**
 * The button with its line, or '' for an account that needs none
 * (pg_confirm_address_account()). After a press the line is the answer.
 *
 * @param int    $user_id   the account the screen shows
 * @param string $place     address | requests | privacy | preferences: where the block
 *                          stands, so the answer is read there
 * @param string $return_to the page to come back to, '' for this one
 * @param string $look      site (Bootstrap 5.3.8) | classic | panel
 * @param string $line      the line above the button, null for "not
 *                          confirmed yet", '' for none
 * @return string HTML
 */
function pg_confirm_address_block($user_id, $place, $return_to = '', $look = 'site', $line = null)
{
    if (pg_confirm_address_account($user_id) === null) {
        return '';
    }

    $said = (($_SESSION['software']['confirm_address_said'] ?? '') === $place);

    if ($said) {
        unset($_SESSION['software']['confirm_address_said']);
        $line = lang('If your address still waits to be confirmed, a link is on its way to it. Open it in this browser. Please also check your spam folder.');
    } elseif ($line === null) {
        $line = lang('This address is not confirmed yet.');
    }

    $classes = array(
        'site'    => array('small text-body-secondary mb-1', 'btn btn-sm btn-outline-secondary'),
        'classic' => array('', 'software_input_submit_small_secondary'),
        'panel'   => array('pg-field-help mb-3', 'pg-button pg-button-quiet'),
    );
    list($line_class, $button_class) = $classes[$look];

    return '<div class="pg-confirm-address ' . (($look === 'panel') ? 'my-5' : 'my-2') . '" id="pg-confirm-address-' . h($place) . '">'
        . (($line !== '') ? '<div class="' . $line_class . '"' . ($said ? ' role="status"' : '') . '>' . h($line) . '</div>' : '')
        . '<form method="post" action="' . h(pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/account_security.php')) . '">' . get_token_field()
        . '<input type="hidden" name="pg_security_action" value="confirm_address">'
        . '<input type="hidden" name="place" value="' . h($place) . '">'
        . '<input type="hidden" name="return_to" value="' . h(($return_to !== '') ? $return_to : (string) get_request_uri()) . '">'
        . '<button type="submit" class="' . $button_class . '">' . h(lang('Confirm my address')) . '</button></form></div>';
}

/**
 * Puts the block into a my account tree, right after the element that shows
 * the account's address, outside a paragraph, a list or a table row; after
 * the messages when the page shows no address. Pure.
 *
 * @param array  $tree changed in place
 * @param string $html pg_confirm_address_block()
 * @return void
 */
function pg_confirm_address_place(&$tree, $html)
{
    if ($html === '') {
        return;
    }

    $new = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $html), 'children' => array());

    // 'done', 'up' while $node cannot hold the block, '' when not found.
    $place = function (&$node) use (&$place, $new) {
        if (empty($node['children']) || !is_array($node['children'])) {
            return '';
        }

        foreach ($node['children'] as $i => $child) {
            if (!is_array($child)) {
                continue;
            }

            $shows = (($child['props']['_bindings']['text'] ?? '') === 'email_address')
                || (is_string($child['props']['text'] ?? null) && (strpos($child['props']['text'], '^^email_address^^') !== false));
            $found = $shows ? 'up' : $place($node['children'][$i]);

            if ($found === '') {
                continue;
            }

            $holds = !in_array(strtolower((string) ($node['props']['tag'] ?? '')), array('p', 'span', 'a', 'button', 'strong', 'b', 'em', 'i', 'small', 'label',
                    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'thead', 'tbody', 'tr', 'ul', 'ol', 'dl', 'dt'), true)
                && (strpos(' ' . ($node['props']['cssClass'] ?? '') . ' ', ' list-group ') === false);

            if (($found === 'up') && $holds) {
                array_splice($node['children'], $i + 1, 0, array($new));

                return 'done';
            }

            return $found;
        }

        return '';
    };

    if ($place($tree) !== 'done') {
        _pg_inject_html_after_messages($tree, $html);
    }
}
