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
