<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the reads an order page asks for each line (the zones of the address
 * and of the products, the tax rate, the product forms) over a mixed cart in
 * an in-memory SQLite database, once as a page draws (pg_db_keeping()) and
 * once with nothing kept, and prints the answers and the statements of both
 * as JSON. A second argument takes the place of PG_DB_KEPT_MAX. The functions are the product's own, read from its files; only
 * mysqli_*() is replaced. A process of its own, because the test runner has
 * the real db_*().
 *
 * Not a test file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

if (isset($argv[2])) {
	define('PG_DB_KEPT_MAX', (int) $argv[2]);
} elseif (preg_match("/^define\('PG_DB_KEPT_MAX', (\d+)\);/m", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php'), $found)) {
	define('PG_DB_KEPT_MAX', (int) $found[1]);
}

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function kept_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));

	if (strpos($sql, '_LOCK(') !== false) {
		$sql = 'SELECT 1';
	}

	$statement = $pdo->query($sql);

	return $statement->columnCount() ? new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $statement->fetchAll(PDO::FETCH_ASSOC))) : true;
}

function kept_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function kept_row($rows)
{
	$row = kept_assoc($rows);

	return is_array($row) ? array_values($row) : $row;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function pg_schema_has($table, $column = null) { return true; }
function pg_product_pair_name($name, $description) { return $name; }
function _pg_cart_item_form_blocks() { return func_get_args(); }

// The functions $names of a file, from its own text.
function kept_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		$code .= $found[0] . "\n";
	}

	eval(str_replace(array('mysqli_query(', 'mysqli_fetch_assoc(', 'mysqli_fetch_row('), array('kept_query(', 'kept_assoc(', 'kept_row('), $code));
}

kept_load('includes/fn/core.php', array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_is_keeping', 'pg_db_keeping', 'pg_db_not_keeping',
	'pg_db_keepable', 'pg_db_written_words', 'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_q_rows', 'db_value', 'db_values', 'db_item', 'db_items'));
kept_load('includes/fn/forms.php', array('pg_zone_address_zones', 'pg_zone_address_zone_ids', 'get_tax_rate_for_address'));
kept_load('includes/fn/ecommerce.php', array('pg_product_shipping_zones_sql', 'pg_product_shipping_zone_ids', 'pg_product_shipping_zones_keep', 'get_valid_zones',
	'get_valid_zones_for_destination', 'validate_product_for_destination', 'pg_order_item_active_sql', 'pg_shipping_zones_shared'));
kept_load('includes/fn/widgets_catalog.php', array('_pg_cart_item_form_sql', '_pg_cart_item_form_choice_ids', '_pg_cart_item_forms_keep', '_pg_cart_item_form'));
kept_load('includes/fn/shipping_forced_methods.php', array('pg_shipping_refused_names'));

foreach (array(
	'CREATE TABLE countries (id INTEGER, code)',
	"INSERT INTO countries VALUES (1, 'US'), (2, 'DE')",
	'CREATE TABLE states (id INTEGER, code, name, country_id INTEGER)',
	"INSERT INTO states VALUES (10, 'TX', 'Texas', 1), (20, 'BY', 'Bavaria', 2)",
	'CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)',
	'INSERT INTO zones_countries_xref VALUES (1, 1), (3, 2)',
	'CREATE TABLE zones_states_xref (zone_id INTEGER, state_id INTEGER)',
	'CREATE TABLE tax_zones (id INTEGER, tax_rate)',
	"INSERT INTO tax_zones VALUES (1, '8.250'), (2, '19.000')",
	'CREATE TABLE tax_zones_countries_xref (tax_zone_id INTEGER, country_id INTEGER)',
	'INSERT INTO tax_zones_countries_xref VALUES (1, 1), (2, 2)',
	'CREATE TABLE tax_zones_states_xref (tax_zone_id INTEGER, state_id INTEGER)',
	'INSERT INTO tax_zones_states_xref VALUES (1, 10)',
	'CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)',
	'CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, saved_for_later INTEGER DEFAULT 0)',
	'CREATE TABLE form_fields (id INTEGER, product_id INTEGER, form_type, label, type, required, default_value, "rows", "cols", size, maxlength, multiple, information, wysiwyg, contact_field, rules, sort_order INTEGER)',
	'CREATE TABLE form_field_options (id INTEGER, form_field_id INTEGER, label, value, sort_order INTEGER)',
	'CREATE TABLE form_data (id INTEGER, order_item_id INTEGER, form_field_id INTEGER, data, type, quantity_number INTEGER, file_id INTEGER DEFAULT 0)',
	'CREATE TABLE files (id INTEGER, size INTEGER)',
) as $sql) {
	$pdo->exec($sql);
}

