<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the design writes an assistant proposes
 * (includes/workspace/ai_design_kinds.php, ai_design_part_kinds.php): an
 * earlier version of a page, a release bundle and a page's times, which a
 * person presses every time, and the ads, auto dialogs and regions.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The catalogue with this file's kinds, whichever tables a test run lacks.
function ws_ai_dk_test_types()
{
	return ws_ai_dk_kinds(array('revisions' => true, 'bundles' => true, 'times' => true)) + ws_change_types();
}

// The kinds a person presses every time.
function ws_ai_dk_test_pressed()
{
	return array('page_restore' => 'revision', 'bundle_publish' => 'published', 'page_times' => 'publish_at');
}

// The source of a function of a file this run does not load.
function ws_ai_dk_test_body($file, $name)
{
	$text = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($text, 'function ' . $name . '(');

	return ($start === false) ? '' : substr($text, $start, strpos($text, "\n}\n", $start) - $start);
}

// No leave, no agent's tier, no flow and no job applies one: each of them
// is irreversible to the tiers, always asked, and has no Undo to offer.
function test_ws_ai_dk_only_a_person_presses()
{
	$types = ws_ai_dk_test_types();

	foreach (ws_ai_dk_test_pressed() as $kind => $field) {
		$row = array('record_type' => $kind, 'action' => 'update', 'record_id' => 6, 'fields' => json_encode(array(array('name' => $field, 'from' => 1, 'to' => 2))));

		pg_assert_same(true, ws_change_person_only($kind, $types), $kind);
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, 'update', array($field), $types), $kind . ': its tier');
		pg_assert_same('asks', ws_talk_leave_kinds()[$kind], $kind . ': under a leave');
		pg_assert_same(false, ws_talk_leave_may($kind, 'update', array($field), $types), $kind . ': no leave reaches it');
		pg_assert_same(false, ws_agent_applies_at_once(array($row), WS_TIER_IRREVERSIBLE, $types), $kind . ': no agent of any tier');
		pg_assert_same(null, ws_agent_undo_reverse($row, $types), $kind . ': no Undo');
		pg_assert_same('', ws_assist_area_of($kind, 'update'), $kind . ': in no area of a flow\'s assistant');
		pg_assert_same(false, in_array($kind, ws_bulk_types(), true), $kind . ': not in bulk');
	}

	pg_assert_same(false, ws_change_person_only('ad', $types));
	pg_assert_same(false, ws_change_person_only('page', $types));
	pg_assert_same(false, ws_change_person_only('nothing', $types));
}

// The two doors every path goes through refuse: an apply at once before the
// proposal is taken, and a write no person pressed for before the writer.
function test_ws_ai_dk_doors_refuse()
{
	$apply = pg_test_function_source('ws_change_apply');
	$refuses = strpos($apply, "(\$by_kind !== '') && ws_change_person_only(\$type, \$types)");
	pg_assert_true(($refuses !== false) && ($refuses < strpos($apply, "SET status = 'applying'")), 'before the proposal is taken');

	$write = pg_test_function_source('ws_change_write');
	$refuses = strpos($write, '$as_job && ws_change_person_only($type)');
	pg_assert_true(($refuses !== false) && ($refuses < strpos($write, "'ws_change_write_' . \$type")), 'before the writer');

	pg_assert_contains('ws_change_person_only(', pg_test_function_source('ws_api_proposal_decision_gate'), 'no connection presses over the API');
	$flows = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	pg_assert_same(2, substr_count($flows, "ws_change_flow_kinds(\$scheduled['changes'])"), 'the canvas offers none');
	pg_assert_same(0, substr_count($flows, "? \$scheduled['changes']"), 'nor by another list');
}

// A held press leaves the card waiting, as the hold ends by itself.
function test_ws_ai_dk_held_card_waits_on()
{
	$apply = pg_test_function_source('ws_change_apply');
	$held = strpos($apply, '} elseif (ws_change_person_only($type, $types)) {');

	pg_assert_true($held !== false);
	pg_assert_contains("SET status = 'pending', decided_by = 0, decided_at = 0", substr($apply, $held, 500));
}

// Administrators and designers, as in the History panel and on the Bundles
// screen; anybody else is refused before a record is read.
function test_ws_ai_dk_rights()
{
	$record = array('id' => 4, 'page_name' => 'home');

	foreach (array_keys(ws_ai_dk_scopes()) as $kind) {
		pg_assert_same(true, ws_ai_dk_allowed(array('id' => 4, 'role' => 1), $kind), $kind . ': a designer');
		pg_assert_same(false, ws_ai_dk_allowed(array('id' => 4, 'role' => 2), $kind), $kind . ': a manager');
		pg_assert_same(lang('Access denied.'), ws_ai_dk_check(array('id' => 4, 'role' => 2), $kind, 'update', $record, array()), $kind . ': at the check');
		pg_assert_same(lang('Access denied.'), call_user_func('ws_change_write_' . $kind, array('id' => 4, 'role' => 2), 'update', $record, array())['error'], $kind . ': at the write');
		pg_assert_same('designs', ws_ai_dk_test_types()[$kind]['right'], $kind . ': the card\'s values');
		pg_assert_contains("case '" . $kind . "':", pg_test_function_source('ws_change_check'), $kind . ' is checked when proposed');
		pg_assert_contains('design:write', ws_ai_store_scope_refusal($kind, array('design:read')), $kind . ': the permission it lacks');
	}

	pg_assert_same(null, ws_ai_dk_allowed(array('id' => 4, 'role' => 0), 'folder'));
}

