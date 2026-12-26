<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line price finer than a hundredth over the API and in a
 * proposed quote: both fields read and given, a document read and sent back
 * with unit_price alone, how a line that comes back is matched to the
 * document's, and the refusals.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(__DIR__ . '/helpers/php_run.php');

foreach (array('line_price_sent', 'on_behalf', 'invoice_manual', 'quote_templates', 'webhook_payloads') as $erp_api_fine_price_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_api_fine_price_file . '.php');
}

// 8,430 words at 0.085: 716.55, and 859.86 with 20% tax.
function erp_api_fine_price_words($more = array())
{
	return $more + array('product_id' => 0, 'description' => 'Translation', 'quantity' => 8430, 'unit_code' => 'C62', 'unit_price' => 9, 'unit_price_fine' => 85000, 'tax_rate' => 20, 'source_line' => '');
}

// Lines through erp_api_lines_in() in a process of its own, where a refusal
// ends the call: the exact prices, or the refusal with its field.
function erp_api_fine_price_in($raw, $stored, $key_field = '', $column = true)
{
	return pg_test_php_run('$ask = ' . var_export(array($raw, $stored, $key_field, $column), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('PG_API_ENTRY', true);
define('BASE_CURRENCY_CODE', 'EUR');
define('ERP_MANUAL_MAX_LINES', 200);
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}', '{var:3}', '{var:4}', '{var:5}'), array_pad(array_map('strval', (array) $text['vars']), 5, ''), $text['string']) : $text; }
function pg_schema_has($table, $column = '') { return $GLOBALS['ask'][3]; }
function api_fail($status, $code, $message, $field = null) { echo json_encode(array($status, $field, $message)); exit; }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
foreach (array('fn/order_currency', 'fn/ecommerce', 'erp/money', 'erp/source_line', 'erp/on_behalf', 'erp/invoice_manual', 'erp/api_documents') as $file) {
	require_once($pg_dir . '/includes/' . $file . '.php');
}
$lines = erp_api_lines_in($ask[0], 1, $ask[2], 'sales', $ask[1]);
$prices = array();
foreach ($lines as $line) {
	$prices[] = erp_price_exact($line, 'unit_price');
}
echo json_encode($prices);
PHP
	);
}

