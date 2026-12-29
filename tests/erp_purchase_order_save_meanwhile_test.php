<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A purchase order saved from a screen opened before somebody else changed
 * it (#19045): the save wrote the whole form over the order and took their
 * lines away unseen. It is now refused once, under the row's lock, and the
 * second save replaces the order. The cases run in a PHP process of their
 * own over a fake order row.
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
function erp_po_meanwhile_test_run($code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpomean');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_ERP_ENTRY', true);

function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }
function escape($text) { return (string) $text; }
function waf_table_has_column($table, $column) { return true; }
function waf_table_exists($table) { return true; }
function erp_base_currency() { return 'USD'; }
function pg_currency_minor_step($code) { return 1; }
function erp_rate_text($rate) { return number_format((float) $rate, 8, '.', ''); }
function erp_source_line_key($value) { return (string) $value; }
function erp_account($id) { return array('id' => $id, 'kind' => 'supplier'); }
function erp_manual_header_build($data) { return array('error' => '', 'field' => '', 'header' => $data); }
function erp_manual_lines_build($lines, $step = 1)
{
	$total = 0;
	foreach ($lines as $line) { $total += $line['total']; }
	return array('error' => '', 'field' => '', 'lines' => $lines, 'totals' => array('subtotal' => $total, 'discount_total' => 0,
		'tax_total' => 0, 'tax2_total' => 0, 'withholding_total' => 0, 'grand_total' => $total));
}
function erp_tx_begin() { $GLOBALS['log'][] = 'begin'; return true; }
function erp_tx_commit() { $GLOBALS['log'][] = 'commit'; return true; }
function erp_tx_rollback() { $GLOBALS['log'][] = 'rollback'; }
function erp_event_purchase_order($id, $event) { $GLOBALS['log'][] = $event; }
function erp_query($sql) { $GLOBALS['log'][] = 'write'; return true; }

// A plain read answers the order as it stood when the request began, the
// locking read the order as it stands now.
function db_item($sql)
{
	return (strpos($sql, 'FOR UPDATE') !== false) ? $GLOBALS['locked'] : $GLOBALS['read'];
}
function db_value($sql) { return 1; }

require PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php';

function row($change = array())
{
	return $change + array('id' => '7', 'status' => 'open', 'full_number' => 'P-7', 'account_id' => '3', 'issue_date' => '2026-12-18',
		'expected_date' => '0000-00-00', 'currency' => 'USD', 'exchange_rate' => '1.00000000', 'grand_total' => '10000',
		'line_data' => json_encode(array(array('source_line' => 'a1', 'description' => 'Paper', 'total' => 10000))), 'notes' => '',
		'sent_at' => '0', 'updated_at' => '100');
}

// The order after a colleague added a line, and what the old form sends.
function added()
{
	return row(array('grand_total' => '18000', 'updated_at' => '200', 'line_data' => json_encode(array(
		array('source_line' => 'a1', 'description' => 'Paper', 'total' => 10000), array('source_line' => 'b2', 'description' => 'Ink', 'total' => 8000)))));
}

function save($shown, $read, $locked)
{
	$GLOBALS['read'] = $read;
	$GLOBALS['locked'] = $locked;
	$GLOBALS['log'] = array();
	$data = array('account_id' => 3, 'issue_date' => '2026-12-18', 'due_date' => '', 'currency' => 'USD', 'exchange_rate' => 1, 'notes' => 'Ring first',
		'lines' => array(array('source_line' => 'a1', 'description' => 'Paper', 'total' => 10000)));
	$saved = ($shown === null) ? erp_purchase_order_save($data, 7, 1) : erp_purchase_order_save($data, 7, 1, $shown);
	return array($saved['success'], !empty($saved['changed_meanwhile']), $GLOBALS['log']);
}
PHP;

	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. $script . "\necho json_encode((function () {\n" . $code . "\n})());\n");
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode(implode("\n", $output), true);

	return ($answer === null) ? implode("\n", $output) : $answer;
}

