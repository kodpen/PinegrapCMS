<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form's or the checkout's auto-registration opens on a device
 * several people use: the session a form opened, whose entry the next form
 * is, and how kiosk mode hands the new account over by e-mail alone. Also the
 * two e-mails that tell a form's sender what the page does not: the new
 * account's link, and that a known address gets what the form gives signed in.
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
 * Ends the session before the form in this request is handled, when the entry
 * is another person's (pg_form_account_other_sender()): what follows sees a
 * new visitor. As a sign-out does it, the cart and the device's cookie go
 * too. The new session keeps the form's token, which the request carries, and
 * a kiosk's settings.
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

    $kiosk = $_SESSION['software']['kiosk'] ?? null;

    logout();
    pg_session_install_open();

    if ((session_status() === PHP_SESSION_ACTIVE) && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['software']['token'] = $token;

    if ($kiosk !== null) {
        $_SESSION['software']['kiosk'] = $kiosk;
    }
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
 * Runs something once the visitor has the answer, so how long the answer
 * takes tells nothing about it. Without fastcgi_finish_request() it still
 * runs last, but the visitor waits for it. A failure is logged: the form is
 * stored already.
 *
 * @param callable $work
 * @return void
 */
function pg_form_account_after_answer(callable $work)
{
    register_shutdown_function(function () use ($work) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        // A host can disable it, and PHP 8 then has no such function.
        if (function_exists('ignore_user_abort')) {
            pg_ignore_user_abort(true);
        }

        try {
            $work();
        } catch (Throwable $error) {
            pg_error_write(pg_error_entry(
                'error',
                get_class($error),
                'E-mail about a form\'s account: ' . $error->getMessage(),
                $error->getFile(),
                $error->getLine(),
                pg_error_trace_short($error->getTrace())));
        }
    });
}

/**
 * Whether the set password link of an account a form opened needs an e-mail
 * of its own outside kiosk mode. Pure.
 *
 * @param mixed $entry   the session's note of the account
 * @param bool  $carried pg_form_account_link_carried()
 * @return bool
 */
function pg_form_account_own_mail_due($entry, $carried)
{
    return is_array($entry) && empty($entry['kiosk']) && empty($entry['own_mail']) && !$carried;
}

/**
 * Whether anything the sender of a form gets carries the set password link:
 * their copy, or the page that follows. A form's message and a notice on the
 * form's page never do.
 *
 * @param string $set_password_url pg_set_password_link()
 * @param int    $next_page_id     the page that follows, 0 when the visitor
 *                                 stays on the form's page
 * @param int    $form_page_id
 * @return bool
 */
function pg_form_account_link_carried($set_password_url, $next_page_id, $form_page_id)
{
    return pg_form_account_link_mailed($set_password_url)
        || (((int) $next_page_id > 0) && pg_form_account_page_draws_link(pg_form_account_page_facts((int) $next_page_id, (int) $form_page_id)));
}

/**
 * What pg_form_account_page_draws_link() asks about a form's next page.
 *
 * @param int $page_id
 * @param int $form_page_id
 * @return array type (page type), same_form (a form item view shows this
 *               form's records), code (the site's own layout file, null for
 *               a shipped layout; for any other page the designs of its
 *               widgets that show a record of this form)
 */
function pg_form_account_page_facts($page_id, $form_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $drawn = pg_layout_drawn_pages(array($page_id))[$page_id] ?? array('type' => '', 'drawn' => '');
    $facts = array('type' => $drawn['type'], 'same_form' => false, 'code' => '');

    if ($drawn['type'] === 'form item view') {
        $facts['same_form'] = (int) db_value("SELECT custom_form_page_id FROM form_item_view_pages WHERE page_id = '" . (int) $page_id . "'") === (int) $form_page_id;
        $layout = ($drawn['drawn'] === 'file') ? pg_layout_read((int) $page_id) : null;
        $facts['code'] = is_array($layout) ? (string) $layout['content'] : null;

        return $facts;
    }

    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if ((($widget['cfg']['regionType'] ?? '') === 'form_item_view') && ((int) ($widget['cfg']['custom_form_page_id'] ?? 0) === (int) $form_page_id)) {
            $facts['code'] .= (string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int) $widget['id'] . "'");
        }
    }

    return $facts;
}

