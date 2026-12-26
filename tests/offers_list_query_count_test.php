<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many queries the All Offers list costs: view_offers.php reads
 * the rules, conditions, results, products and shipping methods of its offers
 * together (_pg_offer_load_many(), edit_offer_f.php), so forty offers ask what
 * a few ask, and every offer comes out as the editor loads it alone
 * (_pg_offer_load()). The list's own lines are taken from the screen and run
 * in a PHP process of their own on a fake database layer that counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The lines of view_offers.php that turn its rows into the list's entries.
function offers_list_query_count_source()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_offers.php'));
	$from = strpos($source, '$products = _pg_offer_products();');
	$to = strpos($source, '// What an operator can change on the list');

	return (($from === false) || ($to === false)) ? '' : substr($source, $from, $to - $from);
}

// Runs the list with $count offers; the JSON the script prints, null when PHP
// cannot be started.
function offers_list_query_count_run($count)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgoffersq');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$count = ' . (int) $count . ';' . "\n"
		. <<<'PHP'
define('BASE_CURRENCY_SYMBOL', '$');
$GLOBALS['asked'] = array();

function e($value) { return addslashes((string) $value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}
	$out = $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $var) {
		$out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out);
	}
	return $out;
}
function pg_schema_has($table, $column = null) { return true; }
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }
function get_relative_time($request) { return 'then'; }

// Offer n uses rule 100 + n (offers 5 and 6 share one, the rule of 8 is
// gone) and the results 1000 + n (a product, a gift, a shipping discount in
// turn) and 2000 + n (an order discount). Products 1 to 9 exist.
function offer_row($id)
{
	return array('id' => $id, 'code' => 'O' . $id, 'description' => '', 'status' => 'enabled', 'require_code' => $id % 2,
		'start_date' => '2020-01-01', 'end_date' => '2099-12-31', 'only_apply_best_offer' => 0, 'scope' => 'order',
		'multiple_recipients' => 0, 'upsell' => 0, 'upsell_message' => '', 'upsell_trigger_subtotal' => 0,
		'upsell_trigger_quantity' => 0, 'upsell_action_button_label' => '', 'upsell_action_page_id' => 0,
		'offer_rule_id' => ($id == 6) ? 105 : 100 + $id, 'user' => 1, 'timestamp' => $id, 'last_modified_username' => 'a');
}

function action_row($id)
{
	$types = array('discount product', 'add product', 'discount shipping');
	return array('id' => $id, 'type' => ($id > 2000) ? 'discount order' : $types[$id % 3],
		'discount_order_amount' => 0, 'discount_order_percentage' => 10,
		'discount_product_product_id' => ($id % 12) + 1, 'discount_product_group_id' => 0, 'discount_product_target' => '',
		'discount_product_amount' => 0, 'discount_product_percentage' => 5,
		'add_product_product_id' => ($id % 11) + 1, 'add_product_quantity' => 1,
		'add_product_discount_amount' => 0, 'add_product_discount_percentage' => 100,
		'discount_shipping_percentage' => 50);
}

function fake_rows($sql)
{
	$GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql);
	$ids = array();
	if (preg_match("/ (?:IN \(([0-9', ]+)\)|= '([0-9]+)')/", $sql, $match)) {
		$ids = array_map('intval', explode(',', str_replace(array("'", ' '), '', $match[1] . ($match[2] ?? ''))));
		sort($ids);
	}
	$rows = array();
	if (strpos($sql, 'SELECT COUNT(*) FROM products') !== false) {
		return array(array('n' => ($ids[0] <= 9) ? 1 : 0));
	}
	if (strpos($sql, 'FROM offer_rules_products_xref') !== false) {
		foreach ($ids as $id) {
			foreach (array($id % 9 + 1, $id % 4 + 1) as $product_id) {
				$rows[] = array('offer_rule_id' => $id, 'product_id' => (string) $product_id);
			}
		}
	} elseif (strpos($sql, 'FROM offers_offer_actions_xref') !== false) {
		foreach (array(1000, 2000) as $base) {
			foreach ($ids as $id) {
				$rows[] = array('offer_id' => $id) + action_row($base + $id);
			}
		}
	} elseif (strpos($sql, 'FROM offer_actions_shipping_methods_xref') !== false) {
		foreach ($ids as $id) {
			$rows[] = array('offer_action_id' => $id, 'shipping_method_id' => (string) ($id % 3 + 1));
		}
	} elseif (strpos($sql, 'FROM offer_conditions') !== false) {
		foreach ($ids as $id) {
			$rows[] = array('offer_id' => $id, 'type' => 'usage limit', 'int_value' => $id, 'text_value' => '2');
			$rows[] = array('offer_id' => $id, 'type' => 'product group', 'int_value' => 2, 'text_value' => '3,77');
			$rows[] = array('offer_id' => $id, 'type' => 'tiers', 'int_value' => 0, 'text_value' => '100:5,200:' . (10 + $id % 5));
		}
	} elseif (strpos($sql, 'FROM offer_rules') !== false) {
		foreach ($ids as $id) {
			if ($id != 108) {
				$rows[] = array('id' => $id, 'required_subtotal' => $id * 10, 'required_quantity' => 2);
			}
		}
	} elseif (strpos($sql, 'FROM offers') !== false) {
		$rows = array_map('offer_row', $ids);
	} elseif (strpos($sql, 'FROM product_groups') !== false) {
		$rows[] = array('id' => 3, 'name' => 'Boxes', 'parent_id' => 0);
	} elseif (strpos($sql, 'FROM products') !== false) {
		for ($id = 1; $id <= 9; $id++) {
			$rows[] = array('id' => $id, 'name' => 'P' . $id, 'short_description' => 'Product ' . $id, 'enabled' => 1, 'recycled' => 0, 'price' => 100);
		}
	} elseif (strpos($sql, 'FROM shipping_methods') !== false) {
		for ($id = 1; $id <= 3; $id++) {
			$rows[] = array('id' => $id, 'name' => 'Way ' . $id, 'code' => 'W' . $id, 'status' => 'enabled');
		}
	}
	return $rows;
}

