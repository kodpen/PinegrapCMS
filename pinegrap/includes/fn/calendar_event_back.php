<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cancelled date of a repeating event that is put back: who held a place
 * on it when it was cancelled is kept while it is off the calendar, and
 * Unremove can tell them by e-mail or text that it takes place after all, with what
 * their reservation is now. It gives nobody a place back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

/**
 * The config_text row that keeps who held a cancelled date. Pure.
 *
 * @param int $event_id
 * @param int $number   the date's number
 * @return string
 */
function pg_calendar_event_back_name($event_id, $number)
{
    return 'event_date_gone_' . (int) $event_id . '_' . (int) $number;
}

/**
 * The order lines a kept row names. Pure.
 *
 * @param string $text
 * @return int[]|null null when nothing usable is kept
 */
function pg_calendar_event_back_parse($text)
{
    $kept = json_decode((string) $text, true);

    if (!is_array($kept) || !is_array($kept['lines'] ?? null)) {
        return null;
    }

    return array_values(array_unique(array_filter(array_map('intval', array_filter($kept['lines'], 'is_scalar')), function ($id) {
        return $id > 0;
    })));
}

/**
 * When a kept row says its date was cancelled. Pure.
 *
 * @param string $text
 * @return int|null unix time, null when nothing usable is kept
 */
function pg_calendar_event_back_parse_time($text)
{
    $kept = json_decode((string) $text, true);

    return (is_array($kept) && is_int($kept['at'] ?? null) && ($kept['at'] > 0)) ? $kept['at'] : null;
}

/**
 * Keeps who holds a place on a date that is being cancelled: the ids of
 * their order lines, no personal data. A row left from an earlier
 * cancellation is replaced, or removed when nobody holds a place now.
 *
 * @param int $event_id
 * @param int $number
 * @param int $places   pg_calendar_event_places_reserved() before the cancellation
 */
function pg_calendar_event_back_keep($event_id, $number, $places)
{
    $name = pg_calendar_event_back_name($event_id, $number);
    pg_config_text_save($name, '');

    if ((int) $places <= 0) {
        return;
    }

    $lines = array();

    foreach (pg_calendar_event_back_rows($event_id, $number, null) as $row) {
        if (pg_calendar_event_back_state($row)['state'] === 'held') {
            $lines[] = (int) $row['id'];
        }
    }

    if ($lines) {
        pg_config_text_save($name, (string) json_encode(array('at' => time(), 'lines' => $lines)));
    }
}

/**
 * Drops what is kept of an event's cancelled dates: of one that was put
 * back, or of all when the event is deleted or its cancelled dates cleared.
 *
 * @param int      $event_id
 * @param int|null $number
 */
function pg_calendar_event_back_forget($event_id, $number = null)
{
    if ($number !== null) {
        pg_config_text_save(pg_calendar_event_back_name($event_id, $number), '');
        return;
    }

    if (pg_schema_has('config_text')) {
        $prefix = 'event_date_gone_' . (int) $event_id . '_';
        db_q("DELETE FROM config_text WHERE LEFT(name, " . strlen($prefix) . ") = ?", array($prefix));
    }
}

/**
 * Order lines of an event with what their orders say now, and the address
 * and language of each: the lines given, cancelled orders among them, or,
 * with none given, those reserved on a date.
 *
 * @param int        $event_id
 * @param int|null   $number   null for every date
 * @param int[]|null $lines
 * @return array rows of id, order_id, order_number, status, refund_status,
 *               quantity, returned, piece_places (the places one piece
 *               takes), recurrence_number, email, language and
 *               what pg_calendar_event_text_contacts() adds
 */
