<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counts of the Orders list's quick filters over a period of many orders
 * (includes/fn/order_list_late_counts.php): when they come after the screen,
 * the places that wait for them, and that the first reading without them says
 * the same of the list as the whole one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/order_list_figures_test.php');

function test_order_list_late_counts_leave_the_lists_figures_alone()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$read = function ($filter, $quick, $counts) use ($db) {
		$st = $db->query(pg_order_list_figures_sql($filter, $quick, 'orders.order_date % 3', false, true, $counts));
		pg_assert_true($st !== false, 'the figures run');
		return pg_order_list_figures($st ? $st->fetchAll(PDO::FETCH_ASSOC) : array(), $quick);
	};

	foreach (array('', "AND (orders.status = 'complete')") as $status) {
		foreach (array('', 'awaiting_payment', 'to_ship', 'shipped', 'delivered') as $quick) {
			$filter = _order_list_figures_filter($status, '', '', $quick, true);
			$whole = $read($filter, $quick, true);
			$first = $read($filter, $quick, false);
			$own = 'n_' . (($quick === '') ? 'all' : $quick);
			pg_assert_same($whole['quick']['n_all'], $first['quick']['n_all'], $quick . ': the count of All');
			pg_assert_same($whole['quick'][$own], $first['quick'][$own], $quick . ': its own count');
			pg_assert_same($whole['quick'], $read(_order_list_figures_filter($status, '', '', '', true), '', true)['quick'], $quick . ': the later request counts the same');
			unset($whole['quick'], $first['quick']);
			ksort($whole['buckets']);
			ksort($first['buckets']);
			pg_assert_same($whole, $first, $quick . ': the figures');
		}
	}
}

function test_order_list_late_counts_do_not_walk_the_lines_first()
{
	$sql = pg_order_list_figures_sql(_order_list_figures_filter('', '', '', '', true), '', "''", false, true, false);
	pg_assert_false(strpos($sql, 'shipping_tracking_numbers AS p ON') !== false, 'no walk over the parcels');
}

function test_order_list_late_counts_follow_the_number_of_orders()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$filter = _order_list_figures_filter('', '', '', '', true) + array('date_type' => 'order_date');
	$n = (int) $db->query('SELECT COUNT(*) FROM orders ' . $filter['where_period'])->fetchColumn();
	$above = function ($limit) use ($db, $filter) {
		$probes = pg_order_list_late_probes($filter, $limit);
		pg_assert_same(1, count($probes), 'the order date needs one question');
		return (bool) $db->query($probes[0])->fetchColumn();
	};
	pg_assert_true($n > 1, 'the period has orders');
	pg_assert_true($above($n - 1), 'more orders than the limit');
	pg_assert_false($above($n), 'as many as the limit');

	$ship = pg_order_list_late_probes(array('date_type' => 'ship_date', 'where_period' => "WHERE (ship_tos.ship_date >= '2026-01-01')"), 7);
	pg_assert_same('SELECT 1 FROM orders LIMIT 1 OFFSET 7', $ship[0], 'a small shop is not asked for its ship dates');
	pg_assert_contains('LEFT JOIN ship_tos ON orders.id = ship_tos.order_id WHERE (ship_tos.', $ship[1], 'the ship dates are joined');

	foreach (array('to_ship', 'shipped', 'delivered', 'proof') as $quick) {
		pg_assert_false(pg_order_list_counts_late($filter, $quick, 0), $quick . ' has asked every order already');
	}
}

