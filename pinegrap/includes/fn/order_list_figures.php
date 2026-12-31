<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The figures of the Orders list (view_orders.php): its orders, their total,
 * the daily bars, what was refunded, what the Type and Status filters hide
 * and the count of each quick filter. One query reads the period's orders
 * once and answers all of them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

/**
 * The orders of the list's dates, search and profit filter, counted in cells:
 * one row for each day (or month) and each answer to "does the Status filter
 * keep it", "does the Type filter keep it", "which quick filters is it in".
 * pg_order_list_figures() adds the cells up into the figures.
 *
 * The orders are read without DISTINCT, which kept a copy of every row; only
 * a join of the advanced filters can repeat one, and then their ids are
 * gathered first. The LIMIT keeps the inner query from being folded into the
 * outer one, where the walk over an order's lines would run once for each
 * column that names it.
 *
 * @param array  $filter        pg_order_page_list_filter(); 'from_lines' true
 *                              reads To ship, Shipped or Delivered alone from
 *                              the lines of the whole shop
 *                              (pg_order_list_from_lines());
 *                              'preorder_known' as for pg_order_list_quick_sql()
 * @param string $quick         the quick filter in use, '' for All
 * @param string $bucket        SQL of the day or month of orders.order_date
 * @param bool   $previous      the period before: only the orders Status and
 *                              Type keep, and only what $quick asks of them
 * @param bool|null $refunds_known as for pg_order_list_quick_sql()
 * @param bool   $counts        false: only what $quick asks is asked of an
 *                              order, and of the quick filters' counts only
 *                              All and $quick are answered (for To ship, and
 *                              for a filter read from the lines, its own
 *                              alone: no other order is read)
 * @return string
 */
