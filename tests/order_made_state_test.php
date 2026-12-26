<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How the ticket behind a form record stands
 * (includes/fn/order_made_state.php): the state of a line's records, that
 * many records are read together, the conditions the lists take from it, and
 * which lists leave a cancelled or given back ticket out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Runs $script over the file with stubs that note the queries. A read is
// answered by the first key of $GLOBALS['reads'] its text holds.
function _order_made_state_run($script)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS['has'] = true;
$GLOBALS['asked'] = array();
$GLOBALS['reads'] = array();
$GLOBALS['counts'] = array();
function pg_schema_has($table, $column = null) { return $GLOBALS['has']; }
function pg_returns_ready() { return true; }
function _answer($sql) {
	$GLOBALS['asked'][] = $sql;
	foreach ($GLOBALS['reads'] as $part => $rows) { if (strpos($sql, $part) !== false) { return $rows; } }
	return array();
}
function db_items($sql) { return _answer($sql); }
function db_values($sql) { return _answer($sql); }
function db_value($sql) { $rows = _answer($sql); return $rows ? $rows[0] : null; }
function pg_credit_points_orders_counted(array $orders) { $GLOBALS['asked'][] = 'counted'; return $GLOBALS['counts']; }
function pg_credit_points_units_taken($quantity, array $c) { return min((int) $quantity, ($c['paid'] ?? 0) + max($c['screen'] ?? 0, $c['recorded'] ?? 0)); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text); }
require $pg_dir . '/includes/fn/order_made_state.php';
$row = function ($id, $line, $order, $quantity, $status = 'complete') {
	return array('id' => (string) $id, 'line' => (string) $line, 'order_id' => (string) $order, 'quantity' => (string) $quantity, 'status' => $status);
};
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_order_made_state_of_a_line()
{
	$run = _order_made_state_run(<<<'PHP'
$line = function ($quantity, $back, $cancelled = false) { return array('quantity' => $quantity, 'back' => $back, 'cancelled' => $cancelled); };
$say = function ($states) { return implode(' ', array_map(function ($id, $state) { return $id . ':' . $state; }, array_keys($states), $states)); };
$out['stands'] = $say(pg_order_made_line_states($line(2, 0), array(1, 2)));
$out['cancelled'] = $say(pg_order_made_line_states($line(2, 1, true), array(1, 2)));
$out['whole'] = $say(pg_order_made_line_states($line(2, 2), array(1, 2)));
$out['by ticket'] = $say(pg_order_made_line_states($line(3, 1), array(7, 8, 9), array(2), array(1)));
$out['by piece'] = $say(pg_order_made_line_states($line(3, 2), array(7, 8, 9), array(), array(1, 3)));
$out['not told'] = $say(pg_order_made_line_states($line(3, 1), array(7, 8, 9)));
$out['told of fewer units'] = $say(pg_order_made_line_states($line(3, 2), array(7, 8, 9), array(), array(1)));
$out['a record is missing'] = $say(pg_order_made_line_states($line(3, 1), array(7, 9), array(2)));
$out['one for all'] = $say(pg_order_made_line_states($line(5, 2), array(7), array(4, 5)));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(
			'stands' => '1: 2:',
			'cancelled' => '1:order_cancelled 2:order_cancelled',
			'whole' => '1:given_back 2:given_back',
			'by ticket' => '7: 8:given_back 9:',
			'by piece' => '7:given_back 8: 9:given_back',
			'not told' => '7:partly_given_back 8:partly_given_back 9:partly_given_back',
			'told of fewer units' => '7:partly_given_back 8:partly_given_back 9:partly_given_back',
			'a record is missing' => '7:partly_given_back 9:partly_given_back',
			'one for all' => '7:partly_given_back',
		), $run);
	}
}

