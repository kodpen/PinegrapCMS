<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The work that waits from before the dashboard's window: orders not shipped
 * from before the To ship lane's 30 days and form submissions not answered
 * from before the last 24 hours. The lane and the Next up card name them in a
 * quiet line, each opening the list on what it counted.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The query of the older orders not shipped: the orders the Orders list's
 * quick filter "To ship" keeps, placed before the lane's window. An unpaid
 * bank transfer waits for its money and is not among them. Pure.
 *
 * @param int    $since   the window's first moment
 * @param string $to_ship pg_order_list_quick_sql('to_ship', ...)
 * @return string SQL answering n and oldest
 */
function pg_older_orders_sql($since, $to_ship)
{
    return "SELECT COUNT(*) AS n, MIN(orders.order_date) AS oldest
        FROM orders
        WHERE (orders.order_date < " . (int) $since . ") AND " . $to_ship;
}

/**
 * The Orders list on the older orders: "To ship" from the oldest one to the
 * day before the window. Pure.
 *
 * @param int $oldest order date of the oldest one
 * @param int $since  the window's first moment
 * @return string
 */
function pg_older_orders_url($oldest, $since)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    return pg_dashboard_list_url('view_orders.php', array(
        'reset' => 'true',
        'type'  => 'any',
        'quick' => 'to_ship'), (int) $oldest, (int) $since - 1);
}

/**
 * The older orders not shipped, as a line. Read once a page and kept in the
 * session for a minute, as the main menu's Orders count is: it goes through
 * the shop's whole history. That count, of the same orders over every
 * period, has the date of the oldest: when none is from before the window,
 * nothing more is read.
 *
 * @param int $since the lane's window (pg_dashboard_ops_shipping_scope())
 * @return array|null count, text, url; null when there is none
 */
function pg_older_orders_line($since)
{
    static $read = array();

    $since = (int) $since;
    $menu = pg_order_to_ship_menu_count();

    if (($menu['count'] < 1) || ($menu['oldest'] >= $since)) {
        return null;
    }

    if (!isset($read[$since])) {
        $kept = $_SESSION['software']['menu_counts']['older_to_ship'] ?? null;

        if (is_array($kept) && (($kept['since'] ?? 0) === $since) && (($kept['at'] ?? 0) > (time() - 60)) && (($kept['at'] ?? 0) <= time())) {
            $read[$since] = array('count' => (int) ($kept['count'] ?? 0), 'oldest' => (int) ($kept['oldest'] ?? 0));
        } else {
            $row = db_item(pg_older_orders_sql($since, pg_order_list_quick_sql('to_ship', date('Y-m-d'), pg_schema_has('orders', 'paid_at'), pg_shipment_rows_ready())));
            $read[$since] = array('count' => (int) ($row['n'] ?? 0), 'oldest' => (int) ($row['oldest'] ?? 0));

            if (isset($_SESSION)) {
                $_SESSION['software']['menu_counts']['older_to_ship'] = $read[$since] + array('since' => $since, 'at' => time());
            }
        }
    }

    return pg_older_waiting_line('orders', $read[$since]['count'], pg_older_orders_url($read[$since]['oldest'], $since));
}

/**
 * The condition of a submission older than the last 24 hours: the other side
 * of pg_submitted_form_list_recent_sql(). Pure.
 *
 * @param int $now
 * @return string SQL without bound values
 */
function pg_older_forms_sql($now)
{
    return '(forms.submitted_timestamp < ' . ((int) $now - 86400) . ')';
}

/**
 * The submitted forms list on the older submissions not answered: every
 * form, from the oldest one, no other filter. Pure.
 *
 * @param int $oldest submitted time of the oldest one
 * @param int $now
 * @return string
 */
function pg_older_forms_url($oldest, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    return pg_dashboard_list_url('view_submitted_forms.php', array(
        'advanced_filters' => 'false',
        'custom_form'      => '[All]',
        'query'            => '',
        'date_type'        => 'submitted',
        'unread'           => '0',
        'payment'          => 'any',
        'answered'         => 'no',
        'recent'           => 'older'), (int) $oldest, (int) $now - 86400);
}

/**
 * The submissions not answered from before the last 24 hours, as a line:
 * the forms the viewer may see alone (the list's folder rule).
 *
 * @param array $user the viewer (validate_user())
 * @param int   $now
 * @return array|null count, text, url; null when there is none
 */
function pg_older_forms_line($user, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $access = pg_submitted_form_list_access($user);
    $conditions = array(pg_submitted_form_list_unanswered_sql(), pg_older_forms_sql($now));

    if ($access['sql'] !== '') {
        $conditions[] = $access['sql'];
    }

    $result = db_q(
        'SELECT COUNT(*) AS n, MIN(forms.submitted_timestamp) AS oldest
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        WHERE ' . implode(' AND ', $conditions),
        $access['params']);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return pg_older_waiting_line('forms', (int) ($row['n'] ?? 0), pg_older_forms_url((int) ($row['oldest'] ?? 0), $now));
}

/**
 * One quiet line. Pure.
 *
 * @param string $kind  orders or forms
 * @param int    $count
 * @param string $url   the list holding what was counted
 * @return array|null count, text, url; null for none
 */
function pg_older_waiting_line($kind, $count, $url)
{
    $count = (int) $count;

    if ($count <= 0) {
        return null;
    }

    if ($kind === 'orders') {
        $string = ($count === 1) ? '{var:1} older order is not shipped either' : '{var:1} older orders are not shipped either';
    } else {
        $string = ($count === 1) ? '{var:1} older submission is not answered' : '{var:1} older submissions are not answered';
    }

    return array(
        'count' => $count,
        'text'  => lang(array('string' => $string, 'vars' => pg_format_number($count, 0))),
        'url'   => (string) $url,
    );
}
