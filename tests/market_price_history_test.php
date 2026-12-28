<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a change of a product's fixed price in a market leaves
 * behind: the audit trail's line (includes/fn/market_prices.php) and the
 * rows of the market's channel in the price history, with the reference
 * price read from them (includes/fn/price_history.php). The shop sells in
 * US dollars, with a German market in euro and a Japanese one in yen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a fresh PHP with market_prices kept in $stored (product 5)
// and every audit line in $lines, then returns what it printed as JSON.
function pg_test_market_price_write($body, array $stored = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmarket');
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("BASE_CURRENCY_CODE", "USD");
define("USER_ID", 7);
define("USER_USERNAME", "jane");
$stored = ' . var_export($stored, true) . ';
$lines = array();
function pg_schema_has($table, $column = null) { return true; }
function db_items($sql) {
	global $stored;
	if (strpos($sql, "FROM markets ") !== false) {
		return array(
			array("id" => "2", "name" => "Germany", "currency_code" => "EUR", "rounding" => "none", "enabled" => "1", "sort_order" => "1"),
			array("id" => "3", "name" => "Japan", "currency_code" => "JPY", "rounding" => "none", "enabled" => "1", "sort_order" => "2"),
		);
	}
	$rows = array();
	if (strpos($sql, "FROM market_prices WHERE product_id") !== false) {
		foreach ($stored as $id => $price) { $rows[] = array("market_id" => (string) $id, "price" => (string) $price); }
	}
	return $rows;
}
function db_item($sql) { return array("id" => "5", "name" => "LAMP", "short_description" => "Desk lamp"); }
function db_value($sql) { return ""; }
function db_q($sql, $params = array()) {
	global $stored, $lines;
	if (stripos(ltrim($sql), "SELECT") === 0) { return false; }
	if (strpos($sql, "INSERT INTO market_prices") === 0) { $stored[$params[0]] = $params[2]; }
	if (strpos($sql, "INSERT INTO audit_log") === 0) {
		preg_match("/\\\\((.*?)\\\\)/", $sql, $columns);
		$line = array_combine(explode(", ", $columns[1]), $params);
		$lines[] = array($line["action"], $line["entity_type"], $line["entity_id"], $line["label"], json_decode((string) $line["before_json"], true), json_decode((string) $line["after_json"], true));
	}
	if (strpos($sql, "DELETE FROM market_prices") === 0) {
		preg_match("/market_id IN \\\\((.*?)\\\\)/", $sql, $ids);
		foreach (explode(",", $ids[1]) as $id) { unset($stored[(int) $id]); }
	}
	return true;
}
';

	foreach (array('audit', 'order_currency', 'price_history', 'markets') as $name) {
		$script .= 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/' . $name . '.php', true) . ";\n";
	}

	file_put_contents($file, $script . $body);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $output, $code);
	unlink($file);
	$answer = json_decode((string) end($output), true);

	pg_assert_true(($code === 0) && is_array($answer), implode("\n", $output));

	return $answer;
}

// A changed, a new and a removed price are one line, each market's amounts
// in its own currency; the same prices again are none.
function test_market_price_change_is_one_audit_line()
{
	$run = pg_test_market_price_write('pg_audit_fetch("products", 5);
pg_market_prices_save(5, array(2 => 8900, 3 => 890000));
pg_market_prices_save(5, array(2 => 8900, 3 => 890000));
pg_market_prices_save(5, array(2 => null));
echo json_encode($lines);', array(2 => 9500));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('update', 'product', '5', 'Desk lamp', array('price:Germany' => '95.00 EUR', 'price:Japan' => null), array('price:Germany' => '89.00 EUR', 'price:Japan' => '8900 JPY')),
		array('update', 'product', '5', 'Desk lamp', array('price:Germany' => '89.00 EUR'), array('price:Germany' => null)),
	), $run);
}

