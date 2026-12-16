<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The My goals card: up to twelve goals the person set, each a ring with
 * how far they are over its day, week, month, quarter or year and whether
 * they are ahead of the time gone by. Goals are kept in the person's layout and saved by the card
 * through dashboard_personal_save (includes/dashboard/v2/personal.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

/**
 * The query counting a goal's metric from a time on, for the metrics this
 * file counts itself: revenue, the shop's and the members' metrics and
 * every narrowed one. Amounts come in base minor units through $base
 * (pg_order_base_sql() on the site). Pure.
 *
 * revenue:       the base total of complete and exported orders.
 * customers:     new customers (the folded billing e-mail, else the contact,
 *                as the Customers Report keys them) whose first complete or
 *                exported order falls in the span.
 * aov:           the base total of complete and exported orders and their
 *                count, as two columns; narrowed, the group's lines of the
 *                orders holding one.
 * returns:       return requests made in the span, whatever became of them.
 * members:       accounts of the User role made in the span (user_created;
 *                0 on accounts older than the stamp).
 * narrowed:      form entries of one form, orders holding a line of one
 *                product group and the revenue of those lines (price times
 *                quantity, before tax and shipping), the views of one page
 *                (the hourly rollup from the span's first hour on); the
 *                comments on a page are counted by pg_dashboard_v2_goal_value().
 *
 * @param string   $metric a key of pg_dashboard_v2_goal_metrics()
 * @param int      $since  unix time
 * @param int      $only   the record a goal narrows to, 0 for none
 * @param callable $base   (string $expr) => SQL of the amount in base
 * @return string|null SQL; null for a metric counted elsewhere
 */
function pg_dashboard_v2_goal_sql($metric, $since, $only, $base)
{
    $since = (int) $since;
    $only = (int) $only;
    $narrowing = pg_dashboard_v2_goal_narrowing();
    $narrowed = ($only > 0) && isset($narrowing[$metric]);
    $done = "orders.status IN ('complete', 'exported') AND orders.order_date >= " . $since;
    $in_group = "order_items.product_id IN (SELECT product FROM products_groups_xref WHERE product_group = " . $only . ")";
    $line = "order_items.price * order_items.quantity";

    switch ((string) $metric) {
        case 'customers':
            $key = "IF(TRIM(orders.billing_email_address) <> '', LOWER(TRIM(orders.billing_email_address)), CONCAT('#', orders.contact_id))";
            return "SELECT COUNT(*) FROM (SELECT " . $key . " AS customer, MIN(orders.order_date) AS first FROM orders"
                . " WHERE orders.status IN ('complete', 'exported') AND orders.order_date > 0"
                . " AND (TRIM(orders.billing_email_address) <> '' OR orders.contact_id > 0)"
                . " GROUP BY customer HAVING first >= " . $since . ") AS firsts";
        case 'returns':
            return "SELECT COUNT(*) FROM order_returns WHERE requested_at >= " . $since;
        case 'members':
            return "SELECT COUNT(*) FROM user WHERE user_role = 3 AND user_created >= " . $since;
        case 'aov':
            if ($narrowed) {
                return "SELECT COALESCE(SUM(" . $base($line) . "), 0) AS amount, COUNT(DISTINCT orders.id) AS orders"
                    . " FROM order_items INNER JOIN orders ON orders.id = order_items.order_id WHERE " . $done . " AND " . $in_group;
            }
            return "SELECT COALESCE(SUM(" . $base('orders.total') . "), 0) AS amount, COUNT(*) AS orders FROM orders WHERE " . $done;
        case 'revenue':
            if (!$narrowed) {
                return "SELECT COALESCE(SUM(" . $base('orders.total') . "), 0) FROM orders WHERE " . $done;
            }
            break;
    }

    if (!$narrowed) {
        return null;
    }

    switch ((string) $metric) {
        case 'forms':
            return "SELECT COUNT(*) FROM forms WHERE complete = '1' AND page_id = " . $only . " AND submitted_timestamp >= " . $since;
        case 'orders':
            return "SELECT COUNT(DISTINCT orders.id) FROM orders INNER JOIN order_items ON order_items.order_id = orders.id"
                . " WHERE orders.status != 'incomplete' AND orders.order_date >= " . $since . " AND " . $in_group;
        case 'revenue':
            return "SELECT COALESCE(SUM(" . $base($line) . "), 0) FROM order_items INNER JOIN orders ON orders.id = order_items.order_id"
                . " WHERE " . $done . " AND " . $in_group;
        case 'visits':
            $day = date('Y-m-d', $since);
            return "SELECT COALESCE(SUM(views), 0) FROM visitor_content_hourly WHERE page_id = " . $only
                . " AND (stat_date > '" . $day . "' OR (stat_date = '" . $day . "' AND stat_hour >= " . (int) date('G', $since) . "))";
    }

    return null;
}

/**
 * The average of an amount over a count, minor units turned into whole
 * ones; 0 with no count. Pure.
 *
 * @param int|float $amount minor units
 * @param int       $count
 * @return int
 */
function pg_dashboard_v2_goal_average($amount, $count)
{
    return ((int) $count > 0) ? (int) round(((float) $amount) / (int) $count / 100) : 0;
}

/**
 * What a goal's metric counted from a time on. The caller checks the gate.
 *
 * @param string $metric a key of pg_dashboard_v2_goal_metrics()
 * @param array  $user
 * @param int    $since  unix time
 * @param int    $only   the record the goal narrows to, 0 for none
 * @return int revenue and average order value in whole units of the base
 *             currency, else a count
 */
function pg_dashboard_v2_goal_value($metric, $user, $since, $only = 0)
{
    $base = function ($expr) {
        return pg_order_base_sql($expr);
    };

    if ($metric === 'aov') {
        $row = db_item(pg_dashboard_v2_goal_sql($metric, $since, $only, $base));
        return is_array($row) ? pg_dashboard_v2_goal_average($row['amount'] ?? 0, $row['orders'] ?? 0) : 0;
    }

    $sql = pg_dashboard_v2_goal_sql($metric, $since, $only, $base);

    if ($metric === 'revenue') {
        // Totals are stored in minor units of the currency each order was
        // charged in, read here in base; the goal's target is typed in
        // whole units.
        return (int) round(((float) db_value($sql)) / 100);
    }

    if ($metric === 'comments') {
        // The chip's own conditions, on one page.
        if ((int) $only <= 0) {
            return (int) pg_dashboard_v2_chip_count($metric, $user, $since);
        }
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
        return (int) db_value("SELECT COUNT(*) FROM comments LEFT JOIN page ON comments.page_id = page.page_id WHERE comments.page_id = " . (int) $only . " AND comments.created_timestamp >= " . (int) $since . " AND " . pg_form_reply_out_sql() . pg_comment_live_page_sql(pg_recycle_bin_folder_ids()));
    }

    if ($sql !== null) {
        return (int) db_value($sql);
    }

    return (int) pg_dashboard_v2_chip_count($metric, $user, $since);
}

/**
 * The names of the records goals narrow to, by kind and id.
 *
 * @param array $goals cleaned goals
 * @return array "kind:id" => name
 */
function pg_dashboard_v2_goal_only_names($goals)
{
    $narrowing = pg_dashboard_v2_goal_narrowing();
    $ids = array('page' => array(), 'product_group' => array());

    foreach ($goals as $goal) {
        if (!empty($goal['only']) && isset($narrowing[$goal['metric']])) {
            // A form is a page.
            $ids[($narrowing[$goal['metric']] === 'product_group') ? 'product_group' : 'page'][] = (int) $goal['only'];
        }
    }

    $names = array();

    if ($ids['page']) {
        foreach ((array) db_items("SELECT page_id AS id, page_name AS name FROM page WHERE page_id IN (" . implode(',', array_unique($ids['page'])) . ")") as $row) {
            $names['form:' . $row['id']] = $names['page:' . $row['id']] = (string) $row['name'];
        }
    }

    if ($ids['product_group']) {
        foreach ((array) db_items("SELECT id, name FROM product_groups WHERE id IN (" . implode(',', array_unique($ids['product_group'])) . ")") as $row) {
            $names['product_group:' . $row['id']] = (string) $row['name'];
        }
    }

    return $names;
}

/**
 * A goal's figure as text: money for revenue and the average order
 * value, a number for the rest.
 *
 * @param string $metric
 * @param int    $value
 * @return string plain text
 */
function pg_dashboard_v2_goal_text($metric, $value)
{
    if (($metric === 'revenue') || ($metric === 'aov')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
        $symbol = defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '';
        return html_entity_decode(pg_format_money($value, $symbol), ENT_QUOTES, 'UTF-8');
    }

    return pg_format_number($value, 0);
}

/**
 * The time a goal's span has left, as text: hours under a day, days after.
 *
 * @param int $seconds
 * @return string plain text
 */
function pg_dashboard_v2_goal_left($seconds)
{
    if ($seconds < 86400) {
        $hours = max(1, (int) ceil($seconds / 3600));
        return lang(array('string' => '{var:1} hour{suffix:1} left', 'vars' => pg_format_number($hours, 0), 'suffix' => array(($hours === 1) ? '' : 's')));
    }

    $days = (int) ceil($seconds / 86400);

    return lang(array('string' => '{var:1} day{suffix:1} left', 'vars' => pg_format_number($days, 0), 'suffix' => array(($days === 1) ? '' : 's')));
}

/**
 * The spans the goal form offers, by key.
 *
 * @return array key => label
 */
function pg_dashboard_v2_goal_span_labels()
{
    return array(
        'day'     => lang('Today'),
        'week'    => lang('This week'),
        'month'   => lang('This month'),
        'quarter' => lang('This quarter'),
        'year'    => lang('This year'),
    );
}

function pg_dashboard_v2_card_goals($user, $period, $compare)
{
    $allowed = pg_dashboard_v2_goal_metrics_allowed($user);
    $metrics = pg_dashboard_v2_goal_metrics();
    $narrowing = pg_dashboard_v2_goal_narrowing();
    $now = time();
    $goals = array();
    $stored = pg_dashboard_v2_goals_clean(pg_dashboard_v2_personal($user, 'goals'), array_keys($metrics));
    $names = pg_dashboard_v2_goal_only_names($stored);

    // A goal on a metric the person can no longer count stays stored and is
    // only left out here.
    foreach ($stored as $i => $goal) {
        if (!in_array($goal['metric'], $allowed, true)) {
            continue;
        }

        $only = (int) ($goal['only'] ?? 0);
        $span = pg_dashboard_v2_goal_span($goal['span'], $now);
        $value = pg_dashboard_v2_goal_value($goal['metric'], $user, $span['start'], $only);
        $progress = pg_dashboard_v2_goal_progress($value, $goal['target'], ($now - $span['start']) / max(1, $span['end'] - $span['start']));
        $left = pg_dashboard_v2_goal_left($span['end'] - $now);
        $target = pg_dashboard_v2_goal_text($goal['metric'], $goal['target']);

        switch ($progress['state']) {
            case 'done':
                $note = lang('Reached');
                $tone = 'good';
                break;
            case 'ahead':
                $note = lang('On track') . ' · ' . $left;
                $tone = 'good';
                break;
            default:
                $note = lang('Behind') . ' · ' . $left;
                $tone = 'warn';
        }

        // A record gone since the goal was set counts nothing and is named
        // as gone; the next goal save drops the goal.
        $only_text = '';

        if ($only > 0) {
            $only_name = $names[$narrowing[$goal['metric']] . ':' . $only] ?? '';
            $only_text = ($only_name === '') ? lang('Only for a record that was deleted') : lang(array('string' => 'Only for {var:1}', 'vars' => $only_name));
        }

        $goals[] = array(
            'index'  => $i,
            'name'   => $goal['name'],
            'only'   => $only_text,
            'value'  => pg_dashboard_v2_goal_text($goal['metric'], $value),
            'of'     => lang(array('string' => 'of {var:1}', 'vars' => $target)),
            'pct'    => lang(array('string' => '{var:1}%', 'vars' => pg_format_number($progress['pct'], 0))),
            'ring'   => $progress['ring'],
            'note'   => $note,
            'tone'   => $tone,
            'label'  => lang(array('string' => '{var:1}: {var:2} of {var:3}', 'vars' => array($goal['name'], pg_format_number($progress['pct'], 0) . '%', $target))) . (($only_text === '') ? '' : ' · ' . $only_text),
        );
    }

    $choices = array();
    $narrow = array();

    foreach ($allowed as $key) {
        $choices[$key] = $metrics[$key]['label'];

        if (isset($narrowing[$key])) {
            $narrow[$key] = $narrowing[$key];
        }
    }

    return array('status' => 'success', 'data' => array(
        'goals'   => $goals,
        'stored'  => $stored,
        'metrics' => $choices,
        'narrow'  => $narrow,
        'spans'   => pg_dashboard_v2_goal_span_labels(),
        'most'    => PG_DASHBOARD_V2_MAX_GOALS,
        'locked'  => pg_dashboard_v2_locked_for($user),
        'labels'  => array(
            'none'   => lang('No goals yet. Set one and see how far you are.'),
            'add'    => lang('Add goal'),
            'name'   => lang('Goal name'),
            'named'  => lang('Please enter a name.'),
            'metric' => lang('What it counts'),
            'target' => lang('Target value'),
            'span'   => lang('Period'),
            'save'   => lang('Save'),
            'cancel' => lang('Cancel'),
            'remove' => lang('Remove goal {var:1}'),
            'move'   => lang('Move goal {var:1}'),
            'hint'   => lang('Drag a goal, or move it with the arrow keys on its grip.'),
            'place'  => lang('Position {position} of {total}'),
            'more'   => lang('+{var:1} more'),
            'all'    => lang('Show all {var:1} goals'),
            'title'  => lang('My goals'),
            'close'  => lang('Close'),
            'failed' => lang('The change could not be saved.'),
            'only'   => lang('Only for'),
            'every'  => lang('Count everything'),
            'nothing' => lang('Nothing found.'),
            'find'   => array(
                'form'          => lang('Search forms'),
                'product_group' => lang('Search product groups'),
                'page'          => lang('Search pages'),
            ),
        ),
    ));
}