function test_order_list_late_counts_places_wait()
{
	$known = array('n_all' => 163903, 'n_awaiting_payment' => 12, 'n_to_ship' => 0);
	$html = pg_order_list_quick_late_html('awaiting_payment', $known, 'abc', true);
	$plain = pg_order_list_quick_html('awaiting_payment', array('n_proof' => 1), 'abc');

	pg_assert_same(4, substr_count($html, 'data-count="'), 'All and the one in use have their count');
	pg_assert_same(4, substr_count($html, '<span class="spinner-border" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Loading...')) . '</span>'), 'each mark has a name');
	pg_assert_contains('>' . pg_format_number(12, 0) . '</span>', $html, 'the count in use');
	pg_assert_contains('--pg-seg-count-width: ' . strlen(pg_format_number(163903, 0)) . 'ch', $html, 'the place is as wide as All');
	pg_assert_contains('aria-busy="true"', $html, 'the strip says it waits');
	pg_assert_contains('data-src="view_orders.php?counts=1&amp;list_tab=abc"', $html, 'asked with the filters of the page');

	// The same filters, in their order, as the strip drawn whole.
	$links = function ($strip) {
		preg_match_all('/<a class="([^"]*)"[^>]* href="([^"]*)">([^<]*)/', $strip, $found);
		return array($found[1], $found[2], array_map('trim', $found[3]));
	};
	pg_assert_same($links($plain), $links($html), 'the filters of the whole strip');

	pg_assert_same(1, substr_count(pg_order_list_quick_late_html('', $known, 'abc', false), '<a class="pg-seg-item" hidden href="view_orders.php?quick=proof'), 'no proofs, no filter until one is counted');
	pg_assert_false(strpos($html, ' hidden href') !== false, 'a shop with proofs has it at once');
}

function test_order_list_late_counts_are_written_as_the_panel_does()
{
	pg_assert_same(
		array('awaiting_payment' => '0', 'to_ship' => pg_format_number(1170, 0), 'shipped' => '3', 'delivered' => '0', 'proof' => '0'),
		pg_order_list_late_counts(array('n_all' => 9999, 'n_to_ship' => 1170, 'n_shipped' => 3)),
		'every filter but All, with its number');
}

function test_order_list_late_request_is_gated_and_holds_nothing()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');
	$reply = strpos($screen, 'pg_order_list_late_reply($user');
	pg_assert_true(($reply !== false) && (strpos($screen, 'validate_ecommerce_access($user);') < $reply), 'the rights of the list come first');
	pg_assert_true($reply < strpos($screen, 'pg_order_page_list_opening_state('), 'none of the request is kept as a filter');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');
	$body = substr($source, strpos($source, 'function pg_order_list_late_reply('));
	pg_assert_true(strpos($body, 'session_write_close();') < strpos($body, 'pg_order_list_figures_read('), 'the session is closed before the counting');
}

// What the real screen answers to the request of one user, whose row the
// database holds as given at that moment; null when PHP cannot be started.
function _order_list_late_asked($role, $commerce, $drawn)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_list_late_request_run.php') . ' ' . (int) $role . ' ' . $commerce . ' ' . ($drawn ? '1' : '0'), $lines);

	return json_decode(implode("\n", $lines), true);
}

function test_order_list_late_counts_are_refused_without_the_commerce_right()
{
	$asked = _order_list_late_asked(3, 'no', false);

	if ($asked === null) {
		pg_assert_true(!function_exists('exec'), 'the screen answered');
		return;
	}

	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), $asked, 'a refusal, no number, nothing counted');
	pg_assert_same(array('answer' => '{"counts":null}', 'queries' => 0), _order_list_late_asked(3, 'yes', false), 'a list this user never drew has no counts');
}

function test_order_list_late_counts_are_refused_once_the_right_is_taken_away()
{
	// The page drew the list while the user had the right.
	$before = _order_list_late_asked(3, 'yes', true);

	if ($before === null) {
		pg_assert_true(!function_exists('exec'), 'the screen answered');
		return;
	}

	pg_assert_same(1, $before['queries'], 'with the right the orders are counted');
	pg_assert_same('7143', preg_replace('/\D/', '', (string) json_decode($before['answer'], true)['counts']['to_ship']), 'and the number comes back');

	// The same session, the right gone from the user's row.
	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), _order_list_late_asked(3, 'no', true), 'a refusal, no number, nothing counted');
}
