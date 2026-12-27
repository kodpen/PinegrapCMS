<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Bookings card: today's appointments in order with their state, and
 * how many requested bookings from today on wait to be confirmed. It reads
 * through the agenda's own functions (includes/fn/booking_agenda.php), so a
 * person sees only the bookings the agenda shows them: a role-3 staff member
 * their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

/**
 * How many of today's bookings the card lists.
 */
if (!defined('PG_DASHBOARD_V2_BOOKINGS_ROWS')) {
    define('PG_DASHBOARD_V2_BOOKINGS_ROWS', 6);
}

/**
 * Which of today's bookings (in start order) the card lists: at most $limit,
 * from the first one not over yet, earlier ones filling the list when fewer
 * are left; the last ones once the day's bookings are all over. Pure.
 *
 * @param array[] $rows  pg_booking_agenda_rows(), in start order
 * @param int     $now
 * @param int     $limit
 * @return array[]
 */
function pg_dashboard_v2_bookings_pick($rows, $now, $limit)
{
    $rows = array_values((array) $rows);
    $limit = max(1, (int) $limit);
    $first = count($rows);

    foreach ($rows as $i => $row) {
        if ((int) $row['end_at'] > (int) $now) {
            $first = $i;
            break;
        }
    }

    return array_slice($rows, min($first, max(0, count($rows) - $limit)), $limit);
}

/**
 * The card's data: a row a booking (time and service, the person and, for
 * someone who sees every staff member, whose booking it is; the status as
 * a toned tag), the requested count for the foot. Pure.
 *
 * @param array[]        $rows      pg_booking_agenda_rows() of today
 * @param array          $staff     pg_booking_agenda_staff()
 * @param int|null       $scope     pg_booking_agenda_user_scope() (not false)
 * @param int            $requested requested bookings from today on
 * @param int            $now
 * @param string         $base      the panel's address, ending in /
 * @param int            $day_start today's first minute: a booking begun
 *                                  before it is written with its date
 * @return array rows, waiting
 */
function pg_dashboard_v2_bookings_view($rows, $staff, $scope, $requested, $now, $base, $day_start = 0)
{
    $badges = pg_booking_agenda_status_badges();
    $tones = array('requested' => 'warn', 'confirmed' => 'good', 'no_show' => 'bad', 'done' => '');
    $list = array();

    foreach (pg_dashboard_v2_bookings_pick($rows, $now, PG_DASHBOARD_V2_BOOKINGS_ROWS) as $row) {
        $status = (string) $row['status'];
        $name = trim((string) $row['name']);
        $who = (($scope === null) && ((int) $row['staff_id'] > 0)) ? pg_booking_agenda_staff_label($staff, (int) $row['staff_id']) : '';
        $service = trim((string) $row['service_name']);

        $list[] = array(
            'text' => pg_booking_agenda_time($row['start_at'], (int) $row['start_at'] < (int) $day_start) . (($service !== '') ? ' · ' . $service : ''),
            'meta' => ($who !== '') ? lang(array('string' => '{var:1}, with {var:2}', 'vars' => array($name, $who))) : $name,
            'note' => isset($badges[$status]) ? $badges[$status][0] : $status,
            'tone' => isset($tones[$status]) ? $tones[$status] : '',
            'over' => ((int) $row['end_at'] <= (int) $now),
            'url'  => $base . 'edit_booking.php?id=' . (int) $row['id'],
        );
    }

    $requested = (int) $requested;

    return array(
        'rows'    => $list,
        'waiting' => ($requested > 0) ? lang(array('string' => '{var:1} wait{suffix:1} for a yes', 'vars' => pg_format_number($requested, 0), 'suffix' => ($requested == 1) ? 's' : '')) : '',
    );
}

function pg_dashboard_v2_card_bookings($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('bookings', $user)) {
        return array('status' => 'denied');
    }

    $scope = pg_booking_agenda_user_scope($user);
    $staff_id = ($scope === null) ? 0 : (int) $scope;
    $now = time();
    $day = pg_booking_agenda_period('day', null, $now, 1, date_default_timezone_get());
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    $view = pg_dashboard_v2_bookings_view(
        pg_booking_agenda_rows($day['start'], $day['end'], $staff_id, pg_booking_agenda_status_filter(null), true),
        ($scope === null) ? pg_booking_agenda_staff() : array(),
        $scope,
        pg_booking_agenda_requested_count($day['start'], $staff_id),
        $now,
        $base,
        $day['start']
    );

    return array('status' => 'success', 'data' => array(
        'rows'    => $view['rows'],
        'waiting' => $view['waiting'],
        'none'    => lang('No bookings today.'),
        'url'     => $base . 'view_bookings.php?view=day',
        'link'    => lang('Bookings'),
    ));
}
