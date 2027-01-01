<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Membership checks shared by the screens that open something in a
 * membership folder, and what they tell a member whose membership ended. The
 * caller passes the loaded account's member id and membership end date
 * (USER_MEMBER_ID, USER_EXPIRATION_DATE) and the site's date.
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
 * Why the signed-in account may not open something in a membership folder,
 * from its own member id and membership end date as the account was loaded
 * (USER_MEMBER_ID, USER_EXPIRATION_DATE): 'member_id' when it has no member
 * id, 'expired' when the membership ended before $today, '' when it may open
 * it. A blank or zero date is a lifetime membership, as USER_MEMBER and
 * get_file.php read it; the end date itself still counts.
 *
 * @param mixed  $member_id       null for an account without a contact
 * @param mixed  $expiration_date 'Y-m-d', '', '0000-00-00' or null
 * @param string $today           'Y-m-d' in the site's time zone
 * @return string
 */
function pg_membership_refusal($member_id, $expiration_date, $today)
{
    if (!is_scalar($member_id) || ((string) $member_id === '')) {
        return 'member_id';
    }

    $date = is_scalar($expiration_date) ? (string) $expiration_date : '';

    if (($date === '') || ($date === '0000-00-00')) {
        return '';
    }

    return ($date < (string) $today) ? 'expired' : '';
}

/**
 * pg_membership_refusal() for one account given by its id, today.
 *
 * @param int $user_id
 * @return string
 */
function pg_membership_user_refusal($user_id)
{
    $row = pg_load_user_row((int) $user_id);

    return pg_membership_refusal($row['member_id'] ?? '', $row['expiration_date'] ?? '', date('Y-m-d'));
}

/**
 * How an account whose membership ended has one again: the days it has
 * ordered already, which wait for their payment, else the order or the
 * product it buys them from.
 *
 * @param int $user_id
 * @return array pg_order_access_last_order()'s two, then the sentence about
 *               what is ordered (HTML, '' for nothing ordered)
 */
function pg_membership_again($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');

    $ordered = pg_order_access_membership_ordered($user_id);

    return ($ordered !== array())
        ? array('', '', pg_order_access_ordered_html($ordered))
        : array_merge(pg_order_access_last_order($user_id, 'products.membership_renewal > 0'), array(''));
}

/**
 * What My Account tells an account that member pages refuse: when its
 * membership ended and the order it can be bought again from, as the refusal
 * itself does. An account without a member id reads why only when a members'
 * page is its start page or the site's page after the sign-in: any other
 * customer never asked for a membership.
 *
 * @param int    $user_id
 * @param string $class   the alert's colour class
 * @return string HTML, '' when there is nothing to say
 */
function pg_membership_account_note($user_id, $class = 'alert-warning')
{
    $row = pg_load_user_row((int) $user_id);

    if (!is_array($row) || (pg_membership_user_refusal($user_id) === '')) {
        return '';
    }

    if ((string) $row['member_id'] !== '') {
        return pg_membership_account_note_html('expired', $row['expiration_date'], $class, ...pg_membership_again($user_id));
    }

    foreach (array($row['start_page_id'], $_SESSION['software']['sign_in_site_page']['id'] ?? 0) as $page_id) {
        if ((pg_live_page_name($page_id) !== '')
            && pg_user_page_for_members($page_id)
            && (pg_user_start_page_name($user_id, $row['role'], $page_id) === '')) {
            return pg_membership_account_note_html('member_id', '', $class);
        }
    }

    return '';
}

/**
 * That note's markup. Pure but for lang() and the site's date format.
 *
 * @param string $refusal         'expired' or 'member_id'
 * @param mixed  $expiration_date 'Y-m-d'
 * @param string $class
 * @param string $order_number    pg_membership_again()
 * @param string $order_url       '' for no order
 * @param string $ordered         what is ordered already, HTML (pg_membership_again())
 * @return string HTML
 */
