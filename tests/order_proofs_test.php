<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the proofs of order lines (includes/fn/order_proofs.php): the
 * states and their moves, when a line and an order wait, who may answer what,
 * the buyer's link, and the product's mark on its way through the screen, the
 * file and a copy. The readers and writers run over SQLite in
 * tests/helpers/order_proofs_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

function _order_proofs_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_proofs_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Each version sent and each answer is announced once, where it is written.
function test_order_proofs_announced_once()
{
	pg_assert_same(array(
		'order.proof.sent 1010 1 -', 'order.proof.changes_requested 1010 1 buyer',
		'order.proof.sent 1010 2 -', 'order.proof.approved 1010 2 staff',
		'order.proof.sent 1010 3 -', 'order.proof.sent 1010 4 -',
	), _order_proofs_run()['told']);
}

function test_order_proofs_moves()
{
	$allowed = array();

	foreach (pg_order_proof_states() as $from) {
		foreach (pg_order_proof_states() as $to) {
			if (pg_order_proof_move_allowed($from, $to)) {
				$allowed[] = $from . ' ' . $to;
			}
		}
	}

	pg_assert_same(array('sent approved', 'sent changes', 'sent replaced', 'changes replaced'), $allowed, 'an answer is given once, an approval stays');
	pg_assert_false(pg_order_proof_move_allowed('', 'approved'));
}

function test_order_proofs_line_state()
{
	$row = function ($version, $status) { return array('version' => (string) $version, 'status' => $status); };

	pg_assert_same('', pg_order_proof_line_state(false, array()), 'an ordinary product');
	pg_assert_same('to_send', pg_order_proof_line_state(true, array()));
	pg_assert_same('sent', pg_order_proof_line_state(false, array($row(1, 'sent'))), 'sent for a product without the mark');
	pg_assert_same('changes', pg_order_proof_line_state(true, array($row(1, 'replaced'), $row(2, 'changes'))));
	pg_assert_same('approved', pg_order_proof_line_state(true, array($row(2, 'approved'), $row(1, 'replaced'))), 'whatever the order of the rows');
	pg_assert_same('sent', pg_order_proof_line_state(true, array($row(9, 'approved'), $row(10, 'sent'))), 'a version after the approval, numbers compared as numbers');

	foreach (array('' => false, 'to_send' => true, 'sent' => true, 'changes' => true, 'approved' => false) as $state => $waits) {
		pg_assert_same($waits, pg_order_proof_state_waits($state), 'waits: ' . $state);
		pg_assert_same($state === '', pg_order_proof_state_label($state) === '', 'words for ' . $state);
	}
}

function test_order_proofs_link()
{
	$line = array('id' => 101, 'order_id' => 10, 'order_status' => 'complete', 'reference_code' => 'R10');
	$token = pg_order_proof_link_token($line, 'the key');

	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/', $token));
	pg_assert_same('line=101&token=' . $token, pg_order_proof_link_query($line, 'the key'));
	pg_assert_true(pg_order_proof_link_opens($line, $token, 'the key'));
	pg_assert_true(pg_order_proof_link_opens(array('order_status' => 'exported') + $line, $token, 'the key'));
	pg_assert_false(pg_order_proof_link_opens(array('order_status' => 'cancelled') + $line, $token, 'the key'), 'it ends with the order');

	foreach (array('id' => 102, 'order_id' => 11, 'reference_code' => 'R11') as $field => $other) {
		pg_assert_false(pg_order_proof_link_opens(array($field => $other) + $line, $token, 'the key'), 'another ' . $field);
	}

	pg_assert_false(pg_order_proof_link_opens($line, $token, 'another key'));
	pg_assert_false(pg_order_proof_link_opens($line, array($token), 'the key'), 'an address may send a list');
	pg_assert_false(pg_order_proof_link_opens(null, $token, 'the key'));

	// A site without a key of its own makes no link, and none opens.
	pg_assert_same('', pg_order_proof_link_query($line, ''));
	pg_assert_false(pg_order_proof_link_opens($line, '', ''));
}

function test_order_proofs_every_refusal_has_its_words()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
	preg_match_all("/(?:return|refused\(|\?) '([a-z_]+)'/", substr($source, (int) strpos($source, 'function pg_order_proof_refused(')), $codes);
	$failed = pg_order_proof_refusal('failed');

	foreach (array_diff(array_unique($codes[1]), array('failed')) as $code) {
		pg_assert_true(pg_order_proof_refusal($code) !== $failed, 'a sentence for ' . $code);
	}
}