// One writer for the route and the card, asking the holds each time: the
// lock of the editor, then the page save with its approval and experiment.
function test_ws_ai_dk_writes_are_the_routes_own()
{
	$rewrite = pg_test_function_source('pg_page_rewrite');
	pg_assert_true(strpos($rewrite, 'pg_collab_may_edit_page(') < strpos($rewrite, 'pg_designer_save_page('), 'the lock first');

	$api = 'includes/api/resources/design.php';
	pg_assert_contains('pg_page_revision_restore(', ws_ai_dk_test_body($api, 'api_design_revisions_restore'));
	pg_assert_contains('pg_page_rewrite(', ws_ai_dk_test_body($api, 'api_design_pages_update'));
	pg_assert_contains('pg_page_bundle_publish(', ws_ai_dk_test_body('includes/api/resources/design_bundles.php', 'api_design_bundles_publish'));

	$write = pg_test_function_source('ws_ai_dk_page_write');
	pg_assert_contains('pg_page_revision_restore(', $write);
	pg_assert_contains('pg_page_rewrite(', $write);
	pg_assert_contains('pg_page_bundle_publish(', pg_test_function_source('ws_change_write_bundle_publish'));
	pg_assert_contains('pg_page_bundle_publish_check(', pg_test_function_source('ws_ai_dk_bundle_check'));

	// Today's layout is a revision before another is written over it.
	$restore = pg_test_function_source('pg_page_revision_restore');
	pg_assert_true(strpos($restore, 'pg_page_revision_keep_stored(') < strrpos($restore, 'pg_page_rewrite('));
}

// A bundle whose pages changed since the card named them is stale.
function test_ws_ai_dk_bundle_pages_are_kept_with_the_proposal()
{
	$item = ws_change_item_kept('bundle_publish', array('name' => 'published', 'from' => false, 'to' => true), array('__pages' => '3,4'));

	pg_assert_same('3,4', $item['from_pages']);
	pg_assert_same(false, ws_change_item_moved('bundle_publish', $item, array('__pages' => '3,4')));
	pg_assert_same(true, ws_change_item_moved('bundle_publish', $item, array('__pages' => '3,4,5')));
}

function test_ws_ai_dk_titles()
{
	pg_assert_same('A, B', ws_ai_dk_titles(array('A', 'B')));
	pg_assert_same(implode(', ', range(1, 10)), ws_ai_dk_titles(range(1, 10)), 'ten are named');
	pg_assert_same(lang(array('string' => '{var:1} and {var:2} more ({var:3} pages)', 'vars' => array(implode(', ', range(1, 10)), 2, 12))), ws_ai_dk_titles(range(1, 12)), 'over ten are counted');
}

function test_ws_ai_dk_times()
{
	pg_assert_same(array('publish_at' => strtotime('2027-03-01 09:00')), ws_ai_dk_times(array('publish_at' => '2027-03-01 09:00')));
	pg_assert_same(array('unpublish_at' => 0), ws_ai_dk_times(array('unpublish_at' => '')), 'cleared');
	pg_assert_same('publish_at', ws_ai_dk_times(array('publish_at' => 'tomorrow')));
	pg_assert_same(lang('No time'), ws_ai_dk_show('page_times', 'publish_at', '', 0));
	pg_assert_same(pg_short_time_text(mktime(9, 0, 0, 3, 1, 2027)), ws_ai_dk_show('page_times', 'publish_at', '2027-03-01 09:00', 0));
}

// The ads, dialogs and regions go back as they came; a region's name and
// every delete are asked. Their choices read as on their screens.
function test_ws_ai_dp_kinds()
{
	$types = ws_ai_dk_test_types();

	foreach (array_keys(ws_ai_dp_kinds()) as $kind) {
		pg_assert_same('may', ws_talk_leave_kinds()[$kind], $kind);
		pg_assert_same(false, ws_talk_leave_may($kind, 'delete', array(), $types), $kind . ': a delete is asked');
		pg_assert_contains('function api_design_' . $kind . '_prepare(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . (($kind === 'ad') || ($kind === 'ad_region') ? 'design_ads.php' : 'design_dialogs_regions.php')), $kind . ': its route\'s check');
	}

	pg_assert_same(true, ws_talk_leave_may('ad', 'update', array('label'), $types));
	pg_assert_same(false, ws_talk_leave_may('ad_region', 'update', array('name'), $types), 'page styles name the region');
	pg_assert_same(false, ws_talk_leave_may('common_region', 'update', array('name'), $types));
	pg_assert_same(lang('Corner'), ws_ai_dp_show('auto_dialog', 'place', 'corner'));
	pg_assert_same(null, ws_ai_dp_show('auto_dialog', 'name', 'corner'));

	foreach (pg_auto_dialog_open_choices() as $setting => $choices) {
		pg_assert_same($choices, $types['auto_dialog']['fields'][$setting][1], $setting . ': the screen\'s choices');
	}
}

// The register says which design routes have their card and which wait.
function test_ws_ai_dk_register()
{
	$writes = ws_ai_parity()['design']['writes'];

	pg_assert_same('propose_change:page_restore', $writes['design.revisions.restore']);
	pg_assert_same('propose_change:bundle_publish', $writes['design.bundles.publish']);
	pg_assert_same('propose_change:page_times', $writes['design.pages.update']);
	pg_assert_true(ws_ai_parity_owed($writes['design.bundles.take_back']) !== '', 'a bundle taken back waits');
}
