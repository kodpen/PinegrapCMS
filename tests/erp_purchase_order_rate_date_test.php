<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rate of a purchase order saved with another date. Its table keeps no
 * source for the rate, so every stored rate read as typed by hand and the
 * order kept the old day's rate (#19005). A stored rate that is one of the
 * two newest recorded ones for the stored date now follows the new date. The
 * cases run in a PHP process of their own with a fake rate history.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in a PHP process of its own and returns what it returns.
// $history is currency => array(day => rate), as recorded today.
function erp_po_rate_test_run($code, $history = null)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgporate');

	if ($file === false) {
		return null;
	}

	if ($history === null) {
		$history = array(
			'EUR' => array('2026-12-17' => 1.1, '2026-12-18' => 1.12, '2026-12-21' => 1.15, '2026-12-22' => 1.17),
			'GBP' => array('2026-12-17' => 1.3, '2026-12-18' => 1.31),
		);
	}

	$script = <<<'PHP'
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');

function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }

// The rate of the day, or of the last recorded day before it.
function pg_currency_rate($code, $date, $base = null)
{
	$found = false;
	foreach ($GLOBALS['history'][$code] ?? array() as $day => $rate) {
		if ($day <= $date) {
			$found = array('rate' => $rate, 'rate_date' => $day, 'source' => 'frankfurter');
		}
	}
	return $found;
}

require PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require PG_FUNCTIONS_DIR . '/includes/erp/fx.php';
require PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php';

// A stored order, as erp_purchase_order() reads it: no source column.
function order($date, $rate, $currency = 'EUR')
{
	return array('id' => '1', 'currency' => $currency, 'issue_date' => $date, 'exchange_rate' => number_format($rate, 8, '.', ''));
}

// The order saved with another date, its rate box as the form showed it.
function moved($stored, $date, $currency = 'EUR', $box = null)
{
	$typed = ($box === null) ? (float) $stored['exchange_rate'] : $box;
	$pick = erp_invoice_form_rate($typed, erp_fx_rate_for($currency, $date), $date, $stored, $currency);
	return array($pick['rate'], $pick['source'], $pick['rate_date']);
}
PHP;

	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n\$GLOBALS['history'] = " . var_export($history, true) . ";\n"
		. $script . "\necho json_encode((function () {\n" . $code . "\n})());\n");
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode(implode("\n", $output), true);

	return ($answer === null) ? implode("\n", $output) : $answer;
}

function test_erp_po_rate_recorded_follows_the_new_date()
{
	pg_assert_same(array(1.1, 'frankfurter', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-17');"));
	pg_assert_same(array(1.12, 'frankfurter', '2026-12-18'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-18');"), 'the date left as it was');
}

function test_erp_po_rate_written_before_its_day_was_recorded_follows_the_new_date()
{
	// Dated Monday the 21st with Friday's rate; Monday's came in later.
	pg_assert_same(array(1.17, 'frankfurter', '2026-12-22'), erp_po_rate_test_run("return moved(order('2026-12-21', 1.12), '2026-12-22');"));
}

function test_erp_po_rate_typed_stays()
{
	pg_assert_same(array(1.3, 'manual', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.3), '2026-12-17');"));
	pg_assert_same(array(1.25, 'manual', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-17', 'EUR', 1.25);"), 'typed now over a recorded one');
	pg_assert_same(array(1.12000001, 'manual', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12000001), '2026-12-17');"), 'the eighth decimal tells them apart');
}

function test_erp_po_rate_typed_like_a_recorded_one_follows_the_date()
{
	// The cost of having no stored source: equal to the day's rate, or to the
	// one recorded before it, a typed rate cannot be told from a taken one.
	pg_assert_same(array(1.15, 'frankfurter', '2026-12-21'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-21');"));
	pg_assert_same(array(1.15, 'frankfurter', '2026-12-21'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.1), '2026-12-21');"));
	pg_assert_same(array(1.1, 'manual', '2026-12-22'), erp_po_rate_test_run("return moved(order('2026-12-21', 1.1), '2026-12-22');"), 'two recorded days back reads as typed');
}

function test_erp_po_rate_with_the_currency_changed_too()
{
	pg_assert_same(array(1.3, 'frankfurter', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-17', 'GBP', 0);"), 'an empty box takes the new currency\'s rate');
	pg_assert_same(array(1.12, 'manual', '2026-12-17'), erp_po_rate_test_run("return moved(order('2026-12-18', 1.12), '2026-12-17', 'GBP');"), 'a figure left in the box is the operator\'s');
}

function test_erp_po_rate_stays_when_the_new_day_has_none()
{
	pg_assert_same(array(1.1, 'manual', '2026-12-10'), erp_po_rate_test_run("return moved(order('2026-12-17', 1.1), '2026-12-10');"));
	pg_assert_same(array(1.1, 'manual', '2026-12-18'), erp_po_rate_test_run("return moved(order('2026-12-17', 1.1), '2026-12-18');", array()), 'no history at all');
}

function test_erp_po_rate_box_is_marked_for_the_editor()
{
	pg_assert_same(array(true, true, false, false, false, false), erp_po_rate_test_run("return array(
		erp_invoice_form_rate_auto('1.12', order('2026-12-18', 1.12), 'EUR'),
		erp_invoice_form_rate_auto('1,12', order('2026-12-21', 1.12), 'EUR'),
		erp_invoice_form_rate_auto('1.3', order('2026-12-18', 1.3), 'EUR'),
		erp_invoice_form_rate_auto('1.25', order('2026-12-18', 1.12), 'EUR'),
		erp_invoice_form_rate_auto('', order('2026-12-18', 1, 'USD'), 'USD'),
		erp_invoice_form_rate_auto('1.12', null, 'EUR'));"), 'recorded, the day before\'s, typed, typed now, base currency, a new order or a copy');
}

function test_erp_po_rate_a_document_with_its_own_source_is_read_by_it()
{
	// An invoice draft and a quote name the source, an unknown one as ''.
	pg_assert_same(array(array(1.12, 'manual', '2026-12-17'), array(1.12, 'manual', '2026-12-17'), array(1.1, 'frankfurter', '2026-12-17')), erp_po_rate_test_run("return array(
		moved(order('2026-12-18', 1.12) + array('exchange_rate_source' => 'manual'), '2026-12-17'),
		moved(order('2026-12-18', 1.12) + array('exchange_rate_source' => ''), '2026-12-17'),
		moved(order('2026-12-18', 1.12) + array('exchange_rate_source' => 'frankfurter'), '2026-12-17'));"));
}

function test_erp_po_rate_document_names_the_day_of_the_rate()
{
	pg_assert_same(array('2026-12-18', '2026-12-18', '2026-12-18', '2026-12-20', '2026-12-20'), erp_po_rate_test_run("return array(
		erp_invoice_form_rate_origin(order('2026-12-18', 1.12))['rate_date'],
		erp_invoice_form_rate_origin(order('2026-12-20', 1.12))['rate_date'],
		erp_invoice_form_rate_origin(order('2026-12-21', 1.12))['rate_date'],
		erp_invoice_form_rate_origin(order('2026-12-20', 1.3))['rate_date'],
		erp_invoice_form_rate_origin(order('2026-12-20', 1, 'USD'))['rate_date']);"), 'its day, a Sunday, before its day came in, typed, base currency');
	pg_assert_contains("'exchange_rate_date' => erp_invoice_form_rate_origin(\$order)['rate_date']", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php'));
}
