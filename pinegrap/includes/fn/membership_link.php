<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Linking a membership to the signed-in account by member number, on the
 * Membership Entrance page: an account with a verified e-mail address links
 * a membership when the membership's contact has the same address. The
 * decision (pg_membership_link_decision()), the writes, and the page's
 * signed-in state.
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

// Refused numbers per account in one window, and the window in seconds.
define('PG_MEMBERSHIP_LINK_LIMIT', 10);
define('PG_MEMBERSHIP_LINK_WINDOW', 86400);

/**
 * A member number as it is compared: without outer spaces, letter case
 * aside. Pure.
 *
 * @param mixed $number
 * @return string
 */
function pg_membership_link_number($number)
{
    return is_scalar($number) ? mb_strtolower(trim((string) $number), 'UTF-8') : '';
}

/**
 * The end date the account's contact gets: a lifetime membership on either
 * side wins, else the later date. A contact without a member number has no
 * membership, whatever its date column holds: neither an empty date
 * (pg_order_membership_lifetime()) nor an old one
 * (pg_order_membership_counted_end()) counts. Pure.
 *
 * @param mixed $own_member_id the account's contact
 * @param mixed $own_end
 * @param mixed $end           the linked membership's end date
 * @return string Y-m-d, '0000-00-00' for a lifetime membership
 */
function pg_membership_link_end($own_member_id, $own_end, $end)
{
    $own_end = trim((string) $own_end);
    $end = trim((string) $end);

    if (($end === '') || ($end === '0000-00-00') || pg_order_membership_lifetime($own_member_id, $own_end)) {
        return '0000-00-00';
    }

    return max(pg_order_membership_counted_end($own_member_id, $own_end), $end);
}

/**
 * What a member number typed by an account does. Pure.
 *
 * @param array  $account  user_id, verified (bool), email, contact_id (0 for
 *                         none), member_id and expiration_date of that contact
 * @param mixed  $number   the typed member number
 * @param array  $contacts candidates: id, member_id, email_address,
 *                         expiration_date, user_id (the account it belongs
 *                         to, 0 for none)
 * @param string $today    Y-m-d
 * @return array result: 'unverified', 'refused', 'link' (contact_id, the
 *               account's own contact, gets member_id and expiration_date)
 *               or 'take' (contact_id becomes the account's contact)
 */
function pg_membership_link_decision(array $account, $number, array $contacts, $today)
{
    $answer = array('result' => 'refused', 'contact_id' => 0, 'member_id' => '', 'expiration_date' => '');

    if (empty($account['verified'])) {
        $answer['result'] = 'unverified';
        return $answer;
    }

    $number = pg_membership_link_number($number);
    $own_number = pg_membership_link_number($account['member_id']);

    if (($number === '') || (($own_number !== '') && ($own_number !== $number))) {
        return $answer;
    }

    $found = null;

    foreach ($contacts as $contact) {
        $holder = (int) $contact['user_id'];

        if ((pg_membership_link_number($contact['member_id']) !== $number)
            || !pg_email_address_matches($account['email'], $contact['email_address'])
            || (($holder > 0) && ($holder !== (int) $account['user_id']))
            || pg_membership_ended($contact['expiration_date'], $today)) {
            continue;
        }

        // Of several contacts the one whose membership runs longest.
        $end = pg_membership_link_end('', '', $contact['expiration_date']);

        if (($found === null) || ($end === '0000-00-00') || (($found['end'] !== '0000-00-00') && ($end > $found['end']))) {
            $found = array('id' => (int) $contact['id'], 'member_id' => trim((string) $contact['member_id']), 'end' => $end);
        }
    }

    if ($found === null) {
        return $answer;
    }

    $own = ((int) $account['contact_id'] > 0);

    return array(
        'result'          => $own ? 'link' : 'take',
        'contact_id'      => $own ? (int) $account['contact_id'] : $found['id'],
        'member_id'       => $found['member_id'],
        'expiration_date' => $own ? pg_membership_link_end($account['member_id'], $account['expiration_date'], $found['end']) : $found['end'],
    );
}

/**
 * Seconds until the account may try again, 0 while it is under the daily
 * limit. Pure.
 *
 * @param array $state waf_rate_state(): hits, window_start
 * @param int   $now
 * @return int
 */
function pg_membership_link_retry_after(array $state, $now)
{
    if ((int) $state['hits'] < PG_MEMBERSHIP_LINK_LIMIT) {
        return 0;
    }

    return max(1, (int) $state['window_start'] + PG_MEMBERSHIP_LINK_WINDOW - (int) $now);
}

/**
 * The account as pg_membership_link_decision() reads it. A user_contact
 * whose contact is gone counts as none.
 *
 * @param int $user_id
 * @return array
 */
