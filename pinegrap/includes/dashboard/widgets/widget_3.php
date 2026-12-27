<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 3 - Ecommerce Summary: order totals over recent periods.
 *
 * Loaded and called by includes/dashboard/widgets.php; see that file for the
 * contract every widget follows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_WIDGETS')) {
    exit;
}

function pg_dashboard_widget_3($request, $user)
{
    if ((ECOMMERCE === true) and (($user['role'] < 3) or USER_MANAGE_ECOMMERCE or USER_MANAGE_ECOMMERCE_REPORTS)) {

        // ── Orders ───────────────────────────────────────────────
        //
        // One aggregate rather than the whole table. The body that
        // stood here selected every completed order and bucketed
        // them in a PHP foreach, so a shop with fifty thousand
        // orders moved fifty thousand rows across the wire on every
        // dashboard load in order to arrive at eight numbers.
        //
        // The buckets are anchored to midnight rather than to
        // time(). "Today" was (time() - order_date) < 86400 -- the
        // last twenty-four hours -- so at three in the afternoon it
        // counted yesterday afternoon as today. Anchoring also
        // keeps the rows nested: today always sits inside the week
        // and the week inside the month, which is what a reader
        // assumes when four periods are stacked.
        $midnight   = strtotime(date('Y-m-d'));
        $from_week  = pg_dashboard_days_back($midnight, 6);
        $from_month = pg_dashboard_days_back($midnight, 29);

        // An order kept in another currency counts in base units at its
        // rate (includes/fn/order_currency.php), an exchange only what came
        // in for it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
        $base_total = pg_order_revenue_base_sql();

        $order_summary = db_item(
            "SELECT
                COUNT(*) AS all_count,
                COALESCE(SUM($base_total), 0) AS all_total,
                COALESCE(MAX(orders.order_date), 0) AS last_order_date,
                COALESCE(SUM(CASE WHEN orders.order_date >= $midnight THEN 1 ELSE 0 END), 0) AS today_count,
                COALESCE(SUM(CASE WHEN orders.order_date >= $midnight THEN $base_total ELSE 0 END), 0) AS today_total,
                COALESCE(SUM(CASE WHEN orders.order_date >= $from_week THEN 1 ELSE 0 END), 0) AS week_count,
                COALESCE(SUM(CASE WHEN orders.order_date >= $from_week THEN $base_total ELSE 0 END), 0) AS week_total,
                COALESCE(SUM(CASE WHEN orders.order_date >= $from_month THEN 1 ELSE 0 END), 0) AS month_count,
                COALESCE(SUM(CASE WHEN orders.order_date >= $from_month THEN $base_total ELSE 0 END), 0) AS month_total
            FROM orders
            WHERE orders.status IN ('complete', 'exported')"
        );

        // ── Stock ────────────────────────────────────────────────
        //
        // One aggregate shared with the new dashboard's Stock part
        // (widget_9.php), so both dashboards show the same figures.
        require_once(__DIR__ . '/widget_9.php');
        $stock_summary = pg_dashboard_stock_summary();

        $all_count          = (int) ($order_summary['all_count'] ?? 0);
        $all_total          = (float) ($order_summary['all_total'] ?? 0);
        $last_order_date    = (int) ($order_summary['last_order_date'] ?? 0);
        $product_count      = $stock_summary['products'];
        $quantity_total     = $stock_summary['pieces'];
        $stock_value        = $stock_summary['value'];
        $out_of_stock_count = $stock_summary['out'];

        // Separators are given explicitly. number_format() with
        // only a precision falls back to English ones, which is how
        // the piece count used to read "9,986" on the same line as
        // a stock value of "798.380,70". The other dashboard
        // widgets pass ',' and '.' the same way.
        $pg_money = function ($cents) {
            return pg_format_money($cents / 100, BASE_CURRENCY_SYMBOL);
        };
        $pg_count = function ($number) {
            return pg_format_number($number, 0);
        };

        // ── Head: stock on one line, two facts under it ──────────
        $output_stock_sub = lang(array(
                'string' => '{var:1} product{suffix:1}',
                'vars' => $pg_count($product_count),
                'suffix' => ($product_count == 1) ? '' : 's'))
            . ' <span class="pg-ec-dot">&middot;</span> '
            . lang(array(
                'string' => '{var:1} piece{suffix:1}',
                'vars' => $pg_count($quantity_total),
                'suffix' => ($quantity_total == 1) ? '' : 's'));

        // The value above counts the pieces that are not for sale too.
        if ($stock_summary['closed_pieces'] > 0) {
            $output_stock_sub .= ' <span class="pg-ec-dot">&middot;</span> '
                . h(lang(array('string' => '{var:1} more closed to sale', 'vars' => $pg_count($stock_summary['closed_pieces']))));
        }

        // Only when there is something to act on. A steady "0
        // out of stock" is a phrase the eye learns to skip, and then the
        // day it says 3 it gets skipped too.
        if ($out_of_stock_count > 0) {
            $output_stock_sub .= ' <span class="pg-ec-dot">&middot;</span> '
                . '<span class="pg-ec-warn">'
                . lang(array(
                    'string' => '{var:1} out of stock',
                    'vars' => $pg_count($out_of_stock_count),
                ))
                . '</span>';
        }

        if ($stock_summary['closed_pieces'] > 0) {
            $output_stock_sub .= '<div>' . pg_stock_closed_split_text($pg_money($stock_value - $stock_summary['closed_value']), $pg_money($stock_summary['closed_value']), $stock_summary['closed_pieces']) . '</div>';
        }

        // Average basket and the age of the last order: the two
        // questions the removed tiles could not answer. The second
        // one is the cheapest "is this shop still trading?" signal
        // on the card -- a period row reading zero cannot tell a
        // quiet Tuesday from a checkout that has been broken since
        // Friday. get_relative_time() switches to a plain date past
        // a month, which is the right answer at that distance.
        $output_average_order = ($all_count > 0)
            ? $pg_money($all_total / $all_count)
            : '&mdash;';
        $output_last_order = ($last_order_date > 0)
            ? h(get_relative_time(array('timestamp' => $last_order_date, 'format' => 'plain_text')))
            : '&mdash;';

        // ── Period rows ──────────────────────────────────────────
        //
        // "Last 1 Year" is gone. On any shop older than a year it
        // says the same thing as the all-time figure, and on a shop
        // whose trade stopped a year ago it said 0 while the card
        // above it showed a lifetime total -- the state this dev
        // install is in. All Time carries the order count and the
        // lifetime total that used to need a tile of their own.
        $periods = array(
            array(
                'label' => lang('Today'),
                'icon' => 'bi-sun-fill',
                'color' => '#f59e0b',
                'count' => (int) ($order_summary['today_count'] ?? 0),
                'total' => (float) ($order_summary['today_total'] ?? 0),
            ),
            array(
                'label' => lang('Last 1 Week'),
                'icon' => 'bi-calendar-week',
                'color' => '#3b82f6',
                'count' => (int) ($order_summary['week_count'] ?? 0),
                'total' => (float) ($order_summary['week_total'] ?? 0),
            ),
            array(
                'label' => lang('Last 1 Month'),
                'icon' => 'bi-calendar-month',
                'color' => '#8b5cf6',
                'count' => (int) ($order_summary['month_count'] ?? 0),
                'total' => (float) ($order_summary['month_total'] ?? 0),
            ),
            array(
                'label' => lang('All Time'),
                'icon' => 'bi-infinity',
                'color' => '#10b981',
                'count' => $all_count,
                'total' => $all_total,
                'total_row' => true,
            ),
        );

        $output_period_rows = '';
        foreach ($periods as $p) {
            // Each period already has its own colour in $periods,
            // and the four of them are a scale rather than one card
            // accent, so they keep it.
            $output_period_rows .= pg_widget_row(array(
                'small' => true,
                'muted' => (($p['count'] == 0) && empty($p['total_row'])),
                'class' => (!empty($p['total_row']) ? 'pg-row-total' : ''),
                'color' => $p['color'],
                'badge' => '<i class="bi ' . $p['icon'] . '"></i>',
                'name'  => $p['label'],
                'aside' => '<span class="badge rounded-pill me-1" style="background:' . $p['color'] . '22;color:color-mix(in srgb, ' . $p['color'] . ' 50%, var(--pg-fg-emphasis))">' . $pg_count($p['count']) . '</span>'
                    . '<span class="fw-semibold">' . ($p['count'] > 0 ? $pg_money($p['total']) : '&mdash;') . '</span>',
            ));
        }

        // ── Best sellers ─────────────────────────────────────────
        //
        // Moved here from the Trending Content card, which is retired:
        // what sold is a question about the shop, and it belongs beside
        // the shop's totals rather than beside the page views.
        //
        // The last thirty days rather than all time. All time is the
        // same five products for a year on any established shop, and it
        // is an aggregate over every order line ever written; thirty
        // days says what is selling now and reads a month of lines.
        // A shop with no sales in the month falls back to all time, so
        // a quiet season still shows what the shop is known for.
        $best_since = pg_dashboard_days_back($midnight, 29);
        $best_sellers = pg_dashboard_best_sellers($best_since, 6);
        $best_cards = pg_dashboard_best_sellers_gift_cards($best_since);
        $best_window = lang('Last 30 days');

        if (empty($best_sellers) && ($best_cards === null)) {
            $best_sellers = pg_dashboard_best_sellers(0, 6);
            $best_cards = pg_dashboard_best_sellers_gift_cards(0);
            $best_window = lang('All Time');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $best_sellers = pg_product_rows_pictures_shown($best_sellers);
        $output_best = '';

        // edit_product.php asks for commerce, not for commerce reports: a
        // user who may only read the card gets the rows without links.
        $ec_can_open = (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE);

        foreach ($best_sellers as $rank => $best) {
            $output_best .= pg_widget_row(array(
                'small' => true,
                'href'  => $ec_can_open ? 'edit_product.php?id=' . (int) $best['id'] : '',
                'badge' => ($best['image_name'] != '')
                    ? '<img src="' . h(pg_image_panel_thumb_url(pg_file_page_address($best['image_name']))) . '" alt="">'
                    : '<span class="pg-rank">' . ($rank + 1) . '</span>',
                'name'  => h($best['name']),
                'aside' => '<span class="badge rounded-pill pg-ec-qty">' . $pg_count($best['qty']) . '</span> '
                    . '<span class="fw-semibold">' . $pg_money($best['revenue']) . '</span>',
            ));
        }

        // The gift cards under the ranking of goods: their money counts as a
        // sale when they are spent.
        if ($best_cards !== null) {
            $output_best .= pg_widget_row(array(
                'small' => true,
                'badge' => '<i class="bi bi-gift" aria-hidden="true"></i>',
                'name'  => h(lang('Gift Cards')),
                'aside' => '<span class="badge rounded-pill pg-ec-qty">' . $pg_count($best_cards['qty']) . '</span> '
                    . '<span class="fw-semibold">' . $pg_money($best_cards['revenue']) . '</span>',
            ));
        }

        if ($output_best === '') {
            $output_best = pg_widget_empty('bi-bag', lang('There is not enough data yet.'));
        }

        $output_data = '
        <div class="card-body p-0 pg-split">
          <div class="pg-split-half">
            <div class="pg-ec-head">
                <div class="pg-ec-line">
                    <span class="pg-ec-val">' . $pg_money($stock_value) . '</span>
                    <span class="pg-ec-lbl fg-secondary">' . lang('Stock Value') . '</span>
                </div>
                <div class="pg-ec-sub fg-secondary">' . $output_stock_sub . '</div>
            </div>
            <div class="pg-ec-facts">
                <div class="pg-ec-fact">
                    <span class="fg-secondary">' . lang('Average order') . '</span>
                    <b>' . $output_average_order . '</b>
                </div>
                <div class="pg-ec-fact">
                    <span class="fg-secondary">' . lang('Last order') . '</span>
                    <b>' . $output_last_order . '</b>
                </div>
            </div>
            <div class="border-top mx-3 mb-1"></div>
            <div class="pg-list">' . $output_period_rows . '</div>
            ' . (pg_gift_card_sale_products() ? '<div class="pg-ec-sub fg-secondary px-3 pb-2">' . h(lang('What customers paid; gift cards on the day they are sold.')) . '</div>' : '') . '
          </div>
          <div class="pg-split-half">
            <div class="pg-list">
              ' . pg_widget_row_heading(lang('Best Sellers'), h($best_window)) . '
              ' . $output_best . '
            </div>
          </div>
        </div>';

        //return success json output
        $response = array(
            'status' => 'success',
            'message' => 'Action Success',
            'data' => $output_data,
        );
        return $response;
    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Access denied'
        );
        return $response;
    }
}