function pg_membership_account_note_html($refusal, $expiration_date, $class, $order_number = '', $order_url = '', $ordered = '')
{
    $text = ($refusal === 'expired')
        ? lang(array('string' => 'Your membership ended on {var:1}. Member pages stay closed until the membership is renewed.', 'vars' => array(prepare_form_data_for_output(pg_date_input_iso($expiration_date), 'date', false))))
        : lang(array('string' => 'Your account has no {var:1} yet, so member pages are closed to it.', 'vars' => array(MEMBER_ID_LABEL)));

    $again = ((string) $order_url !== '') ? pg_order_access_order_link_html($order_number, $order_url) : (string) $ordered;

    return '<div class="alert ' . h($class) . ' pg-membership-note" role="status">' . h($text) . ' '
        . (($again !== '') ? $again : h(lang('Please contact us for more information.')))
        . '</div>';
}

/**
 * Whether the request asks for the page itself, whose refusal a person
 * reads, and not for its feed, calendar file or PDF. Pure.
 *
 * @param array $get the query parameters
 * @return bool
 */
function pg_membership_page_view(array $get)
{
    foreach (array('rss', 'icalendar', 'pdf') as $name) {
        if (($get[$name] ?? '') === 'true') {
            return false;
        }
    }

    return true;
}

/**
 * The account page the signed-in visitor may open, the designed one before
 * the classic one as after a sign-in, or '' when the site has none: an account page in a members' folder would answer an ended member
 * with the same refusal.
 *
 * @return string
 */
function pg_membership_account_page_url()
{
    $url = pg_sw_page_type_widget_url('my account');

    if ($url !== '') {
        return $url;
    }

    $page = pg_page_type_live_row('my account', 'page_id, page_name, page_folder');

    return ($page && ((string) $page['page_name'] !== '') && pg_page_view_access($page['page_id'], $page['page_folder'], true))
        ? PATH . encode_url_path((string) $page['page_name'])
        : '';
}

/**
 * Where a membership is opened with its member number: the site's page of
 * that type, a designed one too, else the screen every site has.
 *
 * @return string path
 */
function pg_membership_entrance_url()
{
    $url = (string) get_page_type_url('membership entrance');

    return ($url !== '') ? $url : PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php';
}

/**
 * What a members' page tells a signed-in account that holds no membership:
 * one bought without an account waits for its member number, so the message
 * leads to where it is typed. Pure but for lang().
 *
 * @param string $entrance_url pg_membership_entrance_url() with the way back
 * @return string HTML
 */
function pg_membership_page_no_member_message($entrance_url)
{
    return lang(array('string' => 'Access denied. The page that you requested requires membership. Your {var:1} could not be found. You can view your membership status in your account area. Please contact us for more information.', 'vars' => h(MEMBER_ID_LABEL)))
        . ' <a class="pg-error-link" href="' . h($entrance_url) . '">' . h(lang('Open your membership')) . '</a>';
}

/**
 * What a members' page tells the signed-in account whose membership ended:
 * the end date, the way to the account page, and to the order that sold it,
 * from which it can be bought again. Pure but for lang().
 *
 * @param mixed  $expiration_date 'Y-m-d', the account's own
 * @param string $account_url     pg_membership_account_page_url()
 * @param string $order_number    pg_membership_again()
 * @param string $order_url       '' for no order
 * @param string $ordered         what is ordered already, HTML (pg_membership_again())
 * @return string HTML
 */
function pg_membership_page_ended_message($expiration_date, $account_url, $order_number = '', $order_url = '', $ordered = '')
{
    $date = prepare_form_data_for_output(pg_date_input_iso($expiration_date), 'date', false);
    $message = h(lang(array('string' => 'Access denied. The page that you requested requires membership. Your membership ended on {var:1}. Please contact us for more information.', 'vars' => $date)));

    if ((string) $account_url !== '') {
        $message .= ' <a class="pg-error-link" href="' . h($account_url) . '">' . h(lang('View your membership status')) . '</a>';
    }

    $again = ((string) $order_url !== '') ? pg_order_access_order_link_html($order_number, $order_url) : (string) $ordered;

    if ($again !== '') {
        $message .= (((string) $account_url !== '') ? '.' : '') . ' ' . $again;
    }

    return $message;
}

