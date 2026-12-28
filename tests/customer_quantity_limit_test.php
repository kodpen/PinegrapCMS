<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests a product's maximum quantity that counts the customer's earlier
 * orders (includes/fn/customer_quantity_limit.php): how many are left and
 * the sentence that says it, the lines of one order sharing what is left, the
 * locks two orders of one customer meet on, and the places that ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

function customer_quantity_limit_test_product($with = array())
{
	return array_merge(array('maximum_quantity' => '3', 'maximum_quantity_scope' => '1', 'maximum_quantity_days' => '0', 'name' => 'Blue mug'), $with);
}

function customer_quantity_limit_test_line($id, $quantity, $with = array())
{
	return array_merge(array('id' => $id, 'product_id' => 7, 'quantity' => $quantity, 'minimum_quantity' => 0, 'calendar_event_id' => 0, 'recurrence_number' => 0), $with);
}

function test_customer_quantity_limit_only_where_it_is_asked_for()
{
	$none = array('limited' => false, 'left' => null, 'told' => false, 'sentence' => '');

	pg_assert_same($none, pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_scope' => '0')), 9, true), 'the maximum of one order');
	pg_assert_same($none, pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity' => '0')), 9, true), 'no maximum');
	pg_assert_same($none, pg_customer_quantity_left(array('maximum_quantity' => '3'), 9, true), 'a table without the columns');
}

function test_customer_quantity_limit_left()
{
	$product = customer_quantity_limit_test_product();

	pg_assert_same(3, pg_customer_quantity_left($product, 0, true)['left']);
	pg_assert_same(1, pg_customer_quantity_left($product, 2, true)['left']);
	pg_assert_same(0, pg_customer_quantity_left($product, 3, true)['left']);
	pg_assert_same(0, pg_customer_quantity_left($product, 8, true)['left'], 'a maximum lowered after the orders');
	pg_assert_same(3, pg_customer_quantity_left($product, -2, true)['left']);
}

function test_customer_quantity_limit_sentence()
{
	pg_assert_same('At most 3 of Blue mug for one customer, earlier orders included. 1 can still be ordered.', pg_customer_quantity_left(customer_quantity_limit_test_product(), 2, true)['sentence']);
	pg_assert_same('At most 3 of Blue mug for one customer in 30 days, earlier orders included. No more can be ordered now.', pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_days' => '30')), 3, true)['sentence']);
	pg_assert_same('At most 3 of Blue mug for one customer in 24 hours, earlier orders included. 3 can still be ordered.', pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_days' => '1')), 0, true)['sentence']);
}

// A guest reads the shop's own rule, always in the same words.
function test_customer_quantity_limit_untold_sentence_never_changes()
{
	$none = pg_customer_quantity_left(customer_quantity_limit_test_product(), 0, false);
	$some = pg_customer_quantity_left(customer_quantity_limit_test_product(), 2, false);

	pg_assert_same('At most 3 of Blue mug for one customer, earlier orders included.', $none['sentence']);
	pg_assert_same($none['sentence'], $some['sentence']);
	pg_assert_false($some['told']);
	pg_assert_same(1, $some['left'], 'the door itself still counts');
}

function test_customer_quantity_limit_lines_share()
{
	$lines = array(customer_quantity_limit_test_line(1, 2), customer_quantity_limit_test_line(2, 2), customer_quantity_limit_test_line(3, 5, array('product_id' => 8)));

	pg_assert_same(array(2 => 1), pg_customer_quantity_fit($lines, array('7:0:0' => 3)), 'two recipients share one limit, another product is left alone');
	pg_assert_same(array(), pg_customer_quantity_fit($lines, array('7:0:0' => 4)));
	pg_assert_same(array(1 => 0, 2 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 0)));
}

function test_customer_quantity_limit_fit_keeps_the_minimum()
{
	$lines = array(customer_quantity_limit_test_line(1, 4, array('minimum_quantity' => 2)), customer_quantity_limit_test_line(2, 1));

	pg_assert_same(array(1 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 1)), 'fewer than the minimum is no line, and the next takes what is left');
	pg_assert_same(array(1 => 2, 2 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 2)));
}

function test_customer_quantity_limit_each_date_by_itself()
{
	$first = customer_quantity_limit_test_line(1, 1, array('calendar_event_id' => 5, 'recurrence_number' => 1));
	$second = customer_quantity_limit_test_line(2, 1, array('calendar_event_id' => 5, 'recurrence_number' => 2));

	pg_assert_same('7:5:1', pg_customer_quantity_key($first));
	pg_assert_same('7:5:2', pg_customer_quantity_key($second));
	pg_assert_same('7:0:0', pg_customer_quantity_key(customer_quantity_limit_test_line(3, 1, array('recurrence_number' => 4))), 'no event, no date');
}

function test_customer_quantity_limit_locks()
{
	$guest = pg_customer_quantity_lock_names(0, array('Cem.Kaya+shop@gmail.com'));
	$member = pg_customer_quantity_lock_names(5, array('cemkaya@googlemail.com', 'other@example.test'), 50);

	pg_assert_same(1, count($guest));
	pg_assert_true(in_array($guest[0], $member, true), 'a guest order with the account\'s address waits for the account\'s');
	pg_assert_same(4, count($member));
	$sorted = $member;
	sort($sorted, SORT_STRING);
	pg_assert_same($sorted, $member);
	pg_assert_same(array(), pg_customer_quantity_lock_names(0, array('')));

	foreach ($member as $name) {
		pg_assert_true(strlen($name) <= 64, 'MySQL refuses a longer lock name');
	}
}

function test_customer_quantity_limit_doors()
{
	$source = pg_test_checkout_source('submit_order.php');
	$check = strpos($source, 'pg_customer_quantity_check_order(');
	pg_assert_true($check !== false, 'the submit asks');
	pg_assert_true($check < strpos($source, '// if an error or notice exists, then send user back to previous screen'), 'before the shopper is sent back');
	pg_assert_true($check > strpos($source, 'pg_order_offer_use_check('), 'after the offers, whose locks come first');

	pg_assert_contains('pg_customer_quantity_hold_cart($liveform);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'));

	$create = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');
	$check = strpos($create, 'pg_customer_quantity_check(');
	pg_assert_true(($check !== false) && ($check < strpos($create, 'api_dry_run_stop(')), 'POST /orders asks, a dry run too');
}

