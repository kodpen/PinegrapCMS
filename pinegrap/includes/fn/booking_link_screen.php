<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace screen "My meeting link" (workspace_meeting_link.php): the
 * signed-in booking staff member's own link, the services it offers and
 * why one is left out, and the one short address of the site that points
 * at it. The link itself is made and checked in booking_links.php; a short
 * address is checked by the short links' own rules.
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
 * The member's services as the screen lists them, in the list's order:
 * each with offered (true when the link offers it) and reason ('deposit'
 * for a service with a deposit, which a link does not offer). Pure.
 *
 * @param array $services booking_services rows (pg_booking_widget_data())
 * @param array $member   booking_staff row with service_ids
 * @return array
 */
function pg_booking_link_screen_services($services, $member)
{
    $own = pg_booking_service_ids(isset($member['service_ids']) ? $member['service_ids'] : '');
    $offered = array();

    foreach (pg_booking_link_services($services, $member) as $service) {
        $offered[(int) $service['id']] = true;
    }

    $rows = array();

    foreach ((array) $services as $service) {
        if (!is_array($service) || !in_array((int) $service['id'], $own, true)) {
            continue;
        }

        $on = isset($offered[(int) $service['id']]);

        $rows[] = $service + array(
            'offered' => $on,
            'reason'  => $on ? '' : 'deposit',
        );
    }

    return $rows;
}

/**
 * Whether the member's link works: they can be booked through a link and it
 * offers at least one of their services. book_with.php answers 404 when it
 * offers none (each takes a deposit or is switched off), so the screen does
 * not hand that link out as working. Pure.
 *
 * @param array $member   booking_staff row with user_role and service_ids
 * @param array $services booking_services rows (pg_booking_widget_data())
 * @return bool
 */
function pg_booking_link_screen_bookable($member, $services)
{
    return pg_booking_link_bookable($member) && (pg_booking_link_services($services, $member) !== array());
}

/**
 * The site path a short address of the member's link points at, '' without
 * a key. A path, not a whole address, so a new host name keeps it. The page
 * sits in the software folder, as pg_booking_link_url() writes it: the same
 * file name at the site's root is no file, and the router answers it with a
 * 404. An empty folder gives the path the screen's first version saved, so
 * its row is still found and put right. Pure.
 *
 * @param array  $member
 * @param string $key
 * @param string $base_path          PATH
 * @param string $software_directory SOFTWARE_DIRECTORY
 * @return string
 */
function pg_booking_link_short_target($member, $key, $base_path, $software_directory)
{
    $code = pg_booking_link_code($member, $key);
    $folder = ((string) $software_directory !== '') ? (string) $software_directory . '/' : '';

    return ($code === '') ? '' : (string) $base_path . $folder . 'book_with.php?c=' . $code;
}

/**
 * The signed-in user's booking staff row (switched on), with role and
 * name, null when they are no booking staff (role 3 never is).
 *
 * @param int $user_id
 * @return array|null
 */
function pg_booking_link_screen_member($user_id)
{
    if (((int) $user_id <= 0) || !pg_booking_ready()) {
        return null;
    }

    $staff_id = (int) db_value("SELECT id FROM booking_staff WHERE user_id = '" . (int) $user_id . "' AND enabled = 1");
    $row = ($staff_id > 0) ? pg_booking_link_staff_row($staff_id) : null;

    // A user of role 3 cannot be booking staff.
    return (is_array($row) && ((int) $row['user_role'] < 3)) ? $row : null;
}

/**
 * The live short link that points at one of the target paths, null when
 * there is none (the oldest when there are more).
 *
 * @param string[] $targets pg_booking_link_short_target(), the link's path
 *                          and the one the screen's first version saved
 * @return array|null id, name, url, redirect_code (when the column is there)
 */
function pg_booking_link_short_link($targets)
{
    $targets = array_values(array_unique(array_filter(array_map('strval', (array) $targets), 'strlen')));

    if (!$targets) {
        return null;
    }

    $live = function_exists('pg_short_link_recycle_ready') && pg_short_link_recycle_ready() ? " AND recycled = '0'" : '';
    $modes = pg_short_link_modes_ready() ? " AND link_mode <> 'once'" : '';

    $row = db_item(
        "SELECT * FROM short_links
        WHERE destination_type = 'url' AND url IN ('" . implode("', '", array_map('e', $targets)) . "')" . $live . $modes . "
        ORDER BY id LIMIT 1");

    return is_array($row) ? $row : null;
}
