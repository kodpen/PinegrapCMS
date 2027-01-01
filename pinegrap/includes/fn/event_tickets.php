<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Event tickets (2026.11.0): a completed order's line that gives tickets
 * (a calendar event's reservation, or a product marked "Gives tickets")
 * gets one event_tickets row per unit, 100 a line at most, as gift cards
 * are issued. A refunded return voids the tickets of the units it took and
 * gives their event places back. A ticket keeps its order line and unit, the product, the
 * event and its date when the line has one, and its state: valid, used or
 * void. Its code is drawn again from the row's salt under the tickets' own
 * key (pg_event_ticket_code(), pg_event_tickets_key(): 32 random bytes in
 * config_text, sealed with the site's key) and only its hash is stored,
 * so the door finds a ticket by the code it is shown and the table alone
 * gives no code. A
 * cancelled order voids its tickets and a restored one gives them back,
 * each by one conditional UPDATE. The tickets reach the buyer in a mail of
 * their own through the mail queue: one signed link to the tickets page.
 *
 * The switch "Tickets" (Site Settings, Features) is a config_text row,
 * '1' on, missing off: with it off no line gives tickets. An order that is
 * deleted takes its tickets with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The settings text of the "Tickets" switch: '1' on, missing off. */
define('PG_EVENT_TICKETS_SWITCH', 'event_tickets');

/** The most tickets one order line gives, as for gift cards. */
define('PG_EVENT_TICKETS_LINE_CAP', 100);

/** The letters a code is written in: Crockford's base 32, no I, L, O or U. */
define('PG_EVENT_TICKET_ALPHABET', '0123456789ABCDEFGHJKMNPQRSTVWXYZ');

/**
 * Whether the tickets table is there.
 *
 * @return bool
 */
function pg_event_tickets_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('event_tickets');
}

/**
 * Whether the products have their "Gives tickets" mark
 * (products.gives_tickets).
 *
 * @return bool
 */
function pg_event_tickets_product_mark_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('products', 'gives_tickets');
}

/**
 * A ticket as the personal data export lists it: its order, what it is for
 * and when, its state and check-in time. Never its code, salt or hash. Pure.
 *
 * @param array $row   event_tickets id, order_id, unit, calendar_event_id,
 *                     recurrence_number, state, used_at, with the order's
 *                     order_number and the product's product_name
 * @param array $event get_calendar_event() of its event and repeat, or
 *                     array() for a product's ticket
 * @param array $check_ins a series ticket's entries: event_date (the date's
 *                         start), checked_at
 * @return array
 */
function pg_event_tickets_export_row(array $row, array $event = array(), array $check_ins = array())
{
    $entries = array();

    foreach ($check_ins as $entry) {
        $entries[] = array('event_date' => (string) ($entry['event_date'] ?? ''), 'checked_in_at' => (int) ($entry['checked_at'] ?? 0));
    }

    return array(
        'id'                => (int) ($row['id'] ?? 0),
        'order_id'          => (int) ($row['order_id'] ?? 0),
        'order_number'      => (string) ($row['order_number'] ?? ''),
        'unit'              => (int) ($row['unit'] ?? 0),
        'event'             => (string) ($event['name'] ?? ''),
        'event_date'        => (string) ($event['start_date_and_time'] ?? ''),
        'product'           => (string) ($row['product_name'] ?? ''),
        'state'             => (string) ($row['state'] ?? ''),
        'checked_in_at'     => (int) ($row['used_at'] ?? 0),
        'check_ins'         => $entries,
    );
}

/**
 * Whether the entries of series tickets have their table
 * (event_ticket_checkins).
 *
 * @return bool
 */
function pg_event_ticket_checkins_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('event_ticket_checkins');
}

/**
 * Whether an event gives series tickets: it repeats and its dates share
 * their places (separate reservations off), so a reservation is for the
 * whole series and its ticket is kept on date 0; the door enters it once
 * on each date. Pure.
 *
 * @param array|false|null $event get_calendar_event(): recurrence,
 *                                recurrence_type, separate_reservations,
 *                                total_recurrence_number
 * @return bool
 */
function pg_event_ticket_is_series($event)
{
    if (!is_array($event)) {
        return false;
    }

    return ((int) ($event['recurrence'] ?? 0) === 1)
        && in_array((string) ($event['recurrence_type'] ?? ''), array('day', 'week', 'month', 'year'), true)
        && ((int) ($event['separate_reservations'] ?? 0) !== 1)
        && ((int) ($event['total_recurrence_number'] ?? 0) > 0);
}

/**
 * The dates of a series by their numbers: 0 to its stored repeat count,
 * those removed from the calendar left out. Pure.
 *
 * @param int   $total      the event's stored repeat count
 * @param array $exceptions the removed date numbers
 * @return int[]
 */
function pg_event_ticket_series_numbers($total, array $exceptions)
{
    $removed = array();

    foreach ($exceptions as $number) {
        $removed[(int) $number] = true;
    }

    $numbers = array();

    for ($number = 0; $number <= max(0, (int) $total); $number++) {
        if (!isset($removed[$number])) {
            $numbers[] = $number;
        }
    }

    return $numbers;
}

/**
 * An event that gives series tickets, with its dates; read once a request.
 *
 * @param int  $event_id
 * @param bool $forget   whether to read it again (a date was removed or put back)
 * @return array|null event (get_calendar_event() of its first date), dates
 *                    (pg_event_ticket_series_numbers()); null when the
 *                    event gives no series tickets
 */
