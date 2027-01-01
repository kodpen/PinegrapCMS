<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery note an order's invoice takes over when it is
 * written (erp_order_invoice_take_waybill(), includes/erp/order_bridge.php).
 * Only the order screen's documents card tied a note written before the
 * invoice to it: an invoice made on Invoice an Order, through the API or by
 * the order screen's own form left the note untied, so the note read "not
 * invoiced" and the invoice had no ship date or carrier. Every path goes
 * through the invoice writer, which now ties it. Run in a PHP process of its
 * own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Ties the note of order 5 to the new invoice 90. $waybill is the order's
// note, or a list of them (null for none), $old_status the status of the invoice it is tied
// to (null when that invoice is gone), $let_go the invoices the restored
// order let go of. Returns the answer and the writes, or
// null when PHP cannot be started again.
function erp_order_invoice_waybill_test_run($waybill, $old_status, $let_go = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pginvwaybill');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$GLOBALS['writes'] = array();

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }

function db_items($sql)
{
	if (strpos($sql, 'FROM erp_waybills') !== false) {
		if ((strpos($sql, "order_id = '5'") === false) || (strpos($sql, "status <> 'cancelled'") === false)) {
			throw new Exception('unexpected waybill read: ' . $sql);
		}
		if ($GLOBALS['waybill'] === null) {
			return array();
		}
		return isset($GLOBALS['waybill'][0]) ? $GLOBALS['waybill'] : array($GLOBALS['waybill']);
	}
	throw new Exception('unexpected db_items: ' . $sql);
}

function db_value($sql)
{
	if (strpos($sql, 'FROM erp_invoices') !== false) {
		return $GLOBALS['old_status'];
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function erp_query($sql)
{
	$GLOBALS['writes'][] = preg_replace('/\s+/', ' ', preg_replace("/updated_at = '\d+'/", "updated_at = 'now'", $sql));
	return true;
}

function erp_order_invoices_let_go($order_id) { return $GLOBALS['let_go']; }

function erp_waybill_write_back($waybill_id)
{
	$GLOBALS['writes'][] = 'write back ' . (int) $waybill_id;
	return array('invoice_carrier' => 'Cargo ' . (int) $waybill_id);
}

require $pg_dir . '/includes/erp/order_bridge.php';

$answer = erp_order_invoice_take_waybill(5, 90);

echo json_encode(array('answer' => $answer, 'writes' => $GLOBALS['writes']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'waybill\'] = ' . var_export($waybill, true) . ";\n"
		. '$GLOBALS[\'old_status\'] = ' . var_export($old_status, true) . ";\n"
		. '$GLOBALS[\'let_go\'] = ' . var_export($let_go, true) . ";\n"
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

// A note written before the invoice, tied to none: the invoice takes it and
// what it knows goes onto the invoice.
function test_erp_order_invoice_takes_an_untied_note()
{
	$run = erp_order_invoice_waybill_test_run(array('id' => '12', 'invoice_id' => '0'), null);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('invoice_carrier' => 'Cargo 12'), $run['answer']);
	pg_assert_same(array(
		"UPDATE erp_waybills SET invoice_id = '90', updated_at = 'now' WHERE id = '12' AND invoice_id = '0'",
		'write back 12',
	), $run['writes']);
}

// A note still tied to an invoice since cancelled is not invoiced: the new
// invoice takes it over.
function test_erp_order_invoice_takes_a_note_of_a_cancelled_invoice()
{
	$run = erp_order_invoice_waybill_test_run(array('id' => '12', 'invoice_id' => '83'), 'cancelled');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same("UPDATE erp_waybills SET invoice_id = '90', updated_at = 'now' WHERE id = '12' AND invoice_id = '83'", $run['writes'][0] ?? '');
}

// So does one tied to an invoice returned in full before the order was
// restored.
function test_erp_order_invoice_takes_a_note_of_an_invoice_let_go_of()
{
	$run = erp_order_invoice_waybill_test_run(array('id' => '12', 'invoice_id' => '83'), 'paid', array(array('id' => '83')));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same("UPDATE erp_waybills SET invoice_id = '90', updated_at = 'now' WHERE id = '12' AND invoice_id = '83'", $run['writes'][0] ?? '');
}

// A note tied to a live invoice stays with it; an order without a note has
// nothing to tie.
function test_erp_order_invoice_leaves_a_tied_note_alone()
{
	foreach (array(array(array('id' => '12', 'invoice_id' => '83'), 'issued'), array(null, null)) as $case) {
		$run = erp_order_invoice_waybill_test_run($case[0], $case[1]);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
		pg_assert_same(array(), $run['answer']);
		pg_assert_same(array(), $run['writes']);
	}
}

// An order sent to several addresses has a note for each: the invoice takes
// all of them, and the first that names a carrier is the one told about.
function test_erp_order_invoice_takes_the_note_of_every_address()
{
	$run = erp_order_invoice_waybill_test_run(array(array('id' => '12', 'invoice_id' => '0'), array('id' => '13', 'invoice_id' => '0')), null);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('invoice_carrier' => 'Cargo 12'), $run['answer']);
	pg_assert_same(array(
		"UPDATE erp_waybills SET invoice_id = '90', updated_at = 'now' WHERE id = '12' AND invoice_id = '0'",
		'write back 12',
		"UPDATE erp_waybills SET invoice_id = '90', updated_at = 'now' WHERE id = '13' AND invoice_id = '0'",
		'write back 13',
	), $run['writes']);
}