function test_erp_po_meanwhile_a_screen_that_never_showed_the_line_does_not_remove_it()
{
	$refused = array(false, true, array('begin', 'rollback'));

	pg_assert_same($refused, erp_po_meanwhile_test_run("return save(str_repeat('0', 64), added(), added());"), 'a form of another order state');
	pg_assert_same($refused, erp_po_meanwhile_test_run("return save(erp_purchase_order_shown_hash(row()), added(), added());"), 'the form opened before the line');
	pg_assert_same($refused, erp_po_meanwhile_test_run("return save(erp_purchase_order_shown_hash(row()), row(), added());"), 'the line came in after the request began: judged under the lock');
}

function test_erp_po_meanwhile_the_second_save_replaces()
{
	pg_assert_same(array(true, false, array('begin', 'write', 'erp.purchase_order.changed', 'commit')),
		erp_po_meanwhile_test_run("return save(erp_purchase_order_shown_hash(added()), added(), added());"));
}

function test_erp_po_meanwhile_a_caller_without_a_hash_saves()
{
	$saved = array(true, false, array('begin', 'write', 'erp.purchase_order.changed', 'commit'));

	pg_assert_same($saved, erp_po_meanwhile_test_run("return save(null, row(), added());"), 'the API');
	pg_assert_same($saved, erp_po_meanwhile_test_run("return save('', row(), added());"), 'a form opened before the update');
}

function test_erp_po_meanwhile_hash_covers_what_the_form_writes()
{
	$answer = erp_po_meanwhile_test_run(<<<'PHP'
$same = array();
foreach (array('account_id' => '4', 'issue_date' => '2026-12-19', 'expected_date' => '2026-12-30', 'currency' => 'EUR', 'exchange_rate' => '1.10000000',
	'line_data' => '[]', 'notes' => 'x', 'status' => 'sent', 'sent_at' => '5', 'updated_at' => '300') as $column => $value) {
	if (erp_purchase_order_shown_hash(row(array($column => $value))) === erp_purchase_order_shown_hash(row())) { $same[] = $column; }
}
return $same;
PHP
	);

	pg_assert_same(array('status', 'sent_at', 'updated_at'), $answer, 'marking it sent is not a change of the form');
}

// An order the supplier already holds, rewritten: the screen only said
// "saved", and the supplier went on with the lines they were sent.
function test_erp_po_meanwhile_a_change_after_it_was_sent_is_told()
{
	$answer = erp_po_meanwhile_test_run(<<<'PHP'
$resend = function ($change, $notes = 'Ring first') {
	$GLOBALS['read'] = $GLOBALS['locked'] = row($change);
	$GLOBALS['log'] = array();
	$saved = erp_purchase_order_save(array('account_id' => 3, 'issue_date' => '2026-12-18', 'due_date' => '', 'currency' => 'USD', 'exchange_rate' => 1, 'notes' => $notes,
		'lines' => array(array('source_line' => 'a1', 'description' => 'Paper', 'total' => 10000))), 7, 1);
	return $saved['resend'];
};
$kept = json_encode(array(array('source_line' => 'a1', 'description' => 'Paper', 'total' => 10000, 'line_no' => 1)));
return array(
	$resend(array('status' => 'sent', 'sent_at' => '5', 'line_data' => $kept, 'notes' => 'Ring first')),
	$resend(array('status' => 'sent', 'sent_at' => '5', 'line_data' => $kept, 'notes' => 'Ring first', 'exchange_rate' => '1.20000000')),
	$resend(array('status' => 'sent', 'sent_at' => '5', 'line_data' => $kept)),
	$resend(array('status' => 'sent', 'sent_at' => '5', 'line_data' => str_replace('Paper', 'Ink', $kept), 'notes' => 'Ring first')),
	$resend(array('status' => 'open', 'sent_at' => '0', 'line_data' => str_replace('Paper', 'Ink', $kept))),
);
PHP
	);

	pg_assert_same(array(false, false, true, true, false), $answer, 'nothing changed, our own rate, the notes, the lines, never sent');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_purchase_order.php');

	pg_assert_contains("if (!empty(\$result['resend'])) {", $screen, 'and the screen says it');
}

function test_erp_po_meanwhile_the_screen_names_the_order_it_showed()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_purchase_order.php');

	pg_assert_contains('erp_purchase_order_save($data, $order_id, (int) $user[\'id\'], $shown_hash)', $screen);
	pg_assert_contains("name=\"d\" value=\"' . h(\$shown_hash) . '\"", $screen, 'in its form');
	pg_assert_contains("array('erp_action', 'd', ", $screen, 'as one value');
}