function pg_event_ticket_series($event_id, $forget = false)
{
    static $series = array();

    $event_id = (int) $event_id;

    if ($forget) {
        unset($series[$event_id]);
    }

    // Without the entries' table a series ticket is read as before: on date 0.
    if (($event_id <= 0) || !function_exists('get_calendar_event') || !pg_event_ticket_checkins_ready()) {
        return null;
    }

    if (!array_key_exists($event_id, $series)) {
        $event = get_calendar_event($event_id, 0);
        $series[$event_id] = null;

        if (pg_event_ticket_is_series($event)) {
            $exceptions = array();

            foreach ((array) db_items("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . $event_id . "'") as $row) {
                $exceptions[] = (int) $row['recurrence_number'];
            }

            $series[$event_id] = array('event' => $event, 'dates' => pg_event_ticket_series_numbers($event['total_recurrence_number'], $exceptions));
        }
    }

    return $series[$event_id];
}

/**
 * The dates of a series in the words of get_calendar_event()'s
 * date_and_time_range: the first and the last date, and the hours when each
 * date begins and ends on one day; the first date's own words when no later
 * date is left. Pure but for the site's date format.
 *
 * @param array       $first get_calendar_event() of the first date
 * @param array|false $last  get_calendar_event() of the last date
 * @return string
 */
function pg_event_ticket_series_range(array $first, $last)
{
    $start = strtotime((string) ($first['start_date_and_time'] ?? ''));
    $end = is_array($last) ? strtotime((string) ($last['start_date_and_time'] ?? '')) : false;

    if (($start === false) || ($end === false) || ($end <= $start)) {
        return (string) ($first['date_and_time_range'] ?? '');
    }

    $dates = array();

    foreach (array($start, $end) as $day) {
        $dates[] = get_absolute_time(array('timestamp' => $day, 'format' => 'plain_text', 'type' => 'date', 'size' => 'long'));
    }

    $hours = ((string) ($first['start_date'] ?? '') === (string) ($first['end_date'] ?? '')) ? (string) ($first['time_range'] ?? '') : '';

    return implode(' - ', $dates) . (($hours !== '') ? ', ' . $hours : '');
}

/**
 * A series as those who reserved it read it: its range names the first and
 * the last date, and it starts and ends with the first one that takes
 * place, which is a later one once the first was removed. Pure but for the
 * site's date form.
 *
 * @param array       $event get_calendar_event() of date 0
 * @param array       $first get_calendar_event() of the first date left
 * @param array|false $last  get_calendar_event() of the last date
 * @return array $event with those three
 */
function pg_event_ticket_series_event(array $event, array $first, $last)
{
    foreach (array('start_date_and_time', 'end_date_and_time') as $key) {
        if (isset($first[$key])) {
            $event[$key] = $first[$key];
        }
    }

    $event['date_and_time_range'] = pg_event_ticket_series_range($first, $last);

    return $event;
}

/**
 * The event an order line reserved, for the cart, the checkout, the order
 * and the messages about it. A line of a series whose dates share their
 * places is kept on date 0 but holds a place on every date
 * (pg_event_ticket_series_event()).
 *
 * @param int  $event_id
 * @param int  $recurrence_number the line's
 * @param bool $forget            whether to read the series' dates again
 * @return array|false get_calendar_event()
 */
function pg_calendar_event_reserved($event_id, $recurrence_number, $forget = false)
{
    $event = get_calendar_event($event_id, $recurrence_number);
    $series = (is_array($event) && ((int) $recurrence_number === 0)) ? pg_event_ticket_series((int) $event_id, $forget) : null;

    if (($series === null) || !$series['dates']) {
        return $event;
    }

    $first = (int) reset($series['dates']);

    return pg_event_ticket_series_event(
        $event,
        ($first === 0) ? $event : (array) get_calendar_event($event_id, $first),
        get_calendar_event($event_id, (int) end($series['dates'])));
}

/**
 * Whether a ticket row is a series ticket: an event's, on date 0, whose
 * event gives series tickets.
 *
 * @param array $ticket calendar_event_id, recurrence_number
 * @return bool
 */
function pg_event_ticket_row_is_series(array $ticket)
{
    return ((int) ($ticket['calendar_event_id'] ?? 0) > 0)
        && ((int) ($ticket['recurrence_number'] ?? 0) === 0)
        && (pg_event_ticket_series((int) $ticket['calendar_event_id']) !== null);
}

/**
 * The entries of tickets, oldest first, with the name of who checked each
 * in; on one date only when a date is given.
 *
 * @param int[]    $ticket_ids
 * @param int|null $date
 * @return array rows of ticket_id, calendar_event_id, recurrence_number,
 *               checked_at, checked_by, checked_by_name
 */
function pg_event_ticket_checkins(array $ticket_ids, $date = null)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ticket_ids))));

    if (!$ids || !pg_event_ticket_checkins_ready()) {
        return array();
    }

    return (array) db_items(
        "SELECT c.ticket_id, c.calendar_event_id, c.recurrence_number, c.checked_at, c.checked_by, user.user_username AS checked_by_name
        FROM event_ticket_checkins AS c
        LEFT JOIN user ON user.user_id = c.checked_by
        WHERE (c.ticket_id IN (" . implode(', ', $ids) . "))" . (($date === null) ? '' : " AND (c.recurrence_number = '" . (int) $date . "')") . "
        ORDER BY c.recurrence_number, c.id");
}

/**
 * Whether the "Tickets" switch is on.
 *
 * @return bool
 */