// Two recipients in two countries; every third product goes to no German
// zone; every second line has a product form with a text box and a pick list.
$lines = array();

for ($i = 1; $i <= (int) $argv[1]; $i++) {
	$to = ($i % 2) ? 1 : 2;
	$form = ($i % 4 < 2) ? 1 : 0;
	$pdo->exec("INSERT INTO order_items VALUES ($i, 7, $to, " . (100 + $i) . ', 0)');
	$pdo->exec('INSERT INTO products_zones_xref VALUES (' . (100 + $i) . ', 1)' . (($i % 3) ? ', (' . (100 + $i) . ', 3)' : ''));

	if ($form) {
		$pdo->exec('INSERT INTO form_fields VALUES (' . (2 * $i) . ', ' . (100 + $i) . ", 'product', 'Name $i', 'text box', 1, '', 0, 0, 0, 0, 0, '', 0, '', '', 2), ("
			. (2 * $i + 1) . ', ' . (100 + $i) . ", 'product', 'Size $i', 'pick list', 0, '', 0, 0, 0, 0, 0, '', 0, '', '', 1)");
		$pdo->exec("INSERT INTO form_field_options VALUES (" . (3 * $i) . ', ' . (2 * $i + 1) . ", 'Large', 'L$i', 2), (" . (3 * $i + 1) . ', ' . (2 * $i + 1) . ", 'Small', 'S$i', 1)");
		$pdo->exec('INSERT INTO form_data VALUES (' . (2 * $i) . ", $i, " . (2 * $i) . ", 'Ada $i', 'standard', 2, 0), (" . (2 * $i + 1) . ", $i, " . (2 * $i) . ", 'Bert $i', 'standard', 1, 0)");
	}

	$lines[] = array('item_id' => $i, 'product_id' => 100 + $i, 'name' => 'P' . $i, 'short_description' => '', 'form' => $form, 'to' => $to);
}

$_SESSION['ecommerce']['order_id'] = 7;

$draw = function () use ($lines) {
	$page = array();
	_pg_cart_item_forms_keep($lines);

	foreach (array(1 => array('US', 'TX'), 2 => array('DE', 'BY')) as $to => $place) {
		$own = array_filter($lines, function ($line) use ($to) { return $line['to'] === $to; });
		$page[] = pg_shipping_refused_names($own, $place[0], $place[1]);
		$page[] = get_valid_zones($to, $place[0], $place[1]);
		$page[] = get_tax_rate_for_address($place[0], $place[1]);
	}

	foreach ($lines as $line) {
		$page[] = $line['form'] ? _pg_cart_item_form($line['item_id'], $line['product_id'], 2, $line['name'], 'One Form per Quantity') : null;
	}

	return $page;
};

$answer = array('plain' => $draw(), 'plain_ran' => $ran);
$ran = array();
$answer['kept'] = pg_db_keeping(function () use ($draw, &$answer) {
	$page = $draw();
	$answer['held'] = count(pg_db_kept()['answers']);

	return $page;
});
$answer['kept_ran'] = $ran;
$answer['left'] = count(pg_db_kept()['answers']);

// A save between two draws of one request, through each door that writes.
$answer['saved'] = pg_db_keeping(function () use ($draw) {
	$seen = array($draw() === $draw());
	$seen[] = get_tax_rate_for_address('US', 'TX');
	db_q('UPDATE tax_zones SET tax_rate = ? WHERE id = ?', array('9.000', 1));
	$seen[] = get_tax_rate_for_address('US', 'TX');
	pg_db_run("UPDATE form_data SET data = 'Changed' WHERE order_item_id = 1");
	$form = _pg_cart_item_form(1, 101, 2, 'P1', 'One Form per Quantity');
	$seen[] = $form[2][0]['data'];
	$seen[] = db_value('SELECT COUNT(*) FROM order_items WHERE order_id = 7');
	pg_db_run('DELETE FROM order_items WHERE id = 1');
	$seen[] = db_value('SELECT COUNT(*) FROM order_items WHERE order_id = 7');

	return $seen;
});

// Another request writes past the helpers, twice while the work runs.
$pdo->exec('CREATE TABLE stock (units INTEGER)');
$pdo->exec('INSERT INTO stock VALUES (5)');
$answer['written'] = pg_db_keeping(function () use ($pdo) {
	$ask = function () { return db_value('SELECT units FROM stock'); };
	$seen = array($ask());
	$seen = array_merge($seen, pg_db_not_keeping(function () use ($pdo, $ask) {
		$pdo->exec('UPDATE stock SET units = 3');
		$inside = array($ask());
		$pdo->exec('UPDATE stock SET units = 1');
		$inside[] = $ask();

		return $inside;
	}));
	$seen[] = $ask();

	return $seen;
});

echo json_encode($answer);
