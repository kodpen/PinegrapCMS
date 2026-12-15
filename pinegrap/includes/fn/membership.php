<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Membership checks shared by the screens that open something in a
 * membership folder. Pure: the caller passes the loaded account's member id
 * and membership end date (USER_MEMBER_ID, USER_EXPIRATION_DATE) and the
 * site's date.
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
