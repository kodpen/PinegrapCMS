<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Sales, added up.
//
// Every figure here can be worked out from /orders, and that is exactly the
// problem: a shop with forty thousand orders cannot be asked to page through
// all of them to draw one chart. The database can add them up in one statement,
// so it does.
//
// What counts as a sale is a decision rather than a fact, so it is written down
// here rather than assumed: complete and exported orders. An incomplete order
// is an abandoned basket, and a cancelled one is money that went back. Both are
// available through the status parameter for a caller who wants them - a shop
// measuring its abandonment rate is asking a real question.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

function api_reports_sales($params) {

	// A month of days, when nothing was asked for: a useful answer rather than
	// the whole history of the shop.
	$to = isset($params['to']) ? (int)$params['to'] : time();

	$from = isset($params['from']) ? (int)$params['from'] : ($to - (30 * 86400));

	if ($from > $to) {

		api_fail_validation(lang('from is after to.'), 'from');

	}

	$interval = isset($params['interval']) ? (string)$params['interval'] : 'day';

	// The order date is a unix column, so the grouping is done on the date the
	// site's own zone makes of it - the same day the panel shows, not the day
	// UTC would have made of an order placed at half past two in the morning.
	// The session's time_zone is only the offset of the moment of the request,
	// so the zone's offsets over the window are worked out here and added to
	// each order date: an order on the other side of a clock change keeps its
	// own day.
	$period = api_reports_sales_period_sql(api_reports_sales_zone_offsets($from, $to, date_default_timezone_get()), $interval);

	$statuses = array('complete', 'exported');

	if (isset($params['status']) && ($params['status'] !== '')) {

		$statuses = array((string)$params['status']);

	}

	$where = api_reports_sales_where($statuses, $from, $to);

	$max = api_reports_sales_max_periods();

	// A cart has no figures of its own until it is placed: asked for carts,
	// each is summed from its active lines and its recipients' shipping, as
	// the Order Report sums one.
	$carts = ($statuses === array('incomplete'));

	$columns = '';

	// A market's order keeps its amounts in the currency it was charged in:
	// each is read in base at the order's own rate before it is added up.
	foreach (api_reports_sales_figures($carts) as $name => $expr) {

		$columns .= ",\n\t\t\tSUM(" . pg_order_base_sql($expr) . ") AS " . $name;

	}

	$joins = $carts ? api_reports_sales_cart_joins($from, $to, pg_order_item_active_sql('cart_items')) : '';

	$group_by = isset($params['group_by']) ? (string)$params['group_by'] : '';

	// Grouped by something else than time, the whole window is one period: its
	// figures are the totals.
	if ($group_by !== '') {

		$period = "''";

	}

	// One row past the most an answer carries tells a window that holds more
	// apart from one that holds exactly that many.
	$rows = api_rows("SELECT " . $period . " AS period,
			COUNT(*) AS orders" . $columns . "
		FROM orders
		" . $joins . "
		" . $where . "
		GROUP BY period
		ORDER BY period ASC
		LIMIT " . ($max + 1));

	// What each order of the window sold in gift cards, by the period it falls
	// in; nothing is read for a window the answer refuses.
	$sales = array();

	$cards = array();

	$back = array();

	if (count($rows) <= $max) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');

		$sales = pg_gift_card_sales("SELECT orders.id FROM orders " . $where);

		// The goods exchanges of the window took back.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');

		foreach (pg_order_exchange_lines("orders.id IN (SELECT picked.id FROM (SELECT orders.id FROM orders " . $where . ") AS picked)") as $line) {

			$sales[$line['order_id']] = ($sales[$line['order_id']] ?? array('order_date' => $line['order_date'], 'sold' => 0, 'sold_charged' => 0)) + array('back' => 0, 'back_charged' => 0);

			$sales[$line['order_id']]['back'] += $line['net'];

			$sales[$line['order_id']]['back_charged'] += $line['net_charged'];

		}

		$cards = ($group_by !== '') ? array('' => array_sum(array_column($sales, 'sold'))) : api_reports_sales_cards($sales, $interval);

		$back = ($group_by !== '') ? array('' => array_sum(array_column($sales, 'back'))) : api_reports_sales_cards($sales, $interval, 'back');

	}

	$tally = api_reports_sales_tally($rows, $max, $cards, $back);

	// Cut at the limit, the answer gave the requested window back with only
	// its first periods in it and totals added up from those alone: a chart of
	// 500 days of sales read as 400. Only periods that hold orders come back, so
	// a long window over a quiet shop still fits; one that does not is refused
	// rather than answered short.
	if ($tally === null) {

		if ($interval === 'month') {

			$message = lang(array('string' => 'Orders fall in more than {var:1} months of this window. Ask for a shorter one.', 'vars' => $max));

		} else {

			$message = lang(array('string' => 'Orders fall on more than {var:1} days of this window. Ask for a shorter one, or by month.', 'vars' => $max));

		}

		api_fail_validation($message, 'from');

	}

	$grouped = array('groups' => array(), 'groups_left_out' => 0);

	if ($group_by !== '') {

		$grouped = api_reports_sales_grouped($group_by, $where, $joins, $carts, $sales, isset($params['limit']) ? (int)$params['limit'] : 50, isset($params['sort']) ? (string)$params['sort'] : 'total');

	}

	api_ok(array(
		'from'     => api_time($from),
		'to'       => api_time($to),
		'interval' => ($group_by !== '') ? null : (($interval === 'month') ? 'month' : 'day'),
		'group_by' => ($group_by !== '') ? $group_by : null,
		'statuses' => $statuses,
		// Minor units, like every other amount this API reports, and the code
		// is on /meta beside the rest of the store's money settings.
		'totals'   => $tally['totals'],
		'periods'  => ($group_by !== '') ? array() : $tally['periods'],
		'groups'   => $grouped['groups'],
		'groups_left_out' => $grouped['groups_left_out']
	));

}

// The orders a sales report adds up: those of the statuses in the window. An
// incomplete order nobody put anything in is no cart, so the carts counted
// are the ones the Orders list and the Order Report count
// (pg_order_cart_lines_sql()). Pure but for escape().
function api_reports_sales_where($statuses, $from, $to) {

	$in = array();

	foreach ($statuses as $status) {

		$in[] = "'" . escape($status) . "'";

	}

	$where = "WHERE (status IN (" . implode(',', $in) . "))
		AND (order_date >= '" . (int)$from . "') AND (order_date <= '" . (int)$to . "')";

	if (in_array('incomplete', $statuses, true)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');

		$where .= ' AND ' . pg_order_cart_lines_sql();

	}

	return $where;

}

// The values of group_by and the Order Report's levels each stands for, the
// first level first. No level that names a person or a card is here. Pure.
function api_reports_sales_levels() {

	return array(
		'offer'           => array('offer'),
		'offer_code'      => array('special_offer_code'),
		'referral_source' => array('referral_source_code'),
		'payment_method'  => array('payment_method'),
		'country'         => array('billing_country'),
		'region'          => array('billing_country', 'billing_state'),
		'currency'        => array('currency_code'),
		'status'          => array('order_status'),
		'utm_source'      => array('utm_source'),
		'utm_medium'      => array('utm_medium'),
		'utm_campaign'    => array('utm_campaign'),
		'utm_term'        => array('utm_term'),
		'utm_content'     => array('utm_content')
	);

}