function test_order_proofs_sent_and_answered()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_proofs_run();

	pg_assert_same(array(array(), array(array(), array())), $run['before the completion'], 'a mark on the product alone makes no order wait');
	pg_assert_same(array(array(101, 121), null, null), $run['marked'], 'the lines of marked products; not a line saved for later, a set with a marked part or an order from before');
	pg_assert_same(array(array(array(10), array(10)), 'to_send', null), $run['nothing sent'], 'the marked line waits from the start; no cancelled order, cart or line saved for later');
	pg_assert_same(array(true, 1, 'Front', 10, 7, 'sent', array(array(10), array(10))), $run['sent']);
	pg_assert_same(array('name', 'words', 'answer', 'staff', 'note', 'gone', array('1 sent')), $run['refused answers'], 'a refusal writes nothing');
	pg_assert_same(array('ok', 'Ada', 'Bigger', 1800000005, 1800000005, 'changes', array(10)), $run['changes']);
	pg_assert_same('answered', $run['answered once']);
	pg_assert_same(array(array('1 replaced', '2 sent'), 'newer'), $run['second'], 'the next version closes the one that came back');
	pg_assert_same(array('ok', 7, 'approved', array(array(), array())), $run['staff']);
	pg_assert_same(array(array('1 replaced', '2 approved', '3 sent'), 'sent', array(array(10), array(10))), $run['after the approval'], 'the approval stays, the line waits again');
	pg_assert_same(array('ok', array('1 replaced', '2 approved', '3 replaced', '4 sent')), $run['number taken'], 'a refused number is tried again');
	pg_assert_same(array('file', 'file', 'cancelled', 'cart', 'gone', 'gone', 'long'), $run['refused sends']);
	pg_assert_same(array('sent', 'sent', array(array(10, 11, 15), array(10, 11, 15))), $run['without a mark'], 'the list and the condition agree');
	pg_assert_same(array('often', 'ok'), $run['often']);
	pg_assert_same(array(false, false, 'cancelled'), $run['cancelled']);
	pg_assert_same(array(1, 0, 0, ''), $run['own statement'], 'a marked product, another, one that is gone; nothing before the upgrade');
	pg_assert_same(array(true, 'to_send', null), $run['switch turned'], 'on or off, no order there is changes');
	pg_assert_same(array(null, 'to_send'), $run['copy'], 'the product\'s mark of the day of the copy');
	pg_assert_same(array('exchange' => array('to_send', 1), 'resend_wrong' => array(null, false), 'resend_lost' => array(null, false), 'asked' => 'sent'), $run['follows'], 'goods sent again ask for no second proof, unless staff send one');
	pg_assert_same(array(array(), '(1 = 0)', null, 'not_ready', 'not_ready'), $run['before the upgrade']);
}

function test_order_proofs_what_was_sent_waits_for_nobody()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_proofs_run();

	// The reader of the lines, the condition on orders and the one on
	// addresses gave one answer in each story.
	pg_assert_same(array(
		'nothing yet' => 'waits',
		'an estimate of the ship date' => 'waits',
		'all typed as shipped' => 'done',
		'a part typed as shipped' => 'waits',
		'a parcel that left' => 'done',
		'a label nobody sent' => 'waits',
		'a label on its way' => 'done',
		'a parcel without it' => 'waits',
		'a marketplace number' => 'waits',
		'a marketplace says shipped' => 'done',
		'a marketplace order the shop sent' => 'done',
		'a counter sale' => 'waits',
		'refunded whole' => 'done',
		'refunded in part' => 'waits',
		'one sent, one refunded' => 'done',
		'a counter sale returned' => 'done',
		'a counter pre-order that waits' => 'waits',
		'a counter pre-order handed over in part' => 'waits',
		'a counter pre-order handed over' => 'done',
		'a counter pre-order, one handed over, one refunded' => 'done',
		'a deposit of a booking ahead' => 'waits',
		'a deposit of a request ahead' => 'waits',
		'a deposit of a booking that is over' => 'done',
		'a deposit kept of a cancelled booking' => 'done',
		'a deposit kept of a no-show' => 'done',
		'a deposit of a booking marked done' => 'done',
	), $run['stories']);
	pg_assert_same(array('refunded whole', 'a counter sale returned'), array_keys(array_filter($run['given back'])), 'closed for good; goods sent, and a part given back, are not');
	pg_assert_same(array(31, 34), $run['waiting list']);
	pg_assert_same(array(1, false, false, array('order_proof 1031')), $run['bell'], 'one bell an order, none for one that does not wait');
	pg_assert_same(array(0, 1, 2), $run['stamp'], 'a version and an answer move the order\'s stamp');
}

// "Still to come for the person" of Erase personal data: a proof the order
// shows as "Closed" waits for nobody's answer.
function test_order_proofs_closed_are_not_to_come_on_the_erase_screen()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_proofs_run();
	$named = array();

	foreach ($run['erase screen'] as $story => $told) {
		$named[$story] = ($told[0] !== '');
		pg_assert_same($told[1], $named[$story], $story . ': named as long as its page takes an answer');
	}

	pg_assert_same(array(
		'refunded whole',
		'a counter sale returned',
		'a deposit of a booking that is over',
		'a deposit kept of a cancelled booking',
		'a deposit kept of a no-show',
		'a deposit of a booking marked done',
	), array_keys($named, false, true), 'goods sent keep theirs open, as a reprint may need one');
	pg_assert_same('#1031 1', $run['erase screen']['nothing yet'][0]);
	pg_assert_same(array(array(), array()), array_slice($run['erase screen of others'], 0, 2), 'no cancelled order, no line');
	pg_assert_same(array('#1032', '#1033'), array_column($run['erase screen of others'][2], 'text'), 'a row an order');
}