/**
 * Why an album in a membership folder stays closed, as the classic photo
 * gallery page says it: no member id, or a membership that ended, with the
 * date. '' while nothing is refused. Pure but for lang().
 *
 * @param string $refusal         an answer of pg_gal_membership_refusal()
 * @param mixed  $expiration_date 'Y-m-d'
 * @return string HTML
 */
function pg_membership_album_refusal_message($refusal, $expiration_date)
{
    if ($refusal === 'member_id') {
        return lang(array('string' => 'Access denied. The album that you requested requires membership. Your {var:1} could not be found. You can view your membership status in your account area. Please contact us for more information.', 'vars' => array(h(MEMBER_ID_LABEL))));
    }

    if ($refusal === 'expired') {
        $date = prepare_form_data_for_output(pg_date_input_iso($expiration_date), 'date', false);

        return h(lang(array('string' => 'Access denied. The album that you requested requires membership. Your membership ended on {var:1}. You can view your membership status in your account area. Please contact us for more information.', 'vars' => $date)));
    }

    return '';
}

/**
 * The notice a designed page shows after a membership was activated on it:
 * the widget's own confirmation message, else the default sentence. A
 * membership that has already ended is said to have ended, before the
 * widget's message and in place of the default one. Pure but for lang().
 *
 * @param mixed  $cfg             the membership widget's settings
 * @param string $member_id       the contact's member id
 * @param mixed  $expiration_date the contact's expiration_date (Y-m-d)
 * @param string $today           the site's date, Y-m-d
 * @return string HTML
 */
function pg_membership_activated_notice($cfg, $member_id, $expiration_date, $today)
{
    $ended = pg_membership_confirmation_ended_notice($member_id, $expiration_date, $today);
    $default = ($ended === '') ? lang('Your membership is active. You are now signed in.') : '';

    return $ended . pg_member_confirmation_notice($cfg, $default);
}

/**
 * The condition that keeps the expiration warning from a member whose user
 * account was disabled (someone who died, left or was put out). A contact
 * without an account, or with another account still open, is warned. The
 * member is not marked, so one enabled again in time gets the warning. Pure.
 *
 * @param bool $has_column whether user.user_disabled_at is there
 * @return string SQL that starts with AND, for a query on contacts; '' without the column
 */
function pg_membership_warning_account_sql($has_column)
{
    if (!$has_column) {
        return '';
    }

    return "
                AND (NOT EXISTS (SELECT 1 FROM user WHERE user.user_contact = contacts.id AND user.user_disabled_at > 0)
                    OR EXISTS (SELECT 1 FROM user WHERE user.user_contact = contacts.id AND user.user_disabled_at = 0))";
}

/**
 * Whether a save starts an ended membership again: the contact was a member
 * whose membership had ended, and is now a member whose membership runs. The
 * one rule for every writer of the end date. Pure.
 *
 * @param array  $before the stored member_id and expiration_date (Y-m-d)
 * @param array  $after  the same two as saved
 * @param string $today  'Y-m-d' in the site's time zone
 * @return bool
 */
function pg_membership_restarted($before, $after, $today)
{
    return (trim((string) ($before['member_id'] ?? '')) !== '')
        && (trim((string) ($after['member_id'] ?? '')) !== '')
        && pg_membership_ended($before['expiration_date'] ?? '', $today)
        && !pg_membership_ended($after['expiration_date'] ?? '', $today);
}

/**
 * Puts the contact back into the membership contact group when the save
 * started its ended membership again, as a renewal does. Called after the
 * ticked groups are saved. The e-mail consent is left as it is.
 *
 * @param int   $contact_id
 * @param array $before the stored member_id and expiration_date (Y-m-d)
 * @param array $after  the same two as saved
 * @return string the group's name when the contact joined it now, else ''
 */
function pg_membership_restart_join($contact_id, $before, $after)
{
    if (!pg_membership_restarted($before, $after, date('Y-m-d'))
        || !pg_audience_door_join($contact_id, (int) MEMBERSHIP_CONTACT_GROUP_ID)) {
        return '';
    }

    return (string) db_value("SELECT name FROM contact_groups WHERE id = '" . (int) MEMBERSHIP_CONTACT_GROUP_ID . "'");
}