/**
 * The products that sold the most units since a moment, with what they took.
 * What an exchange took back is off both (pg_order_exchange_lines()).
 * Gift cards are not ranked among them (pg_dashboard_best_sellers_gift_cards()).
 *
 * @param int $since a timestamp, or 0 for all time
 * @param int $limit
 * @return array[] id, name, image_name, qty, revenue (base minor units)
 */
function pg_dashboard_best_sellers($since, $limit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');

    $out = array();
    $back = pg_order_exchange_lines('orders.order_date >= ' . (int) $since);
    $more = count(array_unique(array_column($back, 'product_id')));

    $rows = (array) db_items(pg_dashboard_best_sellers_sql($since, $limit + $more, pg_order_base_sql(pg_order_line_charged_sql(pg_line_amount_without_tax_sql('(oi.price * oi.quantity)', 'oi.tax_total', 'o'), $since, 'oi', 'o'), 'o'), pg_gift_card_sale_products(), pg_order_gave_sql('o')));

    foreach (pg_order_exchange_lines_rank($rows, $back, $limit, 'id', 'total_qty', 'total_revenue') as $row) {
        $out[] = array(
            'id'         => (int) $row['id'],
            'name'       => (string) $row['product_name'],
            'image_name' => (string) $row['image_name'],
            'qty'        => (int) $row['total_qty'],
            'revenue'    => (float) $row['total_revenue'],
        );
    }

    return $out;
}

