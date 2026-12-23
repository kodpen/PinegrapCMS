<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who enters the panel, and what a given right opens there: the ways into
 * the panel that no column of the user row carries (a record names the
 * person), whether an account is in the panel at all, and the rights and the
 * start page of a saved account that open nothing yet.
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
 * Whether a record on its own lets a User-role person into the panel: an
 * enabled booking staff row (Calendars > Bookings), a volunteer programme
 * they coordinate or an application programme they review. The checks are the
 * ones the main menu draws these entries by. False for roles 0-2, whose role
 * lets them in already.
 *
 * @param array $user id and role
 * @return bool
 */
function pg_panel_entry_by_record($user)
{
    if (!is_array($user) || ((int) ($user['role'] ?? 0) !== 3) || ((int) ($user['id'] ?? 0) <= 0)) {
        return false;
    }

    $person = array('id' => (int) $user['id'], 'role' => 3);

    return pg_menu_bookings_open($person)
        || pg_volunteer_coordinator($person['id'])
        || pg_application_review_member($person['id']);
}