/**
 * Whether a form's next page draws a new account's set password link. Pure.
 *
 * @param array $page pg_form_account_page_facts()
 * @return bool
 */
function pg_form_account_page_draws_link(array $page)
{
    if ($page['type'] === 'custom form confirmation') {
        return true;
    }

    if ($page['type'] === 'form item view') {
        return !empty($page['same_form'])
            && (($page['code'] === null) || (preg_match('/\$auto_registration_(set_password_url|password)\b/', $page['code']) === 1));
    }

    // The button's address and the sentence older designs print.
    return preg_match('/__new_account_(set_password_url|password)\b/', (string) $page['code']) === 1;
}

/**
 * Sends the set password link in an e-mail of its own when nothing else
 * brings it. The note keeps that it did (own_mail), so a copy of the form
 * that waits for a payment leaves the link out.
 *
 * @param array $entry        the session's note of the account: email_address,
 *                            user_id
 * @param int   $next_page_id pg_form_account_link_carried()
 * @param int   $form_page_id
 * @return array the note
 */
function pg_form_account_tell_new(array $entry, $next_page_id, $form_page_id)
{
    $url = pg_set_password_link((int) $entry['user_id']);

    if (($url === '') || !pg_form_account_own_mail_due($entry, pg_form_account_link_carried($url, $next_page_id, $form_page_id))) {
        return $entry;
    }

    $email_address = (string) $entry['email_address'];

    pg_form_account_after_answer(function () use ($email_address, $url) {
        pg_form_account_link_mail($email_address, $url);
    });

    $entry['own_mail'] = true;

    return $entry;
}

/**
 * Tells a visitor who sent a form signed out, with the address of an
 * account, to sign in and send it again. Everything about it, the look at the
 * account included, happens after the answer.
 *
 * @param int    $user_id       the account of that address
 * @param string $email_address as typed
 * @param array  $form          page_id, private, private_folder_id,
 *                              private_days, membership (bool)
 * @return void
 */
function pg_form_account_tell_known($user_id, $email_address, array $form)
{
    pg_form_account_after_answer(function () use ($user_id, $email_address, $form) {
        pg_form_account_known_mail($user_id, $email_address, $form);
    });
}

/**
 * Whether a private folder a form grants would give an account more than it
 * has: access, or a later end of it, as pg_form_give_private() writes it.
 * Pure.
 *
 * @param bool       $access pg_folder_private_access()
 * @param array|null $row    the account's own aclfolder row: rights,
 *                           expiration_date
 * @param mixed      $days   the form's private_days, 0 for no end
 * @param string     $today  Y-m-d
 * @return bool
 */
function pg_form_account_private_left_out($access, $row, $days, $today)
{
    if (!$access) {
        return true;
    }

    if (!is_array($row) || ((int) ($row['rights'] ?? 0) !== 1) || ((string) $row['expiration_date'] === '0000-00-00')) {
        return false;
    }

    return ((int) $days <= 0) || (pg_cf_private_expiry_date($today, $days) > (string) $row['expiration_date']);
}

/**
 * Whether a form gives something its sender's account does not have. Nothing
 * for a disabled account, or for a member on a form that grants a membership:
 * such a form refuses them signed in.
 *
 * @param int   $user_id
 * @param array $form pg_form_account_tell_known()'s
 * @return bool
 */
