<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose record a change of an assistant job counts for in "Do not touch"
 * (ws_assist_never_type(), includes/workspace/assist_areas.php): every kind a
 * job's areas name, on a site with every module, says whose it is, and the
 * job's gate answers "read" for a listed page's publication.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every kind a site can have (tests/helpers/change_kinds_all.php), read in a
// process of its own: its probes answer for the whole run.
function workspace_assist_never_owner_test_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1'), true);
	}

	return (array) $kinds;
}

function test_workspace_assist_never_owner_publication()
{
	$listed = array(array('type' => 'page', 'id' => 5));

	pg_assert_true(ws_assist_never_has($listed, 'page_publish', 5), 'a publication is a change of its page');
	pg_assert_false(ws_assist_never_has($listed, 'page_publish', 6), 'another page');
	pg_assert_false(ws_assist_never_has(array(array('type' => 'form', 'id' => 5)), 'page_publish', 5), 'another record with the number');
	pg_assert_false(ws_assist_never_has(array(array('type' => 'page', 'id' => 0)), 'page_new', 0), 'a page not made yet is on no list');
	pg_assert_same('page_publish', ws_assist_item_type('page_publish'), 'an entry of its own in the job');
}

// A kind an area of the box names can be changed by a job, so it has its
// owner here: a new one is settled before it is added.
function test_workspace_assist_never_owner_every_kind_of_a_job()
{
	$owners = array(
		'page' => 'page', 'page_text' => 'page', 'page_new' => 'page', 'page_publish' => 'page', 'form_new' => 'page', 'translation' => 'page', 'review_date' => 'page',
		'form' => 'form', 'record_new' => 'form', 'record_translation' => 'form', 'record_review_date' => 'form',
		'product' => 'product', 'product_new' => 'product', 'stock' => 'product',
		'product_group' => 'product_group', 'variant_set' => 'product_group',
		'file' => 'file', 'offer' => 'offer', 'calendar_event' => 'calendar_event',
		'task' => 'task', 'task_note' => 'task', 'task_file' => 'task',
		// Records of their own: an answer to a visitor, an address, a note.
		'comment' => 'comment', 'redirect' => 'redirect', 'note' => 'note',
	);
	$kinds = workspace_assist_never_owner_test_kinds();
	$seen = array();

	pg_assert_true(count($kinds) > 60, 'the whole register was read');

	foreach (ws_assist_areas() as $area) {
		foreach (array_keys($area['kinds']) as $type) {
			$seen[] = $type;
			pg_assert_true(isset($kinds[$type]), $type . ' is in the register');
			pg_assert_same($owners[$type] ?? 'not settled', ws_assist_never_type($type, (string) ($kinds[$type]['tag'] ?? '')), 'whose a change of ' . $type . ' is');
		}
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($owners), $seen)), 'no owner of a kind no area names');

	// A kind no area names is read only for a job, whoever is on the list.
	foreach (array_diff(array_keys($kinds), $seen) as $type) {
		foreach ((array) $kinds[$type]['actions'] as $action) {
			pg_assert_same('', ws_assist_area_of($type, $action), $type . ' ' . $action);
		}
	}
}

// The gate itself, its reads answered here: the page on or off the site's list.
function test_workspace_assist_never_owner_gate()
{
	if (!function_exists('PgTestNeverOwner\\ws_assist_gate')) {
		eval('namespace PgTestNeverOwner;
			class S { public static $never = array(); }
			function ws_ai_viewer($id) { return array("id" => 1, "role" => 0); }
			function ws_ai_readable_types($actor) { return array("page" => "Pages"); }
			function ws_assist_record_ref($actor, $type, $id) { return array("label" => "Draft"); }
			function ws_change_allowed($actor, $type, $id) { return true; }
			function ws_assist_scope_reaches() { return true; }
			function ws_assist_job_settings($job) { return \\ws_step_assist_normalize(json_decode($job["config"], true)); }
			function ws_assist_site_settings() { return \\ws_assist_site_normalize(array("tier3" => true, "never" => S::$never)); }
			' . pg_test_function_source('ws_assist_gate'));
	}

	$gate = 'PgTestNeverOwner\\ws_assist_gate';
	$job = array('assistant' => 'ai', 'actor_id' => 1, 'config' => json_encode(array('areas' => array('page_new' => 'apply'), 'publish' => true, 'tier3' => true)));

	pg_assert_same('apply', $gate($job, 'page_publish', 'update', 7, array('published')), 'a page on no list is published as before');

	\PgTestNeverOwner\S::$never = array(array('type' => 'page', 'id' => 7));
	pg_assert_same('read', $gate($job, 'page_publish', 'update', 7, array('published')), 'a listed one is read');
	pg_assert_same('read', $gate($job, 'page_new', 'delete', 7), 'and not taken back');
	pg_assert_same('apply', $gate($job, 'page_publish', 'update', 8, array('published')), 'another page');
	pg_assert_same('apply', $gate($job, 'page_new', 'create', 0, array('title')), 'a new page is made');
	\PgTestNeverOwner\S::$never = array();

	$own = json_decode($job['config'], true) + array('never' => array(array('type' => 'page', 'id' => 7)));
	pg_assert_same('read', $gate(array('config' => json_encode($own)) + $job, 'page_publish', 'update', 7, array('published')), 'the box\'s own list too');

	// The change stored after the draft meets the same gate.
	pg_assert_contains('ws_assist_apply_at_once($job,', pg_test_function_source('ws_assist_pn_publish_after'));
	pg_assert_contains('ws_assist_gate($job,', pg_test_function_source('ws_assist_apply_at_once'));
}
