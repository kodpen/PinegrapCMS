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

// A record from before the link holds 0 in the column: the upgrade guesses no
// line for it, so no list that is running loses a record it shows today, not
// even one whose order is cancelled.
function test_order_made_state_running_lists_keep_every_record_they_show()
{
	$migration = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($migration, "install_add_column('forms', 'made_by_order_item_id', \"INT UNSIGNED NOT NULL DEFAULT 0\")"));
	pg_assert_same(0, preg_match('/(UPDATE|SET)[^;]*made_by_order_item_id/', $migration), 'the upgrade links no record that is there');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_made_state_run(<<<'PHP'
$GLOBALS['reads'] = array('SELECT 1 FROM forms' => array('1'));
$out['with a cancelled order'] = pg_order_made_attendees_sql(array(5));
$GLOBALS['has'] = false;
$out['before the upgrade'] = pg_order_made_attendees_sql(array(5));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['before the upgrade']);

	require_once(__DIR__ . '/helpers/sqlite.php');
	$pdo = pg_test_sqlite();
	$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT)");
	$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER)");
	$pdo->exec("CREATE TABLE forms (id INTEGER, page_id INTEGER, made_by_order_item_id INTEGER NOT NULL DEFAULT 0)");
	$pdo->exec("INSERT INTO orders VALUES (1, 'cancelled'), (2, 'complete')");
	$pdo->exec("INSERT INTO order_items VALUES (11, 1), (12, 2)");
	$pdo->exec("INSERT INTO forms (id, page_id) VALUES (1, 5), (2, 5), (3, 5)");
	$shown = function () use ($pdo, $run) {
		return array_map('intval', $pdo->query("SELECT id FROM forms WHERE page_id = 5" . $run['with a cancelled order'] . " ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 2, 3), $shown(), 'records without the link');

	$pdo->exec("INSERT INTO forms VALUES (4, 5, 11), (5, 5, 12)");
	pg_assert_same(array(1, 2, 3, 5), $shown(), 'only the linked record of the cancelled order goes');

	$pdo->exec("UPDATE orders SET status = 'complete' WHERE id = 1");
	pg_assert_same(array(1, 2, 3, 4, 5), $shown(), 'a restored order brings it back');
}

function test_order_made_state_classic_list_reads_it_everywhere()
{
	$dir = dirname(__DIR__) . '/pinegrap/';

	foreach (array('get_form_list_view.php' => 1, 'get_form_view_directory_screen_content.php' => 1, 'get_page.php' => 2, 'get_sitemap_info.php' => 1) as $file => $uses) {
		pg_assert_same($uses, substr_count((string) file_get_contents($dir . $file), 'pg_form_list_view_attendees_sql($custom_form_page_id)'), $file);
	}
}

function test_order_units_back_name_the_pieces_whose_answers_no_longer_count()
{
	$run = _order_made_state_run(<<<'PHP'
$GLOBALS['counts'] = array(3 => array(7 => array('paid' => 1), 8 => array('paid' => 2), 9 => array('paid' => 1)), 4 => array());
$GLOBALS['reads'] = array(
	'INNER JOIN orders ON' => array(
		array('id' => '7', 'order_id' => '3', 'quantity' => '2'), array('id' => '8', 'order_id' => '3', 'quantity' => '2'),
		array('id' => '9', 'order_id' => '3', 'quantity' => '3'), array('id' => '10', 'order_id' => '3', 'quantity' => '1')),
	"state = 'void'" => array(array('line' => '7', 'unit' => '2')),
);
$out['back'] = pg_orders_units_back(array(3, 4));
$out['sql'] = implode(' ', $GLOBALS['asked']);
$line = $out['back'][7];
$out['pieces'] = array(pg_order_piece_is_back($line, 1, 2), pg_order_piece_is_back($line, 2, 2));
$out['one form'] = array(pg_order_piece_is_back($line, 2, 1), pg_order_piece_is_back($out['back'][8], 1, 1), pg_order_piece_is_back(null, 1, 1));
$GLOBALS['counts'] = array();
$GLOBALS['asked'] = array();
$out['none'] = pg_orders_units_back(array(3));
$out['reads'] = count($GLOBALS['asked']);
PHP
	);

	pg_assert_same(array('quantity' => 2, 'units' => array(2)), $run['back'][7], 'the void ticket names the guest who does not come');
	pg_assert_same(array(1, 2), $run['back'][8]['units'], 'a line given back whole');
	pg_assert_true(!isset($run['back'][9]) && !isset($run['back'][10]), 'which piece came back is not guessed');
	pg_assert_true(strpos($run['sql'], "status != 'cancelled'") !== false, 'a cancelled order says so itself');
	pg_assert_same(array(false, true), $run['pieces']);
	pg_assert_same(array(false, true, false), $run['one form'], 'one form for the line is back with the last unit only');
	pg_assert_same(array(), $run['none']);
	pg_assert_same(1, $run['reads'], 'an order without a refund costs one read');
}

function test_order_screens_tell_the_answers_of_a_piece_given_back()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = file_get_contents(__DIR__ . '/../pinegrap/' . $file);
		pg_assert_same(2, substr_count($source, 'if (pg_order_piece_is_back($order_units_back['), $file . ': a line with an address and one without');
	}

	pg_assert_contains('if (pg_order_piece_is_back($order_units_back[', pg_test_read_source(PG_FUNCTIONS_DIR . '/print_packing_slip.php'), 'the packer does not make a piece that came back');
}

// A parent's own order page: the child whose place went back is told from the one who runs.
function test_order_page_tells_the_customer_which_answers_were_given_back()
{
	$run = _order_made_state_run(<<<'PHP'
$line = array('quantity' => 2, 'units' => array(1));
$forms = array(array('quantity_number' => 1, 'fields' => array(array('label' => 'Name'))), array('quantity_number' => 2, 'fields' => array(array('label' => 'Name'))));
$out['some'] = pg_order_reviews_with_back($forms, $line, 2);
$out['none'] = (pg_order_reviews_with_back($forms, null, 2) === $forms);
PHP
	);

	pg_assert_same('information', $run['some'][0]['fields'][0]['type'], 'every layout prints an information field');
	pg_assert_contains('Returned', $run['some'][0]['fields'][0]['information']);
	pg_assert_same('Name', $run['some'][0]['fields'][1]['label'], 'the answers stay');
	pg_assert_same(1, count($run['some'][1]['fields']), 'the runner who still comes has no mark');
	pg_assert_true($run['none']);

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_contains('if (pg_order_piece_is_back($order_units_back[', $source, 'the system layout');
	pg_assert_contains("\$item['forms'] = pg_order_reviews_with_back(\$item['forms'], \$order_units_back[", $source, 'a custom layout');
}