/**
 * The gift cards sold since a moment, for the line under the best sellers:
 * their units and what they took, summed as the ranked products are.
 *
 * @param int $since a timestamp, or 0 for all time
 * @return array|null qty, revenue (base minor units); null when none was sold
 */
function pg_dashboard_best_sellers_gift_cards($since)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');

    $cards = pg_gift_card_sale_products();

    if (!$cards) {
        return null;
    }

    $row = db_item("SELECT
            COALESCE(SUM(oi.quantity), 0) AS qty,
            COALESCE(SUM(" . pg_order_base_sql(pg_order_line_charged_sql(pg_line_amount_without_tax_sql('(oi.price * oi.quantity)', 'oi.tax_total', 'o'), $since, 'oi', 'o'), 'o') . "), 0) AS revenue
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.status IN ('complete', 'exported')
        " . (((int) $since > 0) ? "AND o.order_date >= " . (int) $since : '') . "
        AND oi.product_id IN (" . implode(',', $cards) . ")");

    return ((int) ($row['qty'] ?? 0) > 0) ? array('qty' => (int) $row['qty'], 'revenue' => (float) $row['revenue']) : null;
}

/**
 * The best sellers query. Pure.
 *
 * order_items.price is in the order's charged currency, so each line is
 * summed through $line_base, pg_order_base_sql() over the line amount:
 * base minor units at the order's charged_rate, 0 where the rate is unknown.
 * Rows with equal quantities come back in no defined order, so the product
 * id breaks the tie; without it the list could reorder itself on every load.
 *
 * @param int    $since      a timestamp, or 0 for all time
 * @param int    $limit
 * @param string $line_base  SQL of one line's amount in base minor units
 * @param int[]  $cards      the gift card products, left out of the ranking
 * @param string $own        pg_order_own_sale_sql('o'): the ranking says what
 *                           was bought, and an exchange or goods sent again
 *                           would count one purchase twice
 * @return string
 */
function pg_dashboard_best_sellers_sql($since, $limit, $line_base, $cards = array(), $own = '')
{
    return "SELECT
            p.id,
            MAX(COALESCE(NULLIF(p.short_description, ''), p.name)) AS product_name,
            MAX(p.image_name) AS image_name,
            SUM(oi.quantity) AS total_qty,
            COALESCE(SUM(" . $line_base . "), 0) AS total_revenue
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        JOIN products p ON p.id = oi.product_id
        WHERE o.status IN ('complete', 'exported')" . $own . "
        " . (((int) $since > 0) ? "AND o.order_date >= " . (int) $since : '') . "
        " . ($cards ? "AND p.id NOT IN (" . implode(',', array_map('intval', $cards)) . ")" : '') . "
        GROUP BY p.id
        ORDER BY total_qty DESC, p.id ASC
        LIMIT " . (int) $limit;
}