// The first prices of a product made in this request are part of its
// creation, before the create line (an import, a duplicate) and after it
// (the API); a product read before the write had none until now.
function test_market_price_first_prices_of_a_new_product()
{
	$save = 'pg_market_prices_save(5, array(2 => 8900)); $queue = pg_price_history_queue_state(); echo json_encode(array(count($lines), $queue["markets"][0]["new"]));';

	$made = pg_test_market_price_write($save);

	if ($made === null) {
		return;
	}

	pg_assert_same(array(0, true), $made, 'an import or a duplicate');
	pg_assert_same(array(0, true), pg_test_market_price_write('pg_audit_seen("products", 5, "created"); pg_audit_fetch("products", 5); ' . $save), 'the API');
	pg_assert_same(array(1, false), pg_test_market_price_write('pg_audit_fetch("products", 5); ' . $save), 'a product that stood');
}

// Every writer that changes a product's fixed prices reads the product for
// the trail before it, which tells a change from a creation.
function test_market_price_updating_callers_read_the_product_first()
{
	$import = file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	$first = strpos($import, 'pg_market_prices_save(');
	$api = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
	$update = strrpos($api, 'pg_market_prices_save(');
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_product.php');

	pg_assert_true(strrpos(substr($import, 0, $first), "pg_audit_fetch('products', \$product_id)") > $first - 4000, 'the import');
	pg_assert_true(strrpos(substr($api, 0, $update), "pg_audit_fetch('products', \$id)") > $update - 2500, 'the API');
	pg_assert_true(strpos($edit, "pg_audit_fetch('products', \$product_id)") < strrpos($edit, 'pg_pb_update_product('), 'Edit Product');
	pg_assert_contains('pg_audit_fetch(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php'), 'the Workspace');
}

// A plain decimal and the code, whole in a currency without decimals. A
// market the trail would mask, or with another's name, goes by its id.
function test_market_price_trail_names()
{
	pg_assert_same('95.00 EUR', pg_market_price_text(9500, 'EUR'));
	pg_assert_same('1234567.89 USD', pg_market_price_text(123456789, 'USD'));
	pg_assert_same('8900 JPY', pg_market_price_text(890000, 'JPY'));
	pg_assert_same('89.50 JPY', pg_market_price_text(8950, 'JPY'), 'an older price typed with decimals is not hidden');

	$markets = array(
		2 => array('name' => 'Europe', 'currency_code' => 'EUR'),
		3 => array('name' => 'Europe', 'currency_code' => 'GBP'),
		4 => array('name' => 'Secret shop', 'currency_code' => 'EUR'),
	);
	list($before, $after) = pg_market_prices_trail(array(3 => 500), array('set' => array(2 => 100, 4 => 300), 'remove' => array(3)), $markets);

	pg_assert_same(array('price:Europe' => null, 'price:#4' => null, 'price:#3' => '5.00 GBP'), $before);
	pg_assert_same(array('price:Europe' => '1.00 EUR', 'price:#4' => '3.00 EUR', 'price:#3' => null), $after);
}

function pg_test_market_move($old, $price, $new = false, $source = 'panel', $time = 1000)
{
	return array('product_id' => 5, 'channel' => 'market:2', 'old' => $old, 'price' => $price, 'currency' => 'EUR', 'changed_at' => $time, 'source' => $source, 'new' => $new);
}

// What each change writes: source and price of its rows.
function test_market_price_history_rows()
{
	$rows = function ($moves, $known = array()) {
		return array_map(function ($row) {
			return $row['source'] . ' ' . $row['price'];
		}, pg_price_history_market_rows($moves, $known));
	};

	pg_assert_same(array('initial 9500', 'panel 8900'), $rows(array(pg_test_market_move(9500, 8900))), 'a price older than the channel');
	pg_assert_same(array('api 8900'), $rows(array(pg_test_market_move(9500, 8900, false, 'api')), array('5 market:2' => true)));
	pg_assert_same(array('initial 8900'), $rows(array(pg_test_market_move(null, 8900))), 'sold at the converted price until now');
	pg_assert_same(array('import 8900'), $rows(array(pg_test_market_move(null, 8900, true, 'import'))), 'a new product');
	pg_assert_same(array('initial 9500', 'panel 8900', 'panel 8000'), $rows(array(pg_test_market_move(9500, 8900), pg_test_market_move(8900, 8000))), 'twice in one request');

	pg_assert_same("INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source) VALUES ('5', 'market:2', '8900', 'EUR', '1000', 'initial')",
		pg_price_history_rows_sql(pg_price_history_market_rows(array(pg_test_market_move(null, 8900)), array())));
	pg_assert_same('', pg_price_history_rows_sql(array()));
	pg_assert_same('', pg_price_history_rows_sql(array(array('channel' => "market:2' OR '1", 'source' => 'panel'))));
}

