<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the sender of a form is told by e-mail because the page does not say
 * it: the new account's link, that a known address gets what the form gives
 * signed in, and that a paid form's gift waits; the last for staff too.
 * Loaded where a form is sent, paid or opened by staff, not by functions.php:
 * every request would carry it.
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
 * Whether a paid membership would give the account's contact something: it is
 * no member, or its membership ends earlier. Pure.
 *
 * @param array  $has   member_id, expiration_date
 * @param int    $days
 * @param string $today Y-m-d
 * @return bool
 */
function pg_form_account_member_left_out(array $has, $days, $today)
{
    $end = (string) ($has['expiration_date'] ?? '');

    if ((string) ($has['member_id'] ?? '') === '') {
        return true;
    }

    return ($end !== '') && ($end !== '0000-00-00') && ($end < date('Y-m-d', strtotime($today . ' +' . (int) $days . ' days')));
}

/**
 * Whether an end date shows that the paid days were given since the payment,
 * also when it has passed. An access that ends earlier is no sign of it. Pure.
 *
 * @param mixed  $end      Y-m-d, '' or 0000-00-00 for none
 * @param mixed  $days     the paid days, 0 for no end
 * @param string $paid_day Y-m-d
 * @return bool
 */
function pg_form_account_given_since($end, $days, $paid_day)
{
    $paid_end = pg_cf_private_expiry_date($paid_day, $days);

    return ($paid_end !== '') && ((string) $end !== '0000-00-00') && ((string) $end >= $paid_end);
}

/**
 * What a record whose fee is paid still gives to the account of the address
 * typed in it, read as it is now. What was kept for that account at the
 * payment (pg_form_gives_for_account()) counts as the form stood at the send;
 * a record nothing was kept for goes by the form's settings of today.
 *
 * @param int $form_id
 * @return array record, paid, paid_at, address, user_id (the account of the
 *               address, 0 for none), owner_id (the record's own account), wait
 *               (without a part the account was given since), kept, waits (the
 *               account lacks it), had (it lacks nothing, or was given it
 *               since), not_given (pg_form_gives_column()); empty without
 *               such a record
 */
