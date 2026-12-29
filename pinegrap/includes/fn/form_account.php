<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form's or the checkout's auto-registration opens on a device
 * several people use: the session a form opened, whose entry the next form
 * is, and how kiosk mode hands the new account over by e-mail alone. The e-mails
 * only a form's send and its payment need are in form_account_mails.php.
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
 * Whether the session is a kiosk's (kiosk.php). Pure.
 *
 * @param mixed $session $_SESSION
 * @return bool
 */
function pg_form_account_in_kiosk($session)
{
    return is_array($session) && !empty($session['software']['kiosk']['enabled']);
}

/**
 * Notes that a form's auto-registration signed this session in. Called after
 * pg_session_sign_in(), which takes the note away: every sign-in with a proof
 * ends there.
 *
 * @param int $user_id
 * @return void
 */
function pg_form_account_mark($user_id)
{
    $_SESSION['software']['form_account_user'] = (int) $user_id;
}

/**
 * Whether only a form opened this session: its account was signed in by a
 * form's auto-registration and nobody has proven to be its owner since. Pure.
 *
 * @param mixed $session $_SESSION
 * @return bool
 */
function pg_form_account_opened_session($session)
{
    $marked = is_array($session) ? (int) ($session['software']['form_account_user'] ?? 0) : 0;

    return ($marked > 0) && ($marked === (int) ($session['sessionuserid'] ?? 0));
}

/**
 * The sender's address a form takes from a visitor who is not signed in: the
 * field named as the contact's address, else the only e-mail field. A field
 * only staff see holds its default, as custom_form.php stores it. Pure.
 *
 * @param array $fields form_fields rows: id, type, contact_field,
 *                      office_use_only, default_value,
 *                      use_folder_name_for_default_value
 * @param array $posted $_POST
 * @return string '' when the form asks for none
 */
function pg_form_account_typed_address(array $fields, array $posted)
{
    $values = array();

    foreach ($fields as $field) {
        if ((int) $field['office_use_only'] === 1) {
            $values[$field['id']] = ((int) $field['use_folder_name_for_default_value'] === 1) ? '' : (string) $field['default_value'];
        } else {
            $values[$field['id']] = $posted[$field['id']] ?? '';
        }
    }

    return trim(pg_cf_submitter_address_guess($fields, $values, ''));
}

/**
 * Whether a form's entry is another person's than the session's: only a form
 * opened the session, and the address typed is not its account's. Pure but
 * for the check of the address.
 *
 * @param mixed  $session $_SESSION
 * @param string $typed   pg_form_account_typed_address()
 * @param string $known   the account's e-mail address
 * @return bool
 */
function pg_form_account_other_sender($session, $typed, $known)
{
    return pg_form_account_opened_session($session)
        && pg_cf_email_is_someone_else($typed, array($known))
        && validate_email_address(trim((string) $typed));
}

/**
 * What of the session goes into the new one with the form this request sends:
 * its token, the question it printed (get_captcha_fields()), which the request
 * answers, and a kiosk's settings. Pure.
 *
 * @param array $session $_SESSION
 * @param array $posted  $_POST
 * @return array keys of $_SESSION['software']
 */
function pg_form_account_carried(array $session, array $posted)
{
    $software = $session['software'] ?? array();
    $carried = array('token' => (string) ($software['token'] ?? ''));
    $key = $posted['captcha_validation'] ?? '';

    if (is_string($key) && is_array($software['form_captcha'][$key] ?? null)) {
        $carried['form_captcha'] = array($key => $software['form_captcha'][$key]);
    }

    if (($software['kiosk'] ?? null) !== null) {
        $carried['kiosk'] = $software['kiosk'];
    }

    return $carried;
}

/**
 * Ends the session before the form in this request is handled, when the entry
 * is another person's (pg_form_account_other_sender()): what follows sees a
 * new visitor. As a sign-out does it, the cart and the device's cookie go
 * too. The new session keeps what this request needs of the old one
 * (pg_form_account_carried()).
 *
 * Called by init.php for custom_form.php, before the user is read.
 *
 * @return void
 */