// The history keeps what is charged: whole yen, and no row when only the
// part that is never charged changed.
function test_market_price_history_whole_units()
{
	$run = pg_test_market_price_write('pg_price_history_market_queue(5, 3, 890000, 890040, "JPY", "panel");
pg_price_history_market_queue(5, 3, 890000, 795050, "JPY", "panel");
$queue = pg_price_history_queue_state();
echo json_encode(array_map(function ($move) { return array($move["channel"], $move["old"], $move["price"], $move["currency"]); }, $queue["markets"]));');

	if ($run !== null) {
		pg_assert_same(array(array('market:3', 890000, 795100, 'JPY')), $run);
	}
}

function test_market_price_history_channel_name()
{
	pg_assert_same('market:12', pg_price_history_channel('market:12'));
	pg_assert_same(null, pg_price_history_channel('market:0'));
	pg_assert_same(null, pg_price_history_channel('market:de'));
	pg_assert_same(null, pg_price_history_channel("market:12\n"));
}

// The German market: 95.00 from day 0, 89.00 from day 40, 20% off from day
// 60. The reference is the lowest of the thirty days before the offer.
function test_market_price_reference_of_a_reduced_price()
{
	$day = 86400;
	$row = function ($id, $at, $price, $source) use ($day) {
		return array('id' => $id, 'changed_at' => $at * $day, 'price' => $price, 'currency' => 'EUR', 'source' => $source);
	};
	$reference = function ($rows, $now, $shown) use ($day) {
		$rows = pg_price_history_since_initial($rows);

		return pg_price_history_reference($rows, $shown, 'lowest_30d', pg_price_history_reference_window_end($rows, $now * $day, $shown, 'EUR'), null, 'EUR');
	};
	$rows = array($row(1, 0, 9500, 'initial'), $row(2, 40, 8900, 'panel'), $row(3, 60, 7120, 'offer'));

	pg_assert_same(array('price' => 8900, 'kind' => 'lowest', 'days' => 30), $reference($rows, 65, 7120));

	// Fifteen days after the first row the time before it is unknown.
	pg_assert_same('current', $reference(array($row(1, 0, 9500, 'initial'), $row(2, 15, 7600, 'offer')), 16, 7600)['kind']);

	// Taken off and set again on day 50: the converted price was charged
	// between, so the rows before it cover nothing.
	$again = array($row(1, 0, 9500, 'initial'), $row(2, 10, 8000, 'panel'), $row(3, 50, 9000, 'initial'), $row(4, 60, 7200, 'offer'));
	pg_assert_same(array('price' => 7200, 'kind' => 'current', 'days' => 30), $reference($again, 61, 7200));
	pg_assert_same($rows, pg_price_history_since_initial($rows));
	pg_assert_same(array($rows[1]), pg_price_history_since_initial(array($rows[1])), 'a product made with its price');
}

// A market's channel begins with its newest 'initial' row; a 0 before the
// first price is left out there too.
function test_market_price_reference_before_the_first_price()
{
	$day = 86400;
	$row = function ($id, $at, $price, $source) use ($day) {
		return array('id' => $id, 'changed_at' => $at * $day, 'price' => $price, 'currency' => 'EUR', 'source' => $source);
	};
	$reference = function ($rows) use ($day) {
		$rows = pg_price_history_mark_unpriced(pg_price_history_since_initial($rows), false);

		return pg_price_history_reference($rows, 7120, 'lowest_30d', pg_price_history_reference_window_end($rows, 65 * $day, 7120, 'EUR'), null, 'EUR');
	};

	pg_assert_same(array('price' => 8900, 'kind' => 'lowest', 'days' => 30), $reference(array($row(1, 0, 0, 'initial'), $row(2, 40, 8900, 'panel'), $row(3, 60, 7120, 'offer'))));
	pg_assert_same('current', $reference(array($row(1, 50, 0, 'initial'), $row(2, 55, 8900, 'panel'), $row(3, 60, 7120, 'offer')))['kind']);
	pg_assert_same(array('price' => 8900, 'kind' => 'lowest', 'days' => 30), $reference(array($row(1, 0, 8900, 'initial'), $row(2, 60, 7120, 'offer'))));
}

// The offer pass writes the price an offer leaves on the fixed one, after the
// fixed price itself where the channel has no row, and the offer's end.
function test_market_price_offer_rows()
{
	$rows = function ($price, $newest) {
		return array_map(function ($row) {
			return $row['source'] . ' ' . $row['price'] . ' ' . $row['channel'];
		}, pg_price_history_offer_market_rows('market:3', 'JPY', array(5 => array('list' => 890000, 'price' => $price)), $newest, 1000));
	};

	pg_assert_same(array('initial 890000 market:3', 'offer 712000 market:3'), $rows(712000, array()));
	pg_assert_same(array('offer 712000 market:3'), $rows(712000, array(5 => array('price' => 890000, 'currency' => 'JPY'))));
	pg_assert_same(array(), $rows(712000, array(5 => array('price' => 712000, 'currency' => 'JPY'))));
	pg_assert_same(array('offer 890000 market:3'), $rows(890000, array(5 => array('price' => 712000, 'currency' => 'JPY'))), 'the offer ended');
}

// With several offers on one product the pass writes the price the visitor of
// that market pays: the offer that wins there, in whole yen.
function test_market_price_offer_rows_of_several_offers()
{
	$yen = pg_market_cart_state_for(3, 'JPY', '150', '', 'USD');
	$offers = array(array('amount' => '3000', 'percentage' => '0'), array('amount' => '0', 'percentage' => '33.333'), array('amount' => '0', 'percentage' => '10'));
	$written = function ($offers) use ($yen) {
		$price = pg_market_product_price_for($yen, 29995, 890000, $offers);

		return array_map(function ($row) {
			return $row['source'] . ' ' . $row['price'] . ' ' . $row['currency'];
		}, pg_price_history_offer_market_rows('market:3', 'JPY', array(5 => $price), array(), 1000));
	};

	pg_assert_same(array('initial 890000 JPY', 'offer 440000 JPY'), $written($offers), '30.00 USD is 4,500 yen, more than a third of 8,900');
	pg_assert_same(array('initial 890000 JPY', 'offer 593300 JPY'), $written(array($offers[2], $offers[1])), 'whole yen');
	pg_assert_same(array('initial 890000 JPY'), $written(array()));
}

// The job keeps no visitor: the pass reads the guest's offers afresh and only
// then the list of them the markets' prices are worked out from.
function test_market_price_offer_pass_reads_the_guests_offers()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/price_history.php');
	$pass = substr($source, strpos($source, 'function pg_price_history_offer_pass_run('));
	$read = strpos($pass, 'get_discounted_product_prices(false)');
	$written = strpos($pass, 'pg_price_history_offer_markets($prices)');

	pg_assert_true(($read !== false) && ($written !== false) && ($read < $written));
	pg_assert_true(strpos($source, 'pg_market_visitor_offers(false)') !== false);
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), "    }\n    pg_market_visitor_offers(\$for_member, \$product_offers);") !== false, 'kept outside a market too');
}