function db_items($sql) { return fake_rows($sql); }
function db_item($sql) { $rows = fake_rows($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = fake_rows($sql); return $rows ? reset($rows[0]) : null; }
function db_values($sql)
{
	preg_match('/SELECT (?:DISTINCT )?(\w+)/', $sql, $match);
	return array_column(fake_rows($sql), $match[1]);
}
function db($sql) { return true; }

define('PG_CONTENT_LOADED', true);
require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php';
require PG_FUNCTIONS_DIR . '/edit_offer_f.php';
require PG_FUNCTIONS_DIR . '/includes/fn/offer_list_edit.php';

$rows = array_map('offer_row', range(1, $count));

PHP
		. offers_list_query_count_source()
		. <<<'PHP'

$list = $offers;
$list_asked = $GLOBALS['asked'];
$alone = array();
foreach ($rows as $row) {
	$alone[] = pg_offer_list_entry($row, $products, $shipping_methods);
}
$states = array();
foreach ($rows as $row) {
	$states[$row['id']] = _pg_offer_load($row['id']);
}
echo json_encode(array(
	'asked'     => $list_asked,
	'entries'   => count($list),
	'same'      => ($list === $alone),
	'states'    => function_exists('_pg_offer_load_many') && (_pg_offer_load_many($rows) === $states),
	'none'      => function_exists('_pg_offer_load_many') && (_pg_offer_load_many(array()) === array()),
	'sentences' => array_values(_pg_offer_sentences(range(1, $count))) === array_column($alone, 'sentence'),
	'incomplete' => array_column($list, 'incomplete', 'id')));
PHP;

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	return is_array($answer) ? $answer : array('error' => implode("\n", $out));
}

function test_offers_list_reads_its_offers_together()
{
	pg_assert_true(offers_list_query_count_source() !== '', 'the list\'s lines are found in view_offers.php');

	$one = offers_list_query_count_run(1);
	$few = offers_list_query_count_run(3);
	$many = offers_list_query_count_run(40);

	if (($one === null) || ($few === null) || ($many === null)) {
		return;
	}

	foreach (array($one, $few, $many) as $run) {
		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : 'ran');
	}

	pg_assert_same(40, $many['entries'], 'every offer is drawn');
	pg_assert_same(count($few['asked']), count($many['asked']), 'forty offers ask what three ask');
	pg_assert_true(count($many['asked']) - count($one['asked']) <= 1, 'one offer saves only the shipping methods\' read');
	pg_assert_same(count($many['asked']), count(array_unique($many['asked'])), 'nothing is read twice');
}

function test_offers_list_shows_what_the_editor_loads()
{
	$run = offers_list_query_count_run(40);

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : 'ran');
	pg_assert_true($run['same'], 'an entry is the same read together and alone');
	pg_assert_true($run['states'], 'a state is the same read together and alone');
	pg_assert_true($run['none'], 'no offers, no states');
	pg_assert_true($run['sentences'], 'the dashboard\'s sentences are the list\'s');
	pg_assert_same(true, $run['incomplete'][21], 'a product that is gone still marks the offer incomplete');
}
