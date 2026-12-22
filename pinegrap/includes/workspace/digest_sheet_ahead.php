<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest sheet's wider rows: tasks of the digest's
 * channel overdue or due today, form submissions unread for over a day
 * (topic "tasks"); products whose stock ends within a week at the last 30
 * days' pace, coupons and campaigns ending within three days (topic
 * "stock"). Read with the asker's rights and no assistant, as the rest of
 * the sheet (digest_sheet.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The days of sales a product's stock is laid against. */
define('WS_DIGEST_SHEET_PACE_DAYS', 30);

/** A product whose stock lasts this many days or fewer at its pace is a row. */
define('WS_DIGEST_SHEET_STOCK_DAYS', 7);

/** A coupon or campaign ending within this many days is a row. */
define('WS_DIGEST_SHEET_OFFER_DAYS', 3);

/**
 * The whole days from today to a date in the site's zone: 0 today, 1
 * tomorrow, below 0 gone by; null for no date. Pure.
 *
 * @param string $date Y-m-d
 * @param int    $now
 * @return int|null
 */
function ws_digest_sheet_days_to($date, $now)
{
    $date = (string) $date;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ($date === '0000-00-00')) {
        return null;
    }

    $then = new DateTime($date);
    $today = new DateTime(date('Y-m-d', (int) $now));
    $diff = $today->diff($then);

    return $diff->invert ? -(int) $diff->days : (int) $diff->days;
}

/**
 * A count of days in words: today, tomorrow, in N days, N days ago. Pure.
 *
 * @param int $days ws_digest_sheet_days_to()
 * @return string
 */
function ws_digest_sheet_days_words($days)
{
    $days = (int) $days;

    if ($days === 0) {
        return 'today';
    }

    if ($days === 1) {
        return 'tomorrow';
    }

    if ($days === -1) {
        return 'yesterday';
    }

    return ($days > 0) ? 'in ' . $days . ' days' : abs($days) . ' days ago';
}

/**
 * The rows of a list, the first WS_DIGEST_SHEET_NAMED each in its own row,
 * then how many more. Pure.
 *
 * @param array[]  $rows ws_digest_sheet_row(), in the order to name them
 * @param callable $more function (int $count): array, the row of the rest
 * @return array[]
 */
function ws_digest_sheet_named($rows, $more)
{
    $rows = array_values((array) $rows);
    $out = array_slice($rows, 0, WS_DIGEST_SHEET_NAMED);
    $rest = count($rows) - WS_DIGEST_SHEET_NAMED;

    if ($rest > 0) {
        $out[] = $more($rest);
    }

    return $out;
}

/**
 * The task rows: overdue tasks wait (the longest overdue first), tasks due
 * today are ahead (the earliest hour first); five of each, then how many
 * more. A task due later is no row. Pure.
 *
 * @param array[] $tasks id, title, due_date (Y-m-d), due_time (H:i:s or '')
 * @param int     $now
 * @return array[]
 */
function ws_digest_sheet_task_rows($tasks, $now)
{
    $late = array();
    $today = array();
    $clock = date('H:i:s', (int) $now);

    foreach ((array) $tasks as $task) {
        $days = ws_digest_sheet_days_to((string) ($task['due_date'] ?? ''), $now);

        if (($days === null) || ($days > 0)) {
            continue;
        }

        $time = (string) ($task['due_time'] ?? '');
        $time = preg_match('/^\d{2}:\d{2}/', $time) ? substr($time, 0, 5) : '';
        $title = ws_digest_sheet_name($task['title'] ?? '');
        $tag = '<#task:' . (int) $task['id'] . '>';
        $named = 'Task' . (($title !== '') ? ' "' . $title . '"' : '');

        // Due today at an hour gone by is late already.
        if (($days < 0) || (($time !== '') && ($time . ':00' <= $clock))) {
            $late[] = array('sort' => (string) $task['due_date'] . ' ' . $time, 'row' => ws_digest_sheet_row('waiting', 'tasks',
                $named . ' is overdue: it was due ' . ws_digest_sheet_days_words($days) . (($time !== '') ? ' at ' . $time : '') . '.', $tag));
        } else {
            $today[] = array('sort' => ($time !== '') ? $time : '99:99', 'row' => ws_digest_sheet_row('ahead', 'tasks',
                $named . ' is due today' . (($time !== '') ? ' at ' . $time : '') . '.', $tag));
        }
    }

    $by_sort = function ($a, $b) {
        return strcmp($a['sort'], $b['sort']);
    };
    usort($late, $by_sort);
    usort($today, $by_sort);

    return array_merge(
        ws_digest_sheet_named(array_column($late, 'row'), function ($more) {
            return ws_digest_sheet_row('waiting', 'tasks', $more . ' more overdue ' . (($more === 1) ? 'task' : 'tasks') . ' besides these.');
        }),
        ws_digest_sheet_named(array_column($today, 'row'), function ($more) {
            return ws_digest_sheet_row('ahead', 'tasks', $more . ' more ' . (($more === 1) ? 'task is' : 'tasks are') . ' due today besides these.');
        })
    );
}