// A line as the API gives it, with unit_price alone, as a client written
// before unit_price_exact sends it back.
function erp_api_fine_price_back($line, $more = array())
{
	return $more + array('product_id' => $line['product_id'], 'description' => $line['description'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'tax_rate' => $line['tax_rate']);
}

// The stored lines sent back with the given changes, a null for one left out.
function erp_api_fine_price_kept($sent, $stored)
{
	foreach ($sent as $index => $line) {
		$sent[$index] = $line + array('price_alone' => !array_key_exists('unit_price_fine', $line), 'source_line' => '', 'product_id' => 0);
	}

	$kept = erp_line_prices_keep($sent, $stored);

	return ($kept['unclear'] >= 0) ? ('unclear ' . $kept['unclear']) : array_map(function ($line) {
		pg_assert_false(array_key_exists('price_alone', $line));

		return erp_price_exact($line, 'unit_price');
	}, $kept['lines']);
}

// What the presenters of the three documents and of a template give.
function test_erp_api_fine_price_every_document_gives_both_fields()
{
	$row = erp_api_fine_price_words(array('id' => 1, 'line_no' => 1, 'unit_price' => '9', 'unit_price_fine' => '85000', 'discount_rate' => 0, 'discount_amount' => 0, 'tax_total' => 14331,
		'vat_exemption_code' => '', 'withholding_rate' => 0, 'withholding_code' => '', 'line_total' => 71655, 'returned_qty' => 0));
	$template = array('id' => 1, 'name' => 'x', 'scope' => 'site', 'form_data' => erp_quote_template_encode(array(erp_api_fine_price_words()), 'EUR'));

	foreach (array(erp_api_invoice_line_present($row), erp_api_quote_line_present($row, 1, ''), erp_api_purchase_order_line_present($row, 1, array(), ''), erp_api_quote_template_present($template, 1)['lines'][0]) as $line) {
		pg_assert_same(array(9, '0.085'), array($line['unit_price'], $line['unit_price_exact']));
	}

	// Whole hundredths, and a row read before the column was added.
	unset($row['unit_price_fine']);
	pg_assert_same('19.99', erp_api_invoice_line_present(array('unit_price' => '1999') + $row)['unit_price_exact']);
	pg_assert_same('1250', erp_api_quote_line_present(array('unit_price' => 125000), 1, '')['unit_price_exact']);
}

function erp_api_fine_price_round_trip($present, $key_field)
{
	$stored = erp_manual_lines_build(array(erp_api_fine_price_words(array('source_line' => 'ab12cd34'))));
	$line = $present($stored['lines'][0]);

	// The whole answer, unit_price alone, and unit_price_exact alone.
	foreach (array(array(), array('unit_price_exact'), array('unit_price')) as $without) {
		$back = array_diff_key(erp_api_fine_price_back($line, array('unit_price_exact' => $line['unit_price_exact'])), array_flip($without));
		$back += ($key_field === '') ? array() : array($key_field => 'ab12cd34');
		$prices = erp_api_fine_price_in(array($back), $stored['lines'], $key_field);

		if ($prices === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('0.085'), $prices);
		pg_assert_same(85986, erp_manual_lines_build(array(erp_line_price_keys($prices[0]) + erp_api_fine_price_words()))['totals']['grand_total']);
	}
}

function test_erp_api_fine_price_invoice_read_and_sent_back_changes_nothing()
{
	erp_api_fine_price_round_trip(function ($line) {
		return erp_api_invoice_line_present($line + array('id' => 1, 'line_no' => 1, 'vat_exemption_code' => '', 'returned_qty' => 0));
	}, 'purchase_order_line');
}

function test_erp_api_fine_price_quote_read_and_sent_back_changes_nothing()
{
	erp_api_fine_price_round_trip(function ($line) {
		return erp_api_quote_line_present($line, 1, '');
	}, '');
}

function test_erp_api_fine_price_purchase_document_read_and_sent_back_changes_nothing()
{
	erp_api_fine_price_round_trip(function ($line) {
		return erp_api_purchase_order_line_present($line, 1, array(), '');
	}, 'key');
}

function test_erp_api_fine_price_what_a_write_means()
{
	$stored = array(erp_api_fine_price_words());
	$price = function ($fields, $column = true) use ($stored) {
		$line = array_diff_key(erp_api_fine_price_back($stored[0]), array('unit_price' => 1));
		return erp_api_fine_price_in(array($fields + $line), $stored, '', $column);
	};

	if ($price(array('unit_price' => 9)) === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('0.085'), $price(array('unit_price' => 9)), '9 on 0.085 keeps it');
	pg_assert_same(array('0.1'), $price(array('unit_price' => 10)), '10 is a new price');
	pg_assert_same(array('0.09'), $price(array('unit_price_exact' => '0.09')), 'exactly 0.09 is asked for by name');
	pg_assert_same(array('0.09'), $price(array('unit_price' => 9, 'unit_price_exact' => '0.09')));
	pg_assert_same(array('0.0925'), $price(array('unit_price' => 9, 'unit_price_exact' => 0.0925)), 'a JSON number');
	pg_assert_same(array('1.085'), $price(array('unit_price_exact' => '1.0850')), 'never 1085');

	foreach (array(
		array(array('unit_price' => 10, 'unit_price_exact' => '0.085'), 'unit_price_exact', '0.085 is 9 there, not 10'),
		array(array('unit_price_exact' => '0.08512'), 'unit_price_exact', 'more than 4 decimals'),
		array(array('unit_price_exact' => '0,085'), 'unit_price_exact', 'written with a point'),
		array(array('unit_price_exact' => true), 'unit_price_exact', 'written with a point'),
		array(array('unit_price_exact' => array('0.085')), 'unit_price_exact', 'written with a point'),
		array(array('unit_price' => 0.085), 'unit_price', 'whole number'),
		array(array('unit_price' => '1e3'), 'unit_price', 'whole number'),
		array(array('unit_price' => null), 'unit_price', 'required'),
	) as $case) {
		$refused = $price($case[0]);
		pg_assert_same(array(422, 'lines[0].' . $case[1]), array_slice($refused, 0, 2));
		pg_assert_contains($case[2], $refused[2]);
	}

	// Before the site's update added the column the finer price would be lost.
	pg_assert_same(503, $price(array('unit_price_exact' => '0.0925'), false)[0]);
	pg_assert_same(array('0.09'), $price(array('unit_price_exact' => '0.09'), false));
}

function test_erp_api_fine_price_lines_moved_added_and_taken_out()
{
	$words = erp_api_fine_price_words();
	$proof = erp_api_fine_price_words(array('description' => 'Proofreading', 'quantity' => 100, 'unit_price_fine' => 92500));
	$print = erp_api_fine_price_words(array('description' => 'Print', 'quantity' => 1, 'unit_price' => 500, 'unit_price_fine' => 0));
	$stored = array($words, $proof, $print);
	$back = function ($line, $more = array()) {
		return erp_api_fine_price_back($line, $more);
	};

	pg_assert_same(array('0.085', '0.0925', '5'), erp_api_fine_price_kept(array_map($back, $stored), $stored));
	pg_assert_same(array('5', '0.0925', '0.085'), erp_api_fine_price_kept(array($back($print), $back($proof), $back($words)), $stored), 'moved');
	pg_assert_same(array('0.0925'), erp_api_fine_price_kept(array($back($proof)), $stored), 'the first taken out');
	pg_assert_same(array('0.09', '0.085', '0.0925', '5'), erp_api_fine_price_kept(array($back($words, array('description' => 'Layout')), $back($words), $back($proof), $back($print)), $stored), 'a new line at 0.09 in front');
	pg_assert_same(array('0.085'), erp_api_fine_price_kept(array($back($words, array('quantity' => 9000))), $stored), 'another quantity');
	pg_assert_same(array('0.085', '0.085'), erp_api_fine_price_kept(array($back($words, array('quantity' => 5000)), $back($words, array('quantity' => 3430))), $stored), 'one line split in two');
	pg_assert_same(array('0.085', '0.0925'), erp_api_fine_price_kept(array($back($words, array('description' => 'Translation, German')), $back($proof)), $stored), 'its words changed in its place');
	pg_assert_same(array('0.0925', '0.09'), erp_api_fine_price_kept(array($back($proof), $back($words, array('description' => 'Translation, German'))), array_slice($stored, 0, 2)), 'words and place both changed: a new line');
	pg_assert_same(array('0.12'), erp_api_fine_price_kept(array($back($words, array('unit_price' => 12))), $stored));

	// A product is known by itself when its words changed, wherever it stands.
	$product = array('product_id' => 7);
	pg_assert_same(array('5', '0.085'), erp_api_fine_price_kept(array($back($print), $back($words, $product + array('description' => 'Other words'))), array($product + $words, $print)));
	pg_assert_same(array('0.085', '0.09'), erp_api_fine_price_kept(array($back($words, $product), $back($words, $product + array('description' => 'Other words'))), array($product + $words)), 'the product\'s line is taken: a new one');
	pg_assert_same(array('0.09'), erp_api_fine_price_kept(array($back($words, array('product_id' => 8))), array($product + $words)), 'another product');
}

// Lines alike whose exact prices differ and round to the same hundredth.
function test_erp_api_fine_price_lines_alike()
{
	$first = erp_api_fine_price_words(array('quantity' => '100.0000'));
	$second = erp_api_fine_price_words(array('quantity' => '200.0000', 'unit_price_fine' => 92500));
	$stored = array($first, $second);
	$back = function ($quantity, $more = array()) use ($first) {
		return erp_api_fine_price_back($first, $more + array('quantity' => $quantity));
	};

	pg_assert_same(array('0.0925', '0.085'), erp_api_fine_price_kept(array($back(200), $back(100)), $stored), 'the quantity tells');
	pg_assert_same(array('0.0925'), erp_api_fine_price_kept(array($back(200.0)), $stored));
	pg_assert_same(array('0.0925', '0.085'), erp_api_fine_price_kept(array($back(200), $back(150)), $stored), 'the one that is left');
	pg_assert_same(array('0.085', '0.0925'), erp_api_fine_price_kept(array($back(110), $back(220)), $stored), 'the order tells');
	pg_assert_same('unclear 0', erp_api_fine_price_kept(array($back(300)), $stored), 'nothing tells');
	pg_assert_same('unclear 2', erp_api_fine_price_kept(array($back(100), $back(200), $back(300)), $stored));
	pg_assert_same(array('0.085', '0.0925'), erp_api_fine_price_kept(array($back(300), erp_api_fine_price_words(array('quantity' => 300, 'unit_price_fine' => 92500))), $stored), 'the other one says its price');

	// The same quantity too: a whole document sent back changes nothing.
	$twins = array($first, array('quantity' => 100) + $second);
	pg_assert_same(array('0.085', '0.0925'), erp_api_fine_price_kept(array($back(100), $back(100)), $twins));
	pg_assert_same('unclear 0', erp_api_fine_price_kept(array($back(100)), $twins));

	// Three alike with a whole price among them.
	$three = array($first, array('unit_price_fine' => 0, 'quantity' => 5) + $first, $second);
	pg_assert_same(array('0.09', '0.0925', '0.085'), erp_api_fine_price_kept(array($back(5), $back(200), $back(100)), $three));

	$refused = erp_api_fine_price_in(array($back(300)), $stored);
	pg_assert_true(($refused === null) || (array_slice($refused, 0, 2) === array(422, 'lines[0].unit_price')));
}

// A purchase order line's key is asked before the words.
function test_erp_api_fine_price_lines_with_a_key()
{
	$first = erp_api_fine_price_words(array('source_line' => 'aaaa1111'));
	$second = erp_api_fine_price_words(array('source_line' => 'bbbb2222r', 'unit_price_fine' => 92500));
	$back = function ($key, $more = array()) use ($first) {
		return erp_api_fine_price_back($first, $more) + array('source_line' => $key);
	};

	pg_assert_same(array('0.0925', '0.085'), erp_api_fine_price_kept(array($back('BBBB2222', array('description' => 'Other')), $back('aaaa1111')), array($first, $second)));
	pg_assert_same(array('0.1'), erp_api_fine_price_kept(array($back('aaaa1111', array('unit_price' => 10))), array($first, $second)));
}

// A template written over keeps its lines' exact prices; one that is new, or
// says so, does not.
function test_erp_api_fine_price_template_lines()
{
	$read = function ($line) {
		return erp_quote_template_lines_from_api(array(array('description' => ' '), $line + array('description' => 'Translation', 'quantity' => 8430)));
	};
	$kept = function ($line, $stored) use ($read) {
		$lines = $read($line)['lines'];
		return erp_price_exact(erp_line_prices_keep($lines, $stored)['lines'][0], 'unit_price');
	};
	$stored = array(erp_api_fine_price_words());

	pg_assert_same('0.085', $kept(array('unit_price' => 9), $stored));
	pg_assert_same('0.09', $kept(array('unit_price' => 9), array()));
	pg_assert_same('0.09', $kept(array('unit_price_exact' => '0.09'), $stored));
	pg_assert_same('0.0925', $kept(array('unit_price_exact' => '0.0925'), array()));
	pg_assert_same('0', $kept(array(), array()), 'a template may leave the price out');
	pg_assert_same('lines[1].unit_price_exact', $read(array('unit_price' => 10, 'unit_price_exact' => '0.085'))['field']);

	pg_assert_contains('erp_line_prices_keep($read[\'lines\'], erp_quote_template_lines(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_quote_templates.php'));
}

