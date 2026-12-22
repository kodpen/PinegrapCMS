<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP line editor when the account of a sales invoice or quote changes:
 * a line's price and discount the system wrote when its product was picked,
 * and not edited since, are written again with the new account's terms
 * (repricePlan() and pickFigures() in assets/js/erp_invoice_editor.js, run
 * here under Node). The note under the lines counts the lines repriced and,
 * among the others, those whose figures differ from the new terms. The
 * products are read again through get_erp_products.php?ids=
 * (erp_product_ids_in()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');

function erp_account_reprice_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
}

function erp_account_reprice_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', erp_account_reprice_test_source(), $match) ? $match[0] : '';
}

// Runs a JavaScript expression over the two pure functions under Node; null without Node.
function erp_account_reprice_test_run($expression)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerp');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, erp_account_reprice_test_function('pickFigures') . erp_account_reprice_test_function('repricePlan') . "\n"
		. 'console.log(JSON.stringify(' . $expression . '));' . "\n");

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_erp_account_reprice_functions_exist()
{
	pg_assert_true(erp_account_reprice_test_function('pickFigures') !== '', 'the editor script has pickFigures()');
	pg_assert_true(erp_account_reprice_test_function('repricePlan') !== '', 'the editor script has repricePlan()');
}

function test_erp_account_reprice_pick_figures()
{
	$result = erp_account_reprice_test_run('['
		// No terms, a campaign: the list price and the campaign.
		. 'pickFigures({price: 59900, account_terms: null, offer: {id: 4, rate: 10}}, true),'
		// The account's own price stands in for the campaign.
		. 'pickFigures({price: 59900, account_terms: {price: 45000, discount_rate: 0}, offer: {id: 4, rate: 10}}, true),'
		// A discount: the list price, the discount, no campaign.
		. 'pickFigures({price: 59900, account_terms: {price: 0, discount_rate: 12.5}, offer: {id: 4, rate: 10}}, true),'
		// Another currency: the box is left empty, the discount still applies.
		. 'pickFigures({price: 59900, account_terms: {price: 0, discount_rate: 12.5}, offer: null}, false)'
		. ']');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('price' => 59900, 'discount' => 0, 'offer' => 10),
		array('price' => 45000, 'discount' => 0, 'offer' => 0),
		array('price' => 59900, 'discount' => 12.5, 'offer' => 0),
		array('price' => null, 'discount' => 12.5, 'offer' => 0),
	), $result);
}

function test_erp_account_reprice_plan_rewrites_only_the_system_parts()
{
	$result = erp_account_reprice_test_run('repricePlan(['
		// Picked for the old account (own price 450.00), untouched: repriced to the new list price.
		. '{price: true, discount: true, unitPrice: 45000, discountRate: 0, offerRate: 0, figures: {price: 59900, discount: 0, offer: 0}},'
		// Price typed by hand, the discount still the system\'s: only the discount part.
		. '{price: false, discount: true, unitPrice: 40000, discountRate: 12.5, offerRate: 0, figures: {price: 59900, discount: 5, offer: 0}},'
		// From a saved document: no part is the system\'s; its price differs from the new terms.
		. '{price: false, discount: false, unitPrice: 45000, discountRate: 0, offerRate: 0, figures: {price: 59900, discount: 0, offer: 0}},'
		// From a saved document, already what the new terms write: not counted.
		. '{price: false, discount: false, unitPrice: 59900, discountRate: 0, offerRate: 0, figures: {price: 59900, discount: 0, offer: 0}},'
		// System parts that the new terms leave as they are: rewritten, not counted.
		. '{price: true, discount: true, unitPrice: 59900, discountRate: 0, offerRate: 0, figures: {price: 59900, discount: 0, offer: 0}},'
		// No product on the line.
		. '{price: true, discount: true, unitPrice: 1000, discountRate: 0, offerRate: 0, figures: null}'
		. '])');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('price' => true, 'discount' => true),
		array('price' => false, 'discount' => true),
		array('price' => false, 'discount' => false),
		array('price' => false, 'discount' => false),
		array('price' => true, 'discount' => true),
		array('price' => false, 'discount' => false),
	), $result['lines'], 'the parts written on each line');
	pg_assert_same(2, $result['repriced'], 'lines whose figures change');
	pg_assert_same(1, $result['differing'], 'lines kept with figures other than the new terms');
}

function test_erp_account_reprice_plan_another_currency_compares_the_discount_only()
{
	$result = erp_account_reprice_test_run('repricePlan(['
		// A price typed in USD: not compared with the main-currency price.
		. '{price: false, discount: false, unitPrice: 1500, discountRate: 0, offerRate: 0, figures: {price: null, discount: 0, offer: 0}},'
		// The old account\'s discount kept by hand: counted.
		. '{price: false, discount: false, unitPrice: 1500, discountRate: 12.5, offerRate: 0, figures: {price: null, discount: 0, offer: 0}},'
		// The system left the box empty and the new terms leave it empty too.
		. '{price: true, discount: true, unitPrice: null, discountRate: 12.5, offerRate: 0, figures: {price: null, discount: 7, offer: 0}}'
		. '])');

	if ($result === null) {
		return;
	}

	pg_assert_same(1, $result['repriced'], 'the system discount follows the new account');
	pg_assert_same(1, $result['differing'], 'only the kept discount is counted');
}

function test_erp_account_reprice_ids_in()
{
	pg_assert_same(array(3, 5, 9), erp_product_ids_in('3,5,x,3,-2,0,9', 200));
	pg_assert_same(array(1, 2), erp_product_ids_in('1,2,3', 2), 'capped');
	pg_assert_same(array(), erp_product_ids_in(array('1'), 200), 'one string only');
	pg_assert_same(array(), erp_product_ids_in('', 200));
}

function test_erp_account_reprice_wired()
{
	$source = erp_account_reprice_test_source();
	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_erp_products.php');
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

	pg_assert_contains("accountSelect.addEventListener('change', repriceForAccount)", $source);
	// The marks are set by a pick on the open page, never by the drawn data-erp-terms-discount.
	pg_assert_contains('row.dataset.erpPickPrice = ', $source);
	pg_assert_contains('row.dataset.erpPickDiscount = ', $source);
	pg_assert_contains("isset(\$_GET['ids'])", $endpoint);
	pg_assert_contains('data-erp-reprice-note', $form);
}
