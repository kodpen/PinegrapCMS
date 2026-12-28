<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A proposed task whose tagged record was deleted for good
 * (includes/workspace/change_gone.php): it is made without that tag, the card
 * says so before the press and the answer after it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_whole.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

/**
 * A site with two products, "Cup" (229) and "Plate" (230), and tasks that are
 * tagged with them; $cup deletes the first for good.
 */
function pg_test_tag_gone($scene)
{
	return pg_test_change_chain('
function ws_task_ref_kinds() { return array("product", "page", "message"); }
function ws_task_ref_tokens($refs) { return array_map(function ($ref) { $of = explode(":", trim($ref, "<#>")); return array("sigil" => "#", "type" => $of[0], "id" => (int) $of[1]); }, $refs); }
function ws_ref_types($viewer) { return array("product" => array("label" => "Product"), "page" => array("label" => "Page")); }
function ws_wtable_kind_types($viewer) { return ws_ref_types($viewer); }
if (!function_exists("ws_bulk_work_open")) { function ws_bulk_work_open($spec, $state) { return array_keys(array_diff_key($spec["rows"], $state["rows"] ?? array())); } }
$pdo = $GLOBALS["pdo"];
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT)");
$pdo->exec("INSERT INTO products VALUES (229, \'Cup\'), (230, \'Plate\')");
$ref = function ($label) { return array("label" => $label, "known" => true, "meta" => ""); };
$GLOBALS["refs"] = array("product:229" => $ref("Cup"), "product:230" => $ref("Plate"));
$cup = function () {
	db("DELETE FROM products WHERE id = 229");
	$GLOBALS["refs"]["product:229"] = array("label" => "Deleted record", "known" => false, "gone" => true, "meta" => "");
};
$GLOBALS["kinds"]["task"] = array("label" => "Task", "tag" => "task", "actions" => array("create", "update"), "names" => array("title"), "fields" => array(
	"title" => array("text", 200, "Title", "title"),
	"refs"  => array("task_refs", 20, "Tagged records", ""),
), "check" => function ($record, $values, $action) {
	return ws_task_whole_refs_refusal(array("id" => 1), $values["refs"] ?? array());
}, "write" => function ($record, $values, $action) {
	$GLOBALS["did"][] = json_encode($values);
	return array("ok" => true, "error" => "", "id" => 40);
});
take("task_whole", array("ws_task_whole_refs", "ws_task_whole_refs_refusal"));
if (!function_exists("ws_off_sale_said")) { function ws_off_sale_said($facts) { return ""; } }
if (!function_exists("ws_off_sale_facts_after")) { function ws_off_sale_facts_after() { return array(); } }
function ws_task_whole_sent($viewer, $action, $record, $fields) { return array("fields" => $fields, "error" => ""); }
take("change_gone");
$one = function ($refs, $asker = 1) {
	$checked = ws_changes_input(array(array("type" => "task", "action" => "create", "fields" => array("title" => "Order more", "refs" => $refs))), $asker, 3);
	return $checked["ok"] ? ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => $asker), 9, $checked["rows"]) : $checked["error"];
};
$row = function ($id) { return db_item("SELECT * FROM ws_ai_changes WHERE id = " . (int) $id); };
$told = function ($person, $more = array()) {
	$rows = db_items("SELECT * FROM ws_ai_changes ORDER BY id");
	$out = ws_change_tags_told(array("id" => $person, "role" => 0), $rows, array(9 => array_map(function ($row) use ($more) { return $more + array("id" => (int) $row["id"], "warning" => "", "can_apply" => true); }, $rows)));
	return array_column($out[9], "warning");
};
' . $scene);
}

function test_workspace_change_tag_gone_names_the_kind_and_the_name()
{
	pg_assert_same('Product “Cup”, Page (2)', ws_change_tags_words(array('product:229', 'page:4', 'page:5'), array('product:229' => 'Cup')));
	pg_assert_same('Message', ws_change_tags_words(array('message:3')));
}

function test_workspace_change_tag_gone_every_kind_of_tag_has_its_table()
{
	pg_assert_same(array(), array_diff(ws_task_ref_kinds(), array_keys(ws_change_tag_tables())));

	$schema = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (ws_change_tag_tables() as $kind => $of) {
		pg_assert_true(preg_match('/CREATE TABLE `' . $of[0] . '` \(([^;]*)/', $schema, $table) === 1, $kind);
		pg_assert_contains('`' . $of[1] . '`', $table[1] ?? '', $kind);
	}
}

