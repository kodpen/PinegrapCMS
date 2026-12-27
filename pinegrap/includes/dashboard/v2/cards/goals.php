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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

/**
 * The query counting a goal's metric from a time on, for the metrics this
 * file counts itself: revenue, the shop's and the members' metrics and
 * every narrowed one. Amounts come in base minor units through $base
 * (pg_order_base_sql() on the site). Pure.
 *
 * revenue:       the base total of complete and exported orders.
 * customers:     new customers (the folded billing e-mail, else the contact,
 *                as the Customers Report keys them) whose first complete or
 *                exported order falls in the span. The orders a contact
 *                made before giving an address count with that address.
 * aov:           the base total of complete and exported orders and their
 *                count, as two columns; narrowed, the group's lines of the
 *                orders holding one.
 * returns:       return requests made in the span, whatever became of them.
 * members:       accounts of the User role made in the span (user_created;
 *                0 on accounts older than the stamp).
 * narrowed:      what visitors sent on one form, orders holding a line of one
 *                product group and the revenue of those lines (price times
 *                quantity, before tax and shipping; a recurring line that
 *                starts later is not charged and adds nothing, nor does a
 *                gift card, which counts when it is spent), the views of one
 *                page (the hourly rollup from the span's first hour on); the
 *                comments on a page are counted by pg_dashboard_v2_goal_value().
 *
 * @param string   $metric a key of pg_dashboard_v2_goal_metrics()
 * @param int      $since  unix time
 * @param int      $only   the record a goal narrows to, 0 for none
 * @param callable $base   (string $expr) => SQL of the amount in base
 * @param int[]    $cards  the gift card products (pg_gift_card_sale_products())
 * @param string   $own    pg_order_own_sale_sql(), for the counts of orders
 *                         and customers; revenue sums every order
 * @return string|null SQL; null for a metric counted elsewhere
 */