// Every route that takes lines names both fields and the rule, and the MCP
// tool with it; how a line is matched stands in the document.
function test_erp_api_fine_price_schema_says_the_rule()
{
	$seen = 0;

	foreach (erp_api_routes() as $route) {
		foreach ($route['params'] ?? array() as $param) {
			if (!isset($param['of']['unit_price'])) {
				continue;
			}

			$seen++;
			pg_assert_same('string', $param['of']['unit_price_exact'], $route['id']);
			pg_assert_contains('unit_price_exact', $param['description']);
			pg_assert_contains('unit_price_exact', $route['details']);

			if ($route['id'] !== 'erp.quote_templates.save') {
				pg_assert_contains('unit_price alone, equal to the one the line already gives, keeps the line\'s exact price; any other value is a new price.', $param['description']);
			}

			if (strpos($route['id'], '.update') !== false) {
				pg_assert_contains('wherever it stands in the list', $route['details']);
			}
		}
	}

	pg_assert_same(7, $seen);

	foreach (array(erp_api_invoice_schema(), erp_api_quote_schema(), erp_api_purchase_order_schema(), erp_api_quote_template_schema()) as $schema) {
		pg_assert_same('string', $schema['lines'][0]['unit_price_exact']);
	}
}

// No event carries a document's lines, so none gives a line's price: a
// receiver reads the document. One that comes to carry a price gives both.
function test_erp_api_fine_price_webhooks()
{
	foreach (erp_webhook_event_payloads() as $event => $payload) {
		$names = json_encode($payload);
		pg_assert_same(strpos($names, '"unit_price"') !== false, strpos($names, '"unit_price_exact"') !== false, $event);
	}
}