function pg_event_tickets_switch_on()
{
    if (!function_exists('pg_config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    return pg_config_text(PG_EVENT_TICKETS_SWITCH) === '1';
}

/**
 * Saves the "Tickets" switch: '1' on, the row removed when off. Switched
 * on, the tickets key is made first when there is none.
 *
 * @param bool $on
 * @return bool
 */
function pg_event_tickets_switch_save($on)
{
    if (!function_exists('pg_config_text_save')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    if ($on) {
        pg_event_tickets_key_make(!pg_event_tickets_switch_on());
    }

    return (bool) pg_config_text_save(PG_EVENT_TICKETS_SWITCH, $on ? '1' : '');
}

/** The settings text that holds the tickets' own key, sealed with the site's key. */
define('PG_EVENT_TICKETS_KEY_SETTING', 'event_tickets_key');

/**
 * Seals a tickets key with the site's key: "cipher:iv", as the reseal
 * registry's 'iv' kind reads it.
 *
 * @param string      $key      64 hex characters
 * @param string|null $site_key null is ENCRYPTION_KEY
 * @return string
 */
function pg_event_tickets_key_seal($key, $site_key = null)
{
    list($cipher, $iv) = encrypt_string_with_iv((string) $key, $site_key);

    return $cipher . ':' . $iv;
}

/**
 * Opens a sealed tickets key. AES-CBC carries no MAC, so a value that opens
 * under a wrong key is told apart by its shape: 64 hex characters.
 *
 * @param string      $sealed   "cipher:iv"
 * @param string|null $site_key null is ENCRYPTION_KEY
 * @return string the key, '' when there is none or it does not open
 */
function pg_event_tickets_key_open($sealed, $site_key = null)
{
    $sealed = (string) $sealed;

    if (strpos($sealed, ':') === false) {
        return '';
    }

    list($cipher, $iv) = explode(':', $sealed, 2);
    $key = pg_ssl_keys_open($cipher, $iv, $site_key);

    return (is_string($key) && (preg_match('/^[0-9a-f]{64}$/', $key) === 1)) ? $key : '';
}

/** Where a key that did not open is kept, with the time in front: a row a key, never written over. */
define('PG_EVENT_TICKETS_KEPT_KEYS', 'event_tickets_key_kept_');

/** A completed order that waits for its tickets, with its id behind. */
define('PG_EVENT_TICKETS_WAIT', 'event_tickets_wait_');

/**
 * The tickets' own key the codes and the tickets link are drawn under,
 * '' when none was made yet or none opens with the site's key. One kept from
 * before is read when the current one does not open: an earlier config.php
 * put back works at once. The door needs no key: it looks a code up by its
 * hash.
 *
 * @return string
 */
function pg_event_tickets_key()
{
    if (!function_exists('pg_config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    $stored = pg_config_text(PG_EVENT_TICKETS_KEY_SETTING);
    $key = pg_event_tickets_key_open($stored);

    if (($key === '') && ($stored !== '')) {
        $key = pg_event_tickets_key_open(pg_event_tickets_key_kept(pg_event_tickets_kept_keys()));
    }

    return $key;
}

/**
 * The keys kept from before, still sealed, the latest first.
 *
 * @return string[]
 */
function pg_event_tickets_kept_keys()
{
    return pg_schema_has('config_text')
        ? (array) db_values("SELECT value FROM config_text WHERE name LIKE '" . str_replace('_', '\\_', PG_EVENT_TICKETS_KEPT_KEYS) . "%' ORDER BY name DESC")
        : array();
}

/**
 * The first kept key that opens, as it is sealed. Pure.
 *
 * @param string[]    $kept
 * @param string|null $site_key null is ENCRYPTION_KEY
 * @return string '' when none does
 */
function pg_event_tickets_key_kept(array $kept, $site_key = null)
{
    foreach ($kept as $sealed) {
        if (pg_event_tickets_key_open($sealed, $site_key) !== '') {
            return (string) $sealed;
        }
    }

    return '';
}

/**
 * What a save does about the key: 'stay' (it opens, or nothing may be done),
 * 'back' (a kept one that opens takes the place of one that does not) or
 * 'make'. Pure.
 *
 * @param string      $stored   the current one, sealed; '' for none
 * @param string[]    $kept     pg_event_tickets_kept_keys()
 * @param bool        $replace  whether a key that does not open makes way for a new one
 * @param string|null $site_key null is ENCRYPTION_KEY
 * @return string
 */
function pg_event_tickets_key_step($stored, array $kept, $replace, $site_key = null)
{
    if ((string) $stored === '') {
        return 'make';
    }

    if (pg_event_tickets_key_open($stored, $site_key) !== '') {
        return 'stay';
    }

    if (pg_event_tickets_key_kept($kept, $site_key) !== '') {
        return 'back';
    }

    return $replace ? 'make' : 'stay';
}

/**
 * Makes the tickets key once: 32 random bytes, sealed with the site's key.
 * One that opens never changes. One that does not is kept in a row of its
 * own before anything takes its place: a kept one that opens, or a new one
 * when asked, for a site restored without its key or a switch turned on
 * again. No ticket is lost by that, as the door looks a code up by its hash.
 * The write holds only while the row is as it was read
 * (pg_config_text_claim()), and none happens during an order's completion.
 *
 * @param bool        $replace  whether a key that does not open makes way for a new one
 * @param string|null $site_key null is ENCRYPTION_KEY
 * @return bool whether a key is there afterwards
 */
function pg_event_tickets_key_make($replace = false, $site_key = null)
{
    if (!function_exists('pg_config_text_claim')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    $stored = pg_config_text(PG_EVENT_TICKETS_KEY_SETTING);
    $kept = ($stored === '') ? array() : pg_event_tickets_kept_keys();
    $step = pg_event_tickets_key_step($stored, $kept, $replace, $site_key);

    if ($step === 'stay') {
        return true;
    }

    if (($site_key === null) && (!defined('ENCRYPTION_KEY') || ((string) ENCRYPTION_KEY === ''))) {
        return false;
    }

    if (($stored !== '') && !in_array($stored, $kept, true)
        && !pg_config_text_claim(PG_EVENT_TICKETS_KEPT_KEYS . time() . '_' . substr(sha1($stored), 0, 12), '', $stored)
        && !in_array($stored, pg_event_tickets_kept_keys(), true)) {
        return false;
    }

    $next = ($step === 'back') ? pg_event_tickets_key_kept($kept, $site_key) : pg_event_tickets_key_seal(bin2hex(random_bytes(32)), $site_key);

    return pg_config_text_claim(PG_EVENT_TICKETS_KEY_SETTING, $stored, $next)
        || ((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_EVENT_TICKETS_KEY_SETTING) . "'") !== '');
}

/**
 * Whether an order completed now has to wait for its tickets: Tickets is on
 * and there is no key to draw them under.
 *
 * @return bool
 */
function pg_event_tickets_key_lacks()
{
    return pg_event_tickets_ready() && pg_event_tickets_switch_on() && (pg_event_tickets_key() === '');
}

/**
 * Puts a completed order on the list of those waiting for a key, and tells
 * the staff.
 *
 * @param int $order_id
 * @return void
 */
function pg_event_tickets_wait($order_id)
{
    // An order with several such lines waits once.
    if (!pg_config_text_claim(PG_EVENT_TICKETS_WAIT . (int) $order_id, '', (string) time())) {
        return;
    }

    pg_staff_lang(function () {
        pg_ops_alert('tickets_wait', lang('Paid orders wait for their tickets: the key they are made with cannot be read. Put the earlier ENCRYPTION_KEY back into config.php, or turn Tickets off and on in Site Settings › Features. They are then made and mailed.'));
    });
}

/**
 * The waiting orders whose tickets can be made: complete ones. A cancelled
 * order waits on, as it may be restored; a deleted one is taken off the
 * list. Pure.
 *
 * @param int[] $waiting
 * @param array $states  order id => status, of those that exist
 * @param int   $limit
 * @return array array(ids to make, ids to take off)
 */
function pg_event_tickets_wait_sort(array $waiting, array $states, $limit)
{
    $make = array();
    $gone = array();

    foreach ($waiting as $order_id) {
        if (!isset($states[$order_id])) {
            $gone[] = $order_id;
        } elseif (in_array($states[$order_id], array('complete', 'exported'), true) && (count($make) < $limit)) {
            $make[] = $order_id;
        }
    }

    return array($make, $gone);
}

/**
 * Makes and mails the tickets of the orders paid while there was no key; the
 * general job's pass. A unit that has its ticket keeps it, units a refund
 * took get a void one, and the row that goes away lets one run send the mail.
 *
 * @param int $limit orders a run
 * @return int the orders served
 */
function pg_event_tickets_waiting_run($limit = 20)
{
    if (!pg_schema_has('config_text')) {
        return 0;
    }

    $names = (array) db_values("SELECT name FROM config_text WHERE name LIKE '" . str_replace('_', '\\_', PG_EVENT_TICKETS_WAIT) . "%' ORDER BY value ASC, name ASC LIMIT 1000");

    if (!$names || !pg_event_tickets_on()) {
        return 0;
    }

    $waiting = array_map(function ($name) {
        return (int) substr($name, strlen(PG_EVENT_TICKETS_WAIT));
    }, $names);

    $orders = array();

    foreach ((array) db_items("SELECT id, status, order_number, billing_email_address, billing_first_name" . (pg_schema_has('orders', 'legal_acceptance') ? ", legal_acceptance" : "") . " FROM orders WHERE id IN (" . implode(',', $waiting) . ")") as $order) {
        $orders[(int) $order['id']] = $order;
    }

    list($make, $gone) = pg_event_tickets_wait_sort($waiting, array_map(function ($order) {
        return (string) $order['status'];
    }, $orders), $limit);

    foreach ($gone as $order_id) {
        pg_config_text_save(PG_EVENT_TICKETS_WAIT . $order_id, '');
    }

    $served = 0;

    foreach ($make as $order_id) {
        $lines = db_q(pg_order_lines_sql(), array((string) $order_id));

        if ($lines === false) {
            continue;
        }

        while ($line = mysqli_fetch_assoc($lines)) {
            pg_event_tickets_complete_line($line, $order_id);
        }

        pg_event_tickets_returns_reapply($order_id);

        if (pg_event_tickets_query("DELETE FROM config_text WHERE name = ?", array(PG_EVENT_TICKETS_WAIT . $order_id)) !== 1) {
            continue;
        }

        $served++;
        $count = (int) db_value("SELECT COUNT(*) FROM event_tickets WHERE (order_id = '" . $order_id . "') AND (state <> 'void')");

        pg_order_mail_lang($orders[$order_id], function () use ($orders, $order_id, $count) {
            pg_event_tickets_order_mail($order_id, $orders[$order_id]['order_number'], $orders[$order_id]['billing_email_address'], $orders[$order_id]['billing_first_name'], $count);
        });
    }

    return $served;
}

/**
 * Whether completed orders make tickets now: the switch on, the table
 * there and the tickets key opening with the site's key.
 *
 * @return bool
 */
function pg_event_tickets_on()
{
    return pg_event_tickets_ready() && pg_event_tickets_switch_on() && (pg_event_tickets_key() !== '');
}

/**
 * Whether an order line gives tickets: a calendar event's reservation line
 * (the event still takes reservations) or a product marked "Gives tickets".
 * Pure.
 *
 * @param array $line calendar_event_id, reservations, gives_tickets (the
 *                    pg_order_lines_sql() row)
 * @param bool  $calendars whether the calendars are on
 * @return bool
 */
function pg_event_tickets_line_gives(array $line, $calendars = true)
{
    $reservation = $calendars
        && ((int) ($line['calendar_event_id'] ?? 0) > 0)
        && ((int) ($line['reservations'] ?? 0) === 1);

    return $reservation || ((int) ($line['gives_tickets'] ?? 0) === 1);
}

/**
 * How many tickets a line gives: one per unit, PG_EVENT_TICKETS_LINE_CAP at
 * most, none for a line that gives no tickets or with the switch off. Pure.
 *
 * @param array $line      the pg_order_lines_sql() row
 * @param bool  $on        pg_event_tickets_on()
 * @param bool  $calendars whether the calendars are on
 * @return int
 */
function pg_event_tickets_line_count(array $line, $on, $calendars = true)
{
    if (!$on || !pg_event_tickets_line_gives($line, $calendars)) {
        return 0;
    }

    return (int) min(PG_EVENT_TICKETS_LINE_CAP, max(0, (int) ($line['quantity'] ?? 0)));
}

/**
 * A new ticket's salt: 32 random hex characters.
 *
 * @return string
 */
function pg_event_ticket_salt()
{
    return bin2hex(random_bytes(16));
}

/**
 * A ticket's code, drawn from its line, unit and salt under the tickets key:
 * twelve characters of Crockford's base 32 (60 bits) in three groups of
 * four. It carries no order number and is drawn again for the holder's
 * page from the row; only its hash is stored. Pure.
 *
 * @param int    $order_item_id
 * @param int    $unit 1 to the line's ticket count
 * @param string $salt event_tickets.code_salt
 * @param string $key  the tickets key
 * @return string '' without a key, a line, a unit or a salt
 */
function pg_event_ticket_code($order_item_id, $unit, $salt, $key)
{
    $order_item_id = (int) $order_item_id;
    $unit = (int) $unit;
    $salt = (string) $salt;
    $key = (string) $key;

    if (($order_item_id <= 0) || ($unit <= 0) || ($salt === '') || ($key === '')) {
        return '';
    }

    $raw = hash_hmac('sha256', 'event-ticket:' . $order_item_id . ':' . $unit . ':' . $salt, $key, true);

    // 60 bits: the first 8 bytes, 5 bits at a time.
    $bits = '';

    for ($i = 0; $i < 8; $i++) {
        $bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
    }

    $code = '';

    for ($i = 0; $i < 12; $i++) {
        $code .= PG_EVENT_TICKET_ALPHABET[bindec(substr($bits, $i * 5, 5))];
    }

    return substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8, 4);
}

/**
 * A code as typed or scanned, written the way it is hashed: upper case,
 * without spaces or dashes, O read as 0 and I or L as 1. Pure.
 *
 * @param string $code
 * @return string '' when it is not twelve characters of the alphabet
 */
function pg_event_ticket_code_normalize($code)
{
    $code = strtoupper(preg_replace('/[\s\-]+/', '', (string) $code));
    $code = strtr($code, array('O' => '0', 'I' => '1', 'L' => '1'));

    return (preg_match('/^[0-9A-HJKMNP-TV-Z]{12}$/', $code) === 1) ? $code : '';
}

/**
 * The stored hash of a code: sha256 of its normalized form. Pure.
 *
 * @param string $code
 * @return string 64 hex characters, '' for a code that is not one
 */
function pg_event_ticket_code_hash($code)
{
    $code = pg_event_ticket_code_normalize($code);

    return ($code === '') ? '' : hash('sha256', $code);
}

/**
 * Runs a statement for the ticket writes: the number of rows it changed, or
 * false when it failed.
 *
 * @param string $sql
 * @param array  $params
 * @return int|false
 */
function pg_event_tickets_query($sql, array $params)
{
    $result = db_q($sql, $params);

    if ($result === false) {
        return false;
    }

    return (int) mysqli_affected_rows(db::$con);
}

/**
 * The rows a line's tickets are written as: one per unit, each with its
 * salt and its code's hash. Pure but for the salts it is given.
 *
 * @param array    $line     order_item_id, product_id, calendar_event_id,
 *                           recurrence_number, reservations, quantity
 * @param int      $order_id
 * @param int      $count    pg_event_tickets_line_count()
 * @param string   $key      the tickets key
 * @param callable $salt     returns a new salt (pg_event_ticket_salt())
 * @return array rows of the event_tickets columns
 */
function pg_event_tickets_line_rows(array $line, $order_id, $count, $key, $salt = 'pg_event_ticket_salt')
{
    $rows = array();
    $order_item_id = (int) ($line['order_item_id'] ?? 0);
    $reservation = ((int) ($line['calendar_event_id'] ?? 0) > 0) && ((int) ($line['reservations'] ?? 0) === 1);

    for ($unit = 1; $unit <= (int) $count; $unit++) {
        $code_salt = (string) call_user_func($salt);

        $rows[] = array(
            'order_id'          => (int) $order_id,
            'order_item_id'     => $order_item_id,
            'unit'              => $unit,
            'product_id'        => (int) ($line['product_id'] ?? 0),
            'calendar_event_id' => $reservation ? (int) $line['calendar_event_id'] : 0,
            'recurrence_number' => $reservation ? (int) ($line['recurrence_number'] ?? 0) : 0,
            'code_salt'         => $code_salt,
            'code_hash'         => pg_event_ticket_code_hash(pg_event_ticket_code($order_item_id, $unit, $code_salt, $key)),
        );
    }

    return $rows;
}

/**
 * Makes a completed line's tickets: one row per unit, written once (a unit
 * that has its row keeps it, by the line and unit key). Nothing with the
 * switch off or for a line that gives none.
 *
 * @param array         $line     the pg_order_lines_sql() row
 * @param int           $order_id
 * @param bool|null     $on       null asks pg_event_tickets_on()
 * @param callable|null $query    pg_event_tickets_query() by default
 * @param string|null   $key      null is pg_event_tickets_key()
 * @return int the tickets made
 */
function pg_event_tickets_complete_line(array $line, $order_id, $on = null, $query = null, $key = null)
{
    $calendars = defined('CALENDARS') ? (CALENDARS == true) : true;

    // Without a key none is made now, and none is made up for it here: the order waits.
    if (($on === null) && (pg_event_tickets_line_count($line, true, $calendars) > 0) && pg_event_tickets_key_lacks()) {
        pg_event_tickets_wait($order_id);

        return 0;
    }

    $on = ($on === null) ? pg_event_tickets_on() : (bool) $on;
    $count = pg_event_tickets_line_count($line, $on, $calendars);

    if ($count <= 0) {
        return 0;
    }

    $key = ($key === null) ? pg_event_tickets_key() : (string) $key;
    $query = ($query === null) ? 'pg_event_tickets_query' : $query;
    $made = 0;

    foreach (pg_event_tickets_line_rows($line, $order_id, $count, $key) as $row) {
        if ($row['code_hash'] === '') {
            continue;
        }

        $changed = call_user_func($query,
            "INSERT IGNORE INTO event_tickets (
                order_id, order_item_id, unit, product_id, calendar_event_id, recurrence_number,
                code_salt, code_hash, state, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'valid', UNIX_TIMESTAMP())",
            array($row['order_id'], $row['order_item_id'], $row['unit'], $row['product_id'],
                $row['calendar_event_id'], $row['recurrence_number'], $row['code_salt'], $row['code_hash']));

        $made += ($changed === false) ? 0 : (int) $changed;
    }

    return $made;
}

/**
 * A cancelled order's tickets become void: one conditional UPDATE, so a
 * second cancel changes nothing. When it was used stays on the row.
 *
 * @param int           $order_id
 * @param callable|null $query pg_event_tickets_query() by default
 * @return int the tickets voided
 */
function pg_event_tickets_order_cancelled($order_id, $query = null)
{
    if (((int) $order_id <= 0) || (($query === null) && !pg_event_tickets_ready())) {
        return 0;
    }

    $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
        "UPDATE event_tickets
        SET state = 'void', voided_at = UNIX_TIMESTAMP()
        WHERE (order_id = ?) AND (state <> 'void')",
        array((int) $order_id));

    return ($changed === false) ? 0 : (int) $changed;
}

/**
 * The condition that a ticket's unit is still on its order line. A line made
 * smaller (event_ticket_fewer.php) leaves the void tickets of the units it
 * lost, which no restore and no return may give back and no count of the
 * line's tickets holds. A unit a refunded return took is still on its line.
 *
 * @param string $tickets the name event_tickets has in the statement
 * @return string SQL over event_tickets
 */
function pg_event_ticket_unit_stands_sql($tickets = 'event_tickets')
{
    return '(' . $tickets . '.unit <= COALESCE((SELECT order_items.quantity FROM order_items WHERE order_items.id = ' . $tickets . '.order_item_id), ' . $tickets . '.unit))';
}

/**
 * A restored order's void tickets come back: used when they had been
 * checked in before the cancel, valid otherwise, by one conditional UPDATE;
 * then the units refunded returns took are voided again.
 *
 * @param int           $order_id
 * @param callable|null $query pg_event_tickets_query() by default
 * @return int the tickets given back
 */
function pg_event_tickets_order_restored($order_id, $query = null)
{
    if (((int) $order_id <= 0) || (($query === null) && !pg_event_tickets_ready())) {
        return 0;
    }

    $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
        "UPDATE event_tickets
        SET state = IF(used_at > 0, 'used', 'valid'), voided_at = 0
        WHERE (order_id = ?) AND (state = 'void') AND " . pg_event_ticket_unit_stands_sql(),
        array((int) $order_id));

    // A unit a refunded return took back stays void: the cancel voided it
    // along with the rest, and the restore must not give it back.
    if ($query === null) {
        $changed = ($changed === false) ? false : ((int) $changed - pg_event_tickets_returns_reapply($order_id));
    }

    return ($changed === false) ? 0 : max(0, (int) $changed);
}

/**
 * Removes the tickets of an order that is being deleted: a row left behind
 * would still pass at the door, and an order line that later gets the same
 * id would find its units taken and stay without tickets.
 *
 * @param int           $order_id
 * @param callable|null $query pg_event_tickets_query() by default
 * @return int the tickets removed
 */
function pg_event_tickets_delete_for_order($order_id, $query = null)
{
    if (((int) $order_id <= 0) || (($query === null) && !pg_event_tickets_ready())) {
        return 0;
    }

    $run = ($query === null) ? 'pg_event_tickets_query' : $query;

    // A series ticket's entries go first, while its row still names the order.
    if (($query !== null) || pg_event_ticket_checkins_ready()) {
        call_user_func($run,
            "DELETE event_ticket_checkins FROM event_ticket_checkins
            INNER JOIN event_tickets ON event_tickets.id = event_ticket_checkins.ticket_id
            WHERE event_tickets.order_id = ?",
            array((int) $order_id));
    }

    $changed = call_user_func($run,
        "DELETE FROM event_tickets WHERE order_id = ?",
        array((int) $order_id));

    return ($changed === false) ? 0 : (int) $changed;
}

/**
 * The state a ticket is left in by a cancel, a restore or a refunded
 * return, as the UPDATEs here write it. Any other move of a return (a
 * reopened one among them) leaves it as it is. Pure.
 *
 * @param string $action  cancel, restore or return
 * @param string $state   valid, used or void
 * @param int    $used_at
 * @return string
 */
function pg_event_ticket_state_after($action, $state, $used_at)
{
    if (($action === 'cancel') || ($action === 'return')) {
        return 'void';
    }

    if (($action === 'restore') && ($state === 'void')) {
        return ((int) $used_at > 0) ? 'used' : 'valid';
    }

    return (string) $state;
}

/**
 * Whether a return's move to this status voids the tickets of its units:
 * only the refund does. Approval, the parcel and the goods received back
 * leave them, and no move of a return gives a voided ticket back. Pure.
 *
 * @param string $status the status the return moves to
 * @return bool
 */
function pg_event_tickets_return_voids($status)
{
    return ((string) $status === 'refunded');
}

/**
 * Which tickets of a returned line become void: as many as the refund took,
 * from those not void yet. The ones the return names go first, checked in or
 * not; what it leaves open is filled with the ones not checked in, highest
 * unit first, then a checked-in one, and last the ones another return of the
 * line names. Pure.
 *
 * @param array $tickets  the line's rows: id, unit, state
 * @param int   $quantity the units the refund took of the line
 * @param int[] $named    the units that end first, in this order
 * @param int[] $kept     the units another return names
 * @return array ticket ids, in the order picked
 */
function pg_event_tickets_return_pick(array $tickets, $quantity, array $named = array(), array $kept = array())
{
    $quantity = (int) $quantity;

    if ($quantity <= 0) {
        return array();
    }

    $first = array();
    $rest = array('valid' => array(), 'used' => array(), 'kept' => array());

    usort($tickets, function ($a, $b) {
        return (int) $b['unit'] - (int) $a['unit'];
    });

    foreach (array('valid', 'used') as $state) {
        foreach ($tickets as $ticket) {
            if ((string) ($ticket['state'] ?? '') !== $state) {
                continue;
            }

            $place = array_search((int) $ticket['unit'], $named, true);

            if ($place !== false) {
                $first[$place] = (int) $ticket['id'];
            } else {
                $rest[in_array((int) $ticket['unit'], $kept, true) ? 'kept' : $state][] = (int) $ticket['id'];
            }
        }
    }

    ksort($first);

    return array_slice(array_merge($first, $rest['valid'], $rest['used'], $rest['kept']), 0, $quantity);
}

/**
 * The units of an order's lines its returns name (order_return_items.pieces;
 * a piece's number is the ticket's unit), from the return lines. Pure.
 *
 * @param array $rows      return_id, order_item_id, pieces, and the return's
 *                         status, shipped_at, received_at, refunded_at
 * @param int   $return_id the return being refunded, 0 for none
 * @return array order item id => own (that return's), refunded (those of
 *               refunded returns), open (those of returns still open, goods
 *               that are here before the others)
 */
function pg_event_tickets_named_of(array $rows, $return_id)
{
    $named = array();

    foreach (array(true, false) as $received) {
        foreach ($rows as $row) {
            $pieces = pg_return_pieces_list($row['pieces'] ?? null);

            if (!$pieces || (((int) $row['received_at'] > 0) !== $received)) {
                continue;
            }

            if (((int) $return_id > 0) && ((int) $row['return_id'] === (int) $return_id)) {
                $kind = 'own';
            } elseif ((int) $row['refunded_at'] > 0) {
                $kind = 'refunded';
            } elseif (pg_return_holds_goods($row)) {
                $kind = 'open';
            } else {
                continue;
            }

            $id = (int) $row['order_item_id'];
            $named[$id] = $named[$id] ?? array('own' => array(), 'refunded' => array(), 'open' => array());
            $named[$id][$kind] = array_values(array_unique(array_merge($named[$id][$kind], $pieces)));
        }
    }

    return $named;
}

/**
 * pg_event_tickets_named_of() for an order.
 *
 * @param int $order_id
 * @param int $return_id
 * @return array
 */
function pg_event_tickets_returns_named($order_id, $return_id = 0)
{
    if (!pg_returns_ready() || !pg_return_pieces_ready()) {
        return array();
    }

    return pg_event_tickets_named_of((array) db_items(
        "SELECT order_returns.id AS return_id, order_returns.status, order_returns.shipped_at, order_returns.received_at,
            order_returns.refunded_at, order_return_items.order_item_id, order_return_items.pieces
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE (order_returns.order_id = '" . (int) $order_id . "') AND (order_return_items.pieces IS NOT NULL)
        ORDER BY order_returns.id, order_return_items.id"), $return_id);
}

/**
 * The tickets that change places when a return names a ticket for a unit the
 * order screen gave back before it: that refund ended another ticket. The
 * named one ends and as many unnamed ones come back, so one unit stays one
 * ticket and one place. Pure.
 *
 * @param array $tickets the line's rows: id, unit, state
 * @param int[] $named   the units the return names
 * @param int[] $taken   the units refunded returns name
 * @return array ids to void, ids to give back: as many of each
 */
function pg_event_tickets_return_swap(array $tickets, array $named, array $taken)
{
    $end = array();
    $back = array();

    usort($tickets, function ($a, $b) {
        return (int) $b['unit'] - (int) $a['unit'];
    });

    foreach ($tickets as $ticket) {
        $unit = (int) $ticket['unit'];
        $void = ((string) ($ticket['state'] ?? '') === 'void');

        if (in_array($unit, $named, true)) {
            if (!$void) {
                $end[] = (int) $ticket['id'];
            }
        } elseif ($void && !in_array($unit, $taken, true)) {
            $back[] = (int) $ticket['id'];
        }
    }

    $count = min(count($end), count($back));

    return array(array_slice($end, 0, $count), array_slice($back, 0, $count));
}

/**
 * Which units end first and which come last when a restore voids the refunded
 * units again. An open return's tickets are kept, but where the order screen
 * refunded units of the line: that refund took them first. Pure.
 *
 * @param array $named  pg_event_tickets_named_of()
 * @param array $counts order item id => screen, paid, recorded
 * @return array named, kept (each order item id => int[])
 */
function pg_event_tickets_reapply_names(array $named, array $counts)
{
    $first = array();
    $kept = array();

    foreach ($named as $id => $units) {
        $screen = ((int) ($counts[$id]['screen'] ?? 0) > 0);
        $first[$id] = $screen ? array_values(array_unique(array_merge($units['refunded'], $units['open']))) : $units['refunded'];
        $kept[$id] = $screen ? array() : $units['open'];
    }

    return array($first, $kept);
}

/**
 * The tickets of one order line, for the pick of a refunded return.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @return array rows: id, unit, state, used_at
 */
function pg_event_tickets_line_read($order_id, $order_item_id)
{
    return (array) db_items(
        "SELECT id, unit, state, used_at FROM event_tickets
        WHERE (order_id = '" . (int) $order_id . "') AND (order_item_id = '" . (int) $order_item_id . "') AND " . pg_event_ticket_unit_stands_sql() . "
        ORDER BY unit ASC");
}

/**
 * Voids the tickets of the units a refunded return took back, line by line
 * (pg_event_tickets_return_pick()). Runs whatever the switch says, as the
 * cancel does, so a refunded place never stays valid at the door.
 *
 * @param int           $order_id
 * @param array         $quantities order item id => units returned
 * @param callable|null $query      pg_event_tickets_query() by default
 * @param callable|null $read       pg_event_tickets_line_read() by default
 * @param array         $named      order item id => units that end first
 * @param array         $kept       order item id => units another return names
 * @return int the tickets voided
 */
function pg_event_tickets_lines_refunded($order_id, array $quantities, $query = null, $read = null, array $named = array(), array $kept = array())
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || (($query === null) && !pg_event_tickets_ready())) {
        return 0;
    }

    $query = ($query === null) ? 'pg_event_tickets_query' : $query;
    $read = ($read === null) ? 'pg_event_tickets_line_read' : $read;
    $voided = 0;

    foreach ($quantities as $order_item_id => $quantity) {
        if (((int) $order_item_id <= 0) || ((int) $quantity <= 0)) {
            continue;
        }

        $ids = pg_event_tickets_return_pick((array) call_user_func($read, $order_id, (int) $order_item_id), (int) $quantity,
            $named[(int) $order_item_id] ?? array(), $kept[(int) $order_item_id] ?? array());

        if (!$ids) {
            continue;
        }

        $changed = call_user_func($query,
            "UPDATE event_tickets
            SET state = 'void', voided_at = UNIX_TIMESTAMP()
            WHERE (order_id = ?) AND (id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ")) AND (state <> 'void')",
            array_merge(array($order_id), $ids));

        $voided += ($changed === false) ? 0 : (int) $changed;
    }

    return $voided;
}

/**
 * Writes pg_event_tickets_return_swap() for each line a refunded return
 * names. A cancelled order gets no ticket back.
 *
 * @param int   $order_id
 * @param array $named    pg_event_tickets_returns_named() with the return
 */
function pg_event_tickets_return_swapped($order_id, array $named)
{
    $order_id = (int) $order_id;

    if (!pg_event_tickets_ready() || ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") === 'cancelled')) {
        return;
    }

    foreach ($named as $order_item_id => $units) {
        list($end, $back) = pg_event_tickets_return_swap(
            $units['own'] ? pg_event_tickets_line_read($order_id, $order_item_id) : array(), $units['own'], $units['refunded']);

        if (!$end) {
            continue;
        }

        $marks = implode(', ', array_fill(0, count($end), '?'));
        $ended = pg_event_tickets_query(
            "UPDATE event_tickets
            SET state = 'void', voided_at = UNIX_TIMESTAMP()
            WHERE (order_id = ?) AND (id IN (" . $marks . ")) AND (state <> 'void')",
            array_merge(array($order_id), $end));

        // As many come back as ended just now.
        if ($ended === count($end)) {
            pg_event_tickets_query(
                "UPDATE event_tickets
                SET state = IF(used_at > 0, 'used', 'valid'), voided_at = 0
                WHERE (order_id = ?) AND (id IN (" . $marks . ")) AND (state = 'void')",
                array_merge(array($order_id), $back));
        }
    }
}

/**
 * The reservation lines a refunded return gives places back for: each
 * returned line with its quantity set to the places the units returned open
 * (pg_reservation_places_to_open()), never more than the line got. Pure.
 *
 * @param array $lines      rows as pg_order_event_places() reads them, with
 *                          order_item_id, places_taken, piece_places and
 *                          sold_places
 * @param array $quantities order item id => units returned
 * @param array $before     order item id => units refunded before this return
 * @return array the returned lines
 */
function pg_event_tickets_return_place_lines(array $lines, array $quantities, array $before = array())
{
    $returned = array();

    foreach ($lines as $line) {
        $id = (int) ($line['order_item_id'] ?? 0);
        $units = (int) ($quantities[$id] ?? 0);

        if ($units <= 0) {
            continue;
        }

        $line['quantity'] = pg_reservation_places_to_open($line['places_taken'] ?? null, $line['quantity'] ?? 0, $before[$id] ?? 0, $units, $line['piece_places'] ?? 1, $line['sold_places'] ?? null);
        $returned[] = $line;
    }

    return $returned;
}

/**
 * The units of each line refunded so far. The order screen's refunds by
 * lines and the returns are counted as the reward points count them
 * (pg_credit_points_units_taken()), so a return recorded for units the
 * order screen gave back does not count them twice. Lines with none are
 * left out. Pure.
 *
 * @param array $lines  order_item_id, quantity
 * @param array $counts order item id => screen, paid, recorded
 *                      (pg_credit_points_lines_counted())
 * @return array order item id => units
 */
function pg_event_tickets_units_counted(array $lines, array $counts)
{
    $units = array();

    foreach ($lines as $line) {
        $id = (int) $line['order_item_id'];
        $taken = isset($counts[$id]) ? pg_credit_points_units_taken($line['quantity'], (array) $counts[$id]) : 0;

        if ($taken > 0) {
            $units[$id] = $taken;
        }
    }

    return $units;
}

/**
 * The units a refund gives back that no refund gave back before, and the
 * units refunded before it.
 *
 * @param array      $lines      order_item_id, quantity
 * @param array      $counts     order item id => screen, paid, recorded: a
 *                               return's own units left out, an order screen
 *                               refund's own counted already (its note is
 *                               written before its places move)
 * @param array      $quantities order item id => units of this refund
 * @param array|null $return     the return: id, amount (minor units); null
 *                               for the order screen's refund by lines
 * @return array units, before (each order item id => units)
 */
function pg_event_tickets_refund_units(array $lines, array $counts, array $quantities, $return = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $kind = pg_return_refund_kind($return);
    $add = array();

    foreach ($quantities as $order_item_id => $quantity) {
        $id = (int) $order_item_id;
        $add[$id] = array($kind => max(0, (int) $quantity));

        if ($kind === 'screen') {
            $counts[$id]['screen'] = max(0, (int) ($counts[$id]['screen'] ?? 0) - $add[$id]['screen']);
        }
    }

    return array(pg_credit_points_units_to_take($lines, $counts, $add), pg_event_tickets_units_counted($lines, $counts));
}

/**
 * Gives back the event places of a refund's units, as a cancel
 * does (pg_order_event_places_cancelled()): only with tickets on and the
 * calendars on, for an event that takes reservations and limits its places;
 * those waiting for a date that got places are mailed.
 *
 * @param int   $order_id
 * @param array $quantities order item id => units refunded
 * @param array $before     order item id => units refunded before
 * @return int the dates given places
 */
function pg_event_tickets_return_places($order_id, array $quantities, array $before = array())
{
    $order_id = (int) $order_id;
    $ids = array();

    foreach ($quantities as $order_item_id => $quantity) {
        if (((int) $order_item_id > 0) && ((int) $quantity > 0)) {
            $ids[] = (int) $order_item_id;
        }
    }

    if (($order_id <= 0) || !$ids || !pg_event_tickets_on() || !defined('CALENDARS') || !CALENDARS
        || !function_exists('pg_order_event_places')) {
        return 0;
    }

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.calendar_event_id,
            order_items.product_id,
            order_items.recurrence_number,
            order_items.quantity,
            " . pg_order_places_taken_column() . ",
            calendar_events.reservations,
            calendar_events.limit_reservations,
            calendar_events.recurrence,
            calendar_events.separate_reservations
        FROM order_items
        INNER JOIN calendar_events ON calendar_events.id = order_items.calendar_event_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.calendar_event_id > 0)
            AND (order_items.id IN (" . implode(', ', $ids) . "))");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $lines = pg_reservation_lines_with_places((array) $lines);
    $freed = pg_event_kind_dates_freed($lines);

    $opened = pg_event_tickets_return_place_lines($lines, $quantities, $before);

    foreach (pg_order_event_places($opened, true) as $place) {
        if (pg_reservation_spots_write($place[0], $place[1], 'give', $place[2], 0, $had, pg_reservation_giving_line($opened, $place)) && !in_array(array($place[0], $place[1]), $freed, true)) {
            $freed[] = array($place[0], $place[1]);
        }
    }

    if ($freed) {
        // A kind with a most per date opens without a write of the places.
        pg_page_cache_mark_dirty();

        if (function_exists('pg_stock_notify_event_freed')) {
            pg_stock_notify_event_freed($freed);
        }
    }

    return count($freed);
}

/**
 * A refund's tickets and places: the tickets of the units given back become
 * void and their places come back, each unit once
 * (pg_event_tickets_refund_units()). Called once per refund: by the request
 * that moved a return to refunded (pg_return_refund()), and by the order
 * screen's refund by lines after its lines are noted on order_refunds.
 *
 * @param int        $order_id
 * @param array      $quantities order item id => units refunded
 * @param array|null $return     the return: id, amount (minor units); null
 *                               for the order screen's refund by lines
 * @return int the tickets voided
 */
function pg_event_tickets_return_refunded($order_id, array $quantities, $return = null)
{
    if (!$quantities || !pg_event_tickets_return_voids('refunded')) {
        return 0;
    }

    list($units, $before) = pg_event_tickets_refund_units(
        pg_credit_points_order_lines($order_id),
        pg_credit_points_lines_counted($order_id, is_array($return) ? (int) ($return['id'] ?? 0) : 0),
        $quantities,
        $return);

    // The tickets of the pieces the return names. A refund by lines names
    // none itself: it takes the ones the order's open returns name first.
    $named = pg_event_tickets_returns_named($order_id, is_array($return) ? (int) ($return['id'] ?? 0) : 0);
    $first = array();
    $kept = array();

    foreach ($named as $id => $pieces) {
        $first[$id] = is_array($return) ? $pieces['own'] : $pieces['open'];
        $kept[$id] = is_array($return) ? $pieces['open'] : array();
    }

    $voided = pg_event_tickets_lines_refunded($order_id, $units, null, null, $first, $kept);

    if (is_array($return)) {
        pg_event_tickets_return_swapped($order_id, $named);
    }

    pg_event_tickets_return_places($order_id, $units, $before);

    return $voided;
}

/**
 * The units each line of an order gave back: through refunded returns (a
 * return counts once its refund is booked, closed after it too) and through
 * the order screen's refunds by lines, as their order_refunds notes name
 * them. A unit both name counts once (pg_event_tickets_units_counted()).
 *
 * @param int $order_id
 * @return array order item id => units
 */
function pg_event_tickets_refunded_units($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $counts = pg_order_rights_lines_counted($order_id);

    return $counts ? pg_event_tickets_units_counted(pg_credit_points_order_lines($order_id), $counts) : array();
}

/**
 * An order's reservation lines less the units its refunds took:
 * those places came back with the refund, so a later cancel gives back, and
 * a restore takes again, only the rest. Never below 0. Pure.
 *
 * @param array $lines    rows with order_item_id and quantity
 * @param array $refunded order item id => units (pg_event_tickets_refunded_units())
 * @return array the lines with what is left of each quantity
 */
function pg_event_tickets_places_left(array $lines, array $refunded)
{
    foreach ($lines as $index => $line) {
        $units = (int) ($refunded[(int) ($line['order_item_id'] ?? 0)] ?? 0);

        if ($units > 0) {
            $lines[$index]['quantity'] = max(0, (int) ($line['quantity'] ?? 0) - $units);
        }
    }

    return $lines;
}

/**
 * After a restore gave every void ticket back, the units refunds took stay
 * void: the ones refunded returns name, then as many more per line as those
 * refunds took, by the same pick.
 *
 * @param int $order_id
 * @return int the tickets voided again
 */
function pg_event_tickets_returns_reapply($order_id)
{
    $units = pg_event_tickets_refunded_units($order_id);

    if (!$units) {
        return 0;
    }

    list($named, $kept) = pg_event_tickets_reapply_names(pg_event_tickets_returns_named($order_id), pg_credit_points_lines_counted($order_id));

    return pg_event_tickets_lines_refunded($order_id, $units, null, null, $named, $kept);
}

/**
 * The raw token of an order's tickets link: an HMAC of the order under the
 * tickets key, drawn again whenever the link is needed. Pure.
 *
 * @param int    $order_id
 * @param string $key
 * @param bool   $erased  the order is an erased person's
 *                        (pg_privacy_order_erased()): the link made before
 *                        opens it no more
 * @return string 64 hex characters, '' without an order or a key
 */
function pg_event_tickets_link_token($order_id, $key, $erased = false)
{
    $order_id = (int) $order_id;
    $key = (string) $key;

    if (($order_id <= 0) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'event-tickets:' . $order_id . ($erased ? ':erased' : ''), $key);
}

/**
 * Whether a tickets link's token is the order's. Pure.
 *
 * @param int    $order_id
 * @param string $token
 * @param string $key
 * @param bool   $erased  see pg_event_tickets_link_token()
 * @return bool
 */
function pg_event_tickets_link_token_valid($order_id, $token, $key, $erased = false)
{
    $expected = pg_event_tickets_link_token($order_id, $key, $erased);

    return ($expected !== '') && is_string($token) && hash_equals($expected, $token);
}

/**
 * The signed link to an order's tickets page, '' without the tickets key.
 *
 * @param int $order_id
 * @return string
 */
function pg_event_tickets_url($order_id)
{
    $order = db_item("SELECT billing_email_address, billing_first_name FROM orders WHERE id = '" . (int) $order_id . "'");
    $token = pg_event_tickets_link_token($order_id, pg_event_tickets_key(), is_array($order) && pg_privacy_order_erased($order));

    if ($token === '') {
        return '';
    }

    $base = defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '';

    // The mail is written in the language the order was placed in; the page
    // the link opens answers in it too.
    return pg_tr_script_url($base . '/tickets.php?o=' . (int) $order_id . '&t=' . $token);
}

/**
 * The tickets mail's body: how many tickets the order holds and one link
 * to them. No QR picture: a ticket's QR is drawn only on its page. Pure.
 *
 * @param array $values name, order_number, count, url, lines (the tickets by
 *                      kind, pg_event_ticket_order_lines())
 * @return string HTML
 */
function pg_event_tickets_mail_body(array $values)
{
    $name = trim((string) ($values['name'] ?? ''));

    $html = '<p>' . h(($name !== '')
        ? lang(array('string' => 'Hello {var:1},', 'vars' => array($name)))
        : lang('Hello,')) . '</p>';

    $count = (int) ($values['count'] ?? 0);

    $html .= '<p>' . h(lang(array(
        'string' => 'Your order #{var:1} holds {var:2} ticket{suffix:1}.',
        'vars'   => array((string) ($values['order_number'] ?? ''), $count),
        'suffix' => ($count === 1) ? '' : 's'))) . '</p>';

    if (!empty($values['lines'])) {
        $html .= '<p>' . implode('<br>', array_map('h', $values['lines'])) . '</p>';
    }

    $html .= '<p><a href="' . h((string) ($values['url'] ?? '')) . '">' . h(lang('Open your tickets')) . '</a></p>';

    $html .= '<p>' . h(lang('Show the QR code of each ticket at the entrance. Keep this link to yourself: whoever holds it can open your tickets.')) . '</p>';

    return $html;
}

/**
 * Sends a completed order's tickets mail through the mail queue, when the
 * order made tickets: one signed link to the tickets page.
 *
 * @param int    $order_id
 * @param string $order_number
 * @param string $email_address the order's billing address
 * @param string $name          the buyer's first name
 * @param int    $count         the tickets the completion made
 * @return bool queued or sent
 */
function pg_event_tickets_order_mail($order_id, $order_number, $email_address, $name, $count)
{
    $email_address = trim((string) $email_address);

    if (((int) $count <= 0) || ($email_address === '')) {
        return false;
    }

    // The buyer reads it: in the language held for the order or that of the
    // page, else in the site's own, never in the panel's.
    $mail = pg_site_lang(function () use ($order_id, $order_number, $name, $count) {
        $url = pg_event_tickets_url($order_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');

        return ($url === '') ? null : array(
            'subject' => lang(array('string' => 'Your tickets for order #{var:1}', 'vars' => array((string) $order_number))),
            'body'    => pg_event_tickets_mail_body(array(
                'name'         => $name,
                'order_number' => $order_number,
                'count'        => (int) $count,
                'url'          => $url,
                'lines'        => pg_event_ticket_order_lines($order_id, true),
            )),
        );
    }, true);

    if ($mail === null) {
        return false;
    }

    return (bool) email(array(
        'to'                 => $email_address,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}