function pg_membership_link_account($user_id)
{
    $user_id = (int) $user_id;

    $row = db_item(
        "SELECT user.user_email, contacts.id AS contact_id, contacts.member_id, contacts.expiration_date
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . $user_id . "'");

    $email = is_array($row) ? (string) $row['user_email'] : '';

    return array(
        'user_id'         => $user_id,
        'verified'        => (pg_proven_email_address($user_id, $email) !== ''),
        'email'           => $email,
        'contact_id'      => (int) ($row['contact_id'] ?? 0),
        'member_id'       => (string) ($row['member_id'] ?? ''),
        'expiration_date' => (string) ($row['expiration_date'] ?? ''),
    );
}

/**
 * Links the membership of a typed member number to the account.
 *
 * @param int    $user_id the signed-in account
 * @param string $number  the typed member number, not empty
 * @return array result: 'linked', 'unverified', 'refused' or 'limit';
 *               retry_after: seconds, with 'limit' only
 */
function pg_membership_link($user_id, $number)
{
    $user_id = (int) $user_id;
    $answer = function ($result, $retry_after = 0) {
        return array('result' => $result, 'retry_after' => (int) $retry_after);
    };

    // One request of an account at a time, so each one reads the count and
    // the contact the one before it left. GET_LOCK names belong to the whole
    // database server, hence the database.
    $lock = "CONCAT('pg_memlink_" . $user_id . "_', MD5(DATABASE()))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 5)") !== 1) {
        return $answer('limit', 10);
    }

    $done = function (array $result) use ($lock) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        return $result;
    };

    $account = pg_membership_link_account($user_id);

    if (!$account['verified']) {
        return $done($answer('unverified'));
    }

    $retry_after = pg_membership_link_retry_after(waf_rate_state((string) $user_id, 'memlink', PG_MEMBERSHIP_LINK_WINDOW), time());

    if ($retry_after > 0) {
        waf_log_event('rate', 'rate-membership-link', 'rate', 5, 'membership_entrance.php', PG_MEMBERSHIP_LINK_LIMIT . '/24h');
        waf_text_log('DENY', (string) waf_client_ip(), array('status' => 429, 'rule' => 'rate-membership-link'));

        return $done($answer('limit', $retry_after));
    }

    $contacts = db_items(
        "SELECT contacts.id, contacts.member_id, contacts.email_address, contacts.expiration_date, user.user_id
        FROM contacts
        LEFT JOIN user ON user.user_contact = contacts.id
        WHERE contacts.member_id = '" . e(trim($number)) . "'
        ORDER BY contacts.id");

    $decision = pg_membership_link_decision($account, $number, $contacts, date('Y-m-d'));

    if (!in_array($decision['result'], array('link', 'take'), true)) {
        waf_rate_record((string) $user_id, 'memlink', PG_MEMBERSHIP_LINK_WINDOW);

        return $done($answer('refused'));
    }

    pg_membership_link_write($user_id, $decision);

    return $done($answer('linked'));
}

/**
 * Writes a 'link' or 'take' decision: the contact's member number and end
 * date or the account's contact, one line in the contact's audit trail, and
 * the membership contact group as a renewal joins it.
 *
 * @param int   $user_id
 * @param array $decision pg_membership_link_decision()
 * @return void
 */