// The quote an assistant proposes: read, shown on the card and written.
function test_erp_api_fine_price_proposed_quote()
{
	$typed = array('description' => 'Translation', 'quantity' => 8430, 'tax_rate' => 20);
	$read = function ($price) use ($typed) {
		return ws_change_erp_lines(array($price + $typed), array(100, 255));
	};

	$lines = $read(array('unit_price_exact' => '0.0850'));
	pg_assert_same(array(9, '0.085'), array($lines[0]['unit_price'], $lines[0]['unit_price_exact']));
	pg_assert_same($lines, $read(array('unit_price' => 9, 'unit_price_exact' => '0.085')));
	pg_assert_same('0.09', $read(array('unit_price' => 9))[0]['unit_price_exact'], 'a new quote has no line to keep a price of');

	pg_assert_contains('lines[0].unit_price_exact', $read(array('unit_price' => 10, 'unit_price_exact' => '0.085')));
	pg_assert_contains('lines[0].unit_price_exact', $read(array('unit_price_exact' => '0.08512')));
	pg_assert_contains('lines[0].unit_price_exact', $read(array('unit_price_exact' => '-0.001')));

	// The card writes what the editor's box holds.
	pg_assert_contains(erp_price_text('0.085', ''), ws_change_erp_line_text($lines[0]));
	pg_assert_contains(erp_price_text('0.09', ''), ws_change_erp_line_text(array('unit_price' => 9) + $typed), 'proposed before the field');

	$stored = erp_manual_lines_build(array(erp_line_price_keys($lines[0]['unit_price_exact']) + erp_api_fine_price_words()))['lines'];
	pg_assert_same('0.085', ws_change_erp_lines_from_built($stored)[0]['unit_price_exact']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	pg_assert_contains('+ erp_line_price_keys((string) ($line[\'unit_price_exact\']', $source);
}
