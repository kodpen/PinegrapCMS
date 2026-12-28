<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the staff hear of a booking its customer made, moved or cancelled:
 * one bell row (action booking_customer) with a device notification, for the
 * booking's own staff member, or for whoever manages bookings when that
 * member cannot open it. Only the customer's own act is told: the public
 * paths name it (pg_booking_created(), pg_booking_manage_cancel(),
 * pg_booking_manage_move()); the agenda, the API and the flows do not.
 *
 * The row keeps the booking's id (reference_id), what happened and the start
 * it happened to (order_total, pg_booking_staff_bell_fact()); the service and
 * the customer are read from the booking when the line is drawn, so an
 * erased customer's name does not stay in the bell. Loaded where needed.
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
 * Whether a booking came about by its customer's own act, from the source it
 * was made or confirmed with: the site's booking widget or a staff member's
 * meeting link, not the panel or the API. Pure.
 *
 * @param string $source pg_booking_confirm()'s source, or bookings.source
 * @return bool
 */
function pg_booking_staff_bell_by_customer($source)
{
    return in_array((string) $source, pg_lead_touch_booking_sources(), true);
}

/**
 * Whom a booking's line is for (pure): the staff member's account while it
 * can open the booking, else 0, whoever manages bookings; null for nobody,
 * when the staff member is the one who did it.
 *
 * @param array $account the staff member's account: user_id (0 or null when
 *                       there is none), user_role, user_disabled_at
 * @param bool  $takes   whether the member still takes bookings
 *                       (booking_staff.enabled), which a user-role account
 *                       needs to open its own
 * @param int[] $actors  the accounts of who did it
 * @return int|null
 */
function pg_booking_staff_bell_target($account, $takes, $actors)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $user_id = (int) ($account['user_id'] ?? 0);

    if (($user_id > 0) && in_array($user_id, $actors, true)) {
        return null;
    }

    if (($user_id <= 0) || pg_user_is_disabled($account)
        || (pg_booking_agenda_scope((int) $account['user_role'], $takes ? 1 : 0) === false)) {
        return 0;
    }

    return $user_id;
}

/**
 * What happened and to which start, as the row keeps it (pure).
 *
 * @param string $event    requested, created, rescheduled, cancelled,
 *                         deposit_cancelled or deposit_refunded
 * @param int    $start_at
 * @return string '' for an event that is not told
 */
function pg_booking_staff_bell_fact($event, $start_at)
{
    return in_array($event, array('requested', 'created', 'rescheduled', 'cancelled', 'deposit_cancelled', 'deposit_refunded'), true) ? $event . ' ' . (int) $start_at : '';
}

/**
 * Tells the staff that a customer made, moved or cancelled a booking, or that
 * its deposit's order was cancelled or refunded (pg_booking_deposit_tell()). A
 * throw is logged and stops nothing: the booking stands.
 *
 * @param int    $id
 * @param string $event as for pg_booking_staff_bell_fact()
 * @return int the bell row's id, 0 when nobody was told
 */
function pg_booking_staff_bell($id, $event)
{
    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
        include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        if (((int) $id <= 0) || !pg_booking_ready() || !pg_notification_targets_available()) {
            return 0;
        }

        $row = db_item("SELECT bookings.start_at, bookings.user_id AS customer_id, booking_staff.enabled AS takes,
                user.user_id, user.user_role" . (pg_user_has_disabled_at() ? ', user.user_disabled_at' : '') . "
            FROM bookings
            LEFT JOIN booking_staff ON booking_staff.id = bookings.staff_id
            LEFT JOIN user ON user.user_id = booking_staff.user_id
            WHERE bookings.id = '" . (int) $id . "'");
        $fact = $row ? pg_booking_staff_bell_fact($event, $row['start_at']) : '';

        if ($fact === '') {
            return 0;
        }

        // Who did it: the account signed in, and the customer's own, which a
        // payment service's answer does not carry.
        $actors = array_values(array_filter(array(defined('USER_ID') ? (int) USER_ID : 0, (int) $row['customer_id'])));
        $target = pg_booking_staff_bell_target($row, !empty($row['takes']), $actors);

        if ($target === null) {
            return 0;
        }

        $written = db_q("INSERT INTO notifications (action, type, title, order_total, target_user_id, reference_id, user, readed, timestamp)
            VALUES ('booking_customer', ?, ?, ?, ?, ?, '', '0', UNIX_TIMESTAMP())",
            array(in_array($event, array('requested', 'created'), true) ? 'success' : 'info', (string) (int) $id, $fact, $target, (int) $id));

        if (!$written) {
            return 0;
        }

        $notification_id = (int) mysqli_insert_id(db::$con);

        // A manager who booked for themselves has read the shared line.
        if (($target === 0) && pg_notification_reads_available()) {
            foreach ($actors as $actor) {
                db_q("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp) VALUES (?, ?, UNIX_TIMESTAMP())", array($notification_id, $actor));
            }
        }

        pg_push_enqueue_notification(array(
            'id'             => $notification_id,
            'action'         => 'booking_customer',
            'target_user_id' => $target,
            'reference_id'   => (int) $id,
        ));

        return $notification_id;
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The staff could not be told of booking {var:1}: {var:2}',
            'vars'   => array((int) $id, $exception->getMessage()),
        )), 'UNKNOWN');

        return 0;
    }
}