function test_order_made_states_are_read_together()
{
	$run = _order_made_state_run(<<<'PHP'
$rows = array($row(1, 91, 40, 1), $row(2, 92, 41, 1, 'cancelled'), $row(3, 93, 42, 2), $row(4, 94, 43, 2));
for ($i = 10; $i < 400; $i++) { $rows[] = $row($i, 1000 + $i, 2000 + $i, 1); }
$GLOBALS['reads'] = array(
	'orders.status' => $rows,
	'SELECT id, made_by_order_item_id' => array(array('id' => '3', 'line' => '93'), array('id' => '5', 'line' => '93')),
	'FROM event_tickets' => array(array('line' => '93', 'unit' => '2')),
);
$GLOBALS['counts'] = array(42 => array(93 => array('paid' => 1)), 43 => array(94 => array('screen' => 2, 'recorded' => 1)));
$out['states'] = pg_order_made_states(array_map('intval', array_column($rows, 'id')));
$out['asked'] = count($GLOBALS['asked']);
$GLOBALS['asked'] = array();
$out['none'] = array(pg_order_made_states(array()), count($GLOBALS['asked']));
$GLOBALS['has'] = false;
$out['before the upgrade'] = array(pg_order_made_states(array(1)), pg_order_made_state_sql('standing'), pg_order_made_state_sql('given_back'), count($GLOBALS['asked']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(
			'2' => array('state' => 'order_cancelled', 'back' => 0, 'quantity' => 1, 'order_id' => 41),
			'4' => array('state' => 'given_back', 'back' => 2, 'quantity' => 2, 'order_id' => 43),
		), $run['states'], 'the first unit of a line whose second ticket is void stands');
		pg_assert_same(5, $run['asked'], 'records, refunds and what tells the units, whatever the number of records');
		pg_assert_same(array(array(), 0), $run['none']);
		pg_assert_same(array(array(), '', '(0 = 1)', 0), $run['before the upgrade']);
	}
}

function test_order_made_state_conditions()
{
	$run = _order_made_state_run(<<<'PHP'
$out['no order made one'] = array(pg_order_made_state_sql('standing', array(5)), pg_order_made_state_sql('order_cancelled', array(5)));
$GLOBALS['reads'] = array('SELECT 1 FROM forms' => array('1'));
$out['standing, nothing back'] = pg_order_made_state_sql('standing', array(5));
$out['given back, none'] = pg_order_made_state_sql('given_back', array(5));
$GLOBALS['reads'] += array('FROM order_returns' => array('1', '4'), 'orders.status' => array($row(1, 91, 40, 1), $row(4, 94, 43, 2)));
$GLOBALS['counts'] = array(40 => array(91 => array('paid' => 1)), 43 => array(94 => array('paid' => 1)));
$out['standing'] = pg_order_made_state_sql('standing', array(5));
$out['given back'] = pg_order_made_state_sql('given_back', array('5', 'x', 5));
$out['partly'] = pg_order_made_state_sql('partly_given_back', array(5));
$out['pages'] = strpos(implode(' ', $GLOBALS['asked']), 'forms.page_id IN (5)') !== false;
$out['texts'] = array(pg_order_made_state_pill(null), pg_order_made_state_text(array('state' => 'partly_given_back', 'back' => 2, 'quantity' => 5)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', '(0 = 1)'), $run['no order made one']);
	pg_assert_true(strpos($run['standing, nothing back'], 'NOT EXISTS') !== false && strpos($run['standing, nothing back'], 'NOT IN') === false);
	pg_assert_same('(0 = 1)', $run['given back, none']);
	pg_assert_true(strpos($run['standing'], 'forms.id NOT IN (1)') !== false, 'a ticket given back in part stays');
	pg_assert_same('(forms.id IN (1))', $run['given back']);
	pg_assert_same('(forms.id IN (4))', $run['partly']);
	pg_assert_true($run['pages']);
	pg_assert_same(array('', 'Partly given back: 2 of 5'), $run['texts']);
}

function test_order_made_state_summary_and_exports_leave_out_and_delete_does_not()
{
	$run = _order_made_state_run(<<<'PHP'
require $pg_dir . '/includes/fn/submitted_form_list.php';
$GLOBALS['reads'] = array('SELECT 1 FROM forms' => array('1'));
$filter = array('condition' => 'a', 'where' => 'WHERE a');
$left = function ($state) use ($filter) { $f = pg_submitted_form_list_attendees($filter, $state + array('custom_form' => '5')); return array($f['left_out'], $f['where'] !== 'WHERE a', $f['condition'] !== 'a'); };
$out['by default'] = $left(array());
$out['switch on'] = $left(array('cancelled_tickets' => '1'));
$out['asked for by the filter'] = $left(array('ticket_state' => 'order_cancelled'));
$out['an unknown filter'] = $left(array('ticket_state' => 'x'));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(
			'by default' => array(true, true, true),
			'switch on' => array(false, false, false),
			'asked for by the filter' => array(false, false, false),
			'an unknown filter' => array(true, true, true),
		), $run);
	}

	$screen = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_submitted_forms.php');
	$delete = substr($screen, (int) strpos($screen, "== 'Delete Forms'"), 3000);

	pg_assert_true(strpos($delete, "\$list_filter['where']") !== false, 'Delete All Forms deletes what the list shows');
	pg_assert_true(strpos($delete, 'attendees') === false);
}

function test_order_made_state_lists_read_it()
{
	$dir = dirname(__DIR__) . '/pinegrap/';

	pg_assert_true(substr_count((string) file_get_contents($dir . 'includes/fn/widgets.php'), 'pg_sw_form_list_attendees_sql($') >= 3, 'the list drawn, and its feed, sitemap and search');
	pg_assert_true(substr_count((string) file_get_contents($dir . 'includes/fn/audiences.php'), ' . pg_audience_attendees_sql(') >= 2, 'both form rules');
	pg_assert_true(strpos((string) file_get_contents($dir . 'assets/js/style_designer.src.js'), 'data-sw-cfg="cancelled_tickets"') !== false, 'the list has the switch');
}