function test_order_proofs_product_mark()
{
	$read = function ($path) { return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path)); };

	pg_assert_contains("\$common['proof_required'] = \$switch('proof_required');", $read('product_builder.php'), 'read from the screen');
	pg_assert_contains("'heading' => 'proof_required'", $read('export_products_f.php'));

	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
	pg_assert_true(in_array('proof_required', pg_products_import_flag_columns(), true), 'read as a switch');
	pg_assert_same('proof_required', pg_products_import_fixed_column('proof_required'));

	$copy = pg_product_copy_extra_sql(array('proof_required' => '1'), false);
	pg_assert_same(array('proof_required,', "'1',"), array($copy['columns'], $copy['values']));
	pg_assert_same("'0',", pg_product_copy_extra_sql(array('proof_required' => '0'), false)['values']);
}

// Every door that completes an order goes through pg_order_complete_lines(),
// which marks the lines before anything of theirs runs.
function test_order_proofs_every_door_marks_the_lines()
{
	$read = function ($path) { return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path)); };
	$completion = $read('includes/fn/order_completion.php');
	$lines = substr($completion, (int) strpos($completion, 'function pg_order_complete_lines('));
	$mark = strpos($lines, 'pg_order_proof_mark_lines($order_id);');

	pg_assert_true(($mark !== false) && ($mark < strpos($lines, 'foreach ($lines as $product)')), 'marked in the completion of the lines');

	$whole = substr($completion, (int) strpos($completion, 'function pg_order_complete($order_id'), 20000);
	pg_assert_contains('pg_order_complete_lines($order_id,', $whole, 'the completion of an order');

	foreach (array(
		'submit_order.php' => '= pg_order_complete(',
		'includes/fn/subscription_renewal.php' => '= pg_order_complete($order_id',
		'includes/fn/typed_submission_fee.php' => 'pg_order_complete($order_id',
		'includes/payments/callback.php' => 'pg_order_complete_from_payment(',
		'includes/fn/local_order.php' => 'pg_order_complete_lines($order_id',
		'includes/local_sale.php' => 'pg_local_order_complete(',
		'includes/api/resources/orders_create.php' => 'pg_local_order_complete(',
	) as $path => $call) {
		pg_assert_contains($call, $read($path), $path);
	}

	// A copy becomes a cart, which the checkout completes.
	pg_assert_false(strpos($read('includes/fn/order_reorder.php') . $read('order_history_reorder.php'), 'proof_required') !== false, 'a copy takes no mark of the old line');
}

// A marketplace order is written complete, so its import marks the lines it
// has just written: once, and only of a package still to be sent.
function test_order_proofs_marketplace_import()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php'));

	preg_match_all('/^function (\w+)\(.*?^\}/ms', $source, $functions);
	$bodies = array_combine($functions[1], $functions[0]);
	$calls = function ($name) use ($bodies) {
		return array_keys(array_filter($bodies, function ($body, $function) use ($name) {
			return ($function !== $name) && (strpos($body, $name . '(') !== false);
		}, ARRAY_FILTER_USE_BOTH));
	};

	pg_assert_same(array('mp_order_write'), $calls('pg_order_proof_line_mark_sql'), 'where the lines are inserted');
	pg_assert_same(array(), $calls('pg_order_proof_mark_lines'), 'no second statement');
	pg_assert_same(array('mp_import_claimed'), $calls('mp_order_write'), 'an order is written once: a later sync of it applies its status only');

	$claimed = $bodies['mp_import_claimed'];
	pg_assert_true(strpos($claimed, "=== 'cancelled'") < strpos($claimed, 'mp_order_write('), 'a cancelled package writes no order');

	$write = $bodies['mp_order_write'];
	$insert = substr($write, (int) strpos($write, 'INSERT INTO order_items'), 500);

	pg_assert_contains('$proof_open = (mp_order_stage($account, $package) === \'open\');', $write, 'a package already sent is not marked');
	pg_assert_contains('($proof_open ? pg_order_proof_line_mark_sql($entry[\'product\'][\'id\']) : \'\')', $insert, 'in the line\'s own statement, so no line is left without it');
}

function test_order_proofs_go_with_the_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_order.php');

	pg_assert_contains("pg_order_proofs_delete_for_order(\$order['id']);", $source);
	pg_assert_contains("'order_item_proofs',", (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php'), 'a reinstall drops the table');
}