function test_workspace_change_tag_gone_name_is_read_by_its_asker_alone()
{
	$item = array('name' => 'refs', 'tag_names' => array('product:229' => 'Cup'));
	$change = array('requested_by' => 7);
	$viewer = array('ecommerce' => true, 'contacts' => false, 'users' => false, 'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false);

	pg_assert_same(array('product:229' => 'Cup'), ws_change_tags_names(array('id' => 7) + $viewer, $change, $item));
	pg_assert_same(array(), ws_change_tags_names(array('id' => 8) + $viewer, $change, $item), 'somebody else');
	pg_assert_same(array(), ws_change_tags_names(array('id' => 7, 'ecommerce' => false) + $viewer, $change, $item), 'the right was taken away');
}

function test_workspace_change_tag_gone_the_refusal_says_no_raw_tag()
{
	$ran = pg_test_tag_gone('$cup();
return array(ws_task_whole_refs_refusal(array("id" => 1), array("product:229")), ws_task_whole_refs_refusal(array("id" => 1), array("page:2", "product:230")));');

	if ($ran !== null) {
		pg_assert_same(array('A tagged record could not be found: Product', 'A tagged record could not be found: Page (tag 1)'), $ran['out']);
	}
}

function test_workspace_change_tag_gone_the_card_says_what_apply_leaves_out()
{
	$ran = pg_test_tag_gone('
$ids = $one(array("product:229", "product:230"));
$before = $told(1);
$cup();
return array(is_array($ids), $before, $told(1), $told(2), $told(1, array("hidden" => true)));');

	if ($ran !== null) {
		$says = 'Deleted since this was proposed, so Apply leaves the tag out: ';
		pg_assert_same(array(true, array(''), array($says . 'Product “Cup”'), array($says . 'Product'), array('')), $ran['out']);
	}
}

function test_workspace_change_tag_gone_the_task_is_made_without_it()
{
	$ran = pg_test_tag_gone('
$one(array("product:229", "product:230"));
$cup();
$done = ws_change_apply(array("id" => 1, "role" => 0), 1);
$after = $row(1);
$card = function ($person) { return ws_change_tags_told(array("id" => $person, "role" => 0), db_items("SELECT * FROM ws_ai_changes"), array(9 => array(array("id" => 1, "warning" => ""))))[9]; };
return array($done["ok"], $done["error"], $done["warnings"] ?? null, $after["status"], json_decode($after["fields"], true), $card(1), $card(2));');

	if ($ran !== null) {
		pg_assert_same(array(true, '', array('Left out of the task, as the tagged record was deleted: Product “Cup”'), 'applied'), array_slice($ran['out'], 0, 4), json_encode($ran));
		pg_assert_same(array('title', 'refs'), array_column($ran['out'][4], 'name'));
		pg_assert_same(array('product:230'), $ran['out'][4][1]['to']);
		pg_assert_same('Left out of the task, as the tagged record was deleted: Product “Cup”', $ran['out'][5][0]['note'], 'its card goes on saying it');
		pg_assert_same('Left out of the task, as the tagged record was deleted: Product', $ran['out'][6][0]['note']);
		pg_assert_same(array('{"title":"Order more","refs":["product:230"]}'), $ran['did']);
		pg_assert_contains('Left out of the task, as the tagged record was deleted: Product', implode("\n", $ran['told']));
		pg_assert_false(strpos(implode("\n", $ran['told']), 'Cup'), 'the channel reads the kind');
	}
}

function test_workspace_change_tag_gone_a_step_of_a_card_runs_on()
{
	$ran = pg_test_tag_gone('
propose(array(array("type" => "order", "id" => 7, "fields" => array("title" => "B")), array("type" => "task", "action" => "create", "fields" => array("title" => "Pack <#order:7>", "refs" => array("product:229"))), array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7))));
$cup();
$said = $told(1);
press(1, "step", 1);
$first = press(1, "step", 2);
press(1, "step", 3);
return array($said, $first, steps());');

	if ($ran !== null) {
		pg_assert_contains('Product “Cup”', $ran['out'][0][1] ?? '', json_encode($ran));
		pg_assert_same('ok', $ran['out'][1][0], json_encode($ran));
		pg_assert_same(array('applied', 'applied', 'applied'), array_values($ran['out'][2]));
		pg_assert_same('{"title":"Pack <#order:7>"}', $ran['did'][1]);
	}
}

function test_workspace_change_tag_gone_a_change_to_a_task_there()
{
	$ran = pg_test_tag_gone('
$cup();
$change = array("requested_by" => 1);
$at = function ($held, $fields) use ($change) {
	$left = ws_change_tags_left(array("id" => 1), $change, array("__refs" => $held), $fields, array_column($fields, "to", "name"));
	return array($left["gone"], $left["values"], $left["error"]);
};
$refs = array("name" => "refs", "from" => array("product:230"), "to" => array("product:229", "product:230"), "tag_names" => array("product:229" => "Cup"));
return array($at(array("product:230"), array($refs)), $at(array("product:230"), array($refs, array("name" => "title", "to" => "T"))), $at(array("product:229"), array($refs)));');

	if ($ran !== null) {
		pg_assert_same(array(array('product:229'), array(), 'The tagged record was deleted, and the tag was all this change adds: Product “Cup”'), $ran['out'][0]);
		pg_assert_same(array(array('product:229'), array('title' => 'T'), ''), $ran['out'][1]);
		pg_assert_same(array(), $ran['out'][2][0], 'a tag the task holds stays');
	}
}

// A row that is there, or a read that failed, is no deleted record.
function test_workspace_change_tag_gone_only_when_the_row_is()
{
	$ran = pg_test_tag_gone('
$GLOBALS["refs"]["product:230"] = $GLOBALS["refs"]["page:4"] = array("known" => false, "gone" => true);
$GLOBALS["refs"]["product:231"] = array("known" => false);
return ws_change_tags_gone(array("id" => 1), array("product:230", "page:4", "product:231", "product:229"));');

	if ($ran !== null) {
		pg_assert_same(array(), $ran['out']);
	}
}