function pg_order_list_figures_sql(array $filter, $quick, $bucket, $previous = false, $refunds_known = null, $counts = true)
{
    $quick = (string) $quick;
    $status = pg_order_list_condition_sql($filter['status']);
    $type = pg_order_list_condition_sql($filter['type_only']);
    // What stands between Type and the quick filter: the profit filter.
    $where = $filter['where'] . ' ' . substr($filter['type_without_quick'], strlen($filter['type_only']));

    if ($previous) {
        // The condition starts with the period; only that part is swapped.
        $where = $filter['where_previous_period'] . substr($where, strlen($filter['where_period']))
            . ' ' . $filter['status'] . ' ' . $filter['type_only'];
        $status = $type = '1 = 1';
    }

    $condition = function ($code) use ($filter, $refunds_known) {
        return pg_order_list_quick_sql($code, $filter['today'], $filter['paid_known'], $filter['status_ready'], null, null, null, $refunds_known, $filter['preorder_known'] ?? null);
    };

    // A quick filter's question is put to the orders the list shows, and to
    // the hidden ones too while that filter is on: an order nobody counts is
    // not asked. The period before, and a list whose counts come later, ask
    // what $quick needs and no more.
    $only_quick = $previous || !$counts;
    // To ship alone: its rule picks the orders, one at a time, and none is
    // walked for a state first. Nearly every order of a long period was sent,
    // which the rule sees from its first questions.
    $to_ship_only = $only_quick && ($quick === 'to_ship');
    $joins = trim(implode(' ', array_filter($filter['joins'])));
    $from_lines = $only_quick && !$previous && ($joins === '') && !empty($filter['from_lines']);
    // Shipped or Delivered alone, over most of the shop: the orders of the
    // set have that state, and none is asked again. All counts them alone, as
    // for To ship.
    $state_set = ($from_lines && in_array($quick, array('shipped', 'delivered'), true))
        ? pg_order_list_state_set_sql($quick, $condition('state'), (bool) $filter['status_ready'])
        : '';
    $from_lines = $from_lines && $to_ship_only;
    $settled_stage = $to_ship_only ? 4 : (($state_set === '') ? 0 : (($quick === 'shipped') ? 2 : 1));

    if ($to_ship_only && !$from_lines) {
        $to_ship = $condition('to_ship');
        $where .= ' AND ' . pg_order_list_each_order_sql($to_ship, array($to_ship));
    }

    $stages = array('to_ship', 'shipped', 'delivered');
    $asked = function (array $codes, $sql) use ($quick, $only_quick, $status, $type) {
        if (in_array($quick, $codes, true)) {
            return "COALESCE(" . $sql . ")";
        }

        return $only_quick ? '0' : "COALESCE(CASE WHEN " . $status . " AND " . $type . " THEN NULL ELSE 0 END, " . $sql . ")";
    };
    $one = function ($sql) {
        return "(CASE WHEN " . $sql . " THEN 1 ELSE 0 END)";
    };

    // Two walks over an order's lines in one number: the proof as tens, the
    // state (0 to 3) as units. Most orders of a long period are settled by
    // one light walk before either (pg_order_list_settled_sql()).
    // An order with no line to an address has no state. The SQL is kept flat:
    // the SQLite the tests read it with holds a limited parser stack.
    $proof = ($only_quick && ($quick !== 'proof')) ? '0' : $one($condition('proof'));
    $state = ($only_quick && !in_array($quick, $stages, true)) ? '0' : $condition('state');
    $settled = pg_order_list_settled_sql((bool) $filter['status_ready']);
    $facts = $settled_stage ? 'NULL, ' . $settled_stage : (($settled === '') ? '' : $settled . ", ") . $state . " + 10 * " . $proof . ", 10 * " . $proof;

    $refunded = pg_customer_value_order_refunded_sql('orders', pg_schema_has('orders', 'refunded_amount'));
    $foreign = pg_order_charged_ready()
        ? $one("UPPER(TRIM(orders.charged_currency)) NOT IN ('', '" . escape(pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')) . "')")
        : '0';
    // From the lines: few of a shop are unsent, and only their orders are
    // read, as pg_order_to_ship_menu_sql() does. The dates stay out of it:
    // with them inside, the server started at the orders again.
    $from = $from_lines
        ? '(SELECT DISTINCT a.order_id AS id FROM order_items AS a LEFT JOIN orders ON orders.id = a.order_id WHERE ' . $condition('to_ship_line') . ') AS found JOIN orders ON orders.id = found.id'
        : (($state_set === '') ? 'orders' : '(' . $state_set . ') AS found JOIN orders ON orders.id = found.id');

    // One user and one contact stand behind an order: they add nothing here
    // unless the condition names them.
    if (preg_match('/\buser\./', $joins . ' ' . $where)) {
        $from .= ' LEFT JOIN user ON orders.user_id = user.user_id';
    }

    if (preg_match('/\bcontacts\./', $joins . ' ' . $where)) {
        $from .= ' LEFT JOIN contacts ON orders.contact_id = contacts.id' . pg_contact_since_sql('orders', null);
    }

    $orders = ($joins === '')
        ? $from . ' ' . $where
        : '(SELECT DISTINCT orders.id FROM ' . $from . ' ' . $joins . ' ' . $where . ') AS found JOIN orders ON orders.id = found.id';

    // An order still to send is To ship only once it is paid and its goods
    // are out: a question for the few orders at that stage.
    return "SELECT quick.bucket, quick.in_status, quick.in_type, quick.awaiting, quick.no_certificate, quick.hand_over,
            (CASE WHEN quick.facts >= 10 THEN 1 ELSE 0 END) AS proof,
            " . ($settled_stage ? 'quick.facts' : "CASE WHEN quick.facts % 10 = 3 AND EXISTS (SELECT 1 FROM orders WHERE orders.id = quick.id AND " . $condition('to_ship') . ") THEN 4 ELSE quick.facts % 10 END") . " AS stage,
            COUNT(*) AS n, SUM(quick.total) AS total, SUM(quick.refunded) AS refunded, SUM(quick.other_currency) AS other_currency
        FROM (SELECT orders.id, " . $bucket . " AS bucket,
                " . $one($status) . " AS in_status,
                " . $one($type) . " AS in_type,
                " . pg_order_revenue_base_sql() . " AS total,
                " . pg_order_base_sql($refunded) . " AS refunded,
                " . $foreign . " AS other_currency,
                " . $asked(array('awaiting_payment'), $one($condition('awaiting_payment')) . ', 0') . " AS awaiting,
                " . $asked(array('no_certificate'), $one($condition('no_certificate')) . ', 0') . " AS no_certificate,
                " . $asked(array('hand_over'), $one($condition('hand_over')) . ', 0') . " AS hand_over,
                " . $asked(array('proof', 'to_ship', 'shipped', 'delivered'), $facts) . " AS facts
            FROM " . $orders . "
            LIMIT 9223372036854775807) AS quick
        GROUP BY quick.bucket, quick.in_status, quick.in_type, quick.awaiting, quick.no_certificate, quick.hand_over, proof, stage";
}

/**
 * The orders of the whole shop that a quick filter keeps by the state of their
 * goods, as a set: the ids of Shipped, Delivered or 'sent'.
 *
 * The parcels are added up by address once and the lines walked once beside
 * them. That says the state of every order whose addresses each have a parcel
 * that left, all of them delivered or one still under way, and no quantity
 * typed; the others are asked $state, the full rule, one at a time. Read this
 * way the cost is the shop's, whatever the period
 * (pg_order_list_from_lines()).
 *
 * The LIMITs keep the server from folding a derived table into the query
 * around it, where it would be read again for every order. Pure.
 *
 * @param string $code         shipped, delivered or sent
 * @param string $state        pg_order_list_quick_sql('state', …)
 * @param bool   $status_ready whether a parcel's status is known
 * @return string a query with the column id, '' for another code or without
 *                the parcels' status
 */
function pg_order_list_state_set_sql($code, $state, $status_ready)
{
    $states = array('shipped' => '2', 'delivered' => '1', 'sent' => '1, 2');

    if (!$status_ready || !isset($states[$code])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $all = ' LIMIT 9223372036854775807';
    $parcels = "SELECT p.order_id, p.ship_to_id,"
        . " MIN(CASE WHEN p.status = 'delivered' THEN 1 ELSE 0 END) AS arrived,"
        . " MAX(CASE WHEN p.status NOT IN ('delivered', 'returned') THEN 1 ELSE 0 END) AS under_way,"
        . " MAX(CASE WHEN " . pg_shipment_left_shop_sql('p', true) . " THEN 1 ELSE 0 END) AS went"
        . " FROM shipping_tracking_numbers AS p WHERE TRIM(p.number) <> '' GROUP BY p.order_id, p.ship_to_id";
    $asks = "w.show_shipped_quantity <> 0 OR w.shipped_quantity > 0 OR sent.went IS NULL OR sent.went = 0 OR (sent.arrived = 0 AND sent.under_way = 0)";

    // The inner table is named orders: $state reads orders.id.
    return "SELECT kept.id FROM (SELECT COALESCE(orders.known, " . $state . ") AS state, orders.id FROM (SELECT w.order_id AS id,"
        . " CASE WHEN MAX(CASE WHEN " . $asks . " THEN 1 ELSE 0 END) = 1 THEN NULL WHEN MIN(sent.arrived) = 1 THEN 1 ELSE 2 END AS known"
        . " FROM order_items AS w LEFT JOIN (" . $parcels . ") AS sent ON sent.order_id = w.order_id AND sent.ship_to_id = w.ship_to_id"
        . " WHERE w.ship_to_id > 0 GROUP BY w.order_id" . $all . ") AS orders" . $all . ") AS kept WHERE kept.state IN (" . $states[$code] . ")";
}

/**
 * The list's condition as a count reads it, and what is left of it without
 * the state of the goods: Shipped, Delivered and the Shipping Status Shipped
 * of the advanced filters are asked as a set (pg_order_list_state_set_sql())
 * instead of one order at a time. Pure.
 *
 * @param string $where
 * @param array  $filter pg_order_page_list_filter()
 * @param bool|null $refunds_known as for pg_order_list_quick_sql()
 * @return array array(condition, the rest), both $where when it asks none of
 *               the three
 */
function pg_order_list_count_where($where, array $filter, $refunds_known = null)
{
    // The advanced filter writes its condition without the payment, which none
    // of the three reads.
    $condition = function ($code) use ($filter, $refunds_known) {
        return pg_order_list_quick_sql($code, $filter['today'], $filter['paid_known'], $filter['status_ready'], null, null, null, $refunds_known);
    };
    $rest = $where;

    foreach (array('shipped', 'delivered', 'sent') as $code) {
        $set = pg_order_list_state_set_sql($code, $condition('state'), (bool) $filter['status_ready']);

        if ($set !== '') {
            $where = str_replace($condition($code), '(orders.id IN (' . $set . '))', $where);
            $rest = str_replace($condition($code), '1 = 1', $rest);
        }
    }

    return array($where, $rest);
}

/**
 * Whether the figures of a quick filter may be read from the lines of the
 * whole shop: To ship always, Shipped and Delivered unless a filter that may
 * keep few orders stands beside them, whose orders are asked one at a time.
 * Pure.
 *
 * @param string $quick
 * @param array  $filter   pg_order_page_list_filter()
 * @param bool   $advanced the advanced filters are open
 * @return bool
 */
function pg_order_list_from_lines_asked($quick, array $filter, $advanced)
{
    return ($quick === 'to_ship')
        || (in_array($quick, array('shipped', 'delivered'), true) && !$advanced && empty($filter['product_id']) && empty($filter['card_data']));
}

/**
 * Whether To ship, Shipped or Delivered alone is read from the lines of the
 * whole shop instead of from the period's orders one at a time: that reading
 * takes the same time whatever the period, and is the shorter one when the
 * period holds more than half of the shop's orders.
 *
 * @param array $filter pg_order_page_list_filter()
 * @return bool
 */
function pg_order_list_from_lines(array $filter)
{
    $period = (string) $filter['where_period'];
    $ship_tos = (strpos($period, 'ship_tos.') !== false) ? 'LEFT JOIN ship_tos ON orders.id = ship_tos.order_id ' : '';

    return 2 * (int) db_value('SELECT COUNT(DISTINCT orders.id) FROM orders ' . $ship_tos . $period) > (int) db_value('SELECT COUNT(*) FROM orders');
}

/**
 * What the quick filters say of an order whose lines leave no question, by
 * one walk over them: 1 when a delivered parcel, and no other, went to every
 * address and no line has a quantity typed as shipped; 0 when no line goes to
 * an address; NULL for every other order and for one with a line that asks
 * for a proof or has one open. The answers are those of the 'state' and
 * 'proof' conditions of pg_order_list_quick_sql(), whose rules this never
 * widens: what it does not know it leaves to them.
 *
 * @param bool      $status_ready whether a parcel's status is known
 * @param bool|null $proofs_known whether the proofs are; null asks the schema
 * @return string SQL over orders, '' where nothing can be settled this way
 */
function pg_order_list_settled_sql($status_ready, $proofs_known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    if (!$status_ready) {
        return '';
    }

    $proof = (($proofs_known === null) ? pg_order_proofs_ready() : $proofs_known)
        ? "WHEN MAX(CASE WHEN w.proof_required = 1 OR w.id IN (SELECT proof_open.order_item_id FROM order_item_proofs AS proof_open WHERE proof_open.status IN ('sent', 'changes')) THEN 1 ELSE 0 END) = 1 THEN NULL "
        : '';

    return "(SELECT CASE " . $proof
        . "WHEN MAX(CASE WHEN w.ship_to_id > 0 THEN 1 ELSE 0 END) = 0 THEN 0"
        . " WHEN MIN(CASE WHEN w.ship_to_id > 0 THEN (CASE WHEN w.show_shipped_quantity = 0 AND w.shipped_quantity = 0 AND p.status = 'delivered' THEN 1 ELSE 0 END) ELSE 1 END) = 1 THEN 1 END"
        . " FROM order_items AS w LEFT JOIN shipping_tracking_numbers AS p ON p.order_id = w.order_id AND p.ship_to_id = w.ship_to_id AND TRIM(p.number) <> ''"
        . " WHERE w.order_id = orders.id)";
}

/**
 * The cells of pg_order_list_figures_sql() added up. Pure.
 *
 * @param array  $cells
 * @param string $quick the quick filter in use, '' for All
 * @return array n, total, refunded, other_currency: the orders of the list,
 *               their total and refunds in base minor units and how many are
 *               in another currency; without_type, without_status,
 *               without_both: the same orders with a filter off; quick: n_all
 *               and n_<code>, over the list without its quick filter;
 *               buckets: day or month => array(n, total)
 */
function pg_order_list_figures(array $cells, $quick)
{
    $stages = array('to_ship' => 4, 'shipped' => 2, 'delivered' => 1);
    $figures = array_fill_keys(array('n', 'total', 'refunded', 'other_currency', 'without_type', 'without_status', 'without_both'), 0)
        + array('quick' => array('n_all' => 0), 'buckets' => array());

    foreach ($cells as $cell) {
        $n = (int) $cell['n'];
        $in = array('awaiting_payment' => (int) $cell['awaiting'] === 1, 'proof' => (int) $cell['proof'] === 1,
            'no_certificate' => (int) ($cell['no_certificate'] ?? 0) === 1,
            'hand_over' => (int) ($cell['hand_over'] ?? 0) === 1);

        foreach ($stages as $code => $stage) {
            $in[$code] = ((int) $cell['stage'] === $stage);
        }

        $in_status = ((int) $cell['in_status'] === 1);
        $in_type = ((int) $cell['in_type'] === 1);

        if ($in_status && $in_type) {
            $figures['quick']['n_all'] += $n;
        }

        foreach ($in as $code => $yes) {
            $figures['quick']['n_' . $code] = ($figures['quick']['n_' . $code] ?? 0) + (($yes && $in_status && $in_type) ? $n : 0);
        }

        if (($quick !== '') && empty($in[$quick])) {
            continue;
        }

        $figures['without_both'] += $n;
        $figures['without_type'] += $in_status ? $n : 0;
        $figures['without_status'] += $in_type ? $n : 0;

        if (!$in_status || !$in_type) {
            continue;
        }

        $figures['n'] += $n;

        foreach (array('total', 'refunded', 'other_currency') as $sum) {
            $figures[$sum] += (int) $cell[$sum];
        }

        $bucket = (string) $cell['bucket'];
        $figures['buckets'] += array($bucket => array('n' => 0, 'total' => 0));
        $figures['buckets'][$bucket]['n'] += $n;
        $figures['buckets'][$bucket]['total'] += (int) $cell['total'];
    }

    return $figures;
}

/**
 * The figures of the list's period, or of the one before, read once.
 *
 * @param array  $filter   pg_order_page_list_filter()
 * @param string $quick    the quick filter in use, '' for All
 * @param string $bucket   as for pg_order_list_figures_sql()
 * @param bool   $previous as for pg_order_list_figures_sql()
 * @param bool   $counts   as for pg_order_list_figures_sql()
 * @return array pg_order_list_figures()
 */
function pg_order_list_figures_read(array $filter, $quick, $bucket, $previous = false, $counts = true)
{
    return pg_order_list_figures((array) db_items(pg_order_list_figures_sql($filter, $quick, $bucket, $previous, null, $counts)), (string) $quick);
}

/**
 * The days of the list's sparklines, or the months of a range longer than a
 * year: 'keys', each with its label, and 'bucket', the SQL that gives an
 * order's key. Each order's day is read with the zone's offset of that day
 * (pg_site_time_sql()), as date() reads it: the connection has the offset of
 * today, an hour off for the orders before a clock change.
 *
 * @param array $state the screen's session state
 * @return array keys, bucket
 */
function pg_order_list_spark_days(array $state)
{
    $start = mktime(0, 0, 0, (int) ($state['start_month'] ?? 1), (int) ($state['start_day'] ?? 1), (int) ($state['start_year'] ?? date('Y')));
    $stop = mktime(0, 0, 0, (int) ($state['stop_month'] ?? 1), (int) ($state['stop_day'] ?? 1), (int) ($state['stop_year'] ?? date('Y')));
    $days = (int) round(($stop - $start) / 86400) + 1;
    $monthly = ($days > 366);
    $keys = array();

    if ($monthly) {
        for ($i = 0; ($i < 240) && (($time = mktime(0, 0, 0, (int) date('n', $start) + $i, 1, (int) date('Y', $start))) <= $stop); $i++) {
            $keys[date('Y-m', $time)] = date('m.Y', $time);
        }
    } else {
        for ($i = 0; $i < max(1, $days); $i++) {
            $time = mktime(0, 0, 0, (int) date('n', $start), (int) date('j', $start) + $i, (int) date('Y', $start));
            $keys[date('Y-m-d', $time)] = pg_short_time_text($time, 'day');
        }
    }

    $end = mktime(23, 59, 59, (int) date('n', $stop), (int) date('j', $stop), (int) date('Y', $stop));

    return array('keys' => $keys, 'bucket' => pg_site_time_sql('orders.order_date', $monthly ? '%Y-%m' : '%Y-%m-%d', $start, $end));
}

/**
 * What the sparklines are drawn from: the figures' days in their order, an
 * empty one as 0.
 *
 * @param array $keys    of pg_order_list_spark_days()
 * @param array $buckets of pg_order_list_figures()
 * @return array
 */
function pg_order_list_spark_data(array $keys, array $buckets)
{
    $counts = array_fill_keys(array_keys($keys), 0);
    $totals = $counts;

    foreach ($buckets as $bucket => $figures) {
        if (isset($counts[$bucket])) {
            $counts[$bucket] = $figures['n'];
            $totals[$bucket] = round($figures['total'] / 100, 2);
        }
    }

    return array(
        'labels'   => array_values($keys),
        'counts'   => array_values($counts),
        'totals'   => array_values($totals),
        // The tooltip draws on the canvas, which shows an entity as it is.
        'currency' => html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'sign'     => pg_money_sign_pattern(),
        'decimals' => pg_currency_written_decimals(BASE_CURRENCY_CODE),
    );
}

/**
 * The conditions of the list's filter that walk over an order's lines, as
 * pg_order_page_list_filter() writes them: the quick filter and the Shipping
 * Status of the advanced filters.
 *
 * @param array  $filter pg_order_page_list_filter()
 * @param string $quick  the quick filter in use, '' for All
 * @param array  $state  the screen's session state
 * @return string[]
 */
function pg_order_list_line_conditions(array $filter, $quick, array $state)
{
    $conditions = array();

    if (in_array((string) $quick, array('to_ship', 'proof'), true)) {
        $conditions[] = pg_order_list_quick_sql($quick, $filter['today'], $filter['paid_known'], $filter['status_ready']);
    }

    if (!empty($state['advanced_filters']) && (($state['shipping_status'] ?? '') === 'unshipped')) {
        $conditions[] = pg_order_list_quick_sql('unshipped', $filter['today'], false, $filter['status_ready']);
    }

    return $conditions;
}

/**
 * A condition over orders in which each of $conditions is asked of one order
 * at a time. A bare EXISTS over the lines may be turned into a join with the
 * lines of every order there is, read whole before the first row; inside a
 * CASE it is not, and a list read newest first stops at its batch. Pure.
 *
 * @param string   $where
 * @param string[] $conditions as they stand in $where; one that does not is
 *                             passed over
 * @return string
 */
function pg_order_list_each_order_sql($where, array $conditions)
{
    foreach (array_unique($conditions) as $condition) {
        if ((string) $condition !== '') {
            $where = str_replace($condition, '(CASE WHEN ' . $condition . ' THEN 1 ELSE 0 END = 1)', $where);
        }
    }

    return $where;
}

/**
 * The list's source as the rows after the first batch and an export read it:
 * pg_order_page_list_source() with its filters over an order's lines asked of
 * one order at a time while it reads on from a cursor, and those over the
 * state of its goods asked as a set by a count over most of the shop.
 *
 * @param array $user
 * @param mixed $params the screen's filters (pg_order_page_list_state())
 * @return array|null null for a user who may not read it
 */
function pg_order_list_paged_source($user, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
    $source = pg_order_page_list_source($user, $params);

    if (!is_array($source)) {
        return null;
    }

    $source['next_where'] = function ($where) use ($user, $params) {
        $state = pg_order_page_list_state($params);

        return pg_order_list_each_order_sql($where, pg_order_list_line_conditions(pg_order_page_list_filter($state, $user), $state['quick'] ?? '', $state));
    };
    $source['count_where'] = function ($where, $source) use ($user, $params) {
        list($counted, $rest) = pg_order_list_count_where($where, pg_order_page_list_filter(pg_order_page_list_state($params), $user));

        if ($counted === $where) {
            return $where;
        }

        // The set costs the same whatever the other filters keep: over few
        // orders, one at a time is the shorter reading.
        $left = pg_list_table_count($source, pg_list_table_count_from($source, false), $rest, $source['params']);

        return ($left && (2 * $left[0] > (int) db_value('SELECT COUNT(*) FROM orders'))) ? $counted : $where;
    };

    return $source;
}

/**
 * The first batch of the list whose count is already known, or comes later:
 * pg_list_table_page() without its count. The ids are read first, so that
 * the columns are worked out for the rows shown and not for every order that
 * is sorted.
 *
 * @param array    $source     pg_order_page_list_source()
 * @param int|null $total      the orders of the list, null while not counted
 * @param int      $counted    when they were counted (Unix time)
 * @param string[] $conditions as for pg_order_list_each_order_sql()
 * @return array|false as pg_list_table_page() answers
 */
function pg_order_list_first_page(array $source, $total, $counted, array $conditions = array())
{
    $batch = pg_list_table_batch();
    $params = array_merge($source['from_params'], $source['params']);
    $where = ' WHERE (' . pg_order_list_each_order_sql($source['where'], $conditions) . ')';
    $group = $source['group'] ? ' GROUP BY ' . $source['id'] : '';
    $order = ' ORDER BY ' . pg_list_table_order_sql($source);
    $ids = array();

    if (($total === null) || ((int) $total > 0)) {
        $result = db_q('SELECT ' . $source['id'] . ' AS id FROM ' . $source['from'] . $where . $group . $order . ' LIMIT ' . ($batch + 1), $params);

        if (!$result) {
            return false;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $ids[] = (int) $row['id'];
        }
    }

    $result = db_q(
        'SELECT ' . pg_list_table_select_sql($source) . ' FROM ' . $source['from'] . $where
        . ' AND ' . $source['id'] . ' IN (' . ($ids ? implode(', ', $ids) : '0') . ')'
        . $group . $order,
        $params);

    if (!$result) {
        return false;
    }

    $page = pg_list_table_page_answer($source, $result, $batch, ($total === null) ? null : (int) $total, false);

    return ($page === false) ? false : $page + array('counted' => (int) $counted, 'newest' => null);
}