/**
 * The form rows: one a form, its submissions unread for over a day, their
 * count and the oldest one's age, the oldest one's tag. Never a field of a
 * submission. Pure.
 *
 * @param array[] $forms name, count, oldest (submitted time), oldest_id
 * @param int     $now
 * @return array[]
 */
function ws_digest_sheet_form_rows($forms, $now)
{
    $rows = array();

    foreach ((array) $forms as $form) {
        $count = (int) ($form['count'] ?? 0);

        if ($count <= 0) {
            continue;
        }

        $name = ws_digest_sheet_name($form['name'] ?? '');

        $rows[] = ws_digest_sheet_row('waiting', 'tasks', sprintf(
            'Form%s: %d %s unread for over a day; the oldest has waited %s.',
            ($name !== '') ? ' "' . $name . '"' : '',
            $count,
            ($count === 1) ? 'submission' : 'submissions',
            ws_digest_sheet_age((int) $form['oldest'], $now)
        ), ((int) ($form['oldest_id'] ?? 0) > 0) ? '<#form:' . (int) $form['oldest_id'] . '>' : '');
    }

    return ws_digest_sheet_named($rows, function ($more) {
        return ws_digest_sheet_row('waiting', 'tasks', $more . ' more ' . (($more === 1) ? 'form holds' : 'forms hold') . ' submissions unread for over a day.');
    });
}

/**
 * How many days a stock lasts at the pace of the last 30 days' sales; null
 * when nothing sold or nothing is left. Pure.
 *
 * @param int $stock
 * @param int $sold  in WS_DIGEST_SHEET_PACE_DAYS days
 * @return float|null
 */
function ws_digest_sheet_stock_days($stock, $sold)
{
    if (((int) $stock <= 0) || ((int) $sold <= 0)) {
        return null;
    }

    return (float) $stock / ((float) $sold / WS_DIGEST_SHEET_PACE_DAYS);
}

/**
 * The stock rows: products sold in the last 30 days whose stock ends within
 * WS_DIGEST_SHEET_STOCK_DAYS days at that pace, the soonest first; five,
 * then how many more. Pure.
 *
 * @param array[] $products id, name, stock, sold
 * @return array[]
 */
function ws_digest_sheet_stock_rows($products)
{
    $found = array();

    foreach ((array) $products as $product) {
        $days = ws_digest_sheet_stock_days((int) ($product['stock'] ?? 0), (int) ($product['sold'] ?? 0));

        if (($days === null) || ($days > WS_DIGEST_SHEET_STOCK_DAYS)) {
            continue;
        }

        $name = ws_digest_sheet_name($product['name'] ?? '');
        $left = max(1, (int) floor($days));
        $found[] = array('days' => $days, 'row' => ws_digest_sheet_row('ahead', 'stock', sprintf(
            'Product%s: %d left, which lasts about %d %s at the last %d days\' pace (%d sold).',
            ($name !== '') ? ' "' . $name . '"' : '',
            (int) $product['stock'],
            $left,
            ($left === 1) ? 'day' : 'days',
            WS_DIGEST_SHEET_PACE_DAYS,
            (int) $product['sold']
        ), '<#product:' . (int) $product['id'] . '>'));
    }

    usort($found, function ($a, $b) {
        return ($a['days'] < $b['days']) ? -1 : (($a['days'] > $b['days']) ? 1 : 0);
    });

    return ws_digest_sheet_named(array_column($found, 'row'), function ($more) {
        return ws_digest_sheet_row('ahead', 'stock', $more . ' more ' . (($more === 1) ? 'product runs' : 'products run') . ' out within a week besides these.');
    });
}