function pg_form_account_left_out($user_id, array $form)
{
    $user_id = (int) $user_id;
    $folder_id = !empty($form['private']) ? (int) $form['private_folder_id'] : 0;

    if (empty($form['membership']) && ($folder_id <= 0)) {
        return false;
    }

    $user = db_item(
        "SELECT user.user_role AS role, contacts.member_id
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE (user.user_id = '" . $user_id . "')" . pg_user_enabled_sql('user'));

    if (!is_array($user) || !isset($user['role'])) {
        return false;
    }

    if (!empty($form['membership'])) {
        return (string) $user['member_id'] === '';
    }

    if (pg_folder_binned($folder_id)) {
        return false;
    }

    $access = pg_folder_private_access($folder_id, $user_id, (int) $user['role']);
    $row = ((int) $user['role'] < 3) ? null : db_item(
        "SELECT aclfolder_rights AS rights, expiration_date
        FROM aclfolder
        WHERE (aclfolder_user = '" . $user_id . "') AND (aclfolder_folder = '" . $folder_id . "')");

    return pg_form_account_private_left_out($access['access'], $row ? $row : null, $form['private_days'], date('Y-m-d'));
}

/**
 * Takes the account's one "send it again" e-mail of the hour. Counted by the
 * account, so another spelling of the address or another visitor shares it.
 * The hold is a full hour from the e-mail; the counter lets one of two forms
 * sent at once through, and nothing when it cannot count.
 *
 * @param int $user_id
 * @return bool
 */
function pg_form_account_known_turn($user_id)
{
    $subject = 'user:' . (int) $user_id;

    if ((int) waf_rate_hold_state($subject, 'form_known_hold', 3600)['hits'] > 0) {
        return false;
    }

    if (waf_rate_record($subject, 'form_known', 3600) !== 1) {
        return false;
    }

    waf_rate_hold($subject, 'form_known_hold');

    return true;
}

/**
 * The e-mail of pg_form_account_tell_known(), when it is due. It holds
 * nothing the visitor typed: anybody may send a form with this address.
 *
 * @param int    $user_id
 * @param string $email_address
 * @param array  $form
 * @return bool sent or queued
 */
function pg_form_account_known_mail($user_id, $email_address, array $form)
{
    if (!pg_form_account_left_out($user_id, $form) || !pg_form_account_known_turn($user_id)) {
        return false;
    }

    $page_id = (int) $form['page_id'];
    $back = _pg_sw_page_base() . encode_url_path(get_page_name($page_id));
    $url = URL_SCHEME . HOSTNAME_SETTING . pg_sw_sign_in_url($back,
        pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $back)), 'login', pg_sw_page_is_visual($page_id), $page_id);

    list($subject, $body) = pg_site_lang(function () use ($url) {
        return array(
            lang('Sign in and send the form again'),
            lang('A form was sent on our site with this e-mail address, which already has an account.') . "\n\n" .
            lang('To open what the form gives, sign in and send the form again.') . "\n\n" .
            lang(array('string' => 'Sign in: {var:1}', 'vars' => array($url))) . "\n\n" .
            lang('If you did not send the form, you can ignore this e-mail.'));
    }, true);

    return (bool) email(array(
        'to' => trim((string) $email_address),
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'format' => 'plain_text',
        'body' => $body,
        'queue' => true));
}

/**
 * The typed address of a paid form whose gift waits: it was sent signed out,
 * the address has an account, and that account does not have what the form
 * gives. A payment proves no more than the typed address does, so nothing is
 * given by itself. Read from the record as it is now: once staff gave it, or
 * the payment went back, nothing waits.
 *
 * @param int $form_id
 * @return string '' when nothing waits
 */