function pg_calendar_event_back_rows($event_id, $number, $lines)
{
    if (is_array($lines) && !$lines) {
        return array();
    }

    if (is_array($lines)) {
        $where = " AND (order_items.id IN (" . implode(',', array_map('intval', $lines)) . "))";
    } elseif ($number !== null) {
        $event = db_item("SELECT recurrence, separate_reservations FROM calendar_events WHERE id = '" . (int) $event_id . "'");
        $shared = is_array($event) && ((int) $event['recurrence'] === 1) && ((int) $event['separate_reservations'] !== 1);
        // Shared places are held on date 0 for every date of the series.
        $where = $shared ? '' : " AND (order_items.recurrence_number = '" . (int) $number . "')";
    } else {
        $where = '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $counter = pg_schema_has('orders', 'type');
    $rows = (array) db_items(
        "SELECT
            order_items.id,
            orders.id AS order_id,
            orders.order_number,
            orders.status,
            orders.refund_status,
            order_items.quantity,
            " . pg_calendar_event_returned_sql() . " AS returned,
            " . pg_event_ticket_places_sql($event_id) . " AS piece_places,
            order_items.recurrence_number,
            orders.legal_acceptance,
            " . ($counter ? "IF(orders.type <=> 'local', contacts.email_address, user.user_email)" : "user.user_email") . " AS owner_email
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN user ON (orders.user_id > 0) AND (user.user_id = orders.user_id)
        " . ($counter ? "LEFT JOIN contacts ON (orders.contact_id > 0) AND (contacts.id = orders.contact_id)" . pg_contact_since_sql('orders', null) : "") . "
        WHERE (order_items.calendar_event_id = '" . (int) $event_id . "')
            AND (orders.status <> 'incomplete')" . pg_order_item_active_sql() . $where . "
        ORDER BY orders.id, order_items.id");
    $served = pg_tr_served_languages();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $addresses = pg_order_mail_addresses(array_column($rows, 'order_id'));

    foreach ($rows as $i => $row) {
        $email = pg_stock_notify_email($addresses[(int) $row['order_id']] ?? '');
        $rows[$i]['email'] = ($email !== '') ? $email : pg_stock_notify_email((string) $row['owner_email']);
        $rows[$i]['language'] = pg_order_legal_acceptance_read((string) $row['legal_acceptance'], '', 0, $served)['language'];
    }

    return pg_calendar_event_text_contacts($rows);
}

/**
 * What an order line's reservation is now. Pure.
 *
 * @param array $row status, refund_status, quantity, returned, piece_places
 * @return array state ('held', 'refunded' or 'cancelled': its order was
 *               cancelled and no refund of it is recorded) and places
 */
function pg_calendar_event_back_state(array $row)
{
    if ((string) $row['status'] === 'cancelled') {
        return array('state' => ((string) $row['refund_status'] === 'refunded') ? 'refunded' : 'cancelled', 'places' => 0);
    }

    $pieces = max(0, (int) $row['quantity'] - (int) $row['returned']);

    return array('state' => ($pieces > 0) ? 'held' : 'refunded', 'places' => $pieces * max(0, (int) ($row['piece_places'] ?? 1)));
}

/**
 * The kept lines that are still on the cancelled date: one moved to another
 * date since was told so then. Shared places are held on date 0. Pure.
 *
 * @param array $rows   pg_calendar_event_back_rows()
 * @param int   $number
 * @param bool  $shared pg_stock_notify_event_shared()
 * @return array
 */
function pg_calendar_event_back_stayed(array $rows, $number, $shared)
{
    return array_values(array_filter($rows, function ($row) use ($number, $shared) {
        return $shared || ((int) $row['recurrence_number'] === (int) $number);
    }));
}

/**
 * The people to tell, one entry an address or number, with each order's state: places
 * still held win over a refunded line of the same order. Pure.
 *
 * @param array $rows  pg_calendar_event_back_rows() of the cancelled date
 * @param array $other array(pg_calendar_event_text_key() => numbers of the event's
 *                     other dates still to come on which it holds a place)
 * @return array people (lists of email, phone, language, orders by id with
 *               number, state, places; other), unreachable, the rows nobody
 *               can be told by, and rows, every one of them
 */
function pg_calendar_event_back_people(array $rows, array $other = array())
{
    $people = array();
    $unreachable = array();
    $newest = array();

    foreach ($rows as $row) {
        $order_id = (int) $row['order_id'];

        $key = pg_calendar_event_text_key($row);

        if ($key === '') {
            $unreachable[] = $row;
            continue;
        }

        if (!isset($people[$key])) {
            $people[$key] = array('email' => (string) $row['email'], 'phone' => (string) ($row['number'] ?? ''), 'language' => '', 'orders' => array(), 'other' => array_values($other[$key] ?? array()));
            $newest[$key] = 0;
        }

        if ($order_id >= $newest[$key]) {
            $newest[$key] = $order_id;
            $people[$key]['language'] = (string) $row['language'];
        }

        $now = pg_calendar_event_back_state($row);
        $was = $people[$key]['orders'][$order_id] ?? array('number' => (string) $row['order_number'], 'state' => $now['state'], 'places' => 0);
        $was['places'] += $now['places'];
        $was['state'] = ($now['state'] === 'held') ? 'held' : $was['state'];
        $people[$key]['orders'][$order_id] = $was;
    }

    return array('people' => array_values($people), 'unreachable' => $unreachable, 'rows' => array_values($rows));
}

/**
 * Whom Unremove can tell: those who held a place when the date was
 * cancelled, or, where nothing was kept of them, those who hold one now.
 *
 * @param int $event_id
 * @param int $number
 * @return array pg_calendar_event_back_people(), empty for a date already
 *               over and with commerce off
 */
function pg_calendar_event_back_found($event_id, $number)
{
    $none = array('people' => array(), 'unreachable' => array(), 'rows' => array());
    $event = get_calendar_event((int) $event_id, (int) $number);

    if ((defined('ECOMMERCE') && (ECOMMERCE != true)) || !is_array($event) || ((int) strtotime((string) $event['end_date_and_time']) < time())) {
        return $none;
    }

    $kept = pg_calendar_event_back_parse(pg_config_text(pg_calendar_event_back_name($event_id, $number)));
    $rows = pg_calendar_event_back_rows($event_id, $number, $kept);

    // A reservation staff moved to another date since is no place of this one.
    if ($kept !== null) {
        $rows = pg_calendar_event_back_stayed($rows, $number, pg_stock_notify_event_shared($event));
    }

    if ($kept === null) {
        $rows = array_filter($rows, function ($row) {
            return pg_calendar_event_back_state($row)['state'] === 'held';
        });
    }

    if (!$rows) {
        return $none;
    }

    $side = pg_calendar_event_notice_side($event_id);
    $other = array();

    foreach ($side['shared'] ? array() : pg_calendar_event_back_rows($event_id, null, null) as $row) {
        $date = (int) $row['recurrence_number'];

        if (($date !== (int) $number) && (pg_calendar_event_text_key($row) !== '') && (pg_calendar_event_back_state($row)['state'] === 'held')
            && (($side['windows'][$date][1] ?? 0) >= time())) {
            $other[pg_calendar_event_text_key($row)][$date] = $date;
        }
    }

    return pg_calendar_event_back_people($rows, $other);
}

/**
 * What each order holds of the date now, one sentence an order. Pure but for
 * lang().
 *
 * @param array $orders the orders of one of pg_calendar_event_back_people()
 * @return string[] plain text
 */
function pg_calendar_event_back_lines(array $orders)
{
    $lines = array();

    foreach ($orders as $order) {
        if ($order['state'] === 'held') {
            $lines[] = lang(array('string' => 'Order #{var:1}: your reservation still stands. Places: {var:2}.', 'vars' => array($order['number'], max(1, (int) $order['places']))));
        } elseif ($order['state'] === 'refunded') {
            $lines[] = lang(array('string' => 'Order #{var:1}: refunded, you no longer have a reservation.', 'vars' => array($order['number'])));
        } else {
            $lines[] = lang(array('string' => 'Order #{var:1}: cancelled, you no longer have a reservation.', 'vars' => array($order['number'])));
        }
    }

    return $lines;
}

/**
 * The message to one person, in the language held while it is called. Pure
 * but for lang().
 *
 * @param string $name        the event's name
 * @param array  $person      one of pg_calendar_event_back_people()
 * @param array  $side        pg_calendar_event_notice_side() with the date back
 * @param int    $number      the date's number
 * @param array  $tickets     the tickets page's address of each order that holds a place
 * @param string $site        the site's address
 * @param string $date_format
 * @param string $time_format
 * @return array subject and body (HTML)
 */
function pg_calendar_event_back_mail($name, array $person, array $side, $number, array $tickets, $site, $date_format, $time_format)
{
    $name = trim((string) preg_replace('/[\r\n]+/', ' ', (string) $name));
    $words = function (array $windows) use ($side, $date_format, $time_format) {
        return nl2br(h(implode("\n", pg_calendar_event_notice_dates($windows, $side, false, $date_format, $time_format))));
    };
    $lines = array_map('h', pg_calendar_event_back_lines($person['orders']));
    $states = array_column($person['orders'], 'state');
    $held = in_array('held', $states, true);

    $body = '<p>' . lang(array('string' => 'This date of {var:1} takes place after all:', 'vars' => array('<strong>' . h($name) . '</strong>'))) . '</p>'
        . '<p>' . $words(isset($side['windows'][(int) $number]) ? array($side['windows'][(int) $number]) : array())
        . (($side['place'] !== '') ? '<br>' . h($side['place']) : '') . '</p>'
        . '<p>' . implode('<br>', $lines) . '</p>';

    $other = array_values(array_intersect_key($side['windows'], array_flip($person['other'])));

    if ($other) {
        $body .= '<p>' . h(lang('You have a place on:')) . '<br>' . $words($other) . '</p>';
    }

    if ($states && !$held) {
        $body .= '<p>' . h(lang('To take part on this date, reserve again while places are left.')) . '</p>';
    }

    foreach ($tickets as $url) {
        $body .= '<p><a href="' . h($url) . '">' . h(lang('See your tickets')) . '</a></p>';
    }

    $body .= '<p>' . h(lang('For any question about your reservation, write to us:'))
        . ' <a href="' . h($site) . '">' . h($site) . '</a></p>';

    return array(
        'subject' => lang(array('string' => 'Takes place after all: {var:1}', 'vars' => array($name))),
        'body'    => $body,
    );
}

/**
 * Tells those found that the date takes place again, one message an address,
 * sent as pg_calendar_event_notice_send() sends. Called once the date is
 * back, by the request that put it back. A failure is logged and never
 * reaches the change, which is already saved.
 *
 * @param int    $event_id
 * @param int    $number
 * @param array  $found    pg_calendar_event_back_found()
 * @param string $log_user
 * @return array as pg_calendar_event_notice_send()
 */
function pg_calendar_event_back_send($event_id, $number, array $found, $log_user)
{
    $total = pg_calendar_event_back_total($found);
    $left = array_map('intval', array_column($found['unreachable'], 'order_id'));
    $result = array('people' => $total, 'told' => 0, 'texted' => 0, 'waiting' => 0, 'failed' => $total - count($found['people']), 'left' => array());

    if ($total === 0) {
        return $result;
    }

    $throws = pg_error_throws();
    pg_error_throws(true);
    $side = array('name' => '');

    try {
        $side = pg_calendar_event_notice_side($event_id);
        $job = pg_mail_job_alive();
        $mails = 0;

        foreach ($found['people'] as $person) {
            try {
                $mails += ($person['email'] !== '') ? 1 : 0;
                $went = ($person['email'] === '') ? pg_calendar_event_back_text($person, $side, $number) : pg_calendar_event_notice_post($person['email'], $person['language'], function () use ($person, $side, $number) {
                    $held = array_keys(array_filter($person['orders'], function ($order) {
                        return $order['state'] === 'held';
                    }));
                    $side['place'] = pg_calendar_event_notice_text($side['place']);

                    return pg_calendar_event_back_mail(
                        pg_calendar_event_notice_text($side['name']), $person, $side, $number,
                        pg_calendar_event_notice_tickets($held), URL_SCHEME . HOSTNAME_SETTING . PATH,
                        pg_sw_default_date_format('date'), pg_calendar_event_notice_time_format());
                }, $job, !$job && ($mails > PG_CALENDAR_EVENT_NOTICE_INLINE));
            } catch (Throwable $error) {
                error_log('Pinegrap event notice: ' . $error->getMessage());
                $went = 'failed';
            }

            $result[$went]++;

            if ($went === 'failed') {
                $left = array_merge($left, array_keys($person['orders']));
            }
        }

        $result['left'] = pg_calendar_event_text_left_of($found['rows'], $left);
    } catch (Throwable $error) {
        error_log('Pinegrap event notice: ' . $error->getMessage());
        $result['failed'] = $total - $result['told'] - $result['texted'] - $result['waiting'];
    } finally {
        pg_error_throws($throws);
    }

    pg_calendar_event_notice_log($side['name'], $result, $log_user);

    return $result;
}

/**
 * How many people Unremove finds: those it can tell and those staff have to
 * call. Pure.
 *
 * @param array $found pg_calendar_event_back_found()
 * @return int
 */
function pg_calendar_event_back_total(array $found)
{
    return count($found['people']) + count(pg_calendar_event_text_left($found['unreachable']));
}

/**
 * Texts one person that the date takes place again.
 *
 * @param array $person one of pg_calendar_event_back_people()
 * @param array $side   pg_calendar_event_notice_side() with the date back
 * @param int   $number the date's number
 * @return string texted or failed
 */
function pg_calendar_event_back_text(array $person, array $side, $number)
{
    $windows = isset($side['windows'][(int) $number]) ? array($side['windows'][(int) $number]) : array();

    return pg_calendar_event_text_post($person['phone'], $person['language'], function () use ($person, $side, $windows) {
        return pg_calendar_event_text_back(
            ORGANIZATION_NAME, pg_calendar_event_notice_text($side['name']),
            implode(', ', pg_calendar_event_notice_dates($windows, $side, false, pg_sw_default_date_format('date'), pg_calendar_event_notice_time_format())),
            pg_calendar_event_back_lines($person['orders']));
    }, $windows ? $windows[0][1] : 0);
}

/**
 * What staff read after a date was put back. Plain text.
 *
 * @param int        $total people who can be told
 * @param array|null $sent  pg_calendar_event_back_send(), null when staff did not ask for it
 * @return array notices and warnings
 */
function pg_calendar_event_back_words($total, $sent)
{
    if (!is_array($sent)) {
        $text = pg_calendar_event_returned_text($total);

        return array('notices' => array(), 'warnings' => ($text !== '') ? array($text) : array());
    }

    $words = pg_calendar_event_notice_words(0, true, true, array('told' => 0, 'texted' => 0) + $sent);

    if ($sent['told'] > 0) {
        $words['notices'][] = lang(array('string' => 'People told by e-mail that the date takes place again: {var:1}.', 'vars' => array((int) $sent['told'])));
    }

    if (($sent['texted'] ?? 0) > 0) {
        $words['notices'][] = lang(array('string' => 'People told by text message that the date takes place again: {var:1}.', 'vars' => array((int) $sent['texted'])));
    }

    return $words;
}

/**
 * The question Unremove asks before it puts a date back whose people can be
 * told, as pg_calendar_event_notice_remove_question().
 *
 * @param string $name    the event's name
 * @param string $when    the date in words
 * @param int    $total   people who can be told
 * @param array  $request pg_calendar_event_exception_request()
 * @return string HTML
 */
function pg_calendar_event_back_question($name, $when, $total, array $request)
{
    return pg_calendar_event_notice_question($name, $when, 'delete', $request,
        pg_calendar_event_returned_text($total), pg_calendar_event_returned_text($total, true, pg_calendar_event_texts_on()),
        lang('Unremove'), 'pg-button-fill');
}