function pg_dashboard_v2_goal_sql($metric, $since, $only, $base, $cards = array(), $own = '')
{
    $since = (int) $since;
    $only = (int) $only;
    $narrowing = pg_dashboard_v2_goal_narrowing();
    $narrowed = ($only > 0) && isset($narrowing[$metric]);
    $done = "orders.status IN ('complete', 'exported') AND orders.order_date >= " . $since;
    $in_group = pg_dashboard_v2_goal_goods_sql($only);
    $goods = pg_dashboard_v2_goal_goods_sql($only, $cards);
    $line = pg_order_line_charged_sql(pg_line_amount_without_tax_sql("order_items.price * order_items.quantity", "order_items.tax_total"), $since);

    switch ((string) $metric) {
        case 'customers':
            $counted = "orders.status IN ('complete', 'exported') AND orders.order_date > 0" . $own;
            $given = "TRIM(orders.billing_email_address) <> ''";
            $address = "LOWER(TRIM(orders.billing_email_address))";
            // The address of a contact's earliest order that has one: the
            // order's date and id, ten digits each, sort before it.
            $joined = "SUBSTRING(MIN(CASE WHEN " . $given . " THEN CONCAT(LPAD(orders.order_date, 10, '0'), LPAD(orders.id, 10, '0'), " . $address . ") END), 21)";
            // Grouped twice instead of joined to each contact's address: a
            // join of two such lists has no index to go by. Only a contact
            // with an order without an address can move a first order.
            return "SELECT COUNT(*) FROM (SELECT customer, MIN(first) AS first FROM ("
                . "SELECT " . $address . " AS customer, MIN(orders.order_date) AS first FROM orders"
                . " WHERE " . $counted . " AND " . $given . " GROUP BY customer"
                . " UNION ALL SELECT COALESCE(" . $joined . ", CONCAT('#', orders.contact_id)) AS customer, MIN(orders.order_date) AS first FROM orders"
                . " WHERE " . $counted . " AND orders.contact_id > 0 AND orders.contact_id IN (SELECT bare.contact_id FROM orders AS bare"
                . " WHERE bare.status IN ('complete', 'exported') AND bare.order_date > 0"
                . " AND (bare.billing_email_address IS NULL OR TRIM(bare.billing_email_address) = ''))"
                . " GROUP BY orders.contact_id"
                . ") AS parts GROUP BY customer HAVING first >= " . $since . ") AS firsts";
        case 'returns':
            return "SELECT COUNT(*) FROM order_returns WHERE requested_at >= " . $since;
        case 'members':
            return "SELECT COUNT(*) FROM user WHERE user_role = 3 AND user_created >= " . $since;
        case 'aov':
            if ($narrowed) {
                return "SELECT COALESCE(SUM(" . $base($line) . "), 0) AS amount, COUNT(DISTINCT orders.id) AS orders"
                    . " FROM order_items INNER JOIN orders ON orders.id = order_items.order_id WHERE " . $done . $own . " AND " . $goods;
            }
            return "SELECT COALESCE(SUM(" . $base(pg_order_revenue_sql()) . "), 0) AS amount, COUNT(*) AS orders FROM orders WHERE " . $done . $own;
        case 'revenue':
            if (!$narrowed) {
                return "SELECT COALESCE(SUM(" . $base(pg_order_revenue_sql()) . "), 0) FROM orders WHERE " . $done;
            }
            break;
    }

    // The dashboard's chip counts every order; without the condition it is asked.
    if (((string) $metric === 'orders') && !$narrowed && ($own !== '')) {
        return "SELECT COUNT(*) FROM orders WHERE orders.status != 'incomplete' AND orders.order_date >= " . $since . $own;
    }

    if (!$narrowed) {
        return null;
    }

    switch ((string) $metric) {
        case 'forms':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
            return "SELECT COUNT(*) FROM forms WHERE forms.page_id = " . $only . " AND forms.submitted_timestamp >= " . $since . " AND " . pg_form_visitor_sql();
        case 'orders':
            return "SELECT COUNT(DISTINCT orders.id) FROM orders INNER JOIN order_items ON order_items.order_id = orders.id"
                . " WHERE orders.status != 'incomplete' AND orders.order_date >= " . $since . $own . " AND " . $in_group;
        case 'revenue':
            return "SELECT COALESCE(SUM(" . $base($line) . "), 0) FROM order_items INNER JOIN orders ON orders.id = order_items.order_id"
                . " WHERE " . $done . " AND " . $goods;
        case 'visits':
            $day = date('Y-m-d', $since);
            return "SELECT COALESCE(SUM(views), 0) FROM visitor_content_hourly WHERE page_id = " . $only
                . " AND (stat_date > '" . $day . "' OR (stat_date = '" . $day . "' AND stat_hour >= " . (int) date('G', $since) . "))";
    }

    return null;
}

/**
 * The lines of a product group's goods: all of them, or without the sold
 * gift cards. Pure.
 *
 * @param int   $group a product group's id
 * @param int[] $cards the gift card products
 * @return string SQL over order_items
 */