function pg_form_account_fee_waits($form_id)
{
    if (!pg_form_payment_ready()) {
        return '';
    }

    $row = db_item(
        "SELECT forms.page_id, forms.user_id, forms.order_id, forms.paid_at, forms.quiz_score, " . pg_form_payment_ended_sql('forms') . " AS fee_ended,
            custom_form_pages.auto_registration, custom_form_pages.membership, custom_form_pages.membership_days,
            custom_form_pages.private, custom_form_pages.private_folder_id, custom_form_pages.private_days,
            custom_form_pages.quiz, custom_form_pages.quiz_pass_percentage
        FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE forms.id = '" . (int) $form_id . "'
        LIMIT 1");

    if (!is_array($row) || ((int) $row['user_id'] > 0) || !$row['auto_registration'] || (pg_form_payment_state($row) !== 'paid')
        || !pg_cf_quiz_passed($row['quiz_score'], $row['quiz'] ? $row['quiz_pass_percentage'] : 0)) {
        return '';
    }

    $contact_value = '';
    $values = array();

    foreach ((array) db_items(
        "SELECT form_fields.id, form_fields.type, form_fields.contact_field, form_data.data
        FROM form_fields
        LEFT JOIN form_data ON form_data.form_field_id = form_fields.id AND form_data.form_id = '" . (int) $form_id . "'
        WHERE form_fields.page_id = '" . (int) $row['page_id'] . "'
            AND (form_fields.type = 'email address' OR form_fields.contact_field = 'email_address')") as $field) {
        if (($field['contact_field'] === 'email_address') && ($contact_value === '')) {
            $contact_value = (string) $field['data'];
        }

        if ($field['type'] === 'email address') {
            $values[(int) $field['id']] = (string) $field['data'];
        }
    }

    $address = trim(pg_cf_record_submitter_address($contact_value, '', $values));
    $user_id = ($address === '') ? 0 : (int) db_value("SELECT user_id FROM user WHERE " . pg_email_address_sql('user_email', $address));

    return (($user_id > 0) && pg_form_account_left_out($user_id, array(
        'membership' => ((int) $row['membership'] === 1) && ((int) $row['membership_days'] > 0),
    ) + $row)) ? $address : '';
}

/**
 * Tells the payer of such a form that it is paid and what waits
 * (pg_form_account_fee_waits()), once the request has answered. Called for a
 * record as it is marked paid, which happens once.
 *
 * @param array $record forms row: id; legal_acceptance of the fee's order
 * @return void
 */
function pg_form_account_tell_paid(array $record)
{
    $form_id = (int) $record['id'];
    $order = array('legal_acceptance' => $record['legal_acceptance'] ?? null);

    pg_form_account_after_answer(function () use ($form_id, $order) {
        pg_form_account_paid_mail($form_id, $order);
    });
}

/**
 * The e-mail of pg_form_account_tell_paid(), when something waits.
 *
 * @param int   $form_id
 * @param array $order   legal_acceptance, for the language it was paid in
 * @return bool sent or queued
 */
function pg_form_account_paid_mail($form_id, array $order)
{
    $address = pg_form_account_fee_waits($form_id);

    if ($address === '') {
        return false;
    }

    list($subject, $body) = pg_order_mail_lang($order, function () {
        return array(
            lang('Your form is paid'),
            lang('We received the payment for the form you sent.') . "\n\n" .
            lang('The form was sent without signing in, and this e-mail address already has an account. What the form gives opens for that account once we have given it.'));
    });

    return (bool) email(array(
        'to' => $address,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'format' => 'plain_text',
        'body' => $body,
        'queue' => true));
}

/**
 * The same for staff, on the submission's screen and in their copy.
 *
 * @param int $form_id
 * @return string plain text, '' when nothing waits
 */
function pg_form_account_staff_line($form_id)
{
    $address = pg_form_account_fee_waits($form_id);

    return ($address === '') ? '' : lang(array(
        'string' => 'What this form gives has not been given: it was sent without signing in, and {var:1} already has an account. Give it by hand once you know that the account is the sender\'s.',
        'vars' => array($address)));
}

/**
 * Staff's copy with that line at its end, in a page before it closes. Pure.
 *
 * @param string $body
 * @param string $format html or plain_text
 * @param string $line   pg_form_account_staff_line()
 * @return string
 */
function pg_form_account_staff_line_in($body, $format, $line)
{
    if ($line === '') {
        return $body;
    }

    if ($format === 'plain_text') {
        return rtrim($body) . "\n\n" . $line;
    }

    $at = strripos($body, '</body>');
    $line = '<p>' . h($line) . '</p>';

    return ($at === false) ? $body . $line : substr($body, 0, $at) . $line . substr($body, $at);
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
 * Whether a kiosk's visitor may not open the page a form leads on to: it is
 * for those who signed in, and a form signs nobody in there. The form's own
 * message is shown instead of a sign-in screen, for a new account and for an
 * address that has one alike.
 *
 * @param int $page_id the form's next page
 * @return bool
 */
function pg_form_account_page_shut($page_id)
{
    return pg_form_account_in_kiosk($_SESSION) && !USER_LOGGED_IN
        && !check_view_access((int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'"));
}

/**
 * The lines a form's confirmation message ends with after an account was
 * opened in kiosk mode: that it was, and that its link is in the e-mail. Told
 * once; '' outside a kiosk.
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

    return (is_array($entry) && !empty($entry['link_mailed']))
        ? '<p>' . h(lang('We have created a new account for you on our site.')) . ' ' . h(pg_form_account_no_link_text(true)) . '</p>'
        : '';
}