/**
 * The rows of coupons (an offer that asks for its code) and campaigns (one
 * that does not) ending within WS_DIGEST_SHEET_OFFER_DAYS days, the soonest
 * first; five, then how many more. Pure.
 *
 * @param array[] $offers id, code, description, require_code, end_date (Y-m-d)
 * @param int     $now
 * @return array[]
 */
function ws_digest_sheet_offer_rows($offers, $now)
{
    $found = array();

    foreach ((array) $offers as $offer) {
        $days = ws_digest_sheet_days_to((string) ($offer['end_date'] ?? ''), $now);

        if (($days === null) || ($days < 0) || ($days > WS_DIGEST_SHEET_OFFER_DAYS)) {
            continue;
        }

        $coupon = !empty($offer['require_code']);
        $name = ws_digest_sheet_name($coupon ? ($offer['code'] ?? '') : ($offer['description'] ?? ''));

        if ($name === '') {
            $name = ws_digest_sheet_name($offer['code'] ?? '');
        }

        $found[] = array('sort' => (string) $offer['end_date'] . sprintf('%010d', (int) $offer['id']), 'row' => ws_digest_sheet_row('ahead', 'stock',
            ($coupon ? 'Coupon' : 'Campaign') . (($name !== '') ? ' "' . $name . '"' : '') . ' ends ' . ws_digest_sheet_days_words($days) . ' (its last day is ' . $offer['end_date'] . ').',
            '<#offer:' . (int) $offer['id'] . '>'));
    }

    usort($found, function ($a, $b) {
        return strcmp($a['sort'], $b['sort']);
    });

    return ws_digest_sheet_named(array_column($found, 'row'), function ($more) {
        return ws_digest_sheet_row('ahead', 'stock', $more . ' more ' . (($more === 1) ? 'coupon or campaign ends' : 'coupons and campaigns end') . ' within three days besides these.');
    });
}

/**
 * May the asker read the tasks of the digest's channel?
 *
 * @param array $asker
 * @param int   $channel_id
 * @return bool
 */
function ws_digest_sheet_tasks_readable($asker, $channel_id)
{
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;

    return $channel && ws_can_read_channel($asker, $channel);
}

/**
 * May the asker's unread form submissions be read here? Only for a manager
 * or above: the folder rule of Submitted Forms (check_edit_access()) reads
 * the signed-in session, which a digest written at its hour has not.
 *
 * @param array  $asker
 * @param string $agent ai or claude
 * @return bool
 */
function ws_digest_sheet_forms_readable($asker, $agent = 'ai')
{
    return !empty($asker['forms']) && ((int) $asker['role'] < 3) && isset(ws_digest_sheet_readable($asker, $agent)['form']);
}

/**
 * The query of a channel's open tasks due today or before, binned tasks
 * left out (ws_task_live_sql()), so a deleted task is never overdue.
 *
 * @param int $channel_id
 * @param int $now
 * @return string SQL
 */
function ws_digest_sheet_tasks_sql($channel_id, $now)
{
    return "SELECT id, title, due_date, due_time FROM ws_tasks
        WHERE channel_id = '" . (int) $channel_id . "' AND status NOT IN ('done', 'cancelled')
            AND due_date IS NOT NULL AND due_date > '1000-01-01' AND due_date <= '" . e(date('Y-m-d', (int) $now)) . "'
            AND " . ws_task_live_sql() . "
        ORDER BY due_date ASC, id ASC LIMIT 200";
}

