<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ship date an order's ERP invoice takes over when it is
 * corrected on the order (includes/erp/invoice_ship_date.php). The invoice
 * copied the order's date once, so a date corrected before the e-document was
 * sent went to the provider as it was first entered, and no screen said that
 * the two differ (#18586). The writes run in a PHP process of their own with
 * a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_ship_date.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

// An order's issued sales invoice nobody has sent yet.
function erp_shipment_date_test_invoice($values = array())
{
	return $values + array(
		'id' => '90', 'full_number' => 'PGF2026000000090', 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued',
		'order_id' => '5', 'shipment_date' => '2026-12-22', 'edoc_status' => 'none', 'edoc_external_id' => '',
	);
}

// Runs $call in a PHP process of its own: $invoice is the order's invoice,
// $ship_dates the ship dates of the order's addresses, whose units are all
// recorded as sent unless $sent is 0; $parcels rows of the first address;
// $note the order has a delivery note of the day asked for. Returns the
// answer, the invoice's writes, the PDFs replaced and the log lines.
function erp_shipment_date_test_run($call, $invoice, $ship_dates, $matched = 1, $sent = 1, $parcels = array(), $note = false)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgshipdate');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$GLOBALS['writes'] = array();
$GLOBALS['pdf'] = array();
$GLOBALS['log'] = array();

class db { public static $con = null; }

function lang($text)
{
	if (!is_array($text)) {
		return (string) $text;
	}
	foreach (array_values((array) $text['vars']) as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', (string) $value, $text['string']);
	}
	return $text['string'];
}
function escape($value) { return addslashes((string) $value); }
function prepare_form_data_for_output($value) { return (string) $value; }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function erp_archive_replace_invoice($id) { $GLOBALS['pdf'][] = (int) $id; }
function erp_db_error() { return ''; }

function db_items($sql)
{
	$rows = array();
	if (strpos($sql, 'FROM shipping_tracking_numbers') !== false) {
		return $GLOBALS['parcels'];
	}
	if (strpos($sql, 'FROM erp_invoice_items') !== false) {
		return array();
	}
	foreach ($GLOBALS['ship_dates'] as $index => $date) {
		if (strpos($sql, 'FROM order_items') !== false) {
			$rows[] = array('id' => $index + 1, 'order_id' => '5', 'ship_to_id' => $index + 1, 'quantity' => '1', 'show_shipped_quantity' => (string) $GLOBALS['sent'], 'shipped_quantity' => (string) $GLOBALS['sent']);
		} elseif (strpos($sql, 'FROM ship_tos') !== false) {
			$rows[] = array('id' => $index + 1, 'order_type' => 'online', 'ship_date' => $date, 'shipping_method_id' => '0', 'name' => '', 'carrier_title' => '', 'carrier_vkn' => '');
		} else {
			throw new Exception('unexpected db_items: ' . $sql);
		}
	}
	return $rows;
}
function pg_schema_has() { return true; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'out_for_delivery', 'delivered', 'returned', 'exception'); }
function db_value($sql)
{
	if (strpos($sql, 'FROM erp_waybills') !== false) {
		return $GLOBALS['note'] ? '3' : null;
	}
	if (strpos($sql, 'FROM erp_invoices') === false) {
		throw new Exception('unexpected db_value: ' . $sql);
	}
	return (($GLOBALS['invoice'] === null) || ($GLOBALS['invoice']['status'] === 'cancelled')) ? null : $GLOBALS['invoice']['id'];
}
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_invoices') === false) {
		throw new Exception('unexpected db_item: ' . $sql);
	}
	return $GLOBALS['invoice'];
}
function db_values($sql) { return array(); }
function erp_query($sql)
{
	$GLOBALS['writes'][] = preg_replace('/\s+/', ' ', preg_replace("/updated_at = '\d+'/", "updated_at = 'now'", $sql));
	return true;
}

