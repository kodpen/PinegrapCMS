<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sums of a dealer of building machines: an amount of a
 * billion and more typed in an ERP box, a product's sales and an order's line
 * drawn whole on a narrow screen, a goal of a year's sales, and the largest
 * price named when one is refused.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');

// Fifteen characters hold 999.999.999,99; a receipt of 1.180.000.000,35 was
// cut to 1.180.000.000,3 while it was typed and booked as 1.180.000.000,30.
function test_building_machines_dealer_amount_boxes_hold_a_billion()
{
	pg_assert_true(erp_amount_box_width() >= strlen('-9.999.999.999.999,99'), 'the largest amount the ERP books, with a sign');

	$boxes = array(
		'add_erp_receipt.php'           => array('amount'),
		'add_erp_transfer.php'          => array('amount', 'amount_received'),
		'add_erp_expense.php'           => array('amount', 'tax_amount'),
		'erp_cheques.php'               => array('amount'),
		'includes/erp/till_form.php'    => array('opening_balance'),
		'includes/erp/account_form.php' => array('opening_amount'),
	);

	foreach ($boxes as $file => $names) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($names as $name) {
			$box = preg_match("/'name' => '" . $name . "'.{0,200}?'maxlength' => ([^,]+),/s", $source, $found) ? $found[1] : '';
			pg_assert_contains('amount_box_width()', $box, $file . ' ' . $name);
		}
	}

	pg_assert_contains('maxlength="\' . erp_amount_box_width() . \'" required', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_receipt.php'), 'a deposit given back');
}

function test_building_machines_dealer_too_large_an_amount_is_refused()
{
	pg_assert_same('', erp_amount_too_large_refusal(erp_kurus('1.180.000.000,35')));
	pg_assert_same('', erp_amount_too_large_refusal(ERP_MAX_LINE_AMOUNT));
	pg_assert_same('', erp_amount_too_large_refusal(-ERP_MAX_LINE_AMOUNT));
	pg_assert_same('The amount is too large.', erp_amount_too_large_refusal(ERP_MAX_LINE_AMOUNT + 1));
	// More digits than an integer holds: a float, which a cast would turn into another figure.
	pg_assert_same('The amount is too large.', erp_amount_too_large_refusal(erp_kurus('9999999999999999999999')));
	pg_assert_same('The amount is too large.', erp_amount_too_large_refusal(erp_kurus('-9999999999999999999999')));

	pg_assert_same('', erp_till_opening_refusal('2.750.000.000,35'));
	pg_assert_same('The amount is too large.', erp_till_opening_refusal('9999999999999999999999'));

	foreach (array('add_erp_receipt.php', 'add_erp_transfer.php', 'add_erp_expense.php', 'erp_receipt.php') as $file) {
		pg_assert_contains('erp_amount_too_large_refusal(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The card's figures arrive after the page was fitted: a revenue of
// 9.072.000.000,00 was cut with an ellipsis, on a wide screen too.
function test_building_machines_dealer_product_sales_drawn_whole()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_insights.js');
	$drawn = (string) strstr($source, 'body.innerHTML = answer.data.html;');

	pg_assert_contains('window.pgFitFigures(body);', substr($drawn, 0, 500));
}

// "416 x 18.000.000,00" stood in the name's column alone and broke inside the
// price on a phone, the total beside it being wide.
function test_building_machines_dealer_order_line_price_in_one_piece()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$narrow = (string) strstr($source, '@container pg-order-box (max-width: 42rem) {');

	pg_assert_same(1, preg_match('/\.pg-line-amount \{\s*grid-column: 2 \/ -1;\s*grid-row: 2;/', substr($narrow, 0, 900)));
}

// A goal of a year's sales of 18 billion was refused by the box, and dropped
// by the save without a word.
function test_building_machines_dealer_goal_of_billions()
{
	if (!defined('PG_DASHBOARD_V2')) {
		define('PG_DASHBOARD_V2', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');

	$goal = array('name' => 'Ciro', 'metric' => 'revenue', 'target' => '18000000000', 'span' => 'year');
	$kept = pg_dashboard_v2_goals_clean(array($goal), array('revenue'));
	pg_assert_same(18000000000, $kept[0]['target'] ?? null);

	$goal['target'] = PG_DASHBOARD_V2_GOAL_MAX + 1;
	pg_assert_same(array(), pg_dashboard_v2_goals_clean(array($goal), array('revenue')), 'above the top');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_personal.js');
	pg_assert_contains('target.max = "' . PG_DASHBOARD_V2_GOAL_MAX . '";', $script, 'the box takes what the save takes');
	$move = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/base_move_settings.php');
	pg_assert_contains("define('PG_BASE_MOVE_GOAL_MAX', " . PG_DASHBOARD_V2_GOAL_MAX . ');', $move, 'so does a move of the base currency');
}

// A crane of sixty million: the product form said "too large" and not how
// much it takes, so nobody knew to sell it as a quantity of a lower price.
function test_building_machines_dealer_largest_price_is_named()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

	$said = pg_product_price_too_large_text('Unit Price');
	pg_assert_contains('Unit Price can be at most ', $said);
	pg_assert_contains(pg_format_number(21474836.47, 2), $said);

	foreach (array('product_builder.php', 'includes/explorer/handle_catalog_edit.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_product_price_too_large_text(', $source, $file);
		// Counts and measures keep the plain sentence; no price does.
		pg_assert_same(0, preg_match("/is too large\\.', 'vars' => array\\((lang\\('(Unit Price|Price|Compare-at Price|Extra Shipping Cost)'\\)|\\\$columns)/", $source), $file);
	}
}

// A line of 7.488.000.000,00 was wider than its column and ran over the edge
// of the card on a wide screen.
function test_building_machines_dealer_order_line_total_inside_the_card()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	preg_match_all('/--pg-line-cols: ([^;]+);/', $source, $columns);
	pg_assert_true(count($columns[1]) > 0);

	foreach ($columns[1] as $one) {
		pg_assert_contains(' minmax(8rem, max-content)', $one, 'the last column grows with its total');
	}
}
