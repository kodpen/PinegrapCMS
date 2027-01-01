<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A proposed change whose record is in a Recycle Bin
 * (includes/workspace/change_binned.php): the press is refused and the card
 * waits on, so that it is applied once the record is restored.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_binned.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function test_workspace_change_binned_every_kind_with_a_recycle_bin()
{
	$product = lang('The product is in the Recycle Bin. Restore it to apply this change.');
	$group = lang('The product group is in the Recycle Bin. Restore it to apply this change.');

	pg_assert_same($product, ws_change_binned_refusal('product', 'update', array('recycled' => '1')));
	pg_assert_same($product, ws_change_binned_refusal('stock', 'update', array('recycled' => '1')));
	pg_assert_same($group, ws_change_binned_refusal('product_group', 'update', array('recycled' => '1')));
	pg_assert_same('', ws_change_binned_refusal('product', 'update', array('recycled' => '0')));
	pg_assert_same('', ws_change_binned_refusal('product', 'delete', array('recycled' => '1')), 'a deletion has nothing left to do and its own answer');
	pg_assert_same('', ws_change_binned_refusal('product', 'create', null));
	pg_assert_same('', ws_change_binned_refusal('contact', 'update', array('recycled' => '1')), 'contacts have no Recycle Bin');

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", "x");
function lang($text) { return $text; }
function ws_change_types() { return array("page" => array("table" => "page"), "page_times" => array("table" => "page"), "file" => array("table" => "files")); }
function ws_change_recycle_ready() { return $GLOBALS["ready"]; }
function pg_recycle_is_inside($folder) { return $folder === 90; }
' . pg_test_function_source('ws_change_bin_tables') . pg_test_function_source('ws_change_binned_refusal') . '
$ready = true;
$out = array(ws_change_binned_refusal("page", "update", array("page_folder" => "90")), ws_change_binned_refusal("page_times", "update", array("page_folder" => "90")),
	ws_change_binned_refusal("file", "update", array("folder" => "90")), ws_change_binned_refusal("page", "update", array("page_folder" => "3")));
$ready = false;
$out[] = ws_change_binned_refusal("page", "update", array("page_folder" => "90"));
echo json_encode($out);');
	$page = 'The page is in the Recycle Bin. Restore it to apply this change.';
	pg_assert_same(array($page, $page, 'The file is in the Recycle Bin. Restore it to apply this change.', '', ''), $ran);
}

function test_workspace_change_binned_card_says_it_and_keeps_its_buttons()
{
	$entry = array('id' => 4, 'can_apply' => true, 'note' => 'This cannot be undone.', 'hidden' => false);
	$out = ws_change_binned_told(array(4 => 'In the bin.', 6 => 'In the bin.'), array(9 => array($entry, array('id' => 5) + $entry, array('id' => 6, 'hidden' => true) + $entry)));

	pg_assert_same(array(true, 'This cannot be undone. In the bin.', 'In the bin.'), array($out[9][0]['can_apply'], $out[9][0]['note'], $out[9][0]['binned']));
	pg_assert_same($entry['note'], $out[9][1]['note'], 'the other card stays');
	pg_assert_same($entry['note'], $out[9][2]['note'], 'a reader the record is closed to is not told');

	// A kept refusal does not stand once the record is back.
	$cards = array(array('id' => 4, 'status' => 'pending'), array('id' => 5, 'status' => 'pending'));
	$cards = ws_talk_cards_refused($cards, array(4 => ws_change_bin_tables()['products']['says'], 5 => 'Too long.'));
	pg_assert_same(array(null, 'Too long.'), array($cards[0]['trouble'] ?? null, $cards[1]['trouble'] ?? null));
}

// Read once a table, and only for changes that wait.
function test_workspace_change_binned_is_read_from_the_table()
{
	$ran = pg_test_change_chain('
take("change_binned");
function ws_change_catalog_bin() { return true; }
db("CREATE TABLE products (id INT, recycled INT)");
db("INSERT INTO products VALUES (1, 1), (2, 0)");
$types = array("product" => array("table" => "products"), "stock" => array("table" => "products"));
$row = array("action" => "update", "status" => "pending");
$rows = array(array("id" => 11, "record_type" => "product", "record_id" => 1) + $row, array("id" => 12, "record_type" => "stock", "record_id" => 1) + $row,
	array("id" => 13, "record_type" => "product", "record_id" => 2) + $row, array("id" => 14, "record_type" => "product", "record_id" => 1, "status" => "applied") + $row,
	array("id" => 15, "record_type" => "product", "record_id" => 1, "action" => "delete") + $row);
return array_keys(ws_change_binned_said($rows, $types));');

	if ($ran !== null) {
		pg_assert_same(array(11, 12), $ran['out']);
	}
}

function test_workspace_change_binned_press_leaves_the_card_waiting()
{
	$check = pg_test_function_source('ws_change_apply_record_check');
	pg_assert_true(strpos($check, 'ws_change_binned_refusal(') < strpos($check, 'ws_change_current_value('), 'asked before the values are compared');

	$apply = pg_test_function_source('ws_change_apply');
	$binned = substr($apply, strpos($apply, "!empty(\$laid['binned'])"), 700);
	pg_assert_contains("(int) (\$change['chain_id'] ?? 0) === 0", $binned, 'a chain stops at its step');
	pg_assert_contains("SET status = 'pending', decided_by = 0, decided_at = 0", $binned);
	pg_assert_true(strpos($apply, "!empty(\$laid['binned'])") < strpos($apply, "\$release('failed', \$laid['error'])"));

	pg_assert_contains("=== 'page') && !in_array(\$action, array('create', 'delete'), true)", pg_test_function_source('ws_change_check'), 'no field of a page in the bin is written');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$refused = substr($script, strpos($script, "api('ws_ai_change_apply'"));
	$refused = substr($refused, strpos($refused, '.catch('), 600);
	pg_assert_contains('one.disabled = false;', $refused, 'its buttons work again');
}

// A press refused because the card was decided at another door draws it anew:
// on a task no message tells the screen that its card changed.
function test_workspace_change_refused_press_draws_the_card_anew()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	foreach (array("api('ws_ai_change_apply', { change_id: change.id", "api('ws_ai_change_dismiss', { change_id: change.id", "api('ws_flow_from_draft', { change_id: change.id", "api('ws_ai_draft_accept'", "api('ws_ai_draft_dismiss'") as $call) {
		$refused = substr($script, (int) strpos($script, $call));
		$refused = substr($refused, strpos($refused, '.catch('));
		pg_assert_contains('self.sync();', substr($refused, strpos($refused, 'fail(error);'), 160), $call);
	}
}
