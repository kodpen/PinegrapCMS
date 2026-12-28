<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The tickets of a calendar event (includes/fn/event_tickets.php): what a
// door app or a box office report reads. A ticket reaches a person only
// through its order, so the route sits under orders:read, and the event
// follows the calendar row rule as its reservations do.
//
// A ticket's code and its hash are never read here: the code opens the door,
// and the hash finds the ticket that does. The presenter names its fields
// one by one, so a column added to the table is not handed out by accident.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(dirname(__FILE__) . '/calendars.php');

// The tickets table is there, or 503: an integration can tell "no tickets
// sold" from "this site has not been updated yet".
function api_event_tickets_require() {

	api_calendars_require();

	if (!function_exists('pg_event_tickets_ready') || !pg_event_tickets_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));

	}

}

// The shape of a ticket on the wire. Pure.
function api_event_ticket_present($row) {

	$used_at = (int)($row['used_at'] ?? 0);
	$used_by = (int)($row['used_by'] ?? 0);
	$product_id = (int)($row['product_id'] ?? 0);
	$order_number = (int)($row['order_number'] ?? 0);

	return array(
		'id'                => (int)$row['id'],
		'order_id'          => (int)$row['order_id'],
		'order_number'      => ($order_number > 0) ? $order_number : null,
		'order_status'      => (string)($row['status'] ?? ''),
		// As the door marks it; null for a void ticket and where the order's
		// payment is not known, false only says that nothing is awaited.
		'order_awaiting_payment' => pg_check_in_awaiting_payment($row),
		'order_item_id'     => (int)$row['order_item_id'],
		'unit'              => (int)$row['unit'],
		'product_id'        => ($product_id > 0) ? $product_id : null,
		'calendar_event_id' => (int)$row['calendar_event_id'],
		'recurrence_number' => (int)$row['recurrence_number'],
		'state'             => (string)$row['state'],
		'guest_name'        => (string)($row['guest_name'] ?? ''),
		'checked_in_at'     => ($used_at > 0) ? api_time($used_at) : null,
		'checked_in_by'     => ($used_by > 0) ? $used_by : null,
		'voided_at'         => api_time((int)($row['voided_at'] ?? 0)),
		'created_at'        => api_time((int)($row['created_at'] ?? 0)),
		'check_ins'         => api_event_ticket_check_ins_present((array)($row['check_ins'] ?? array()))
	);

}

// A series ticket's entries, one per date it was checked in on, oldest date
// first; any other ticket has none (its check-in is checked_in_at). Pure.
function api_event_ticket_check_ins_present(array $entries) {

	$out = array();

	foreach ($entries as $entry) {

		$by = (int)($entry['checked_by'] ?? 0);

		$out[] = array(
			'recurrence_number' => (int)($entry['recurrence_number'] ?? 0),
			'checked_in_at'     => api_time((int)($entry['checked_at'] ?? 0)),
			'checked_in_by'     => ($by > 0) ? $by : null
		);

	}

	return $out;

}

function api_event_ticket_schema() {

	return array(
		'id'                => 'integer',
		'order_id'          => 'integer',
		'order_number'      => 'integer?',
		'order_status'      => 'string',
		'order_awaiting_payment' => 'boolean?',
		'order_item_id'     => 'integer',
		'unit'              => 'integer',
		'product_id'        => 'integer?',
		'calendar_event_id' => 'integer',
		'recurrence_number' => 'integer',
		'state'             => 'string',
		'guest_name'        => 'string',
		'checked_in_at'     => 'datetime?',
		'checked_in_by'     => 'integer?',
		'voided_at'         => 'datetime?',
		'created_at'        => 'datetime?',
		'check_ins'         => array(array(
			'recurrence_number' => 'integer',
			'checked_in_at'     => 'datetime?',
			'checked_in_by'     => 'integer?'
		))
	);

}

// The counts beside a page of tickets, from state => number rows. Sold is
// every ticket not void; checked in is every used one. Pure.
function api_event_ticket_counts($rows) {

	$by_state = array('valid' => 0, 'used' => 0, 'void' => 0);

	foreach ((array)$rows as $row) {

		$state = (string)$row['state'];

		if (isset($by_state[$state])) {

			$by_state[$state] += (int)$row['n'];

		}

	}

	return array(
		'sold'       => $by_state['valid'] + $by_state['used'],
		'checked_in' => $by_state['used'],
		'void'       => $by_state['void']
	);

}

function api_event_ticket_counts_schema() {

	return array(
		'sold'       => 'integer',
		'checked_in' => 'integer',
		'void'       => 'integer'
	);

}

// How many tickets of a series are checked in, for the tickets $where picks.
// On a date: those entered on it, as the door counts them
// (pg_check_in_counts_sql()). Without one: those entered on any date, and
// those used before the event was a series; each ticket counts once. Pure.
function api_event_ticket_series_checked_in_sql($where, $date) {

	$entered = "EXISTS (SELECT 1 FROM event_ticket_checkins AS c WHERE (c.ticket_id = event_tickets.id)"
		. (($date !== null) ? " AND (c.recurrence_number = '" . (int)$date . "')" : '') . ")";

	return "SELECT COUNT(*) FROM event_tickets
		WHERE " . $where . " AND (event_tickets.state <> 'void')
			AND (" . (($date === null) ? "event_tickets.state = 'used' OR " : '') . $entered . ")";

}