function pg_dashboard_v2_goal_goods_sql($group, $cards = array())
{
    return "order_items.product_id IN (SELECT product FROM products_groups_xref WHERE product_group = " . (int) $group . ")"
        . ($cards ? " AND order_items.product_id NOT IN (" . implode(',', array_map('intval', $cards)) . ")" : '');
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
 * What a goal's metric counted from a time on, before it is turned into the
 * figure drawn: revenue in base minor units, the average order value as its
 * amount and order count, the rest a count. Each part only grows with a
 * later start's records added, so a closed span is the count from its start
 * less the count from the next one's (pg_dashboard_v2_goal_less()). The
 * caller checks the gate.
 *
 * @param string $metric a key of pg_dashboard_v2_goal_metrics()
 * @param array  $user
 * @param int    $since  unix time
 * @param int    $only   the record the goal narrows to, 0 for none
 * @return int|float|array
 */
function pg_dashboard_v2_goal_raw($metric, $user, $since, $only = 0)
{
    $base = function ($expr) {
        return pg_order_base_sql($expr);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $own = pg_order_own_sale_sql();
    $cards = array();

    if (((int) $only > 0) && in_array($metric, pg_dashboard_v2_goal_net_metrics(), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');
        $cards = pg_gift_card_sale_products();
    }

    if ($metric === 'aov') {
        $row = db_item(pg_dashboard_v2_goal_sql($metric, $since, $only, $base, $cards, $own));
        return array('amount' => is_array($row) ? (float) ($row['amount'] ?? 0) : 0.0, 'orders' => is_array($row) ? (int) ($row['orders'] ?? 0) : 0);
    }

    $sql = pg_dashboard_v2_goal_sql($metric, $since, $only, $base, $cards, $own);

    if ($metric === 'revenue') {
        $back = array();

        // A group's revenue adds up lines: those an exchange took back come off.
        if ((int) $only > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');
            $back = array_column(pg_order_exchange_lines('orders.order_date >= ' . (int) $since . ' AND ' . pg_dashboard_v2_goal_goods_sql($only, $cards)), 'line');
        }

        return (float) db_value($sql) - array_sum($back);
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
 * What was counted from one start up to a later start: the count from the
 * first less the count from the second, never below 0. Pure.
 *
 * @param string          $metric
 * @param int|float|array $raw   pg_dashboard_v2_goal_raw() from the first start
 * @param int|float|array $later pg_dashboard_v2_goal_raw() from the later one
 * @return int|float|array
 */
function pg_dashboard_v2_goal_less($metric, $raw, $later)
{
    if ($metric === 'aov') {
        return array(
            'amount' => max(0, (float) ($raw['amount'] ?? 0) - (float) ($later['amount'] ?? 0)),
            'orders' => max(0, (int) ($raw['orders'] ?? 0) - (int) ($later['orders'] ?? 0)),
        );
    }

    return max(0, $raw - $later);
}

/**
 * The figure a goal is measured by, from what its metric counted: revenue
 * and the average order value in whole units of the base currency (the
 * goal's target is typed in whole units), else the count. Pure.
 *
 * @param string          $metric
 * @param int|float|array $raw pg_dashboard_v2_goal_raw()
 * @return int
 */
function pg_dashboard_v2_goal_finish($metric, $raw)
{
    if ($metric === 'aov') {
        return pg_dashboard_v2_goal_average($raw['amount'] ?? 0, $raw['orders'] ?? 0);
    }

    if ($metric === 'revenue') {
        return (int) round(((float) $raw) / 100);
    }

    return (int) $raw;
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
    return pg_dashboard_v2_goal_finish($metric, pg_dashboard_v2_goal_raw($metric, $user, $since, $only));
}

/**
 * A goal's figure over each of its last spans, the running one last,
 * counted on reading with the queries the card uses: one count from each
 * span's start, a closed span being its count less the next one's. Nothing
 * is stored. The caller checks the gate.
 *
 * @param array $goal  a cleaned goal
 * @param array $user
 * @param int   $now   unix time
 * @param int   $count how many spans
 * @return array[] start, end, value
 */
function pg_dashboard_v2_goal_history($goal, $user, $now, $count = 6)
{
    $spans = pg_dashboard_v2_goal_spans_back($goal['span'], $now, $count);
    $only = (int) ($goal['only'] ?? 0);
    $raws = array();

    foreach ($spans as $i => $span) {
        $raws[$i] = pg_dashboard_v2_goal_raw($goal['metric'], $user, $span['start'], $only);
    }

    $last = count($spans) - 1;

    foreach ($spans as $i => $span) {
        $raw = ($i === $last) ? $raws[$i] : pg_dashboard_v2_goal_less($goal['metric'], $raws[$i], $raws[$i + 1]);
        $spans[$i]['value'] = pg_dashboard_v2_goal_finish($goal['metric'], $raw);
    }

    return $spans;
}

/**
 * A span's short name under its bar: the first day for a day or a week
 * ("14 Dec"), the month and year, the quarter ("Q4 2026") or the year.
 * Pure.
 *
 * @param string $span  a key of pg_dashboard_v2_goal_spans()
 * @param int    $start the span's start
 * @param array  $words day (a date() pattern of day and month), months
 *                      (pg_short_month_names()), quarter ("Q{var:1} {var:2}"
 *                      in the panel language)
 * @return string
 */
function pg_dashboard_v2_goal_span_name($span, $start, $words)
{
    $months = (array) ($words['months'] ?? array());

    switch ($span) {
        case 'day':
        case 'week':
            return strtr(date((string) $words['day'], $start), $months);
        case 'quarter':
            $quarter = (int) floor(((int) date('n', $start) - 1) / 3) + 1;
            return str_replace(array('{var:1}', '{var:2}'), array((string) $quarter, date('Y', $start)), (string) $words['quarter']);
        case 'year':
            return date('Y', $start);
    }

    return strtr(date('M Y', $start), $months);
}

/**
 * Tell the person on the bell that a goal was reached: one line addressed
 * to them, keeping the goal's name, the figure, the target and the span.
 * The card marks the span told in the goal (pg_dashboard_v2_goals_told());
 * two cards read at once are held to one line by the rate guard. The bell
 * words it in the reader's language (pg_notification_display()).
 *
 * @param array  $user
 * @param array  $goal   a cleaned goal
 * @param int    $start  the span's start
 * @param string $value  the figure reached, as text
 * @param string $target the target, as text
 * @return bool whether a line was written
 */
function pg_dashboard_v2_goal_bell($user, $goal, $start, $value, $target)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return false;
    }

    $key = (int) $user['id'] . ':' . md5(json_encode(array($goal['name'], $goal['metric'], $goal['span'], (int) ($goal['only'] ?? 0), (int) $start)));

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded($key, 'goal-bell', 1, 3600)) {
        return false;
    }

    return (bool) db_q("INSERT INTO notifications (action, type, title, product_id, form_id, order_total, target_user_id, reference_id, user, readed, timestamp)
        VALUES ('goal_reached', 'info', ?, ?, ?, ?, ?, 0, '', '0', UNIX_TIMESTAMP())",
        array(mb_substr((string) $goal['name'], 0, 250, 'UTF-8'), mb_substr($target, 0, 100, 'UTF-8'), (string) $goal['span'], mb_substr($value, 0, 100, 'UTF-8'), (int) $user['id']));
}

/**
 * The query that finds a bell line already written to the person for this
 * goal in this span: same name, span and target, written since the span's
 * start. Pure.
 *
 * @param int    $user_id
 * @param array  $goal   a cleaned goal
 * @param int    $start  the span's start
 * @param string $target the target, as text
 * @return array sql, params
 */
function pg_dashboard_v2_goal_told_query($user_id, $goal, $start, $target)
{
    return array(
        "SELECT id FROM notifications WHERE target_user_id = ? AND action = 'goal_reached' AND title = ? AND form_id = ? AND product_id = ? AND timestamp >= ? LIMIT 1",
        array((int) $user_id, mb_substr((string) $goal['name'], 0, 250, 'UTF-8'), (string) $goal['span'], mb_substr($target, 0, 100, 'UTF-8'), (int) $start),
    );
}

/**
 * Whether the bell already told the person this goal in this span, read
 * from their bell lines: the second guard when the goal's mark was lost.
 *
 * @param array  $user
 * @param array  $goal   a cleaned goal
 * @param int    $start  the span's start
 * @param string $target the target, as text
 * @return bool
 */
function pg_dashboard_v2_goal_told_before($user, $goal, $start, $target)
{
    list($sql, $params) = pg_dashboard_v2_goal_told_query($user['id'], $goal, $start, $target);
    $result = db_q($sql, $params);

    return ($result instanceof mysqli_result) && (mysqli_num_rows($result) > 0);
}

/**
 * Mark on the person's stored goals the spans the bell has told, read again
 * just before the write so a save made meanwhile is kept.
 *
 * @param array $user
 * @param array $marks index => array(goal, start)
 * @return bool
 */
function pg_dashboard_v2_goals_told_write($user, $marks)
{
    if (!$marks) {
        return true;
    }

    $row = pg_dashboard_v2_row($user['id']);
    $layout = json_decode((string) ($row['layout'] ?? ''), true);

    if (!is_array($layout)) {
        return false;
    }

    $goals = pg_dashboard_v2_goals_told(pg_dashboard_v2_goals_clean($layout['goals'] ?? array(), array_keys(pg_dashboard_v2_goal_metrics())), $marks);

    if ($goals === null) {
        return false;
    }

    $layout['goals'] = $goals;
    $json = json_encode($layout, JSON_UNESCAPED_UNICODE);

    return ($json !== false) && (strlen($json) <= PG_DASHBOARD_V2_MAX_LAYOUT) && pg_dashboard_v2_layout_write($user['id'], $json);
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
            $names['form:' . $row['id']] = $names['page:' . $row['id']] = pg_row_own_name($row['name'], $row['id']);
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
 * The line under a goal narrowed to one record. A Visits goal narrowed to a
 * page counts that page's views, not visits, and says so.
 *
 * @param string $metric
 * @param string $name   the record's name
 * @return string plain text
 */
function pg_dashboard_v2_goal_only_text($metric, $name)
{
    if ($metric === 'visits') {
        return lang(array('string' => 'Only for {var:1}, in page views', 'vars' => array($name)));
    }

    return lang(array('string' => 'Only for {var:1}', 'vars' => array($name)));
}

/**
 * The metrics whose money leaves gift cards out once a goal is narrowed to a
 * product group (pg_dashboard_v2_goal_sql()). Pure.
 *
 * @return array keys of pg_dashboard_v2_goal_metrics()
 */
function pg_dashboard_v2_goal_net_metrics()
{
    return array('revenue', 'aov');
}

/**
 * What a goal says about gift cards: a goal narrowed to a group that holds one
 * does not count it, and beside such a goal a whole shop's revenue says that it
 * does. Without that a goal on a group of gift cards alone stands at 0 and
 * nothing tells why. Pure.
 *
 * @param string $metric
 * @param int    $only   the product group, 0 for the whole shop
 * @param int[]  $groups the product groups that hold a gift card and that one
 *                       of the drawn goals is narrowed to
 * @return string plain text, '' when there is nothing to say
 */
function pg_dashboard_v2_goal_cards_text($metric, $only, $groups)
{
    if (!$groups || !in_array($metric, pg_dashboard_v2_goal_net_metrics(), true)) {
        return '';
    }

    if ((int) $only <= 0) {
        return lang('What customers paid; gift cards on the day they are sold.');
    }

    return in_array((int) $only, $groups, true) ? lang('Gift cards are not counted here; they count when they are spent.') : '';
}

/**
 * What a goal on form entries counts, said in the goal form and the goal's
 * drawer: a figure without the team's own records is lower than the whole
 * list's. Pure.
 *
 * @return string plain text
 */
function pg_dashboard_v2_goal_forms_text()
{
    return lang('What visitors and customers sent. A record staff made or imported is not counted, unless it was made for a customer.');
}

/**
 * The product groups holding a gift card, among those the goals on money are
 * narrowed to. Read only when there is such a goal and the shop has gift cards.
 *
 * @param array $goals stored goals (metric, only)
 * @return int[]
 */
function pg_dashboard_v2_goal_card_groups($goals)
{
    $groups = array();

    foreach ($goals as $goal) {
        if (((int) ($goal['only'] ?? 0) > 0) && in_array($goal['metric'], pg_dashboard_v2_goal_net_metrics(), true)) {
            $groups[] = (int) $goal['only'];
        }
    }

    if (!$groups) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');
    $cards = pg_gift_card_sale_products();

    return $cards ? array_map('intval', db_values("SELECT DISTINCT product_group FROM products_groups_xref WHERE product_group IN (" . implode(',', $groups) . ") AND product IN (" . implode(',', $cards) . ")")) : array();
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
    $told = array();
    $card_groups = pg_dashboard_v2_goal_card_groups(array_filter($stored, function ($goal) use ($allowed) {
        return in_array($goal['metric'], $allowed, true);
    }));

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
            $only_text = ($only_name === '') ? lang('Only for a record that was deleted') : pg_dashboard_v2_goal_only_text($goal['metric'], $only_name);
        }

        $value_text = pg_dashboard_v2_goal_text($goal['metric'], $value);

        // Once a span: the bell tells the person and the span is marked
        // on the goal when the card is read past the target. A line already
        // written in this span only marks it again.
        if (pg_dashboard_v2_goal_told_due($goal, $progress['state'], $span['start'])
            && (pg_dashboard_v2_goal_told_before($user, $goal, $span['start'], $target)
                || pg_dashboard_v2_goal_bell($user, $goal, $span['start'], $value_text, $target))) {
            $told[$i] = array($goal, $span['start']);
        }

        $goals[] = array(
            'index'  => $i,
            'name'   => $goal['name'],
            'only'   => $only_text,
            'cards'  => pg_dashboard_v2_goal_cards_text($goal['metric'], $only, $card_groups),
            'counts' => ($goal['metric'] === 'forms') ? pg_dashboard_v2_goal_forms_text() : '',
            'only_id' => $only,
            'only_name' => ($only > 0) ? ($names[$narrowing[$goal['metric']] . ':' . $only] ?? '') : '',
            'metric' => $goal['metric'],
            'span'   => $goal['span'],
            'target' => $target,
            'left'   => pg_dashboard_v2_goal_text($goal['metric'], max(0, $goal['target'] - $value)),
            // Days left, a part of a day counted as one.
            'days'   => pg_format_number((int) ceil(max(1, $span['end'] - $now) / 86400), 0),
            'value'  => $value_text,
            'of'     => lang(array('string' => 'of {var:1}', 'vars' => $target)),
            'pct'    => lang(array('string' => '{var:1}%', 'vars' => pg_format_number($progress['pct'], 0))),
            'ring'   => $progress['ring'],
            'note'   => $note,
            'tone'   => $tone,
            'label'  => lang(array('string' => '{var:1}: {var:2} of {var:3}', 'vars' => array($goal['name'], pg_format_number($progress['pct'], 0) . '%', $target))) . (($only_text === '') ? '' : ' · ' . $only_text),
        );
    }

    $stored = pg_dashboard_v2_goals_sent($stored, $told, pg_dashboard_v2_goals_told_write($user, $told));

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
        'net'     => pg_dashboard_v2_goal_net_metrics(),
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
            'paid'   => lang('What customers paid; gift cards on the day they are sold.'),
            'cards'  => lang('Gift cards are not counted here; they count when they are spent.'),
            'sent'    => pg_dashboard_v2_goal_forms_text(),
            'nothing' => lang('Nothing found.'),
            'open'    => lang('Open goal {var:1}'),
            'reached' => lang('Reached'),
            'aim'     => lang('Target'),
            'togo'    => lang('Still to go'),
            'days'    => lang('Days left'),
            'history' => lang('Last six periods'),
            'line'    => lang('Target {var:1}'),
            'edit'    => lang('Edit'),
            'delete'  => lang('Delete'),
            'loading' => lang('Loading…'),
            'goal'    => lang('Edit goal'),
            'find'   => array(
                'form'          => lang('Search forms'),
                'product_group' => lang('Search product groups'),
                'page'          => lang('Search pages'),
            ),
        ),
    ));
}