// The sales of a window by one of those values, filed as the Order Report
// files them: an order of two offers stands under both, and spellings that
// differ by case are one group. The database adds up by the exact stored
// bytes, because its collation would also join Çorum and Corum, which the
// report keeps apart; pg_order_report_group_keys() joins the rest.
//
// A row holds one currency, the one its orders were charged in, so a group
// sold in two is two rows; base_total and base_net_sales read each order at
// its own rate. $limit counts the groups that have a value, the largest first
// by base_total, or by orders with $sort 'orders'; what is past it comes as a
// rest row for each currency.
//
// $where and $joins pick and read the orders as api_reports_sales() does,
// $sales is pg_gift_card_sales() of the same orders, with the goods an
// exchange took back (back, back_charged).
function api_reports_sales_grouped($group_by, $where, $joins, $carts, $sales, $limit, $sort = 'total') {

	$levels = api_reports_sales_levels()[$group_by];

	$by_offer = ($levels === array('offer'));

	$charged = pg_order_charged_ready() ? 'orders.charged_currency' : "''";

	$values = array();

	foreach ($levels as $level) {

		$values[] = $by_offer ? 'offer_marks.offer_id' : pg_order_report_level_column($level);

	}

	// The offers of the picked orders, a row an order and offer.
	$marks = function($picked) use ($by_offer) {

		return $by_offer ? 'LEFT JOIN (' . pg_order_report_offer_marks_sql($picked, pg_order_item_active_sql()) . ') AS offer_marks ON offer_marks.order_id = orders.id' : '';

	};

	$sums = 'COUNT(*) AS orders';

	foreach (api_reports_sales_figures($carts) as $name => $expr) {

		$sums .= ', SUM(' . $expr . ') AS ' . $name;

		if (in_array($name, array('subtotal', 'discount', 'total'), true)) {

			$sums .= ', SUM(' . pg_order_base_sql($expr) . ') AS base_' . $name;

		}

	}

	$select = array();

	$group = array();

	foreach ($values as $number => $value) {

		$select[] = 'MIN(' . $value . ') AS level_' . $number;

		$group[] = $by_offer ? $value : 'CAST(' . $value . ' AS BINARY)';

	}

	$picked = 'SELECT orders.id FROM orders ' . $where;

	// In the order the orders were placed, so a group is named by its first
	// order's spelling, as on the screen.
	$rows = api_rows('SELECT ' . implode(', ', $select) . ', MIN(' . $charged . ') AS charged, MIN(orders.id) AS first_id, ' . $sums . '
		FROM orders ' . $marks($picked) . ' ' . $joins . '
		' . $where . '
		GROUP BY ' . implode(', ', $group) . ', ' . $charged . '
		ORDER BY first_id ASC');

	$groups = array();

	$index = array();

	$place = function($row) use ($levels, &$groups, &$index) {

		$names = array();

		foreach (array_keys($levels) as $number) {

			$names[] = trim((string)$row['level_' . $number]);

		}

		$key = implode('/', pg_order_report_group_keys($index, $names));

		if (!isset($groups[$key])) {

			$groups[$key] = array('names' => $names, 'rows' => array());

		}

		return $key;

	};

	foreach ($rows as $row) {

		api_reports_sales_group_add($groups[$place($row)]['rows'], $row);

	}

	// The gift cards the orders sold, each in the groups its order stands in.
	$card_groups = array();

	foreach (array_chunk(array_keys($sales), 500) as $chunk) {

		$in = 'WHERE orders.id IN (' . implode(',', array_map('intval', $chunk)) . ')';

		$select = array('orders.id', $charged . ' AS charged');

		foreach ($values as $number => $value) {

			$select[] = $value . ' AS level_' . $number;

		}

		foreach (api_rows('SELECT ' . implode(', ', $select) . ' FROM orders ' . $marks('SELECT orders.id FROM orders ' . $in) . ' ' . $in) as $row) {

			$key = $place($row);

			$sale = $sales[(int)$row['id']];

			api_reports_sales_group_add($groups[$key]['rows'], array('charged' => $row['charged'], 'gift_cards_sold' => $sale['sold_charged'], 'base_gift_cards_sold' => $sale['sold'],
				'returned_goods' => $sale['back_charged'] ?? 0, 'base_returned_goods' => $sale['back'] ?? 0));

			$card_groups[(int)$row['id']][$key] = (string)$row['charged'];

		}

	}

	$groups = api_reports_sales_group_names($group_by, $groups);

	uasort($groups, function($a, $b) use ($sort) {

		if ($a['known'] !== $b['known']) {

			return $a['known'] ? -1 : 1;

		}

		$orders = ($sort === 'orders') ? (array_sum(array_column($b['rows'], 'orders')) <=> array_sum(array_column($a['rows'], 'orders'))) : 0;

		return $orders ?: (($b['base_total'] <=> $a['base_total']) ?: strnatcasecmp($a['name'], $b['name']));

	});

	$known = array_filter($groups, function($group) {

		return $group['known'];

	});

	$left = array_slice($known, max(1, (int)$limit), null, true);

	$out = array();

	foreach (array_diff_key($groups, $left) as $group) {

		$out = array_merge($out, api_reports_sales_group_rows($group, false));

	}

	if ($left) {

		$rest = array();

		if ($by_offer) {

			// Two offers left out can hold the same order, which the rest
			// counts once: it is added up from the orders again.
			$kept = array(0);

			foreach (array_diff_key($known, $left) as $group) {

				$kept[] = (int)$group['names'][0];

			}

			$rows = api_rows('SELECT MIN(' . $charged . ') AS charged, ' . $sums . '
				FROM orders ' . $joins . '
				' . $where . '
					AND orders.id IN (SELECT left_marks.order_id
						FROM (' . pg_order_report_offer_marks_sql($picked, pg_order_item_active_sql()) . ') AS left_marks
						WHERE left_marks.offer_id NOT IN (' . implode(',', $kept) . '))
				GROUP BY ' . $charged);

			foreach ($rows as $row) {

				api_reports_sales_group_add($rest, $row);

			}

			foreach ($card_groups as $id => $keys) {

				if (array_intersect_key($keys, $left)) {

					api_reports_sales_group_add($rest, array('charged' => reset($keys), 'gift_cards_sold' => $sales[$id]['sold_charged'], 'base_gift_cards_sold' => $sales[$id]['sold'],
						'returned_goods' => $sales[$id]['back_charged'] ?? 0, 'base_returned_goods' => $sales[$id]['back'] ?? 0));

				}

			}

		} else {

			foreach ($left as $group) {

				foreach ($group['rows'] as $currency => $figures) {

					api_reports_sales_group_add($rest, array('charged' => $currency) + $figures);

				}

			}

		}

		$out = array_merge($out, api_reports_sales_group_rows(array('group' => null, 'name' => lang('Other'), 'country' => null, 'rows' => $rest), true));

	}

	return array('groups' => $out, 'groups_left_out' => count($left));

}

// Adds a row of sums to a group's figures of the currency it was charged in;
// an order without one was charged in the base currency. Pure.
function api_reports_sales_group_add(&$rows, $sums) {

	$currency = pg_order_currency_code($sums['charged']);

	$currency = ($currency === '') ? pg_order_currency_code(BASE_CURRENCY_CODE) : $currency;

	if (!isset($rows[$currency])) {

		$rows[$currency] = array_fill_keys(array_merge(array('orders'), array_keys(api_reports_sales_figures(false)),
			array('gift_cards_sold', 'returned_goods', 'base_total', 'base_subtotal', 'base_discount', 'base_gift_cards_sold', 'base_returned_goods')), 0);

	}

	foreach ($rows[$currency] as $name => $value) {

		$rows[$currency][$name] = $value + (int)($sums[$name] ?? 0);

	}

}

// The groups with what they answer as (group, name, country), whether they
// have a value at all, and their total in base currency.
function api_reports_sales_group_names($group_by, $groups) {

	$offers = array();

	if ($group_by === 'offer') {

		$ids = array();

		foreach ($groups as $group) {

			$ids[] = $group['names'][0];

		}

		$numbers = array_filter(array_map('intval', $ids));

		$offers = pg_order_report_offer_names($ids, $numbers ? api_rows('SELECT id, code, description FROM offers WHERE id IN (' . implode(',', $numbers) . ')') : array());

	}

	$levels = api_reports_sales_levels()[$group_by];

	$countries = ($levels[0] === 'billing_country') ? pg_report_view_country_names() : array();

	foreach ($groups as $key => $group) {

		$value = $group['names'][count($levels) - 1];

		$country = ($levels[0] === 'billing_country') ? $group['names'][0] : '';

		$known = (implode('', $group['names']) !== '');

		if ($group_by === 'offer') {

			$name = $offers[$value] ?? $value;

		} elseif ($country === '') {

			$name = pg_order_report_level_name($value, $levels[count($levels) - 1]);

		} else {

			$name = pg_report_view_country_name('billing_country', $country, $countries);

			if (($group_by === 'region') && ($value !== '')) {

				$name = $value . ', ' . $name;

			}

		}

		$groups[$key] += array(
			// A known country without a state is a region of its own, so its
			// value is '' and not null.
			'group'      => $known ? $value : null,
			'name'       => $name,
			'country'    => ($country !== '') ? $country : null,
			'known'      => $known,
			'base_total' => array_sum(array_column($group['rows'], 'base_total'))
		);

	}

	return $groups;

}

// A group's rows of the answer, one a currency, the largest in base currency
// first. Pure.
function api_reports_sales_group_rows($group, $rest) {

	$rows = array();

	foreach ($group['rows'] as $currency => $figures) {

		$row = array(
			'group'    => $group['group'],
			'name'     => $group['name'],
			'country'  => $group['country'],
			'currency' => (string)$currency,
			'rest'     => $rest,
			'orders'   => $figures['orders']
		);

		foreach (array_keys(api_reports_sales_figures(false)) as $name) {

			$row[$name] = api_money($figures[$name]);

		}

		$row['gift_cards_sold'] = api_money($figures['gift_cards_sold']);

		$row['returned_goods'] = api_money($figures['returned_goods']);

		$row['net_sales'] = $row['subtotal'] - $row['discount'] - $row['gift_cards_sold'] - $row['returned_goods'];

		$row['base_total'] = api_money($figures['base_total']);

		$row['base_net_sales'] = api_money($figures['base_subtotal'] - $figures['base_discount'] - $figures['base_gift_cards_sold'] - $figures['base_returned_goods']);

		$rows[] = $row;

	}

	usort($rows, function($a, $b) {

		return ($b['base_total'] <=> $a['base_total']) ?: strcmp($a['currency'], $b['currency']);

	});

	return $rows;

}

// The money figures of the sales report, each an SQL expression over one
// order, in base currency before pg_order_base_sql(). A placed order's
// orders.total is subtotal - discount + tax + shipping - gift card + card
// surcharge + installment charge, so every figure of it is here and, with
// return_paid taken off (what a return paid of an exchange, which the first
// order counts already), a period's figures make its total. A cart's figures are not written until
// it is placed: its subtotal and tax come from its active lines, its
// shipping from its recipients (api_reports_sales_cart_joins()), its
// discount when it was sent to pay; gift card and charges are settled at
// placing. The subtotal is without tax: where an order's prices hold it, the
// tax comes off, by the order's own mark ($marked: orders.prices_include_tax
// exists, $paid: orders.return_paid does). Pure when both are given.
function api_reports_sales_figures($carts, $marked = null, $paid = null) {

	if (!$carts) {

		$figures = array();

		foreach (array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'return_paid', 'total') as $name) {

			$figures[$name] = 'orders.' . $name;

		}

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

		$paid = ($paid === null) ? pg_order_return_paid_ready() : $paid;

		$figures['return_paid'] = $paid ? "(CASE WHEN orders.follows_kind = 'exchange' THEN orders.return_paid ELSE 0 END)" : '0';

		$figures['total'] = pg_order_revenue_sql('orders', $paid);

		$figures['subtotal'] = pg_line_amount_without_tax_sql($figures['subtotal'], $figures['tax'], 'orders', $marked);

		return $figures;

	}

	$tax = 'COALESCE(cart_lines.tax, 0)';

	$subtotal = pg_line_amount_without_tax_sql('COALESCE(cart_lines.subtotal, 0)', $tax, 'orders', $marked);

	$shipping = 'COALESCE(cart_ships.shipping, 0)';

	return array(
		'subtotal'            => $subtotal,
		'discount'            => 'orders.discount',
		'tax'                 => $tax,
		'shipping'            => $shipping,
		'gift_card_discount'  => '0',
		'surcharge'           => '0',
		'installment_charges' => '0',
		'return_paid'         => '0',
		'total'               => '(' . $subtotal . ' - orders.discount + ' . $tax . ' + ' . $shipping . ')'
	);

}

// The joins that give each cart of the window its lines summed (cart_lines:
// subtotal, tax) and its recipients' shipping (cart_ships), as the Order
// Report reads a cart: only active lines count, and a recipient only while it
// holds one. Both read only the window's carts. $active is
// pg_order_item_active_sql('cart_items'). Pure.
function api_reports_sales_cart_joins($from, $to, $active) {

	$carts = "(cart_orders.status = 'incomplete') AND (cart_orders.order_date >= " . (int)$from . ") AND (cart_orders.order_date <= " . (int)$to . ")";

	return "LEFT JOIN (SELECT cart_items.order_id,
				SUM(cart_items.price * CAST(cart_items.quantity AS SIGNED)) AS subtotal,
				SUM(cart_items.tax_total) AS tax
			FROM order_items AS cart_items
			INNER JOIN orders AS cart_orders ON cart_orders.id = cart_items.order_id
			WHERE " . $carts . $active . "
			GROUP BY cart_items.order_id) AS cart_lines ON cart_lines.order_id = orders.id
		LEFT JOIN (SELECT cart_recipients.order_id,
				SUM(cart_recipients.shipping_cost) AS shipping
			FROM ship_tos AS cart_recipients
			INNER JOIN orders AS cart_orders ON cart_orders.id = cart_recipients.order_id
			WHERE " . $carts . "
				AND EXISTS (SELECT 1 FROM order_items AS cart_items
					WHERE cart_items.ship_to_id = cart_recipients.id" . $active . ")
			GROUP BY cart_recipients.order_id) AS cart_ships ON cart_ships.order_id = orders.id";

}