// The tickets of an event, oldest first, cursor paged, with the counts of
// the event (or of the repeat asked for) whatever the state filter.
function api_calendar_event_tickets($params) {

	api_event_tickets_require();

	$event = api_calendar_event_visible_or_fail($params['id']);

	$where = array("event_tickets.calendar_event_id = '" . (int)$event['id'] . "'");

	// A repeating event whose dates share their places gives series tickets,
	// kept on date 0 and entered once on each date (event_ticket_checkins).
	$series = pg_event_ticket_series((int)$event['id']);
	$date = isset($params['recurrence_number']) ? (int)$params['recurrence_number'] : null;
	$series_date = ($series !== null) && ($date !== null) && in_array($date, $series['dates'], true);

	if ($date !== null) {

		$where[] = "event_tickets.recurrence_number = '" . ($series_date ? 0 : $date) . "'";

	}

	$counts = api_event_ticket_counts(api_rows("SELECT event_tickets.state, COUNT(*) AS n
		FROM event_tickets
		WHERE " . implode(' AND ', $where) . "
		GROUP BY event_tickets.state"));

	// A series counts its entries, not the tickets' state.
	if ($series !== null) {

		$counts['checked_in'] = (int)api_value(api_event_ticket_series_checked_in_sql(implode(' AND ', $where), $date));

	}

	if (isset($params['state']) && ($params['state'] !== '')) {

		$where[] = "event_tickets.state = '" . escape($params['state']) . "'";

	}

	$paged = $where;

	// sort=newest walks the id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$paged[] = api_list_keyset_sql('', 'event_tickets.id', $cursor, $descending);

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

	$rows = api_rows("SELECT event_tickets.id, event_tickets.order_id, event_tickets.order_item_id, event_tickets.unit,
			event_tickets.product_id, event_tickets.calendar_event_id, event_tickets.recurrence_number,
			event_tickets.state, event_tickets.used_at, event_tickets.used_by, event_tickets.voided_at,
			event_tickets.created_at, orders.order_number, orders.status,
			orders.billing_first_name, orders.billing_last_name, orders.billing_country, " . pg_check_in_payment_columns_sql() . "
		FROM event_tickets
		LEFT JOIN orders ON orders.id = event_tickets.order_id
		WHERE " . implode(' AND ', $paged) . "
		ORDER BY " . api_list_order_sql('', 'event_tickets.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode((int)$last['id'], (int)$last['id'], $descending);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM event_tickets WHERE " . implode(' AND ', $where));

	}

	// The guest's name from the unit's product form, else the buyer's: one
	// query for the page (pg_check_in_with_names()).
	if ($rows) {

		$rows = pg_check_in_with_names($rows);

		$entries = array();

		foreach (pg_event_ticket_checkins(array_column($rows, 'id')) as $entry) {

			$entries[(int)$entry['ticket_id']][] = $entry;

		}

		foreach ($rows as $i => $row) {

			$rows[$i]['check_ins'] = $entries[(int)$row['id']] ?? array();

		}

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_event_ticket_present($row);

	}

	api_ok_list($out, $limit, $next_cursor, $total, array('counts' => $counts));

}

function api_event_visitors_schema() {

	$figures = array(
		'sold'     => 'integer',
		'refunded' => 'integer',
		'people'   => 'integer'
	);

	$kind = array('product_id' => 'integer', 'name' => 'string');

	return array(
		'month'  => 'string',
		'kinds'  => array($kind + $figures),
		'events' => array(array('event_id' => 'integer', 'event_name' => 'string') + $kind + $figures),
		'total'  => $figures
	);

}

// The figures of Calendars › Visitors by kind (includes/fn/event_visitors.php).
function api_calendar_visitors($params) {

	api_calendars_require();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_visitors.php');

	$month = pg_event_visitors_month($params['month'] ?? null, date('Y-m-d'));

	if (isset($params['month']) && ($params['month'] !== '') && !$month['read']) {

		api_fail_validation(lang('month must be a month written as YYYY-MM.'), 'month');

	}

	$event_id = isset($params['event_id']) ? (int)api_calendar_event_visible_or_fail($params['event_id'])['id'] : 0;

	$owner = api_current_app()['owner'];

	// The owner's calendars are asked as at the door; the key's scope and the
	// owner's own rights were checked before this.
	$report = pg_event_visitors_read($month, array('id' => (int)$owner['id'], 'role' => (int)$owner['role'], 'manage_calendars' => true), $event_id);

	api_ok(array(
		'month'  => $month['value'],
		'kinds'  => $report['kinds'],
		'events' => array_map(function ($line) {

			return array('event_id' => $line['event_id'], 'event_name' => $line['event'], 'product_id' => $line['product_id'], 'name' => $line['kind'],
				'sold' => $line['sold'], 'refunded' => $line['refunded'], 'people' => $line['people']);

		}, $report['lines']),
		'total'  => $report['total']
	));

}