function pg_membership_link_write($user_id, array $decision)
{
    $contact_id = (int) $decision['contact_id'];
    $before = pg_audit_fetch('contacts', $contact_id);

    if ($decision['result'] === 'link') {
        db("UPDATE contacts
            SET
                member_id = '" . e($decision['member_id']) . "',
                expiration_date = '" . e($decision['expiration_date']) . "'
            WHERE id = '" . $contact_id . "'");

        pg_audit_site_record('update', 'contacts', $contact_id, $before);
    } else {
        db("UPDATE user SET user_contact = '" . $contact_id . "' WHERE user_id = '" . (int) $user_id . "'");

        // The contact's own row does not change, so the line names the
        // account that took it.
        $was = pg_audit_as_site(true);
        pg_audit('update', 'contact', $contact_id, $before, array_merge($before, array('user_id' => (int) $user_id)), pg_audit_label_of('contacts', $before));
        pg_audit_as_site($was);
    }

    pg_order_membership_group_join($contact_id, 0, array());
}

/**
 * Whether the Membership Entrance page shows the request its signed-in
 * state: a signed-in member account. Staff, and an account that may edit the
 * page, keep the ordinary forms.
 *
 * @return bool
 */
function pg_membership_link_visitor()
{
    if (!defined('USER_LOGGED_IN') || (USER_LOGGED_IN != true) || (USER_ROLE != 3)) {
        return false;
    }

    // A page in the Recycle Bin keeps its type and is not counted.
    $page = pg_page_type_live_row('membership entrance', 'page_id, page_folder AS folder_id');

    return ($page === null) || ($page['folder_id'] == '') || (pg_page_edit_access($page['page_id'], $page['folder_id']) == false);
}

/**
 * Whether a page of the Membership Entrance type sends its signed-in visitor
 * on instead of opening: only an account that can still link a membership
 * has something to do there. Pure.
 *
 * @param bool $link_visitor pg_membership_link_visitor()
 * @param bool $member       the account's membership runs
 * @return bool
 */
function pg_membership_entrance_forwards($link_visitor, $member)
{
    return !$link_visitor || $member;
}

/**
 * The message for a member number that links nothing. HTML.
 *
 * @return string
 */
function pg_membership_link_refused_message()
{
    return lang(array(
        'string' => 'The {var:1} you entered does not match a membership that can be linked to your account.',
        'vars'   => h(MEMBER_ID_LABEL)));
}

/**
 * The Membership Entrance page's signed-in state: the member number form of
 * a verified account, the way to the verification of another, or a line for
 * an account whose membership runs.
 *
 * @param object $form       the 'membership_entrance' liveform
 * @param string $action_url where the form posts, escaped
 * @param string $send_to    where the visitor goes on to
 * @param string $look       'default' (the screen without a site page),
 *                           'system' or 'custom' (the page's layout type)
 * @param string $return_to  the designed page the form stands on: every
 *                           answer goes back there, and the page's own
 *                           Messages block prints them, not the form
 * @param int    $widget_id  the membership widget on that page
 * @return string HTML
 */
function pg_membership_link_screen($form, $action_url, $send_to, $look, $return_to = '', $widget_id = 0)
{
    $messages = ($return_to === '') ? $form->get_messages() : '';
    $account = pg_membership_link_account(USER_ID);
    $title = lang('Link your membership');
    $verify_url = '';
    $field = '';

    if (USER_MEMBER == true) {
        $lines = array(lang('Your account already has an active membership.'));

    } elseif (!$account['verified']) {
        $lines = array(lang('To link a membership, verify your e-mail address first.'));

        if (FORGOT_PASSWORD_LINK == true) {
            $lines[] = lang('We send a link to your address; the address is verified when you set your password with it. Then open this page again.');
            $verify_url = pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/forgot_password.php', $send_to);
        } else {
            $lines[] = lang('Please contact us for more information.');
        }

    } else {
        $lines = array(lang(array('string' => 'Enter your {var:1} to link your membership to this account.', 'vars' => array(MEMBER_ID_LABEL))));
        $inputs = array('default' => 'pg-input', 'system' => 'software_input_text', 'custom' => 'form-control');
        $field = $form->field(array(
            'type'         => 'text',
            'id'           => 'member_id',
            'name'         => 'member_id',
            'class'        => $inputs[$look],
            'required'     => 'true',
            'autocomplete' => 'off',
            'spellcheck'   => 'false'));
    }

    $hidden = get_token_field() . '
        <input type="hidden" name="link_membership" value="true">
        <input type="hidden" name="send_to" value="' . h($send_to) . '">
        <input type="hidden" name="require_cookies" value="true">';

    if ($return_to !== '') {
        $hidden .= '
        <input type="hidden" name="return_to" value="' . h($return_to) . '">
        <input type="hidden" name="pg_widget_id" value="' . (int) $widget_id . '">';
    }

    if ($look !== 'default') {
        return render(array(
            'template'   => 'membership_link.php',
            'messages'   => $messages,
            'title'      => $title,
            'lines'      => $lines,
            'verify_url' => $verify_url,
            'field'      => $field,
            'action_url' => $action_url,
            'hidden'     => $hidden,
            'look'       => $look));
    }

    $body = $messages;

    foreach ($lines as $line) {
        $body .= '<p>' . h($line) . '</p>';
    }

    if ($verify_url !== '') {
        $body .= '<a class="pg-button pg-button-fill w-100" href="' . h($verify_url) . '">' . h(lang('Verify my e-mail address')) . '</a>';
    }

    // The button has no type attribute (a button submits by default):
    // pg_legal_kvkk_signup_html() puts the sign-up's consent before the first
    // type="submit" it finds, and this form signs nobody up.
    if ($field !== '') {
        $body .=
            '<form action="' . $action_url . '" method="post">
                ' . $hidden . pg_secure_field_row(h(MEMBER_ID_LABEL), 'member_id', $field) . '
                <button class="pg-button pg-button-fill w-100">' . h(lang('Link membership')) . '</button>
            </form>';
    }

    return pg_secure_card('bi-person-vcard', $title, $body);
}