require $pg_dir . '/includes/fn/order_list.php';
require $pg_dir . '/includes/fn/order_view.php';
require $pg_dir . '/includes/erp/invoice_orders.php';
require $pg_dir . '/includes/erp/order_bridge.php';
require $pg_dir . '/includes/erp/edoc/service.php';

// The rows a write changes, which mysqli_affected_rows() would say.
function erp_shipment_date_test_matched() { return $GLOBALS['matched']; }
eval('?>' . str_replace('mysqli_affected_rows(db::$con)', 'erp_shipment_date_test_matched()',
	(string) file_get_contents($pg_dir . '/includes/erp/invoice_ship_date.php')));

$answer = call_user_func_array($call[0], $call[1]);

echo json_encode(array('answer' => $answer, 'writes' => $GLOBALS['writes'], 'pdf' => $GLOBALS['pdf'], 'log' => $GLOBALS['log']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$call = ' . var_export($call, true) . ";\n"
		. '$GLOBALS[\'invoice\'] = ' . var_export($invoice, true) . ";\n"
		. '$GLOBALS[\'ship_dates\'] = ' . var_export($ship_dates, true) . ";\n"
		. '$GLOBALS[\'matched\'] = ' . var_export($matched, true) . ";\n"
		. '$GLOBALS[\'sent\'] = ' . var_export($sent, true) . ";\n"
		. '$GLOBALS[\'parcels\'] = ' . var_export($parcels, true) . ";\n"
		. '$GLOBALS[\'note\'] = ' . var_export($note, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !array_key_exists('answer', $result)) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// The invoice follows the order while it holds the order's date or none.
function test_erp_shipment_date_next()
{
	pg_assert_same('2026-12-19', erp_invoice_ship_date_next('2026-12-22', '2026-12-22', '2026-12-19'), 'corrected');
	pg_assert_same('2026-12-19', erp_invoice_ship_date_next('0000-00-00', '0000-00-00', '2026-12-19'), 'an empty one is filled');
	pg_assert_same('2026-12-19', erp_invoice_ship_date_next('', '2026-12-19', '2026-12-19'), 'filled though the save changed nothing');
	pg_assert_same('0000-00-00', erp_invoice_ship_date_next('2026-12-22', '2026-12-22', '0000-00-00'), 'taken back');
	pg_assert_same(null, erp_invoice_ship_date_next('2026-12-22', '2026-12-22', '2026-12-22'), 'nothing changed');
	pg_assert_same(null, erp_invoice_ship_date_next('0000-00-00', '', ''), 'nothing to say');
	pg_assert_same(null, erp_invoice_ship_date_next('2026-12-20', '2026-12-22', '2026-12-19'), 'a date the order never had stays');
	pg_assert_same(null, erp_invoice_ship_date_next('2026-12-20', '0000-00-00', '2026-12-19'), 'a delivery note\'s date stays');
}

// Only an issued sales invoice no provider has.
function test_erp_shipment_date_open()
{
	pg_assert_same(true, erp_invoice_ship_date_open(erp_shipment_date_test_invoice()));
	pg_assert_same(true, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('edoc_status' => 'error'))), 'a send that wrote nothing');
	pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('edoc_status' => 'error', 'edoc_external_id' => '7'))));

	foreach (array('created', 'queued', 'sending', 'sent', 'accepted', 'rejected', 'cancelled') as $status) {
		pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('edoc_status' => $status))), $status);
	}

	pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('status' => 'cancelled'))));
	pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('status' => 'draft'))));
	pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('doc_type' => 'return'))));
	pg_assert_same(false, erp_invoice_ship_date_open(erp_shipment_date_test_invoice(array('direction' => 'purchase'))));
}