function pg_form_account_fee_gift($form_id)
{
    if (!pg_form_payment_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');

    $row = db_item(
        "SELECT forms.id, forms.page_id, forms.reference_code, forms.contact_id, forms.user_id, forms.order_id, forms.paid_at, forms.quiz_score, " . pg_form_payment_ended_sql('forms') . " AS fee_ended, " . pg_form_payment_taken_back_sql('forms') . " AS taken_back,
            custom_form_pages.auto_registration, custom_form_pages.membership, custom_form_pages.membership_days,
            custom_form_pages.private, custom_form_pages.private_folder_id, custom_form_pages.private_days,
            custom_form_pages.quiz, custom_form_pages.quiz_pass_percentage
        FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE forms.id = '" . (int) $form_id . "'
        LIMIT 1");

    if (!is_array($row)) {
        return array();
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
    $column = pg_form_gives_column($form_id);
    $wait = $column['waits'];
    $kept = !empty($wait['for_account']);
    $had = false;

    if ($kept) {
        $folder_id = (int) ($wait['folder'] ?? 0);

        if (($folder_id > 0) && ((int) db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $folder_id . "'") <= 0)) {
            $folder_id = 0;
        }

        // Each part by itself: a member may still lack the folder, or paid for
        // a later end.
        $member = empty($wait['member_days']) ? null : db_item(
            "SELECT contacts.member_id, contacts.expiration_date
            FROM user
            LEFT JOIN contacts ON contacts.id = user.user_contact
            WHERE user.user_id = '" . $user_id . "'");
        $member_waits = is_array($member) && pg_form_account_member_left_out($member, (int) $wait['member_days'], date('Y-m-d'));
        $folder_days = (int) ($wait['folder_days'] ?? 0);
        $folder_waits = pg_form_account_left_out($user_id, array('membership' => false, 'private' => 1, 'private_folder_id' => $folder_id, 'private_days' => $folder_days));
        $folder_had = false;
        $paid_day = date('Y-m-d', (int) $row['paid_at']);

        if (is_array($member) && ((string) $member['member_id'] !== '') && pg_form_account_given_since($member['expiration_date'], $wait['member_days'], $paid_day)) {
            $member_waits = false;
            unset($wait['member_days'], $wait['member_page']);
        }

        if (($folder_id > 0) && pg_form_account_given_since(db_value(
            "SELECT MAX(expiration_date) FROM aclfolder
            WHERE (aclfolder_user = '" . $user_id . "') AND (aclfolder_folder = '" . $folder_id . "') AND (aclfolder_rights = 1)"), $folder_days, $paid_day)) {
            $folder_waits = false;
            $folder_had = true;
            unset($wait['folder'], $wait['folder_days'], $wait['folder_page']);
        }

        $waits = $member_waits || $folder_waits;

        if (!$waits && ($user_id > 0)) {
            $had = ($folder_id > 0)
                ? $folder_had || pg_folder_private_access($folder_id, $user_id, (int) db_value("SELECT user_role FROM user WHERE user_id = '" . $user_id . "'"))['access']
                : is_array($member);
        }
    } else {
        $waits = $row['auto_registration'] && pg_cf_quiz_passed($row['quiz_score'], $row['quiz'] ? $row['quiz_pass_percentage'] : 0)
            && pg_form_account_left_out($user_id, array(
                'membership' => ((int) $row['membership'] === 1) && ((int) $row['membership_days'] > 0),
            ) + $row);
    }

    return array(
        'record'   => $row,
        'paid'     => (pg_form_payment_state($row) === 'paid') && empty($row['taken_back']),
        'paid_at'  => (int) $row['paid_at'],
        'address'  => $address,
        'user_id'  => $user_id,
        'owner_id' => (int) $row['user_id'],
        'wait'     => $wait,
        'kept'     => $kept || ($wait && ((int) $row['user_id'] > 0)),
        'waits'    => ($user_id > 0) && $waits,
        'had'      => $had,
        'not_given' => $column['not_given'],
    );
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
    $gift = pg_form_account_fee_gift($form_id);

    return ($gift && $gift['paid'] && ($gift['owner_id'] <= 0) && $gift['waits']) ? $gift['address'] : '';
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
 * The link that gives the account what waits for it
 * (includes/fn/form_paid_link.php).
 *
 * @param int $form_id
 * @return string '' when nothing is kept for the account, or the site has no
 *                key of its own
 */
function pg_form_account_paid_link($form_id)
{
    $gift = pg_form_account_fee_gift($form_id);

    if (!$gift || !$gift['kept']) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_paid_link.php');

    return pg_form_paid_link_url($form_id, $gift['paid_at'], $gift['address']);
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

    $has_days = pg_form_gives_has_days(pg_form_account_fee_gift($form_id)['wait']);

    list($subject, $body) = pg_order_mail_lang($order, function () use ($form_id, $has_days) {
        $url = pg_form_account_paid_link($form_id);

        return array(
            lang('Your form is paid'),
            lang('We received the payment for the form you sent.') . "\n\n" .
            (($url !== '')
                ? lang('The form was sent without signing in, and this e-mail address already has an account. Open this link and sign in to that account to get what the form gives:') . "\n" . $url
                    . ($has_days ? "\n\n" . lang('The days of your access have not begun yet: they count from the day you open it.') : '')
                : lang('The form was sent without signing in, and this e-mail address already has an account. What the form gives opens for that account once we have given it.')));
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
 * Whether a paid record still keeps what its payment gives
 * (pg_form_gives_kept()): the giving broke off. Once its account or contact
 * has the folder and the membership, given by hand, nothing is missing.
 *
 * @param int $form_id
 * @return bool
 */
function pg_form_account_gift_missing($form_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');

    $wait = pg_form_payment_ready() ? pg_form_gives_kept($form_id) : array();

    if (!$wait) {
        return false;
    }

    $row = db_item(
        "SELECT forms.order_id, forms.paid_at, " . pg_form_payment_ended_sql('forms') . " AS fee_ended,
            user.user_id, user.user_role, contacts.member_id
        FROM forms
        LEFT JOIN user ON user.user_id = forms.user_id
        LEFT JOIN contacts ON contacts.id = IF(forms.contact_id > 0, forms.contact_id, user.user_contact)" . pg_contact_since_sql('forms', null) . "
        WHERE forms.id = '" . (int) $form_id . "'
        LIMIT 1");

    if (!is_array($row) || (pg_form_payment_state($row) !== 'paid')) {
        return false;
    }

    // It waits for the account of the typed address, which staff read as such,
    // unless no account has that address any more.
    if (!empty($wait['for_account']) && ((int) $row['user_id'] <= 0)) {
        $gift = pg_form_account_fee_gift($form_id);

        return $gift && ($gift['user_id'] <= 0);
    }

    $folder_id = (int) ($wait['folder'] ?? 0);
    $folder = ($folder_id > 0) && ((int) $row['user_id'] > 0);
    $member = !empty($wait['member_days']);

    return (!$folder && !$member)
        || ($folder && !pg_folder_private_access($folder_id, (int) $row['user_id'], (int) $row['user_role'])['access'])
        || ($member && ((string) $row['member_id'] === ''));
}

/**
 * What the payment or the link could not give, and why: an offer that was
 * switched off or over, and a folder left behind, which nobody gives a right
 * on. The folder is not named: its name is the note's or conversation's.
 *
 * @param array $gift pg_form_account_fee_gift()
 * @return string plain text, '' when nothing was left out
 */
function pg_form_account_not_given_line(array $gift)
{
    if (!$gift || !$gift['paid']) {
        return '';
    }

    $lines = array();
    $offer_code = isset($gift['not_given']['offer_off'])
        ? (string) db_value("SELECT code FROM offers WHERE id = '" . (int) $gift['not_given']['offer_off'] . "'")
        : '';

    if ($offer_code !== '') {
        $lines[] = lang(array(
            'string' => 'No key code was created: the offer {var:1} of this form was switched off or over when the fee was paid.',
            'vars' => array($offer_code)));
    }

    // One that still waits for the account is asked now.
    $folder_id = (int) ($gift['not_given']['folder_left'] ?? 0);
    $waiting_id = ($gift['owner_id'] <= 0) ? (int) ($gift['wait']['folder'] ?? 0) : 0;

    if (($folder_id > 0) || (($waiting_id > 0) && (pg_folders_right_refused_ids(array($waiting_id), array('id' => 0)) !== array()))) {
        $lines[] = lang('No access to the private folder was given: the folder of this form belonged to a deleted note or conversation.');
    }

    return implode(' ', $lines);
}

/**
 * The same for staff, on the submission's screen and in their copy, with
 * what could not be given.
 *
 * @param int $form_id
 * @return string plain text, '' when there is nothing to tell
 */
function pg_form_account_staff_line($form_id)
{
    $gift = pg_form_account_fee_gift($form_id);

    return trim(pg_form_account_waits_line($form_id, $gift) . ' ' . pg_form_account_not_given_line($gift));
}

/**
 * The part of pg_form_account_staff_line() about what waits or broke off.
 *
 * @param int   $form_id
 * @param array $gift    pg_form_account_fee_gift()
 * @return string plain text, '' when nothing waits
 */
function pg_form_account_waits_line($form_id, array $gift)
{
    $address = pg_form_account_fee_waits($form_id);

    if ($address === '') {
        if ($gift && $gift['paid'] && ($gift['owner_id'] <= 0) && $gift['had']) {
            return lang(array(
                'string' => 'The account of {var:1} was given what this form gives by hand, or had it already, even if it has ended since. The link in the e-mail to that address gives nothing more.',
                'vars' => array($gift['address'])));
        }

        return pg_form_account_gift_missing($form_id)
            ? lang('The fee is paid, but the sender did not get what this form gives. Give it by hand.')
            : '';
    }

    if (pg_form_account_paid_link($form_id) !== '') {
        return lang(array(
            'string' => 'Paid on {var:2}, waits for the sender\'s sign-in: the form was sent without signing in, and {var:1} already has an account. The link in the e-mail to that address gives what the form gives. You can also give it by hand once you know that the account is the sender\'s.',
            'vars' => array($address, get_absolute_time(array('timestamp' => $gift['paid_at'], 'type' => 'date', 'format' => 'plain_text')))));
    }

    return lang(array(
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
