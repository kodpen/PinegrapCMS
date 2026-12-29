<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that "Put on the site" on the designs list
 * (pg_designer_design_set_draft(), includes/fn/designer.php) leaves a draft
 * that a release bundle, an experiment or a prototype link holds, and that
 * its notice names what holds it. The move runs in a namespace whose
 * database and page functions are the stand-ins below.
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

function _designs_list_held_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	eval('namespace PgTestDesignHold;
		class Calls { public static $rows = array(); public static $holds = array(); public static $approvals = array(); public static $said = array(); public static $moved = array(); public static $logged = 0; }
		function pg_page_draft_ready() { return true; }
		function pg_collab_peers() { return array(); }
		function pg_page_draft_folder_id() { return 9; }
		function pg_page_visual_design_sql() { return "1 = 1"; }
		function pg_designer_not_binned_sql() { return ""; }
		function pg_audit_fetch() { return array(); }
		function pg_audit_record() {}
		function log_activity() { Calls::$logged++; }
		function pg_page_is_draft($folder) { return (int) $folder === 9; }
		function db_value() { return "1"; }
		function db_items() { return Calls::$rows; }
		function pg_page_draft_move($id, $on) {
			if (!$on && (isset(Calls::$approvals[$id]) || !empty(Calls::$said[$id]["refusal"]))) { return false; }
			Calls::$moved[] = array($id, $on);
			return true;
		}
		function pg_experiment_variant_hold_message($id, $name) { return isset(Calls::$holds[$id]) ? Calls::$holds[$id] : ""; }
		function pg_proto_approval_hold_message($id, $name) { return isset(Calls::$approvals[$id]) ? Calls::$approvals[$id] : ""; }
		function pg_page_draft_folder_said($id, $name) { return (Calls::$said[$id] ?? array()) + array("refusal" => "", "note" => ""); }
		function function_exists($name) { return true; }
		' . pg_test_function_source('pg_designer_design_set_draft'));
}

function _designs_list_held_run($on, $holds, $approvals)
{
	_designs_list_held_load();

	\PgTestDesignHold\Calls::$rows = array();

	foreach (array(11 => 'bundled', 12 => 'variant', 13 => 'waiting', 14 => 'free') as $id => $name) {
		\PgTestDesignHold\Calls::$rows[] = array('page_id' => (string) $id, 'page_name' => $name, 'page_folder' => $on ? '3' : '9', 'page_home' => 'no');
	}

	\PgTestDesignHold\Calls::$holds = $holds;
	\PgTestDesignHold\Calls::$approvals = $approvals;
	\PgTestDesignHold\Calls::$moved = array();
	\PgTestDesignHold\Calls::$logged = 0;

	return \PgTestDesignHold\pg_designer_design_set_draft(4, $on, array('id' => 1));
}

function test_designs_list_leaves_held_drafts_and_publishes_the_free_one()
{
	$out = _designs_list_held_run(false, array(11 => 'in a bundle', 12 => 'in an experiment'), array(13 => 'waits for approval'));

	pg_assert_true($out['ok']);
	pg_assert_same(array(array(14, false)), \PgTestDesignHold\Calls::$moved, 'only the free draft moves');
	pg_assert_same(1, $out['changed']);
	pg_assert_same(3, $out['held']);
	pg_assert_same(array('in a bundle', 'in an experiment', 'waits for approval'), $out['reasons']);
	pg_assert_same(1, \PgTestDesignHold\Calls::$logged, 'a held draft is not logged as published');
}

function test_designs_list_publishes_every_draft_nothing_holds()
{
	$out = _designs_list_held_run(false, array(), array());

	pg_assert_same(4, $out['changed']);
	pg_assert_same(0, $out['held']);
	pg_assert_same(array(), $out['reasons']);
}

// A draft whose folder a person has to choose is held with that reason; one
// that goes to the top folder is published and said.
function test_designs_list_says_a_folder_that_is_gone()
{
	_designs_list_held_load();
	\PgTestDesignHold\Calls::$said = array(11 => array('refusal' => 'Choose a folder.'), 14 => array('note' => 'It goes to the folder "Site".'));
	$out = _designs_list_held_run(false, array(), array());
	\PgTestDesignHold\Calls::$said = array();

	pg_assert_same(3, $out['changed']);
	pg_assert_same(array(1, array('Choose a folder.')), array($out['held'], $out['reasons']));
	pg_assert_same(array('It goes to the folder "Site".'), $out['notes']);
}

// The hold is about going live: a page comes off the site as before.
function test_designs_list_takes_pages_off_without_asking_the_hold()
{
	$out = _designs_list_held_run(true, array(11 => 'in a bundle'), array());

	pg_assert_same(4, $out['changed']);
	pg_assert_same(0, $out['held']);
}

function test_designs_list_held_note_names_two_and_counts_the_rest()
{
	pg_assert_same('', pg_designer_held_note(0, array()));
	pg_assert_same('One.', pg_designer_held_note(1, array('One.')));
	pg_assert_same('One. Two.', pg_designer_held_note(2, array('One.', 'Two.')));
	pg_assert_same('One. Two. ' . lang('One more draft stays off the site.'), pg_designer_held_note(3, array('One.', 'Two.', 'Three.')));
	pg_assert_same('One. Two. ' . str_replace('{var}', '3', lang('{var} more drafts stay off the site.')),
		pg_designer_held_note(5, array('One.', 'Two.', 'Three.', 'Four.', 'Five.')));

	// A draft whose hold was lifted between the refusal and the reading of
	// its reason is still counted.
	pg_assert_same(lang('One more draft stays off the site.'), pg_designer_held_note(1, array('')));
}

function test_designs_list_notice_carries_the_held_note()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');

	pg_assert_contains("pg_designer_held_note(\$dp['held'], \$dp['reasons'])", $panel);
	pg_assert_contains("res.held > 0 ? 'warning' : 'success'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_home.js'));
}