// The file is not part of every request: each function that asks loads it
// itself, by a plain require_once. A missing file then ends the request, and
// no order goes through uncounted.
function customer_quantity_limit_test_loads($source)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$texts = array();

	foreach ($tokens as $token) {
		$texts[] = is_array($token) ? $token[1] : $token;
	}

	// The screens' file loads the limit's own, so its load serves both.
	preg_match_all('/^function (pg_customer_quantity_\w+)/m', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php'), $screens);
	$function = '';
	$loaded = array();
	$calls = array();

	foreach ($texts as $index => $text) {
		if ((strtolower($text) === 'function') && isset($texts[$index + 2]) && ($texts[$index + 2] === '(') && preg_match('/^\w+$/', $texts[$index + 1])) {
			$function = $texts[$index + 1];
			$loaded = array();
		}

		// A load that hangs on a condition without braces starts after its ')'.
		if (($text === 'require_once') && in_array($texts[$index - 1], array(';', '{', '}'), true)
			&& preg_match('~^require_once\(PG_FUNCTIONS_DIR\.\'/includes/fn/customer_quantity_(limit|screens)\.php\'\);$~', implode('', array_slice($texts, $index, 7)), $load)) {
			$loaded[] = $load[1];
		}

		if ((strpos($text, 'pg_customer_quantity_') === 0) && isset($texts[$index + 1]) && ($texts[$index + 1] === '(')) {
			$calls[$function] = ($calls[$function] ?? true) && (in_array($text, $screens[1], true) ? in_array('screens', $loaded, true) : ($loaded !== array()));
		}
	}

	return $calls;
}

function test_customer_quantity_limit_every_door_loads_the_file()
{
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || in_array($path, array('includes/fn/customer_quantity_limit.php', 'includes/fn/customer_quantity_screens.php'), true)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (strpos($source, 'pg_customer_quantity_') === false) {
			continue;
		}

		pg_assert_false((bool) preg_match('/(function_exists|is_callable)\s*\(\s*[\'"]pg_customer_quantity_/', $source), $path . ' never goes on without the check');

		foreach (customer_quantity_limit_test_loads($source) as $function => $loads) {
			$found[] = $path . ': ' . $function;
			$found[] = $path;
			pg_assert_true($loads, $path . ' (' . $function . ') loads the file before it asks');
		}
	}

	foreach (array('includes/fn/order_checks.php: pg_order_uses_check', 'includes/fn/ecommerce.php: check_quantity', 'includes/api/resources/orders_create.php: api_orders_create', 'includes/api/resources/orders_create.php: api_local_sale_customer_quantities') as $door) {
		pg_assert_true(in_array($door, $found, true), $door . ' asks');
	}
}

function test_customer_quantity_limit_the_load_check_sees_a_door_without_it()
{
	$load = "require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');";

	pg_assert_same(array('a' => false), customer_quantity_limit_test_loads('<?php function a() { pg_customer_quantity_ready(); }'));
	pg_assert_same(array('a' => true), customer_quantity_limit_test_loads('<?php function a() { ' . $load . ' pg_customer_quantity_ready(); }'));
	pg_assert_same(array('b' => false), customer_quantity_limit_test_loads('<?php function a() { ' . $load . ' } function b() { pg_customer_quantity_ready(); }'), 'another function\'s load does not count');
	pg_assert_same(array('a' => false), customer_quantity_limit_test_loads('<?php function a() { if (is_file("x")) ' . $load . ' pg_customer_quantity_ready(); }'), 'nor one that depends on something');
	pg_assert_same(array('a' => false), customer_quantity_limit_test_loads('<?php function a() { ' . $load . ' pg_customer_quantity_labels(array(1)); }'), 'a sentence of the screens needs their file');
	pg_assert_same(array('a' => true), customer_quantity_limit_test_loads('<?php function a() { ' . str_replace('_limit', '_screens', $load) . ' pg_customer_quantity_labels(array(1)); pg_customer_quantity_ready(); }'));
}

function test_customer_quantity_limit_is_not_part_of_every_request()
{
	require_once(dirname(__DIR__) . '/tools/load_peaks.php');

	list($exit, $output) = pg_load_run('define("ECOMMERCE", true); require_once(PG_FUNCTIONS_DIR . "/functions.php"); echo "loaded:" . implode(",", array_map("basename", get_included_files()));', '256M');

	pg_assert_true(($exit === 0) && (strpos($output, 'loaded:') !== false), 'functions.php is read: ' . substr($output, 0, 300));

	$loaded = explode(',', substr($output, (int) strpos($output, 'loaded:') + 7));

	pg_assert_true(in_array('ecommerce.php', $loaded, true), 'the list holds what every request loads');
	pg_assert_false(in_array('customer_quantity_limit.php', $loaded, true), 'the file is loaded where it is asked');
	pg_assert_false(in_array('customer_quantity_screens.php', $loaded, true), 'and so is the file of the screens');
}
