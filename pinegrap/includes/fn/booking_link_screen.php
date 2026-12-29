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
    pg_widget_load('booking');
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
 * there is none (the oldest when there are more). A link in the Recycle
 * Bin, a one-time or expired one and one opened by a token instead of a
 * name do not work as the member's short address and are not it.
 *
 * @param string[] $targets pg_booking_link_short_target(), the link's path
 *                          and the one the screen's first version saved
 * @return array|null id, name, url, redirect_code (when the column is there)
 */
function pg_booking_link_short_link($targets)
{
    $query = pg_booking_link_short_link_query($targets, pg_schema_has('short_links', 'recycled'), pg_short_link_modes_ready(), time());

    if ($query === null) {
        return null;
    }

    $result = db_q($query[0], $query[1]);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row : null;
}

/**
 * The query of pg_booking_link_short_link(): array(sql, values), null
 * without a target. Pure.
 *
 * @param string[] $targets
 * @param bool     $recycled the recycled column is there
 * @param bool     $modes    the link mode, expiry and token columns are there
 * @param int      $now
 * @return array|null
 */
function pg_booking_link_short_link_query($targets, $recycled, $modes, $now)
{
    $targets = array_values(array_unique(array_filter(array_map('strval', (array) $targets), 'strlen')));

    if (!$targets) {
        return null;
    }

    $values = $targets;
    $where = "destination_type = 'url' AND url IN (" . implode(', ', array_fill(0, count($targets), '?')) . ")";

    if ($recycled) {
        $where .= " AND recycled = '0'";
    }

    if ($modes) {
        $where .= " AND link_mode <> 'once' AND (expires_at = '0' OR expires_at > ?) AND token_hash = ''";
        $values[] = (string) (int) $now;
    }

    return array("SELECT * FROM short_links WHERE " . $where . " ORDER BY id LIMIT 1", $values);
}

/**
 * Saves the member's short address under a name already checked with
 * pg_short_link_name_check(): renames their live short link, or makes one
 * pointing at the link's path. A loop with the links already there is
 * refused (pg_short_link_redirect_columns()). The screen My meeting link and
 * the API's meeting link route both save through here; the activity line
 * carries $_SESSION['sessionusername'].
 *
 * @param array|null $short   pg_booking_link_short_link(), null for none
 * @param string     $target  pg_booking_link_short_target()
 * @param string     $name    the checked name
 * @param int        $user_id
 * @param bool       $write   false: only the checks, nothing written
 * @return array ok, error, created
 */
function pg_booking_link_short_save($short, $target, $name, $user_id, $write = true)
{
    $answer = pg_short_link_redirect_columns(
        array('id' => $short ? (int) $short['id'] : 0, 'name' => $name, 'destination_type' => 'url', 'url' => $target),
        null,
        $short ? (int) ($short['redirect_code'] ?? 0) : 0);

    if ($answer['problem'] !== null) {
        return array('ok' => false, 'error' => (string) $answer['problem']['message'], 'created' => false);
    }

    if (!$write) {
        return array('ok' => true, 'error' => '', 'created' => !$short);
    }

    $set = array_merge(array('name' => $name), $answer['columns']);
    $columns = array();
    $values = array();

    foreach ($set as $column => $value) {
        $columns[] = $column;
        $values[] = (string) $value;
    }

    if ($short) {
        db_q("UPDATE short_links SET " . implode(' = ?, ', $columns) . " = ?,
            last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array_merge($values, array((string) (int) $user_id, (string) (int) $short['id'])));

        log_activity(lang(array('string' => 'short link ({var:1}) was modified', 'vars' => $name)), $_SESSION['sessionusername']);

        return array('ok' => true, 'error' => '', 'created' => false);
    }

    if (pg_short_link_modes_ready()) {
        $columns[] = 'link_mode';
        $values[] = 'permanent';
    }

    db_q("INSERT INTO short_links (" . implode(', ', $columns) . ", destination_type, url, tracking_code,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ", 'url', ?, '', ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
        array_merge($values, array($target, (string) (int) $user_id, (string) (int) $user_id)));

    log_activity(lang(array('string' => 'short link ({var:1}) was created', 'vars' => $name)), $_SESSION['sessionusername']);

    return array('ok' => true, 'error' => '', 'created' => true);
}

/**
 * Removes the member's short address: to the Recycle Bin where the site has
 * one, else deleted. The meeting link itself stays. The activity line
 * carries $_SESSION['sessionusername'].
 *
 * @param array $short pg_booking_link_short_link()
 * @param array $user  the member's user row (id), who binned it
 */
function pg_booking_link_short_remove($short, $user)
{
    if (pg_short_link_recycle_ready()) {
        pg_short_link_to_bin((int) $short['id'], $user);

        log_activity(lang(array('string' => 'The short link, {var:1}, was moved to the Recycle Bin.', 'vars' => $short['name'])), $_SESSION['sessionusername']);

        return;
    }

    db_q("DELETE FROM short_links WHERE id = ?", array((string) (int) $short['id']));

    log_activity(lang(array('string' => 'short link ({var:1}) was deleted', 'vars' => $short['name'])), $_SESSION['sessionusername']);
}

/**
 * What a changed meeting address says of the bookings already made through
 * the link: their confirmation and calendar file were sent with the address
 * as it was, and changing it writes to nobody. Pure.
 *
 * @param string       $before   the address as it was, '' for none
 * @param string       $after    the address saved, '' for none
 * @param array        $bookings array('count' => int, 'first' => int start), those ahead
 * @param int          $staff_id
 * @param DateTimeZone $zone
 * @return array|null text, label, url (from the panel's folder); null when nobody is left behind
 */
function pg_booking_link_address_left($before, $after, $bookings, $staff_id, $zone)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    if (((string) $before === (string) $after) || ((int) ($bookings['count'] ?? 0) <= 0)) {
        return null;
    }

    return array(
        'text'  => lang(array(
            'string' => 'Bookings already made through your link: {var:1}. Their customers were told nothing of this change; the confirmation they have carries the address as it was. The booking\'s page and the reminders still to come show the one you saved.',
            'vars'   => pg_format_number((int) $bookings['count'], 0),
        )),
        'label' => lang('Open the bookings'),
        'url'   => pg_booking_agenda_link(array(
            'view'  => 'list',
            'date'  => (new DateTime('@' . (int) $bookings['first']))->setTimezone($zone)->format('Y-m-d'),
            'staff' => (int) $staff_id,
        )),
    );
}

/**
 * The bookings made through a member's link that are confirmed and not over.
 *
 * @param int $staff_id
 * @param int $now
 * @return array count, first (the start of the next one)
 */
function pg_booking_link_ahead($staff_id, $now)
{
    $row = db_item("SELECT COUNT(*) AS number, MIN(start_at) AS first FROM bookings
        WHERE (staff_id = '" . (int) $staff_id . "') AND (source = '" . e(PG_BOOKING_LINK_SOURCE) . "') AND (status = 'confirmed') AND (end_at > '" . (int) $now . "')");

    return array('count' => (int) ($row['number'] ?? 0), 'first' => (int) ($row['first'] ?? 0));
}