/**
 * One goal's last six spans for its drawer, read on opening: the bars, their
 * names and figures, and the target as text. The goal is the caller's own,
 * by its place among the goals the card draws (the card's script numbers
 * those from 0; a goal on a metric they can no longer count is not drawn
 * and takes no number).
 *
 * @param array $user
 * @param mixed $index the goal's place among the drawn goals
 * @return array status, bars (name, value, text), target
 */
function pg_dashboard_v2_goal_history_answer($user, $index)
{
    $stored = pg_dashboard_v2_goals_clean(pg_dashboard_v2_personal($user, 'goals'), array_keys(pg_dashboard_v2_goal_metrics()));
    $drawn = pg_dashboard_v2_goals_drawn($stored, pg_dashboard_v2_goal_metrics_allowed($user));
    $index = (is_int($index) || (is_string($index) && ctype_digit($index))) ? (int) $index : -1;
    $goal = $drawn[$index] ?? null;

    if (!is_array($goal)) {
        return array('status' => 'error', 'message' => lang('This goal is no longer there.'));
    }

    $words = array(
        'day'     => pg_date_pattern('plain', null, false),
        'months'  => pg_short_month_names(),
        'quarter' => lang('Q{var:1} {var:2}'),
    );
    $bars = array();

    foreach (pg_dashboard_v2_goal_history($goal, $user, time()) as $span) {
        $bars[] = array(
            'name'  => pg_dashboard_v2_goal_span_name($goal['span'], $span['start'], $words),
            'value' => $span['value'],
            'text'  => pg_dashboard_v2_goal_text($goal['metric'], $span['value']),
        );
    }

    return array(
        'status' => 'success',
        'bars'   => $bars,
        'target' => $goal['target'],
        'line'   => lang(array('string' => 'Target {var:1}', 'vars' => array(pg_dashboard_v2_goal_text($goal['metric'], $goal['target'])))),
    );
}