// Saving the order writes the invoice, only where the row still stands as read.
function test_erp_shipment_date_follow_writes()
{
	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_follow', array(5, '2026-12-22')), erp_shipment_date_test_invoice(), array('2020-12-19'));

	if ($run === null) {
		return;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''));
	pg_assert_same(true, $run['answer']);
	pg_assert_same(1, count($run['writes']));
	pg_assert_true(strpos($run['writes'][0], "SET shipment_date = '2020-12-19', updated_at = 'now'") !== false, $run['writes'][0]);

	foreach (array("id = '90'", "shipment_date = '2026-12-22'", "status NOT IN ('draft', 'cancelled')", "edoc_status = 'none'", "edoc_external_id = ''") as $condition) {
		pg_assert_true(strpos($run['writes'][0], $condition) !== false, $condition);
	}

	pg_assert_same(array(90), $run['pdf'], 'the kept PDF is replaced');
	pg_assert_same(array('erp invoice (PGF2026000000090) took its order\'s ship date: 2020-12-19 instead of 2026-12-22'), $run['log']);
}

// Several addresses: the earliest date that has come.
function test_erp_shipment_date_follow_several_addresses()
{
	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_follow', array(5, '2026-12-22')), erp_shipment_date_test_invoice(),
		array('2999-01-01', '2020-12-21', '2020-12-19', '0000-00-00'));

	if ($run === null) {
		return;
	}

	pg_assert_true(strpos((string) ($run['writes'][0] ?? ''), "SET shipment_date = '2020-12-19'") !== false, json_encode($run));
}

// Nothing is written on a document that went, a date of its own, no invoice.
function test_erp_shipment_date_follow_keeps()
{
	$cases = array(
		'sent' => erp_shipment_date_test_invoice(array('edoc_status' => 'sent', 'edoc_external_id' => '7')),
		'cancelled' => erp_shipment_date_test_invoice(array('status' => 'cancelled')),
		'its own date' => erp_shipment_date_test_invoice(array('shipment_date' => '2026-12-20')),
		'no invoice' => null,
	);

	foreach ($cases as $name => $invoice) {
		$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_follow', array(5, '2026-12-22')), $invoice, array('2020-12-19'));

		if ($run === null) {
			return;
		}

		pg_assert_same(array('answer' => false, 'writes' => array(), 'pdf' => array(), 'log' => array()), $run, $name);
	}
}

// A send that claimed the row in between: nothing changed, nothing is said.
function test_erp_shipment_date_follow_lost_race()
{
	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_follow', array(5, '2026-12-22')), erp_shipment_date_test_invoice(), array('2020-12-19'), 0);

	if ($run === null) {
		return;
	}

	pg_assert_same(false, $run['answer']);
	pg_assert_same(array(), $run['pdf']);
	pg_assert_same(array(), $run['log']);
}

// "Use the order's date" on the invoice, for a date the save left alone.
function test_erp_shipment_date_use_order()
{
	$own = erp_shipment_date_test_invoice(array('shipment_date' => '2026-12-20'));
	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_use_order', array(90)), $own, array('2020-12-19'));

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['answer']['success'] ?? null, json_encode($run));
	pg_assert_true(strpos($run['writes'][0], "SET shipment_date = '2020-12-19'") !== false);

	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_use_order', array(90)), array('edoc_status' => 'accepted') + $own, array('2020-12-19'));
	pg_assert_same(false, $run['answer']['success']);
	pg_assert_same(array(), $run['writes'], 'a document that went keeps its date');

	$run = erp_shipment_date_test_run(array('erp_invoice_ship_date_use_order', array(90)), $own, array('2999-01-01'));
	pg_assert_same(false, $run['answer']['success'], 'the order has no date that has come');
	pg_assert_same(array(), $run['writes']);
}