/**
 * Tasks and deadlines: the tasks of the digest's channel overdue or due
 * today, and the submissions of each form unread for over a day.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array[]
 */
function ws_digest_sheet_tasks($asker, $now, $agent = 'ai')
{
    $rows = array();
    $channel_id = (int) (ws_digest_config()['channel_id'] ?? 0);

    if (ws_digest_sheet_tasks_readable($asker, $channel_id)) {
        $rows = ws_digest_sheet_task_rows((array) db_items(ws_digest_sheet_tasks_sql($channel_id, $now)), $now);
    }

    if (ws_digest_sheet_forms_readable($asker, $agent)) {
        $rows = array_merge($rows, ws_digest_sheet_form_rows(ws_digest_sheet_forms_unread($asker, $now), $now));
    }

    return $rows;
}

/**
 * The asker's unread submissions older than a day, by form: the bell's read
 * state (pg_form_unread_condition()), as the main menu's Forms count.
 *
 * @param array $asker
 * @param int   $now
 * @return array[] name, count, oldest, oldest_id
 */
function ws_digest_sheet_forms_unread($asker, $now)
{
    if (!function_exists('pg_form_unread_condition')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
    }

    if (!function_exists('pg_notification_reads_available')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
    }

    $found = (array) db_items("SELECT forms.page_id, MAX(c.form_name) AS name, COUNT(*) AS count, MIN(forms.submitted_timestamp) AS oldest, MIN(forms.id) AS oldest_id
        FROM forms
        LEFT JOIN custom_form_pages c ON c.page_id = forms.page_id
        WHERE " . pg_form_unread_condition((int) $asker['id'], pg_notification_reads_available(), pg_notification_targets_available()) . "
            AND forms.submitted_timestamp <= '" . ((int) $now - 86400) . "'
        GROUP BY forms.page_id
        ORDER BY oldest ASC LIMIT 50");
    $out = array();

    foreach ($found as $row) {
        $out[] = array('name' => (string) $row['name'], 'count' => (int) $row['count'], 'oldest' => (int) $row['oldest'], 'oldest_id' => (int) $row['oldest_id']);
    }

    return $out;
}

/**
 * Stock and campaigns: products running out at the last 30 days' pace, for
 * whoever reads products; coupons and campaigns ending, for whoever reads
 * offers.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array[]
 */
function ws_digest_sheet_stock($asker, $now, $agent = 'ai')
{
    $readable = ws_digest_sheet_readable($asker, $agent);
    $rows = array();

    if (isset($readable['product'])) {
        $bin = pg_schema_has('products', 'recycled') ? ' AND p.recycled = 0' : '';
        // cancelled_at is NULL on an order never cancelled.
        $cancelled = pg_schema_has('orders', 'cancelled_at') ? ' AND COALESCE(o.cancelled_at, 0) = 0' : '';
        $products = (array) db_items("SELECT p.id, p.name, p.inventory_quantity AS stock, SUM(oi.quantity) AS sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            INNER JOIN products p ON p.id = oi.product_id
            WHERE o.status IN ('complete', 'exported')" . $cancelled . "
                AND o.order_date >= '" . ((int) $now - (WS_DIGEST_SHEET_PACE_DAYS * 86400)) . "'
                AND p.enabled = 1 AND p.inventory = 1 AND p.inventory_quantity > 0" . $bin . "
            GROUP BY p.id, p.name, p.inventory_quantity
            LIMIT 500");
        $rows = ws_digest_sheet_stock_rows($products);
    }

    if (isset($readable['offer'])) {
        $offers = (array) db_items("SELECT id, code, description, require_code, end_date FROM offers
            WHERE status = 'enabled' AND end_date >= '" . e(date('Y-m-d', (int) $now)) . "'
                AND end_date <= '" . e(date('Y-m-d', strtotime('+' . WS_DIGEST_SHEET_OFFER_DAYS . ' days', strtotime(date('Y-m-d', (int) $now))))) . "'
            ORDER BY end_date ASC, id ASC LIMIT 100");
        $rows = array_merge($rows, ws_digest_sheet_offer_rows($offers, $now));
    }

    return $rows;
}