/**
 * Whether a person may open the booking a line is about: managers and above
 * every one, a user-role staff member their own. Once per request, booking
 * and person, as the bell asks it for every row.
 *
 * @param int   $booking_id
 * @param array $rights     id, role
 * @return bool
 */
function pg_booking_staff_bell_open_to($booking_id, $rights)
{
    static $staff = array();
    static $bookings = array();

    if ((int) $rights['role'] < 3) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $user_id = (int) $rights['id'];
    $booking_id = (int) $booking_id;

    if (!isset($staff[$user_id])) {
        $staff[$user_id] = pg_booking_ready() ? pg_booking_agenda_user_staff_id($user_id) : 0;
    }

    if ($staff[$user_id] <= 0) {
        return false;
    }

    if (!isset($bookings[$booking_id])) {
        $bookings[$booking_id] = (int) db_value("SELECT staff_id FROM bookings WHERE id = '" . $booking_id . "'");
    }

    return pg_booking_agenda_scope_allows(pg_booking_agenda_scope((int) $rights['role'], $staff[$user_id]), $bookings[$booking_id]);
}

/**
 * The line's words (pure but for lang()): what happened, then the service,
 * the customer and the time.
 *
 * @param string $fact     pg_booking_staff_bell_fact()
 * @param string $service  the service's name
 * @param string $customer the customer's name or address, '' when unknown
 * @param string $when     the start in the site's zone
 * @return array title, short, details, glyph; plain text
 */
function pg_booking_staff_bell_words($fact, $service, $customer, $when)
{
    switch (explode(' ', (string) $fact)[0]) {
        case 'requested':
            $words = array(lang('A customer asked for a booking.'), lang('Booking request'), 'bi-calendar-plus');
            break;
        case 'rescheduled':
            $words = array(lang('A customer moved a booking.'), lang('Booking moved'), 'bi-calendar-event');
            break;
        case 'cancelled':
            $words = array(lang('A customer cancelled a booking.'), lang('Booking cancelled'), 'bi-calendar-x');
            break;
        case 'deposit_cancelled':
            $words = array(lang('A booking\'s deposit order was cancelled. The booking stays.'), lang('Deposit order cancelled'), 'bi-coin');
            break;
        case 'deposit_refunded':
            $words = array(lang('A booking\'s deposit was refunded. The booking stays.'), lang('Deposit refunded'), 'bi-coin');
            break;
        default:
            $words = array(lang('A customer made a booking.'), lang('New booking'), 'bi-calendar-check');
    }

    return array(
        'title'   => $words[0],
        'short'   => $words[1],
        'details' => implode(' · ', array_filter(array(trim((string) $service), trim((string) $customer), trim((string) $when)), 'strlen')),
        'glyph'   => $words[2],
    );
}

/**
 * A line as the bell and the device banner draw it.
 *
 * @param array $notification
 * @return array pg_booking_staff_bell_words() with url
 */
function pg_booking_staff_bell_display($notification)
{
    $id = (int) ($notification['reference_id'] ?? 0);
    $fact = (string) ($notification['order_total'] ?? '');
    $row = db_item("SELECT bookings.name, bookings.email, booking_services.name AS service_name
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE bookings.id = '" . $id . "'");
    $start = (int) (explode(' ', $fact)[1] ?? 0);
    $when = '';

    if ($start > 0) {
        $date_code = (function_exists('get_date_format_code') && defined('DATE_FORMAT')) ? get_date_format_code() . '/Y' : 'Y-m-d';
        $times = pg_booking_message_times($start, $start, date_default_timezone_get(), $date_code, pg_time_format_code());
        $when = $times['date'] . ' ' . $times['time'];
    }

    $customer = $row ? (string) $row['name'] : '';

    if ($row && (trim($customer) === '')) {
        $customer = pg_privacy_shown_address($row['email'], 'words');
    }

    return pg_booking_staff_bell_words($fact, $row ? (string) $row['service_name'] : '', $customer, $when)
        + array('url' => 'edit_booking.php?id=' . $id);
}