// What the invoice says beside its date.
function test_erp_shipment_date_difference()
{
	$run = function ($invoice, $dates) {
		return erp_shipment_date_test_run(array('erp_invoice_ship_date_difference', array($invoice)), $invoice, $dates);
	};

	$own = $run(erp_shipment_date_test_invoice(), array('2020-12-19'));

	if ($own === null) {
		return;
	}

	pg_assert_same(array('open' => true, 'date' => '2020-12-19', 'text' => 'The order\'s ship date is 2020-12-19, this invoice says 2026-12-22.'), $own['answer']);

	$empty = $run(erp_shipment_date_test_invoice(array('shipment_date' => '0000-00-00')), array('2020-12-19'));
	pg_assert_same('The order\'s ship date is 2020-12-19, this invoice has none.', $empty['answer']['text']);

	$sent = $run(erp_shipment_date_test_invoice(array('edoc_status' => 'accepted')), array('2020-12-19'));
	pg_assert_same(false, $sent['answer']['open']);
	pg_assert_same('The order\'s ship date is now 2020-12-19. The e-document of this invoice went with 2026-12-22, so the invoice keeps it.', $sent['answer']['text']);

	$cancelled = $run(erp_shipment_date_test_invoice(array('status' => 'cancelled')), array('2020-12-19'));
	pg_assert_same('The order\'s ship date is now 2020-12-19. The invoice is cancelled and keeps 2026-12-22.', $cancelled['answer']['text']);

	pg_assert_same(null, $run(erp_shipment_date_test_invoice(array('shipment_date' => '2020-12-19')), array('2020-12-19'))['answer'], 'the same');
	pg_assert_same(null, $run(erp_shipment_date_test_invoice(), array('2999-01-01'))['answer'], 'a day to come');
	pg_assert_same(null, $run(erp_shipment_date_test_invoice(array('shipment_date' => '0000-00-00', 'edoc_status' => 'accepted')), array('2020-12-19'))['answer'], 'sent before it shipped');
	pg_assert_same(null, $run(erp_shipment_date_test_invoice(array('order_id' => '0')), array('2020-12-19'))['answer'], 'no order');
	pg_assert_same(null, $run(erp_shipment_date_test_invoice(array('doc_type' => 'return')), array('2020-12-19'))['answer'], 'a return');
}

// A delivery note keeps its date and says what the order holds now.
function test_erp_shipment_date_waybill_line()
{
	$waybill = array('order_id' => '5', 'ship_to_id' => '0', 'ship_date' => '2026-12-22');
	$run = erp_shipment_date_test_run(array('erp_waybill_ship_date_line', array($waybill)), null, array('2020-12-19'));

	if ($run === null) {
		return;
	}

	pg_assert_same('The order\'s ship date is now 2020-12-19. The delivery note keeps its own.', $run['answer']);
	pg_assert_same('', erp_shipment_date_test_run(array('erp_waybill_ship_date_line', array(array('ship_date' => '2020-12-19') + $waybill)), null, array('2020-12-19'))['answer']);
	pg_assert_same('', erp_shipment_date_test_run(array('erp_waybill_ship_date_line', array(array('order_id' => '0') + $waybill)), null, array('2020-12-19'))['answer']);
}

// Checkout's estimate has passed and nobody has sent anything: no day.
function test_erp_shipment_date_of_an_unsent_order()
{
	$run = erp_shipment_date_test_run(array('erp_order_shipment', array(5)), null, array('2020-12-19', '2020-12-20'), 1, 0);

	if ($run === null) {
		return;
	}

	pg_assert_same('0000-00-00', $run['answer']['shipment_date'] ?? null, json_encode($run));
	pg_assert_same(array('shipment_date', 'carrier_title', 'carrier_vkn'), array_keys($run['answer']), 'the invoice\'s own fields');

	$sent = erp_shipment_date_test_run(array('erp_order_shipment', array(5)), null, array('2020-12-20', '2020-12-19'));
	pg_assert_same('2020-12-19', $sent['answer']['shipment_date'], 'its units are recorded as sent');

	$left = strtotime('2020-12-23 09:00:00');
	$parcel = array('ship_to_id' => '1', 'number' => 'T1', 'source' => 'panel', 'status' => 'created', 'shipped_at' => (string) $left, 'delivered_at' => '0');
	$run = erp_shipment_date_test_run(array('erp_order_shipment', array(5)), null, array('2020-12-19', '2020-12-18'), 1, 0, array($parcel));
	pg_assert_same('2020-12-23', $run['answer']['shipment_date'], 'the parcel\'s own day, not an estimate');

	$run = erp_shipment_date_test_run(array('erp_order_shipment', array(5)), null, array('2020-12-19'), 1, 0, array(array('source' => 'carrier') + $parcel));
	pg_assert_same('0000-00-00', $run['answer']['shipment_date'], 'a label nobody has moved');
}