// Runs the upgrade's first rows (upgrade_2026_11_0_market_price_history())
// over $db, a SQLite database, as one request: the step is read into a
// namespace of its own with the runner's functions stood in for, so its
// place begins at the start again. $seconds is the time each pass has spent,
// $passes how many the request may take. Returns the notes.
function pg_test_market_price_first_rows($db, $seconds = 0, $passes = 20)
{
	static $run = 0;

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($source, "\nfunction upgrade_2026_11_0_market_price_history(");

	pg_assert_true($start !== false, 'the step is there');

	$step = substr($source, $start, strpos($source, "\n}", $start) + 2 - $start);
	$space = 'PgTestFirstRows' . (++$run);

	eval('namespace ' . $space . ';
class db { public static $con; public static $seconds; public static $notes = array(); public static $missing = ""; }
class Pause extends \Exception {}
function db($sql) { if (!db::$con->exec($sql)) { throw new \Exception($sql); } }
function db_items($sql) { $rows = array(); $result = db::$con->query($sql); while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; } return $rows; }
function db_value($sql) { return (string) db::$con->querySingle($sql); }
function mysqli_affected_rows($con) { return $con->changes(); }
function pg_price_history_currency() { return "GBP"; }
function install_table_exists($table) { return (bool) db::$con->querySingle("SELECT 1 FROM sqlite_master WHERE name = \'" . $table . "\'"); }
function install_pass_seconds() { return db::$seconds; }
function install_pause_budget() { return 30; }
function install_pause($note) { db::$notes[] = "pause " . $note; throw new Pause(); }
function install_ran($note) { db::$notes[] = "ran " . $note; }
function install_skipped($note) { db::$notes[] = "skipped " . $note; }
function install_note($note) { db::$notes[] = "note " . $note; }
' . $step . '
function run($con, $seconds, $passes) {
	db::$con = $con;
	db::$seconds = $seconds;
	while ($passes-- > 0) {
		try { upgrade_2026_11_0_market_price_history(); break; } catch (Pause $pause) {}
	}
	return db::$notes;
}');

	return call_user_func($space . '\run', $db, $seconds, $passes);
}