// The most periods one sales report carries.
function api_reports_sales_max_periods() {

	return 400;

}

// The site zone's offsets from UTC over a window, as stretches: array(first
// second, offset in seconds), the first starting at $from. A zone without
// clock changes is one stretch. An unknown zone name reads as the zone PHP
// runs in.
function api_reports_sales_zone_offsets($from, $to, $zone_name) {

	try {

		$zone = new DateTimeZone($zone_name);

	} catch (Exception $e) {

		$zone = new DateTimeZone(date_default_timezone_get());

	}

	$stretches = array();

	// The window is inclusive (order_date <= $to), but getTransitions() leaves
	// out a change on its end second: an order on that very second kept the
	// old offset. Ask one second further; the check below drops that extra
	// second on a PHP that counts the end.
	$transitions = $zone->getTransitions($from, $to + 1);

	if (!is_array($transitions) || !$transitions) {

		$moment = new DateTime('@' . $from);

		return array(array($from, $zone->getOffset($moment)));

	}

	foreach ($transitions as $transition) {

		if ((int)$transition['ts'] > $to) {

			continue;

		}

		$start = max($from, (int)$transition['ts']);

		$offset = (int)$transition['offset'];

		// The first entry repeats the offset in force at $from, and some PHP
		// versions list a change twice: keep only real changes.
		if ($stretches && ($stretches[count($stretches) - 1][1] === $offset)) {

			continue;

		}

		$stretches[] = array($start, $offset);

	}

	return $stretches;

}

// The period of an order as an SQL expression: the order date plus the offset
// of its stretch, read as a date on a fixed start rather than through
// FROM_UNIXTIME, so neither the session's time_zone nor MySQL's named zone
// tables (missing on many hosts) take part.
function api_reports_sales_period_sql($stretches, $interval) {

	$offset = (string)(int)$stretches[0][1];

	for ($i = 1; $i < count($stretches); $i++) {

		$offset = 'CASE WHEN order_date >= ' . (int)$stretches[$i][0] . ' THEN ' . (int)$stretches[$i][1] . ' ELSE ' . $offset . ' END';

	}

	$format = ($interval === 'month') ? '%Y-%m' : '%Y-%m-%d';

	return "DATE_FORMAT(DATE_ADD(CAST('1970-01-01 00:00:00' AS DATETIME), INTERVAL (order_date + " . $offset . ") SECOND), '" . $format . "')";

}

// What was sold in gift cards in each period: the orders' own figures
// (pg_gift_card_sales()) added up by the day or the month of their order date
// on the site's clock, the names api_reports_sales_period_sql() gives. With
// $figure 'back', the goods their exchanges took back.
function api_reports_sales_cards($sales, $interval, $figure = 'sold') {

	$cards = array();

	foreach ($sales as $sale) {

		$period = date(($interval === 'month') ? 'Y-m' : 'Y-m-d', $sale['order_date']);

		$cards[$period] = ($cards[$period] ?? 0) + ($sale[$figure] ?? 0);

	}

	return $cards;

}

// The periods of a sales report and the totals of the whole window, out of the
// grouped rows and what each period sold in gift cards
// (api_reports_sales_cards()). Net sales is the subtotal less the discount and
// the gift cards sold, whose money counts when the card is spent, and the goods
// exchanges took back ($back, by period). Null
// when there are more rows than one answer carries: the totals would then
// cover part of the window only.
function api_reports_sales_tally($rows, $max, $cards = array(), $back = array()) {

	if (count($rows) > $max) {

		return null;

	}

	$periods = array();

	$totals = array('orders' => 0, 'subtotal' => 0, 'discount' => 0, 'tax' => 0,
		'shipping' => 0, 'gift_card_discount' => 0, 'surcharge' => 0,
		'installment_charges' => 0, 'return_paid' => 0, 'total' => 0, 'gift_cards_sold' => 0, 'returned_goods' => 0, 'net_sales' => 0);

	foreach ($rows as $row) {

		$period = array(
			'period'    => (string)$row['period'],
			'orders'    => (int)$row['orders'],
			'subtotal'  => api_money($row['subtotal']),
			'discount'  => api_money($row['discount']),
			'tax'       => api_money($row['tax']),
			'shipping'  => api_money($row['shipping']),
			'gift_card_discount' => api_money($row['gift_card_discount'] ?? 0),
			'surcharge' => api_money($row['surcharge']),
			'installment_charges' => api_money($row['installment_charges'] ?? 0),
			'return_paid' => api_money($row['return_paid'] ?? 0),
			'total'     => api_money($row['total']),
			'gift_cards_sold' => api_money($cards[(string)$row['period']] ?? 0),
			'returned_goods' => api_money($back[(string)$row['period']] ?? 0)
		);

		$period['net_sales'] = $period['subtotal'] - $period['discount'] - $period['gift_cards_sold'] - $period['returned_goods'];

		foreach ($totals as $key => $value) {

			$totals[$key] = $value + $period[$key];

		}

		$periods[] = $period;

	}

	return array('periods' => $periods, 'totals' => $totals);

}

