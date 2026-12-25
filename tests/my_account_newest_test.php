<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * My Account's order history, subscriptions and tickets say when they hold
 * only the newest rows (includes/fn/my_account_newest.php): the count, the
 * sentence, its place in a page saved before, and the twins in the editor.
 * The counting runs in a PHP process of its own over in-memory SQLite tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');

// For each size: the subscriptions listed, their count and the questions it
// asked, then the same of the orders that hold tickets; null when PHP cannot
// be started again or has no SQLite.
function my_account_newest_test_run($sizes)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnewest');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INTEGER)");
$pdo->exec("CREATE TABLE event_tickets (id INTEGER PRIMARY KEY, order_id INTEGER)");
$questions = 0;

function e($value) { return $value; }
function db_value($sql) { $GLOBALS['questions']++; return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_subscriptions_ready() { return true; }

require $pg_dir . '/includes/fn/my_account_newest.php';
require $pg_dir . '/includes/fn/subscriptions_account.php';
require $pg_dir . '/includes/fn/widgets_event_tickets.php';

$out = array();
$order = 0;
foreach ($sizes as $index => $size) {
	$user = $index + 1;
	for ($i = 0; $i < $size; $i++) {
		$order++;
		$pdo->exec("INSERT INTO subscriptions (user_id, status) VALUES (" . $user . ", '" . (($i % 2) ? 'ended' : 'active') . "')");
		$pdo->exec("INSERT INTO orders (id, user_id) VALUES (" . $order . ", " . $user . ")");
		$pdo->exec("INSERT INTO event_tickets (order_id) VALUES (" . $order . ")");
		$pdo->exec("INSERT INTO event_tickets (order_id) VALUES (" . $order . ")");
	}
	// An order without a ticket is none of the tickets' orders.
	$order++;
	$pdo->exec("INSERT INTO orders (id, user_id) VALUES (" . $order . ", " . $user . ")");

	$questions = 0;
	$subscriptions = pg_subscription_customer_count($user, min(50, $size));
	$asked = $questions;
	$questions = 0;
	$tickets = pg_event_tickets_account_count("(orders.user_id = '" . $user . "')", min(50, $size));
	$out[] = array($subscriptions, $asked, $tickets, $questions);
}
echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$sizes = ' . var_export($sizes, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : implode("\n", $lines);
}

function test_my_account_newest_counts_every_row()
{
	$run = my_account_newest_test_run(array(0, 1, 49, 50, 51, 180));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		array(0, 0, 0, 0),
		array(1, 0, 1, 0),
		array(49, 0, 49, 0),
		array(50, 1, 50, 1),
		array(51, 1, 51, 1),
		array(180, 1, 180, 1),
	), $run);
}

// Exactly a full list says nothing; each list names its own rows and a way
// to an older one.
function test_my_account_newest_note()
{
	foreach (array('documents', 'orders', 'subscriptions', 'tickets') as $kind) {
		pg_assert_same('', pg_acct_newest_note($kind, 0, 0));
		pg_assert_same('', pg_acct_newest_note($kind, 50, 50), $kind . ': a full list');
		pg_assert_contains('51', pg_acct_newest_note($kind, 50, 51), $kind . ': one more');
	}

	foreach (array('orders', 'subscriptions', 'tickets') as $kind) {
		pg_assert_contains(array('orders' => 'link in its e-mail', 'subscriptions' => 'contact us', 'tickets' => 'link in their e-mail')[$kind],
			pg_acct_newest_note($kind, 50, 180));
	}
}

function my_account_newest_test_node($type, $props = array(), $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

// A page saved before gets each sentence right above its own list: above a
// closed section, above the box of an opened list, above both lists of a page
// that splits its orders. One that has the sentence, or no list, stays.
function test_my_account_newest_note_in_a_saved_page()
{
	$orders = my_account_newest_test_node('semantic', array('_bindings' => array('section' => 'order_history')));
	$loop = my_account_newest_test_node('loop_area', array('source' => 'account.tickets'), array(my_account_newest_test_node('semantic')));
	$tickets = my_account_newest_test_node('semantic', array('tag' => 'div', 'cssClass' => 'list-group pg-sw-tickets'), array($loop));
	$tree = my_account_newest_test_node('root', array(), array(my_account_newest_test_node('container', array(), array($orders, $tickets))));

	$noted = pg_acct_newest_place(pg_acct_newest_place(pg_acct_newest_place($tree, 'orders', 'order_history'), 'tickets', 'tickets'), 'subscriptions', 'subscriptions');
	$kids = $noted['children'][0]['children'];
	pg_assert_same(4, count($kids));
	pg_assert_same(array('text' => '__orders_note', 'eo_visible_if' => 'has_more_orders'), $kids[0]['props']['_bindings']);
	pg_assert_same($orders, $kids[1]);
	pg_assert_same(array('text' => '__tickets_note', 'eo_visible_if' => 'has_more_tickets'), $kids[2]['props']['_bindings']);
	pg_assert_same($tickets, $kids[3]);
	pg_assert_same($noted, pg_acct_newest_place($noted, 'orders', 'order_history'), 'a page that has it');

	$list = my_account_newest_test_node('loop_area', array('source' => 'account.orders'));
	$table = my_account_newest_test_node('semantic', array('tag' => 'table'), array(my_account_newest_test_node('semantic', array('tag' => 'tbody'), array($list))));
	$split = pg_acct_newest_place(my_account_newest_test_node('root', array(), array($table, $table)), 'orders', 'order_history');
	pg_assert_same(4, count($split['children']), 'complete and cancelled orders apart');
	pg_assert_same($table, $split['children'][1], 'no text inside a table');
	pg_assert_same('__orders_note', $split['children'][2]['props']['_bindings']['text']);

	$greeting = my_account_newest_test_node('root', array(), array(my_account_newest_test_node('content', array('text' => 'Hello'))));
	pg_assert_same($greeting, pg_acct_newest_place($greeting, 'orders', 'order_history'));
}

// The widget, the opened part and the editor name the same values and flags.
function test_my_account_newest_twins()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	foreach (array('orders' => 'order_history', 'subscriptions' => 'subscriptions', 'tickets' => 'tickets') as $kind => $section) {
		pg_assert_true(strpos($php, "'has_more_" . $kind . "'") !== false, $kind . ': the flag');
		pg_assert_true(strpos($js, "['has_more_" . $kind . "',") !== false, $kind . ': the flag in the editor');
		pg_assert_true(strpos($js, "['__" . $kind . "_note',") !== false, $kind . ': the value in the editor');
		pg_assert_true(strpos($js, '__' . $kind . '_note: ') !== false, $kind . ': a sample on the canvas');
		$part = pg_acct_part($section);
		pg_assert_same('__' . $kind . '_note', $part[0]['props']['_bindings']['text']);
		pg_assert_same($part, pg_acct_newest_place(array('children' => $part), $kind, $section)['children'], 'the opened part has its own');
	}
}