// A shop in London: Germany in euro, the United States in dollars, Japan in
// yen, Kuwait in dinars and a market that names no currency.
function pg_test_market_price_shop()
{
	$db = new SQLite3(':memory:');

	$db->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, deleted_at INT);
CREATE TABLE markets (id INTEGER PRIMARY KEY, currency_code TEXT);
CREATE TABLE market_prices (market_id INT, product_id INT, price INT, PRIMARY KEY (market_id, product_id));
CREATE TABLE product_price_history (id INTEGER PRIMARY KEY, product_id INT, channel TEXT, price INT, currency TEXT, changed_at INT, source TEXT);
INSERT INTO products VALUES (1, NULL), (2, NULL), (3, 1700000000);
INSERT INTO markets VALUES (2, 'EUR'), (3, 'USD'), (5, 'JPY'), (6, 'KWD'), (8, '');");

	return $db;
}

function pg_test_market_price_shop_rows($db)
{
	$rows = array();
	$result = $db->query('SELECT channel, product_id, price, currency, source FROM product_price_history ORDER BY id');

	while ($row = $result->fetchArray(SQLITE3_NUM)) {
		$rows[] = implode(' ', $row);
	}

	return $rows;
}

// One row for each fixed price that has none, as the queue would write it.
function test_market_price_first_rows_at_the_upgrade()
{
	if (!class_exists('SQLite3')) {
		return;
	}

	$db = pg_test_market_price_shop();
	$db->exec("INSERT INTO market_prices VALUES (2, 1, 9500), (2, 2, 4000), (2, 3, 1200), (2, 77, 500), (3, 1, 9900), (3, 2, 0),
		(4, 1, 100), (5, 1, 890049), (5, 2, 890050), (6, 1, 1250), (8, 1, 8000);
INSERT INTO product_price_history VALUES (1, 1, 'web', 8000, 'GBP', 900, 'initial'), (2, 2, 'market:2', 4500, 'EUR', 900, 'initial'), (3, 2, 'market:2', 4000, 'EUR', 950, 'panel');");

	$before = time();
	$notes = pg_test_market_price_first_rows($db);

	$expected = array(
		'web 1 8000 GBP initial',
		'market:2 2 4500 EUR initial',
		'market:2 2 4000 EUR panel',
		'market:2 1 9500 EUR initial',
		'market:2 3 1200 EUR initial',
		'market:3 1 9900 USD initial',
		'market:5 1 890000 JPY initial',
		'market:5 2 890100 JPY initial',
		'market:6 1 1250 KWD initial',
		'market:8 1 8000 GBP initial',
	);

	pg_assert_same($expected, pg_test_market_price_shop_rows($db), 'none for a deleted market or product or a price of 0');
	pg_assert_true($db->querySingle('SELECT MIN(changed_at) FROM product_price_history WHERE id > 3') >= $before, 'the time of the upgrade');
	pg_assert_contains('ran product_price_history: 7 fixed price(s)', $notes[0]);

	// The queue rounds as the step's SQL does.
	pg_assert_same(890000, (int) pg_round_to_step(890049, pg_currency_minor_step('JPY')));
	pg_assert_same(890100, (int) pg_round_to_step(890050, pg_currency_minor_step('JPY')));

	$again = pg_test_market_price_first_rows($db);

	pg_assert_same($expected, pg_test_market_price_shop_rows($db), 'a rerun adds nothing');
	pg_assert_contains('skipped ', $again[0]);
}

function test_market_price_first_rows_without_a_market()
{
	if (!class_exists('SQLite3')) {
		return;
	}

	$db = pg_test_market_price_shop();
	$db->exec('DELETE FROM markets');

	pg_assert_same(1, count(pg_test_market_price_first_rows($db)));

	$db->exec('DROP TABLE market_prices');

	pg_assert_contains('no market_prices table', pg_test_market_price_first_rows($db)[0]);
	pg_assert_same(array(), pg_test_market_price_shop_rows($db));
}

// 12,000 fixed prices in two markets, the time spent in every pass: each pass
// writes a slice and says where it stands. A request cut after two passes is
// gone on with by the next one, and no price gets two rows.
function test_market_price_first_rows_pause_and_go_on()
{
	if (!class_exists('SQLite3')) {
		return;
	}

	$db = pg_test_market_price_shop();
	$db->exec("WITH RECURSIVE n(i) AS (SELECT 10 UNION ALL SELECT i + 1 FROM n WHERE i < 6009) INSERT INTO products SELECT i, NULL FROM n;
INSERT INTO market_prices SELECT markets.id, products.id, 1000 + products.id FROM markets, products WHERE markets.id IN (2, 3) AND products.id >= 10;");

	$notes = pg_test_market_price_first_rows($db, 31, 2);

	pg_assert_same(2, count($notes));
	pg_assert_contains('pause ', $notes[0]);
	pg_assert_contains('5009', $notes[0], 'the last product of the first slice');
	pg_assert_same(6000, $db->querySingle('SELECT COUNT(*) FROM product_price_history'), 'the first market is finished by the second pass');

	pg_test_market_price_first_rows($db, 31);

	pg_assert_same(12000, $db->querySingle('SELECT COUNT(*) FROM product_price_history'));
	pg_assert_same(12000, $db->querySingle('SELECT COUNT(DISTINCT channel || product_id) FROM product_price_history'));
}

// The upgrade on day 0 in a market in euro, pounds and dollars, 20% off from
// the day given: the thirty days before the offer are covered on day 30, not
// on day 29, when the current price stands there labelled as such.
function test_market_price_first_row_covers_after_thirty_days()
{
	foreach (array('EUR', 'GBP', 'USD') as $currency) {
		$reference = function ($day) use ($currency) {
			$from = 1767225600;
			$rows = pg_price_history_since_initial(array(
				array('id' => 1, 'changed_at' => $from, 'price' => 9500, 'currency' => $currency, 'source' => 'initial'),
				array('id' => 2, 'changed_at' => $from + $day * 86400, 'price' => 7600, 'currency' => $currency, 'source' => 'offer'),
			));

			return pg_price_history_reference($rows, 7600, 'lowest_30d', pg_price_history_reference_window_end($rows, $from + $day * 86400 + 60, 7600, $currency), null, $currency);
		};

		pg_assert_same(array('price' => 7600, 'kind' => 'current', 'days' => 30), $reference(29), $currency);
		pg_assert_same(array('price' => 9500, 'kind' => 'lowest', 'days' => 30), $reference(30), $currency);
	}
}

// Called once, after the steps that make its tables, and no schema change.
function test_market_price_first_rows_step_is_called()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$call = strpos($source, "\tupgrade_2026_11_0_market_price_history();");

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_market_price_history\(\);\s+\/\/ 11\.0\.\d+\r?$/m', $source));

	foreach (array('price_history', 'markets', 'market_prices') as $step) {
		pg_assert_true(strpos($source, "\tupgrade_2026_11_0_" . $step . '();') < $call, $step);
	}
}