// What api_reports_sales() answers with, declared for the OpenAPI document.
function api_sales_report_schema() {

	$figures = array(
		'orders'    => 'integer',
		'subtotal'  => 'integer',
		'discount'  => 'integer',
		'tax'       => 'integer',
		'shipping'  => 'integer',
		'gift_card_discount' => 'integer',
		'surcharge' => 'integer',
		'installment_charges' => 'integer',
		'return_paid' => 'integer',
		'total'     => 'integer',
		'gift_cards_sold' => 'integer',
		'returned_goods' => 'integer',
		'net_sales' => 'integer'
	);

	return array(
		'from'     => 'string?',
		'to'       => 'string?',
		'interval' => 'string?',
		'group_by' => 'string?',
		'statuses' => 'string[]',
		'totals'   => $figures,
		'periods'  => array(array_merge(array('period' => 'string'), $figures)),
		'groups'   => array(array_merge(array(
			'group'    => 'string?',
			'name'     => 'string',
			'country'  => 'string?',
			'currency' => 'string',
			'rest'     => 'boolean'
		), $figures, array(
			'base_total'     => 'integer',
			'base_net_sales' => 'integer'
		))),
		'groups_left_out' => 'integer'
	);

}

// Page speed as visitors' browsers measured it (includes/fn/page_vitals.php):
// the site, each day and the slowest pages of a window, from the hourly
// rollup.
function api_reports_vitals($params) {

	require_once(dirname(__FILE__) . '/visitors.php');

	if (!pg_vitals_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$window = api_visitors_window($params, 400);

	$device = isset($params['device']) ? (string)$params['device'] : '';

	$order = isset($params['order']) ? (string)$params['order'] : 'lcp';

	$limit = isset($params['limit']) ? (int)$params['limit'] : 10;

	$days = array();

	$figures = pg_vitals_site_and_days($window['first'], $window['last'], $device);

	foreach ($figures['days'] as $day) {

		$days[] = array('day' => $day['day']) + api_vitals_figures_present($day);

	}

	$pages = array();

	foreach (pg_vitals_pages($window['first'], $window['last'], $order, $limit, $device) as $page) {

		$pages[] = array(
			'page_id'   => $page['page_id'],
			'page_name' => ($page['page_name'] !== '') ? $page['page_name'] : null
		) + api_vitals_figures_present($page);

	}

	api_ok(array(
		'from'   => $window['first'],
		'to'     => $window['last'],
		'device' => ($device !== '') ? $device : null,
		'order'  => $order,
		'site'   => api_vitals_figures_present($figures['site']),
		'days'   => $days,
		'pages'  => $pages
	));

}

// The figures of pg_vitals_figures(), as the API gives them.
function api_vitals_figures_present($figures) {

	$out = array('views' => (int)$figures['views']);

	foreach (array('lcp', 'inp', 'cls') as $metric) {

		$out[$metric] = array(
			'samples'     => (int)$figures[$metric]['samples'],
			'p75'         => $figures[$metric]['p75'],
			'mean'        => $figures[$metric]['mean'],
			'good_share'  => $figures[$metric]['good_share'],
			'needs_share' => $figures[$metric]['needs_share'],
			'poor_share'  => $figures[$metric]['poor_share']
		);

	}

	return $out;

}

// What api_vitals_figures_present() returns.
function api_vitals_figures_schema() {

	$figure = array(
		'samples'     => 'integer',
		'p75'         => 'integer?',
		'mean'        => 'integer?',
		'good_share'  => 'number?',
		'needs_share' => 'number?',
		'poor_share'  => 'number?'
	);

	return array('views' => 'integer', 'lcp' => $figure, 'inp' => $figure, 'cls' => $figure);

}

// What api_reports_vitals() returns.
function api_vitals_report_schema() {

	$figures = api_vitals_figures_schema();

	return array(
		'from'   => 'string',
		'to'     => 'string',
		'device' => 'string?',
		'order'  => 'string',
		'site'   => $figures,
		'days'   => array(array('day' => 'string') + $figures),
		'pages'  => array(array('page_id' => 'integer', 'page_name' => 'string?') + $figures)
	);

}

// Recovered carts (includes/fn/cart_recovery_figures.php): the left carts of
// a window of whole site days, the touched ones, those that came back and
// those a touch recovered, in all, by channel and by message.
function api_reports_cart_recovery($params) {

	require_once(dirname(__FILE__) . '/visitors.php');

	if (!function_exists('pg_cart_recovery_ready') || !pg_cart_recovery_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$window = api_visitors_window($params, 400);

	$from = strtotime($window['first'] . ' 00:00:00');

	$to = strtotime($window['last'] . ' 00:00:00 +1 day');

	api_ok(api_cart_recovery_present(pg_cart_recovery_period($from, $to), $window['first'], $window['last']));

}

// The answer's shape from pg_cart_recovery_period(). Pure.
function api_cart_recovery_present($figures, $first, $last) {

	$out = array(
		'from'      => (string)$first,
		'to'        => (string)$last,
		'left'      => (int)$figures['left'],
		'untouched' => (int)$figures['untouched'],
		'reached'   => (int)$figures['reached'],
		'returned'  => (int)$figures['returned'],
		'recovered' => (int)$figures['recovered'],
		'revenue'   => api_money($figures['revenue']),
		'channels'  => array(),
		'messages'  => array()
	);

	foreach ($figures['channels'] as $channel => $row) {

		$out['channels'][] = array(
			'channel'   => (string)$channel,
			'reached'   => (int)$row['reached'],
			'returned'  => (int)$row['returned'],
			'recovered' => (int)$row['recovered'],
			'revenue'   => api_money($row['revenue'])
		);

	}

	foreach ($figures['messages'] as $row) {

		$out['messages'][] = array(
			'source_type' => (string)$row['source_type'],
			'source_id'   => (int)$row['source_id'],
			'channel'     => (string)$row['channel'],
			'label'       => isset($row['label']) ? (string)$row['label'] : '',
			'sent'        => (int)$row['sent'],
			'reached'     => (int)$row['reached'],
			'returned'    => (int)$row['returned'],
			'recovered'   => (int)$row['recovered'],
			'revenue'     => api_money($row['revenue'])
		);

	}

	return $out;

}

function api_cart_recovery_report_schema() {

	$figures = array(
		'reached'   => 'integer',
		'returned'  => 'integer',
		'recovered' => 'integer',
		'revenue'   => 'integer'
	);

	return array_merge(array(
		'from'      => 'string',
		'to'        => 'string',
		'left'      => 'integer',
		'untouched' => 'integer'
	), $figures, array(
		'channels'  => array(array_merge(array('channel' => 'string'), $figures)),
		'messages'  => array(array_merge(array('source_type' => 'string', 'source_id' => 'integer', 'channel' => 'string', 'label' => 'string', 'sent' => 'integer'), $figures))
	));

}

// The Customers report (includes/fn/customer_values.php): the summary the
// general job rebuilds once a day, never a sum over the orders at the call.
// A top customer's name is read from their last order when answered, and
// only for a key that may also read customers.
function api_reports_customer_value($params) {

	$summary = pg_customer_value_summary();

	list(, $pass) = pg_customer_value_pass_read();

	$names_shown = api_has_scope(api_current_scopes(), 'customers:read');

	$names = array();

	if (($summary !== null) && $names_shown) {

		$names = pg_customer_value_top_names($summary);

	}

	api_ok(api_customer_value_present($summary, $pass, $names_shown, $names));

}

// The answer of GET /reports/customer-value. Pure: the summary, the pass the
// job is on, whether names are given and the names read for it.
function api_customer_value_present($summary, $pass, $names_shown, $names) {

	if ($summary === null) {

		return array(
			'ready'       => false,
			'as_of'       => null,
			'progress'    => api_customer_value_progress($pass),
			'names_shown' => (bool)$names_shown,
			'currency'    => null,
			'customers'   => 0,
			'orders'      => 0,
			'not_placed'  => 0,
			'apart'       => array(),
			'periods'     => array(),
			'months'      => array(),
			'cohorts'     => array(),
			'groups'      => array(),
			'top'         => array('all' => array(), 'year' => array())
		);

	}

	$apart = array();

	foreach ((array)$summary['apart'] as $unit => $row) {

		$apart[] = array('currency' => (string)$unit, 'orders' => (int)$row[0], 'value' => (int)$row[1]);

	}

	$periods = array();

	foreach ((array)$summary['tiles'] as $key => $tile) {

		$periods[] = array(
			'period'              => (string)$key,
			'customers'           => (int)$tile[0],
			'repeat_customers'    => (int)$tile[1],
			'orders'              => (int)$tile[2],
			'value'               => api_money($tile[3]),
			'days_between_orders' => (float)$tile[4]
		);

	}

	$months = array();

	foreach ((array)$summary['months'] as $key => $row) {

		$months[] = array(
			'month'            => (string)$key,
			'first_orders'     => (int)$row[0],
			'first_value'      => api_money($row[1]),
			'returning_orders' => (int)$row[2],
			'returning_value'  => api_money($row[3])
		);

	}

	// A cohort answers only the months after it that have begun by the
	// summary's month, as the screen leaves the others blank: a month not
	// begun yet has no figure, not a zero.
	$cohorts = array();

	$last = pg_customer_value_month((int)$summary['at']);

	foreach ((array)$summary['cohorts'] as $key => $row) {

		$first = ((int)substr((string)$key, 0, 4) * 12) + (int)substr((string)$key, 5, 2) - 1;

		$cohorts[] = array(
			'month'         => (string)$key,
			'customers'     => (int)$row[0],
			'ordered_again' => array_map('intval', array_slice(array_values((array)$row), 1, max(0, min(12, $last - $first))))
		);

	}

	$ages = array('within_30_days', '31_to_90_days', '91_to_180_days', '181_to_365_days', 'over_365_days');

	$bands = array('1', '2-3', '4+');

	$groups = array();

	foreach ($ages as $age => $age_key) {

		foreach ($bands as $band => $band_key) {

			$cell = isset($summary['cells'][$age][$band]) ? $summary['cells'][$age][$band] : array(0, 0);

			$groups[] = array(
				'last_order' => $age_key,
				'orders'     => $band_key,
				'group'      => pg_customer_value_cell_group($age, $band),
				'customers'  => (int)$cell[0],
				'value'      => api_money($cell[1])
			);

		}

	}

	$top = array();

	foreach (array('all', 'year') as $list) {

		$top[$list] = array();

		foreach (array_values((array)$summary['top'][$list]) as $i => $row) {

			$number = (int)$row[0];

			$top[$list][] = array(
				'rank'              => $i + 1,
				'last_order_number' => $number,
				'name'              => ($names_shown && isset($names[$number])) ? (string)$names[$number]['name'] : null,
				'orders'            => (int)$row[2],
				'value'             => api_money($row[1])
			);

		}

	}

	return array(
		'ready'       => true,
		'as_of'       => api_time($summary['at']),
		'progress'    => api_customer_value_progress($pass),
		'names_shown' => (bool)$names_shown,
		'currency'    => (string)$summary['unit'],
		'customers'   => (int)$summary['customers'],
		'orders'      => (int)$summary['orders'],
		'not_placed'  => (int)$summary['unplaced'],
		'apart'       => $apart,
		'periods'     => $periods,
		'months'      => $months,
		'cohorts'     => $cohorts,
		'groups'      => $groups,
		'top'         => $top
	);

}

// How far the rebuild under way has read; zeros when none is.
function api_customer_value_progress($pass) {

	$under_way = ((int)$pass['started'] > 0);

	return array('read' => $under_way ? (int)$pass['done'] : 0, 'total' => $under_way ? (int)$pass['total'] : 0);

}

// What api_reports_customer_value() answers with, declared for the OpenAPI
// document.
function api_customer_value_report_schema() {

	$top = array(array(
		'rank'              => 'integer',
		'last_order_number' => 'integer',
		'name'              => 'string?',
		'orders'            => 'integer',
		'value'             => 'integer'
	));

	return array(
		'ready'       => 'boolean',
		'as_of'       => 'datetime?',
		'progress'    => array('read' => 'integer', 'total' => 'integer'),
		'names_shown' => 'boolean',
		'currency'    => 'string?',
		'customers'   => 'integer',
		'orders'      => 'integer',
		'not_placed'  => 'integer',
		'apart'       => array(array('currency' => 'string', 'orders' => 'integer', 'value' => 'integer')),
		'periods'     => array(array('period' => 'string', 'customers' => 'integer', 'repeat_customers' => 'integer', 'orders' => 'integer', 'value' => 'integer', 'days_between_orders' => 'number')),
		'months'      => array(array('month' => 'string', 'first_orders' => 'integer', 'first_value' => 'integer', 'returning_orders' => 'integer', 'returning_value' => 'integer')),
		'cohorts'     => array(array('month' => 'string', 'customers' => 'integer', 'ordered_again' => 'integer[]')),
		'groups'      => array(array('last_order' => 'string', 'orders' => 'string', 'group' => 'string', 'customers' => 'integer', 'value' => 'integer')),
		'top'         => array('all' => $top, 'year' => $top)
	);

}

// Customer rhythm (includes/fn/customer_rhythm_*.php): the customers per
// stage, read from the table the nightly pass writes, and its customers a
// page at a time, most expected value first; with contact_id the one row the
// contact card shows and the products due for it. Read only: nothing is
// worked out again or told at the call. A name is given only to a key that
// may also read customers and, for the user role (3), only on a contact in
// its reach, as the customers routes narrow theirs.
function api_reports_customer_rhythm($params) {

	$commerce = defined('ECOMMERCE') && (ECOMMERCE === true);

	$ready = $commerce && pg_customer_rhythm_ready();

	$summary = $ready ? pg_customer_rhythm_summary() : null;

	$pass = array('lease' => 0, 'started' => 0, 'done' => 0, 'total' => 0);

	if ($ready) {

		list(, $pass) = pg_customer_rhythm_pass_read();

	}

	$names_shown = api_has_scope(api_current_scopes(), 'customers:read');

	$app = api_current_app();

	$name_rule = ((int)$app['owner']['role'] < 3) ? '' : pg_contact_owner_sql((int)$app['owner']['id'], 'customer_rhythm.contact_id');

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$query = array('limit' => $limit, 'names' => $names_shown, 'name_rule' => $name_rule, 'stage' => api_customer_rhythm_stage_filter(isset($params['stage']) ? $params['stage'] : ''));

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$query['cursor'] = api_cursor_decode($params['cursor']);

		if ($query['cursor'] === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$currency = defined('BASE_CURRENCY_CODE') ? (string)BASE_CURRENCY_CODE : null;

	if ($summary === null) {

		api_ok_list(array(), $limit, null, null, array('rhythm' => api_customer_rhythm_present(null, $pass, $names_shown, $currency, array(), array())));

	}

	$now = time();

	$due = array();

	$rows = array();

	if (isset($params['contact_id'])) {

		// The card's row: the contact's e-mail key, else its contact key, else
		// the latest row naming it.
		$contact = pg_customer_rhythm_select("SELECT id, email_address FROM contacts WHERE id = ?", array((int)$params['contact_id']));

		$row = $contact ? pg_customer_rhythm_contact_row((int)$contact[0]['id'], (string)$contact[0]['email_address']) : null;

		if ($row !== null) {

			$query['id'] = (int)$row['id'];

			$query['stage'] = null;

			unset($query['cursor']);

			list($sql, $values) = api_customer_rhythm_page_query($query);

			$rows = pg_customer_rhythm_select($sql, $values);

			$due = api_customer_rhythm_due($row, $summary, $now);

		}

	} else {

		list($sql, $values) = api_customer_rhythm_page_query($query);

		$rows = pg_customer_rhythm_select($sql, $values);

	}

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = $rows[count($rows) - 1];

		$next = api_cursor_encode((int)$last['expected_value'], (int)$last['id']);

	}

	$out = array();

	$closed = pg_customer_rhythm_closed($now);

	foreach ($rows as $row) {

		$out[] = api_customer_rhythm_customer_present($row, $names_shown, $now, $closed);

	}

	api_ok_list($out, $limit, $next, null, array('rhythm' => api_customer_rhythm_present($summary, $pass, $names_shown, $currency, pg_customer_rhythm_stage_totals(), $due)));

}

// The stage words a caller filters by and is answered with: the six stages,
// then none for a customer the store has no interval to judge yet. Pure.
function api_customer_rhythm_stage_keys() {

	$keys = array_values(array_filter(array_keys(pg_customer_rhythm_stage_codes()), 'strlen'));

	$keys[] = 'none';

	return $keys;

}

// A stage code as its word. Pure.
function api_customer_rhythm_stage_key($code) {

	$name = pg_customer_rhythm_stage_name((int)$code);

	return ($name === '') ? 'none' : $name;

}

// The stage code a stage word filters by, null for no filter. Pure.
function api_customer_rhythm_stage_filter($stage) {

	$stage = is_scalar($stage) ? (string)$stage : '';

	if ($stage === 'none') {

		return 0;

	}

	$code = pg_customer_rhythm_stage_code($stage);

	return ($code > 0) ? $code : null;

}

// One page of customer_rhythm rows, most expected value first, with the
// numbers of the last order and of the one that came back; names joined only when they are shown.
// name_rule is '' when every name may be read, else the condition a row's
// contact must meet for its name: it marks names, it never narrows the rows,
// as the figures are order data. Never the customer key. Pure.
//
// $query: stage (code or null), cursor (v, i) or null, id, limit, names,
// name_rule.
function api_customer_rhythm_page_query($query) {

	$select = 'customer_rhythm.id, customer_rhythm.contact_id, customer_rhythm.orders, customer_rhythm.first_order_at, customer_rhythm.last_order_at, customer_rhythm.last_order_id, customer_rhythm.interval_days, customer_rhythm.avg_order, customer_rhythm.stage, customer_rhythm.stage_before, customer_rhythm.stage_at, customer_rhythm.chance, customer_rhythm.expected_value, customer_rhythm.next_due_at, customer_rhythm.reminded_at, customer_rhythm.held_back, customer_rhythm.came_back_order_id, orders.order_number, came_back.order_number AS came_back_order_number';

	$from = 'customer_rhythm LEFT JOIN orders ON orders.id = customer_rhythm.last_order_id LEFT JOIN orders AS came_back ON came_back.id = customer_rhythm.came_back_order_id';

	if (!empty($query['names'])) {

		$rule = isset($query['name_rule']) ? (string)$query['name_rule'] : '';

		$select .= ', contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, orders.billing_first_name, orders.billing_last_name, orders.billing_company, '
			. (($rule === '') ? '1' : '(customer_rhythm.contact_id <> 0 AND ' . $rule . ')') . ' AS name_ok';

		$from .= ' LEFT JOIN contacts ON contacts.id = customer_rhythm.contact_id';

	}

	$where = array();

	$params = array();

	if (isset($query['id'])) {

		$where[] = '(customer_rhythm.id = ?)';

		$params[] = (int)$query['id'];

	}

	if (isset($query['stage']) && ($query['stage'] !== null)) {

		$where[] = '(customer_rhythm.stage = ?)';

		$params[] = (int)$query['stage'];

	}

	if (!empty($query['cursor'])) {

		$where[] = '((customer_rhythm.expected_value < ?) OR ((customer_rhythm.expected_value = ?) AND (customer_rhythm.id < ?)))';

		$params[] = (int)$query['cursor']['v'];

		$params[] = (int)$query['cursor']['v'];

		$params[] = (int)$query['cursor']['i'];

	}

	$sql = 'SELECT ' . $select . ' FROM ' . $from
		. ($where ? ' WHERE ' . implode(' AND ', $where) : '')
		. ' ORDER BY customer_rhythm.expected_value DESC, customer_rhythm.id DESC LIMIT ' . ((int)$query['limit'] + 1);

	return array($sql, $params);

}

// The products due for one customer now, as the contact card works them out,
// with their names.
function api_customer_rhythm_due($row, $summary, $now) {

	$due = pg_customer_rhythm_contact_due($row, $summary, pg_customer_rhythm_settings(), $now);

	if (!$due) {

		return array();

	}

	$names = array();

	foreach (pg_customer_rhythm_select("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', array_map('intval', array_column($due, 'product_id'))) . ")") as $item) {

		$names[(int)$item['id']] = ((string)$item['short_description'] !== '') ? (string)$item['short_description'] : (string)$item['name'];

	}

	foreach ($due as $i => $product) {

		$due[$i]['name'] = isset($names[(int)$product['product_id']]) ? $names[(int)$product['product_id']] : '';

	}

	return $due;

}

// One customer of GET /reports/customer-rhythm. Pure: the row as
// api_customer_rhythm_page_query() reads it, whether names are shown, now, the
// shop's closed periods as times.
function api_customer_rhythm_customer_present($row, $names_shown, $now, $closed = array()) {

	$name = null;

	if ($names_shown && !empty($row['name_ok'])) {

		$name = pg_customer_rhythm_name($row);

		$name = ($name !== '') ? $name : null;

	}

	return array(
		'id'                    => (int)$row['id'],
		'contact_id'            => ((int)$row['contact_id'] > 0) ? (int)$row['contact_id'] : null,
		'name'                  => $name,
		'stage'                 => api_customer_rhythm_stage_key($row['stage']),
		'stage_before'          => api_customer_rhythm_stage_key($row['stage_before']),
		'stage_changed_at'      => api_time($row['stage_at']),
		'orders'                => (int)$row['orders'],
		'first_order_at'        => api_time($row['first_order_at']),
		'last_order_at'         => api_time($row['last_order_at']),
		'last_order_number'     => ((int)$row['order_number'] > 0) ? (int)$row['order_number'] : null,
		'days_since_last_order' => pg_customer_rhythm_days_since($row, $now),
		'interval_days'         => (int)$row['interval_days'],
		'own_interval'          => pg_customer_rhythm_own_interval($row, $closed),
		'chance'                => (int)$row['chance'],
		'expected_value'        => (int)$row['expected_value'],
		// customer_rhythm.avg_order is INT UNSIGNED: its top figure is a cut one.
		'average_order'         => ((int)$row['avg_order'] >= 4294967295) ? null : (int)$row['avg_order'],
		'next_due_at'           => api_time($row['next_due_at']),
		'reminded_at'           => api_time($row['reminded_at']),
		'held_back'             => ((int)$row['held_back'] === 1),
		'came_back_order_id'    => ((int)$row['came_back_order_id'] > 0) ? (int)$row['came_back_order_id'] : null,
		'came_back_order_number' => ((int)($row['came_back_order_number'] ?? 0) > 0) ? (int)$row['came_back_order_number'] : null
	);

}

// What GET /reports/customer-rhythm answers beside its page. Pure: the
// summary (null before the first pass), the pass under way, whether names
// are shown, the base currency, the counts per stage code and the products
// due for the one contact asked for.
function api_customer_rhythm_present($summary, $pass, $names_shown, $currency, $totals, $due) {

	$stages = array();

	if ($summary !== null) {

		foreach (pg_customer_rhythm_stage_rows($totals) as $row) {

			$stages[] = array('stage' => ($row['stage'] === '') ? 'none' : $row['stage'], 'customers' => (int)$row['customers'], 'expected_value' => (int)$row['value']);

		}

	}

	$products = array();

	foreach ((array)$due as $product) {

		$products[] = array(
			'product_id'     => (int)$product['product_id'],
			'name'           => (string)$product['name'],
			'quantity'       => (int)$product['quantity'],
			'last_bought_at' => api_time($product['last']),
			'due_at'         => api_time($product['due'])
		);

	}

	return array(
		'ready'             => ($summary !== null),
		'as_of'             => ($summary !== null) ? api_time($summary['at']) : null,
		'progress'          => api_customer_value_progress($pass),
		'names_shown'       => (bool)$names_shown,
		'currency'          => ($currency !== null) ? (string)$currency : null,
		'store_median_days' => (($summary !== null) && ($summary['median'] !== null)) ? (float)$summary['median'] : null,
		'customers'         => ($summary !== null) ? (int)$summary['customers'] : 0,
		'stages'            => $stages,
		'due'               => $products
	);

}

// What api_customer_rhythm_present() answers with, declared for the OpenAPI
// document.
function api_customer_rhythm_report_schema() {

	return array(
		'ready'             => 'boolean',
		'as_of'             => 'datetime?',
		'progress'          => array('read' => 'integer', 'total' => 'integer'),
		'names_shown'       => 'boolean',
		'currency'          => 'string?',
		'store_median_days' => 'number?',
		'customers'         => 'integer',
		'stages'            => array(array('stage' => 'string', 'customers' => 'integer', 'expected_value' => 'integer')),
		'due'               => array(array('product_id' => 'integer', 'name' => 'string', 'quantity' => 'integer', 'last_bought_at' => 'datetime?', 'due_at' => 'datetime?'))
	);

}

// What api_customer_rhythm_customer_present() answers with, declared for the
// OpenAPI document.
function api_customer_rhythm_customer_schema() {

	return array(
		'id'                    => 'integer',
		'contact_id'            => 'integer?',
		'name'                  => 'string?',
		'stage'                 => 'string',
		'stage_before'          => 'string',
		'stage_changed_at'      => 'datetime?',
		'orders'                => 'integer',
		'first_order_at'        => 'datetime?',
		'last_order_at'         => 'datetime?',
		'last_order_number'     => 'integer?',
		'days_since_last_order' => 'integer',
		'interval_days'         => 'integer',
		'own_interval'          => 'boolean',
		'chance'                => 'integer',
		'expected_value'        => 'integer',
		'average_order'         => 'integer?',
		'next_due_at'           => 'datetime?',
		'reminded_at'           => 'datetime?',
		'held_back'             => 'boolean',
		'came_back_order_id'    => 'integer?',
		'came_back_order_number' => 'integer?'
	);

}

// The sales watch (includes/fn/sales_watch.php): per channel the orders it
// expects in the next 12 hours and what the last 12 brought, when its pass
// last ran, the sales alerts of the last 7 days and the products it took off
// sale. A read only: nothing is judged or told at the call, and the norm
// comes from the same cache the pass keeps.
function api_reports_sales_watch($params) {

	$now = time();

	$commerce = defined('ECOMMERCE') && (ECOMMERCE === true);

	$settings = pg_sales_watch_settings();

	$state = pg_ops_alert_state();

	$channels = array();

	if ($commerce) {

		$list = pg_sales_watch_channels($now);

		$data = pg_sales_watch_norm_data($now);

		$since = $now;

		foreach ($list as $channel) {

			$since = min($since, (int)$channel['end']);

		}

		$since -= 12 * 3600;

		$times = array();

		foreach ((array)db_items(
			"SELECT order_date
			FROM orders
			WHERE
				(order_date > '" . $since . "')
				AND (type = 'online')
				AND (status <> 'incomplete')") as $row) {

			$times['site'][] = (int)$row['order_date'];

		}

		if (count($list) > 1) {

			foreach ((array)db_items(
				"SELECT DISTINCT marketplace_order_map.account_id, orders.id, orders.order_date
				FROM orders
				INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id
				WHERE (orders.order_date > '" . $since . "')") as $row) {

				$times['mp_' . (int)$row['account_id']][] = (int)$row['order_date'];

			}

		}

		foreach ($list as $key => $channel) {

			$paused = 0;

			foreach (array($key, 'store') as $pause_key) {

				if (isset($settings['paused'][$pause_key])) {

					$paused = max($paused, (int)$settings['paused'][$pause_key]);

				}

			}

			$channels[] = api_sales_watch_channel_present(
				$key,
				$channel,
				isset($data['channels'][$key]) ? $data['channels'][$key] : array(),
				(int)$data['cut'],
				isset($times[$key]) ? $times[$key] : array(),
				$paused,
				$now
			);

		}

	}

	$codes = pg_ops_alert_codes();

	$sales_codes = array();

	foreach ($codes as $code => $alert) {

		if (isset($alert['group']) && ($alert['group'] === 'sales')) {

			$sales_codes[] = "'" . escape($code) . "'";

		}

	}

	$alerts = array();

	if ($sales_codes) {

		foreach ((array)db_items(
			"SELECT order_total AS code, title, timestamp, product_id
			FROM notifications
			WHERE
				(action = 'ops')
				AND (order_total IN (" . implode(', ', $sales_codes) . "))
				AND (timestamp >= '" . ($now - (7 * 86400)) . "')
			ORDER BY timestamp DESC, id DESC
			LIMIT 200") as $row) {

			$alerts[] = api_sales_watch_alert_present($row, $codes);

		}

	}

	$record = pg_sales_watch_closed_normalize((string)pg_config_text('sales_watch_closed'));

	$products = array();

	if ($record['closed']) {

		foreach ((array)db_items(
			"SELECT id, name, enabled FROM products
			WHERE id IN ('" . implode("', '", array_map('intval', array_keys($record['closed']))) . "')" . pg_catalog_bin_live_sql('products')) as $row) {

			$products[(int)$row['id']] = array('name' => (string)$row['name'], 'enabled' => ((int)$row['enabled'] === 1));

		}

	}

	$alerts_on = array();

	foreach (pg_sales_watch_alert_names() as $code) {

		if (!empty($settings[$code])) {

			$alerts_on[] = $code;

		}

	}

	api_ok(array(
		'watching'       => $commerce && pg_ops_alerts_enabled() && (bool)$alerts_on,
		'alerts_on'      => $alerts_on,
		'level'          => (string)$settings['level'],
		'close_products' => (bool)$settings['close_products'],
		'last_pass'      => api_time(is_array($state) ? $state['pass'] : 0),
		'channels'       => $channels,
		'alerts'         => $alerts,
		'closed'         => api_sales_watch_closed_present($record['closed'], $products)
	));

}

// One channel of GET /reports/sales-watch. Pure: $channel is a row of
// pg_sales_watch_channels() (label, end: where its orders are known up to),
// $counts its hourly counts before the hour index $cut, $times its order
// times, $paused the end of its pause (or the store's), 0 for none.
function api_sales_watch_channel_present($key, $channel, $counts, $cut, $times, $paused, $now) {

	$end = (int)$channel['end'];

	$norm = pg_sales_watch_norm($counts, $cut);

	$orders = 0;

	foreach ($times as $time) {

		if (((int)$time > ($end - (12 * 3600))) && ((int)$time <= $end)) {

			$orders++;

		}

	}

	$hours = array();

	if ($norm !== null) {

		$first = intdiv((int)$now, 3600);

		for ($hour = $first; $hour < ($first + 12); $hour++) {

			$hours[] = array(
				'from'     => api_time($hour * 3600),
				'expected' => round(pg_sales_watch_expected_hour($norm, $hour), 2)
			);

		}

	}

	return array(
		'key'                    => (string)$key,
		'label'                  => (string)$channel['label'],
		'learnt'                 => ($norm !== null),
		'data_until'             => api_time($end),
		'paused_until'           => ((int)$paused > (int)$now) ? api_time($paused) : null,
		'last_12_hours_orders'   => $orders,
		'last_12_hours_expected' => ($norm !== null) ? round(pg_sales_watch_expected($norm, $end - (12 * 3600), $end), 2) : null,
		'next_12_hours_expected' => ($norm !== null) ? round(pg_sales_watch_expected($norm, (int)$now, (int)$now + (12 * 3600)), 2) : null,
		'next_hours'             => $hours
	);

}

// One sales alert, a notifications row (action 'ops', order_total the code).
// Pure.
function api_sales_watch_alert_present($row, $codes) {

	$code = (string)$row['code'];

	$title = (string)$row['title'];

	return array(
		'code'       => $code,
		'label'      => isset($codes[$code]['label']) ? (string)$codes[$code]['label'] : $code,
		// A row with nothing to add carries its own code as its text.
		'detail'     => ($title !== $code) ? $title : '',
		'at'         => api_time($row['timestamp']),
		'product_id' => ((int)$row['product_id'] > 0) ? (int)$row['product_id'] : null
	);

}

// The products the watch took off sale that still are, newest first. Pure:
// $closed is the record's closed list, $products id => name and enabled for
// those that still exist. One put back on sale since the last pass is left
// out here; the next pass takes it off the record.
function api_sales_watch_closed_present($closed, $products) {

	uasort($closed, function ($a, $b) {

		return (int)$b['at'] - (int)$a['at'];

	});

	$out = array();

	foreach ($closed as $id => $entry) {

		if (!isset($products[$id]) || $products[$id]['enabled']) {

			continue;

		}

		$out[] = array(
			'product_id' => (int)$id,
			'name'       => (string)$products[$id]['name'],
			'closed_at'  => api_time($entry['at']),
			'price'      => api_money($entry['price']),
			'reason'     => (string)$entry['reason']
		);

	}

	return $out;

}

// The ad services' events (includes/fn/ad_conversions_log.php): per service
// the counts of the last 30 days and the newest refusals. A read only.
function api_reports_ad_conversions($params) {

	api_ok(api_ad_conversions_present(pg_ad_conversion_report(time())));

}

// GET /reports/ad-conversions' answer from pg_ad_conversion_report(). Pure.
function api_ad_conversions_present($report) {

	$services = array();

	foreach ($report['services'] as $service) {

		$errors = array();

		foreach ($service['errors'] as $error) {
			$errors[] = array(
				'at'          => api_time($error['at']),
				'event'       => (string)$error['event'],
				'status_code' => ((int)$error['status_code'] > 0) ? (int)$error['status_code'] : null,
				'error'       => (string)$error['error']
			);
		}

		$days = array();

		foreach ($service['days'] as $day) {
			$days[] = array(
				'day'              => (string)$day['day'],
				'sent'             => (int)$day['sent'],
				'failed'           => (int)$day['failed'],
				'sent_with_person' => (int)$day['sent_with_person'],
				'share'            => ($day['share'] === null) ? null : (int)$day['share']
			);
		}

		$services[] = array(
			'service'   => (string)$service['service'],
			'name'      => (string)$service['name'],
			'connected' => (bool)$service['connected'],
			'events'    => array_values(array_map('strval', $service['events'])),
			'waiting'   => (int)$service['waiting'],
			'totals'    => array(
				'sent'             => (int)$service['totals']['sent'],
				'failed'           => (int)$service['totals']['failed'],
				'sent_with_person' => (int)$service['totals']['sent_with_person'],
				'share'            => ($service['totals']['share'] === null) ? null : (int)$service['totals']['share']
			),
			'days'      => $days,
			'errors'    => $errors
		);

	}

	return array('services' => $services);

}

// What api_reports_ad_conversions() answers with, declared for the OpenAPI
// document.
function api_ad_conversions_report_schema() {

	$counts = array(
		'sent'             => 'integer',
		'failed'           => 'integer',
		'sent_with_person' => 'integer',
		'share'            => 'integer?'
	);

	return array(
		'services' => array(array(
			'service'   => 'string',
			'name'      => 'string',
			'connected' => 'boolean',
			'events'    => 'string[]',
			'waiting'   => 'integer',
			'totals'    => $counts,
			'days'      => array(array('day' => 'date') + $counts),
			'errors'    => array(array(
				'at'          => 'datetime?',
				'event'       => 'string',
				'status_code' => 'integer?',
				'error'       => 'string'
			))
		))
	);

}

// What api_reports_sales_watch() answers with, declared for the OpenAPI
// document.
function api_sales_watch_report_schema() {

	return array(
		'watching'       => 'boolean',
		'alerts_on'      => 'string[]',
		'level'          => 'string',
		'close_products' => 'boolean',
		'last_pass'      => 'datetime?',
		'channels'       => array(array(
			'key'                    => 'string',
			'label'                  => 'string',
			'learnt'                 => 'boolean',
			'data_until'             => 'datetime?',
			'paused_until'           => 'datetime?',
			'last_12_hours_orders'   => 'integer',
			'last_12_hours_expected' => 'number?',
			'next_12_hours_expected' => 'number?',
			'next_hours'             => array(array('from' => 'datetime', 'expected' => 'number'))
		)),
		'alerts'         => array(array(
			'code'       => 'string',
			'label'      => 'string',
			'detail'     => 'string',
			'at'         => 'datetime?',
			'product_id' => 'integer?'
		)),
		'closed'         => array(array(
			'product_id' => 'integer',
			'name'       => 'string',
			'closed_at'  => 'datetime?',
			'price'      => 'integer',
			'reason'     => 'string'
		))
	);

}

// GET /reports/delivery: the carrier scorecard of one month, or of the twelve
// months ending with it, with the shipping methods whose typed transit days
// differ from what their carrier measured. Read from the parcel rows as the
// Carrier Scorecard screen reads them; nothing is judged or changed.
function api_reports_delivery($params) {

	$now = time();

	$month = isset($params['month']) ? (string)$params['month'] : '';

	if (($month !== '') && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {

		api_fail_validation(lang('month must be a month written as YYYY-MM.'), 'month');

	}

	$month = pg_delivery_scorecard_month($month, $now);

	$year = (isset($params['period']) && ($params['period'] === 'year'));

	$shipping = defined('ECOMMERCE') && (ECOMMERCE === true) && defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING === true);

	$months = $year ? pg_delivery_scorecard_months($month) : array($month);

	$view = pg_delivery_scorecard_month_view(array(), $month);

	$arrival = array();

	$summary = null;

	if ($shipping) {

		$from = pg_delivery_scorecard_bounds($months[0])[0];

		$to = pg_delivery_scorecard_bounds($month)[1];

		$state = pg_delivery_scorecard_read($from, $to, !$year);

		$view = $year
			? pg_delivery_scorecard_year_view($state, $months)
			: pg_delivery_scorecard_month_view($state, $month);

		$arrival = pg_delivery_tower_arrival_checks_read();

		$summary = pg_delivery_tower_summary();

	}

	$names = array();

	foreach ($view['carriers'] as $row) {

		$names[$row['carrier']] = ($row['carrier'] === '') ? '' : pg_delivery_scorecard_carrier_name($row['carrier']);

	}

	api_ok(api_delivery_report_present($view, $year, $months, $names, $arrival, $shipping, is_array($summary) ? (int)$summary['at'] : 0));

}

// One scorecard figure set as the API gives it: the shares and days are null
// under PG_DELIVERY_TOWER_MIN_PARCELS parcels (enough false), as the screen's
// "Too few parcels". Pure.
function api_delivery_figures_present($figures) {

	$enough = !empty($figures['enough']);

	$value = function ($key) use ($figures, $enough) {

		return ($enough && isset($figures[$key]) && ($figures[$key] !== null)) ? round((float)$figures[$key], 1) : null;

	};

	return array(
		'parcels'  => (int)$figures['parcels'],
		'enough'   => $enough,
		'on_time'  => $value('on_time'),
		'median'   => $value('median'),
		'problem'  => $value('problem'),
		'returned' => $value('returned')
	);

}

// The answer of GET /reports/delivery. Pure: $view is
// pg_delivery_scorecard_month_view() or _year_view(), $names carrier key =>
// name, $arrival pg_delivery_tower_arrival_checks_read(), $measured_at when
// the nightly summary the arrival check reads was made (0 for none).
function api_delivery_report_present($view, $year, $months, $names, $arrival, $shipping, $measured_at) {

	$carriers = array();

	foreach ($view['carriers'] as $row) {

		$carrier = (string)$row['carrier'];

		$provinces = array();

		$by_month = array();

		if ($year) {

			foreach ($months as $key) {

				$by_month[] = array('month' => (string)$key, 'figures' => api_delivery_figures_present($row['months'][$key]));

			}

		} else {

			foreach ($row['provinces'] as $province) {

				$provinces[] = array('name' => (string)$province['name'], 'figures' => api_delivery_figures_present($province['figures']));

			}

		}

		$carriers[] = array(
			'carrier'   => ($carrier === '') ? null : $carrier,
			'name'      => isset($names[$carrier]) ? (string)$names[$carrier] : $carrier,
			'figures'   => api_delivery_figures_present($row['figures']),
			'provinces' => $provinces,
			'months'    => $by_month
		);

	}

	$methods = array();

	foreach ($arrival as $check) {

		$methods[] = array(
			'method_id' => (int)$check['id'],
			'name'      => (string)$check['name'],
			'measured'  => round((float)$check['check']['measured'], 1),
			'set'       => (int)$check['check']['set']
		);

	}

	return array(
		'shipping'    => (bool)$shipping,
		'period'      => $year ? 'year' : 'month',
		'from_month'  => (string)$months[0],
		'to_month'    => (string)$months[count($months) - 1],
		'min_parcels' => PG_DELIVERY_TOWER_MIN_PARCELS,
		'total'       => api_delivery_figures_present($view['total']),
		'carriers'    => $carriers,
		'arrival'     => $methods,
		'measured_at' => api_time($measured_at)
	);

}

// What api_reports_delivery() answers with, declared for the OpenAPI
// document.
function api_delivery_report_schema() {

	$figures = array(
		'parcels'  => 'integer',
		'enough'   => 'boolean',
		'on_time'  => 'number?',
		'median'   => 'number?',
		'problem'  => 'number?',
		'returned' => 'number?'
	);

	return array(
		'shipping'    => 'boolean',
		'period'      => 'string',
		'from_month'  => 'string',
		'to_month'    => 'string',
		'min_parcels' => 'integer',
		'total'       => $figures,
		'carriers'    => array(array(
			'carrier'   => 'string?',
			'name'      => 'string',
			'figures'   => $figures,
			'provinces' => array(array('name' => 'string', 'figures' => $figures)),
			'months'    => array(array('month' => 'string', 'figures' => $figures))
		)),
		'arrival'     => array(array(
			'method_id' => 'integer',
			'name'      => 'string',
			'measured'  => 'number',
			'set'       => 'integer'
		)),
		'measured_at' => 'datetime?'
	);

}