function pg_form_account_leave()
{
    if ((session_status() !== PHP_SESSION_ACTIVE)
        || !pg_form_account_opened_session($_SESSION)
        || empty($_SESSION['sessionusername'])
        || !is_string($_POST['page_id'] ?? null)) {
        return;
    }

    // Only the form's own request ends a session.
    $token = (string) ($_SESSION['software']['token'] ?? '');

    if (($token === '') || !is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
        return;
    }

    $fields = db_items(
        "SELECT id, type, contact_field, office_use_only, default_value, use_folder_name_for_default_value
        FROM form_fields
        WHERE (page_id = '" . (int) $_POST['page_id'] . "') AND (type != 'information')
        ORDER BY sort_order");
    $typed = is_array($fields) ? pg_form_account_typed_address($fields, $_POST) : '';

    if ($typed === '') {
        return;
    }

    $known = (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $_SESSION['sessionuserid'] . "'");

    if (!pg_form_account_other_sender($_SESSION, $typed, $known)) {
        return;
    }

    $carried = pg_form_account_carried($_SESSION, $_POST);

    logout();
    pg_session_install_open();

    if ((session_status() === PHP_SESSION_ACTIVE) && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['software'] = $carried + (array) ($_SESSION['software'] ?? array());
}

/**
 * Notes, within a request, which set password links an e-mail took to their
 * owner. Give the e-mail's body to note the link in it, nothing to ask.
 *
 * @param string      $set_password_url pg_set_password_link()
 * @param string|null $body
 * @return bool
 */
function pg_form_account_link_mailed($set_password_url, $body = null)
{
    static $mailed = array();

    // The body may hold the address escaped or in another language's
    // directory; the token in it is the same.
    if (!preg_match('/[?&]k=([0-9a-f]{64})/', (string) $set_password_url, $match)) {
        return false;
    }

    if (($body !== null) && (strpos((string) $body, $match[1]) !== false)) {
        $mailed[$match[1]] = true;
    }

    return isset($mailed[$match[1]]);
}

/**
 * Sees that the set password link of an account opened in kiosk mode is on
 * its way by e-mail: the sender's copy or the receipt may have carried it;
 * one that did not, was switched off or waits for a payment is made up for
 * by an e-mail of its own.
 *
 * @param array $entry the session's note of the account: email_address, user_id
 * @return array the note, with link_mailed
 */
function pg_form_account_kiosk_mail(array $entry)
{
    $url = pg_set_password_link((int) $entry['user_id']);
    $entry['link_mailed'] = pg_form_account_link_mailed($url);

    if (!$entry['link_mailed'] && ($url !== '')) {
        $entry['link_mailed'] = pg_form_account_link_mail($entry['email_address'], $url);
    }

    return $entry;
}

/**
 * The short "New Account" e-mail: the address and its set password link.
 *
 * @param string $email_address
 * @param string $set_password_url pg_set_password_link()
 * @return bool sent or queued
 */
function pg_form_account_link_mail($email_address, $set_password_url)
{
    // Whoever sent the request reads it: their page's language, else the site's.
    list($subject, $body) = pg_site_lang(function () use ($email_address, $set_password_url) {
        return array(lang('New Account'), ltrim(pg_cf_new_account_plain_text($email_address, $set_password_url, true)));
    }, true);

    return (bool) email(array(
        'to' => $email_address,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'format' => 'plain_text',
        'body' => $body,
        // Kept out of the failure log and the delivery-failed notice.
        'secret' => true,
        'queue' => true));
}

/**
 * The session's note of a new account, for the page that tells it: a kiosk's
 * is taken out of the session as it is told ($told), and the rest of that
 * page still reads it here.
 *
 * @param string $list custom_form_auto_registration, or auto_registration
 *                     for the last order's
 * @param int    $id   the submitted form, 0 for an order
 * @param bool   $told the page tells it now
 * @return array|null
 */
function pg_form_account_note($list, $id, $told = false)
{
    static $taken = array();

    $notes = $_SESSION['software'][$list] ?? null;
    $entry = ($id > 0) ? ($notes[$id] ?? null) : $notes;

    if (!is_array($entry)) {
        return $taken[$list][$id] ?? null;
    }

    if ($told && !empty($entry['kiosk'])) {
        $taken[$list][$id] = $entry;

        if ($id > 0) {
            unset($_SESSION['software'][$list][$id]);
        } else {
            unset($_SESSION['software'][$list]);
        }
    }

    return $entry;
}

/**
 * What stands in place of the set password link: that it was e-mailed, else
 * the way through "Forgot password".
 *
 * @param bool $mailed the link went by e-mail and is not drawn here
 * @return string plain text
 */
function pg_form_account_no_link_text($mailed)
{
    return $mailed
        ? lang('The link to set your password is in the e-mail we sent you.')
        : lang('You can set a password with "Forgot password" on the sign-in page.');
}

/**
 * Whether a visitor may not open the page a form leads on to: it is for
 * those who signed in, and a form signs nobody in in kiosk mode or on a site
 * that does not say whether an address has an account. The form's own
 * message is shown instead of a sign-in screen, for a new account and for an
 * address that has one alike.
 *
 * @param int $page_id      the form's next page
 * @param int $form_page_id
 * @return bool
 */
function pg_form_account_page_shut($page_id, $form_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

    return !USER_LOGGED_IN
        && (pg_form_account_in_kiosk($_SESSION) || pg_account_opening_form_page_quiet($form_page_id))
        && !pg_page_view_access($page_id, (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'"));
}

/**
 * The lines a form's confirmation message ends with after an account was
 * opened in kiosk mode: that it was, and that its link is in the e-mail. On a
 * site that does not say whether an address has an account, the one sentence
 * of every address. Told once; '' elsewhere.
 *
 * @return string HTML
 */
function pg_form_account_message_html()
{
    $notes = $_SESSION['software']['custom_form_auto_registration'] ?? null;

    if (!is_array($notes) || ($notes === array())) {
        return '';
    }

    $ids = array_keys($notes);
    $entry = pg_form_account_note('custom_form_auto_registration', (int) end($ids), true);

    if (!empty($entry['one_answer'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

        return '<p>' . h(pg_account_opening_sentence()) . '</p>';
    }

    return (is_array($entry) && !empty($entry['link_mailed']))
        ? '<p>' . h(lang('We have created a new account for you on our site.')) . ' ' . h(pg_form_account_no_link_text(true)) . '</p>'
        : '';
}