// The day of one address.
function test_erp_order_shipment_day()
{
	$left = function ($day, $values = array()) {
		return $values + array('number' => 'T', 'source' => 'panel', 'status' => 'created', 'shipped_at' => ($day === '') ? 0 : strtotime($day . ' 12:00:00'), 'delivered_at' => 0);
	};
	$today = '2026-12-24';

	pg_assert_same('', erp_order_shipment_day('2026-12-01', 'online', 'none', array(), $today), 'an estimate that has passed');
	pg_assert_same('2026-12-01', erp_order_shipment_day('2026-12-01', 'online', 'partial', array(), $today), 'some units sent');
	pg_assert_same('2026-12-01', erp_order_shipment_day('2026-12-01', 'online', 'shipped', array(), $today));
	pg_assert_same('', erp_order_shipment_day('2026-12-25', 'online', 'shipped', array(), $today), 'a day to come');
	pg_assert_same('', erp_order_shipment_day('0000-00-00', 'online', 'shipped', array(), $today), 'sent, the day is not known');
	pg_assert_same('2026-12-03', erp_order_shipment_day('2026-12-01', 'online', 'shipped', array($left('2026-12-05'), $left('2026-12-03')), $today), 'the first parcel');
	pg_assert_same('2026-12-01', erp_order_shipment_day('2026-12-01', 'online', 'shipped', array($left('')), $today), 'a parcel from before its time was kept');
	pg_assert_same('2026-12-05', erp_order_shipment_day('2026-12-01', 'online', 'shipped', array($left('2026-12-02', array('source' => 'carrier')), $left('2026-12-05')), $today), 'a label that did not move is no parcel');
	pg_assert_same('2026-12-02', erp_order_shipment_day('2026-12-01', 'online', 'returned', array($left('2026-12-02', array('status' => 'returned'))), $today), 'it had left');
	pg_assert_same('2026-12-01', erp_order_shipment_day('2026-12-01', 'marketplace', 'none', array(), $today), 'written when the marketplace says it left');
	pg_assert_same('2026-12-01', erp_order_shipment_day('2026-12-01', 'local', 'none', array(), $today), 'handed over at the counter');
}

// An invoice that copied the estimate takes the day the goods really leave.
function test_erp_shipment_date_replaces_an_estimate()
{
	pg_assert_same('2026-12-23', erp_invoice_ship_date_next('2026-12-20', '0000-00-00', '2026-12-23', '2026-12-20'), 'the goods left');
	pg_assert_same(null, erp_invoice_ship_date_next('2026-12-20', '0000-00-00', '0000-00-00', '2026-12-20'), 'an issued invoice keeps its day until then');
	pg_assert_same(null, erp_invoice_ship_date_next('2026-12-21', '0000-00-00', '2026-12-23', '2026-12-20'), 'another day stays');

	$own = erp_shipment_date_test_invoice(array('shipment_date' => '2020-12-19'));
	$parcel = array('ship_to_id' => '1', 'number' => 'T1', 'source' => 'panel', 'status' => 'created', 'shipped_at' => (string) strtotime('2020-12-23 09:00:00'), 'delivered_at' => '0');
	$call = array('erp_invoice_ship_date_follow', array(5, '0000-00-00', '2020-12-19'));
	$run = erp_shipment_date_test_run($call, $own, array('2020-12-19'), 1, 0, array($parcel));

	if ($run === null) {
		return;
	}

	pg_assert_contains("SET shipment_date = '2020-12-23'", (string) ($run['writes'][0] ?? json_encode($run)));

	$run = erp_shipment_date_test_run($call, $own, array('2020-12-19'), 1, 0, array($parcel), true);
	pg_assert_same(array(), $run['writes'], 'a delivery note\'s own day stays');
}
