<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the returning-visitor cookie pg_ret (includes/fn/page_audience.php,
 * consent.php): sent only while published content holds the returning
 * condition and after analytics is allowed, deleted on a refusal, the
 * running visit kept in the session, and the cached reading of where the
 * condition is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What pg_audience_returning_plan() answers for a site that uses the
// condition with the notice on, nothing answered, changed by $over.
function _aud_ret_plan(array $over = array())
{
	return pg_audience_returning_plan($over + array('in_use' => true, 'notice' => true, 'allowed' => false,
		'refused' => false, 'cookie' => null, 'session' => null, 'now' => 1800000000));
}

function test_audience_returning_cookie_not_sent_without_the_condition()
{
	$nothing = array('send' => null, 'session' => null, 'delete' => false);

	foreach (array(false, null) as $in_use) {
		pg_assert_same($nothing, _aud_ret_plan(array('in_use' => $in_use, 'notice' => false, 'allowed' => true)), 'the notice off');
		pg_assert_same($nothing, _aud_ret_plan(array('in_use' => $in_use, 'allowed' => true)), 'analytics allowed');
		pg_assert_same($nothing, _aud_ret_plan(array('in_use' => $in_use)), 'not answered');
	}
}

function test_audience_returning_cookie_waits_for_the_answer()
{
	$now = 1800000000;

	$plan = _aud_ret_plan();
	pg_assert_same(null, $plan['send'], 'not answered: not sent');
	pg_assert_same("$now.$now.$now", $plan['session'], 'the running visit is in the session');
	pg_assert_same(false, $plan['delete']);

	$plan = _aud_ret_plan(array('session' => ($now - 60) . '.' . ($now - 60) . '.' . ($now - 60)));
	pg_assert_same(($now - 60) . '.' . ($now - 60) . '.' . $now, $plan['session'], 'the next page keeps the visit');

	$plan = _aud_ret_plan(array('session' => ($now - 7200) . '.' . ($now - 7200) . '.' . ($now - 7200)));
	pg_assert_same("$now.$now.$now", $plan['session'], 'an earlier visit is not kept without consent');
}

function test_audience_returning_cookie_sent_once_allowed()
{
	$now = 1800000000;
	$start = $now - 600;

	$plan = _aud_ret_plan(array('allowed' => true, 'session' => "$start.$start." . ($now - 60)));
	pg_assert_same("$start.$start.$now", $plan['send'], 'the visit counts from its first page, before the answer');

	$first = $now - 86400;
	$plan = _aud_ret_plan(array('allowed' => true, 'cookie' => "$first.$first.$first"));
	pg_assert_same("$first.$now.$now", $plan['send'], 'a day later: a new visit');

	$plan = _aud_ret_plan(array('notice' => false, 'allowed' => true, 'cookie' => "$first.$first.$first"));
	pg_assert_same("$first.$now.$now", $plan['send'], 'the notice off: as before');
	pg_assert_same(null, $plan['session'], 'the notice off: nothing in the session');
}

function test_audience_returning_cookie_deleted_on_refusal()
{
	$old = '1790000000.1790000000.1790000000';

	pg_assert_same(true, _aud_ret_plan(array('refused' => true, 'cookie' => $old))['delete'], 'one sent before the update is HttpOnly: the server deletes it');
	pg_assert_same(null, _aud_ret_plan(array('refused' => true, 'cookie' => $old))['send']);
	pg_assert_same(true, _aud_ret_plan(array('refused' => true, 'cookie' => $old, 'in_use' => false))['delete'], 'also where nothing uses the condition any more');
	pg_assert_same(false, _aud_ret_plan(array('refused' => true))['delete'], 'no cookie, nothing to delete');
	pg_assert_same(false, _aud_ret_plan(array('cookie' => $old))['delete'], 'not answered yet: it waits for the answer');

	$names = pg_consent_revoke_names();
	pg_assert_true(in_array('pg_ret', $names['analytics'], true), 'the notice deletes it with analytics');
}

function test_audience_returning_reads_new_without_consent()
{
	$now = 1800000000;
	$old = '1790000000.1790000000.1790000000';

	pg_assert_same('', pg_audience_returning(pg_audience_returning_known(true, false, $old, null, $now), $now), 'an old cookie, no answer: new');
	pg_assert_same('1', pg_audience_returning(pg_audience_returning_known(true, true, $old, null, $now), $now), 'allowed: returning');
	pg_assert_same('1', pg_audience_returning(pg_audience_returning_known(false, true, $old, null, $now), $now), 'the notice off: returning');
}

// A first visit of 40 minutes answered at its end: the cookie from before
// the update stopped at its last page, the session went on.
function test_audience_returning_known_joins_cookie_and_session()
{
	$now = 1800000000;
	$first = $now - 2400;
	$cookie = "$first.$first." . ($first + 60);
	$session = ($first + 120) . '.' . ($first + 120) . '.' . ($now - 60);

	pg_assert_same("$first.$first." . ($now - 60), pg_audience_returning_known(true, true, $cookie, $session, $now), 'the same visit');
	pg_assert_same($now - 86400 . '.' . ($now - 600) . '.' . ($now - 60), pg_audience_returning_known(true, true,
		($now - 86400) . '.' . ($now - 86400) . '.' . ($now - 86000), ($now - 600) . '.' . ($now - 600) . '.' . ($now - 60), $now), 'a visit after a pause');
	pg_assert_same("$first.$first.$now", pg_audience_returning_known(true, true, "$first.$first.$now", $session, $now), 'the cookie is newer');
	pg_assert_same($session, pg_audience_returning_known(true, true, 'abc', $session, $now), 'no readable cookie');
	pg_assert_same($cookie, pg_audience_returning_known(true, true, $cookie, null, $now), 'no session value');
}

function test_audience_returning_in_use_state()
{
	$entry = array('created' => 1000, 'generation' => 7, 'version' => '1', 'in_use' => true);

	pg_assert_same(true, pg_audience_in_use_fresh($entry, 7, '1', 1010));
	pg_assert_same(false, pg_audience_in_use_fresh($entry, 8, '1', 1010), 'content was saved');
	pg_assert_same(false, pg_audience_in_use_fresh($entry, 7, '2', 1010), 'another version');
	pg_assert_same(false, pg_audience_in_use_fresh($entry, 7, '1', 1000 + PG_AUDIENCE_IN_USE_TTL), 'too old');
	pg_assert_same(false, pg_audience_in_use_fresh($entry, 7, '1', 100), 'a clock set back');
	pg_assert_same(false, pg_audience_in_use_fresh(null, 7, '1', 1010));
	pg_assert_same(false, pg_audience_in_use_fresh(array('in_use' => 'yes') + $entry, 7, '1', 1010), 'a damaged file');
}

// Which content counts, asked of a database that answers from a script:
// each query is named by what it reads.
function _aud_ret_read(array $answers, &$asked = array())
{
	$asked = array();

	return pg_audience_returning_in_use_read(function ($sql) use ($answers, &$asked) {
		$name = 'page';
		if (strpos($sql, '/* holders */') !== false) $name = 'holders';
		elseif (strpos($sql, '/* parents */') !== false) $name = 'parents';
		elseif (strpos($sql, '/* region */') !== false) $name = 'region';
		elseif (strpos($sql, '/* dialog */') !== false) $name = 'dialog';
		elseif (strpos($sql, '/* style */') !== false) $name = 'style';
		elseif (strpos($sql, '/* placed */') !== false) $name = 'placed';
		$asked[] = $name;
		$answer = isset($answers[$name]) ? $answers[$name] : array();
		return is_callable($answer) ? $answer($sql) : $answer;
	}, array('live' => '1', 'tree' => 'page.page_tree_json', 'dialogs' => true));
}

function test_audience_returning_in_use_read()
{
	$one = array(array('id' => 1));

	pg_assert_same(false, _aud_ret_read(array(), $asked), 'nothing holds it');
	pg_assert_same(array('page', 'style', 'holders'), $asked, 'three queries on a site without it');
	pg_assert_same(true, _aud_ret_read(array('page' => $one)), 'a page');
	pg_assert_same(true, _aud_ret_read(array('style' => $one)), 'a style');

	$holder = array(array('id' => 5));
	pg_assert_same(false, _aud_ret_read(array('holders' => $holder)), 'a component placed nowhere');
	pg_assert_same(true, _aud_ret_read(array('holders' => $holder, 'placed' => $one)), 'a component on a page');
	pg_assert_same(true, _aud_ret_read(array('holders' => $holder, 'region' => $one)), 'a common region');
	pg_assert_same(true, _aud_ret_read(array('holders' => $holder, 'dialog' => $one)), 'a designed pop-up');

	$placed = function ($sql) { return (strpos($sql, '"sharedId":9,') !== false) ? array(array('id' => 1)) : array(); };
	$parents = function ($sql) { return array(array('id' => (strpos($sql, '"sharedId":5,') !== false) ? 9 : 5)); };
	pg_assert_same(true, _aud_ret_read(array('holders' => $holder, 'parents' => $parents, 'placed' => $placed)), 'a component inside another; a loop ends');

	pg_assert_same(null, _aud_ret_read(array('page' => false)), 'a failed query is no answer');
	pg_assert_same(null, _aud_ret_read(array('holders' => $holder, 'placed' => false)), 'nor later');
}

function test_audience_returning_cookie_listed_as_analytics()
{
	$before = pg_audience_returning_in_use();

	$names = function ($in_use, $category) {
		pg_audience_returning_in_use($in_use);
		return array_map(function ($row) { return $row[0]; }, pg_consent_catalogue('')[$category]);
	};

	pg_assert_true(in_array('pg_ret', $names(true, 'analytics'), true), 'listed under analytics');
	pg_assert_false(in_array('pg_ret', $names(true, 'necessary'), true), 'not under necessary');
	pg_assert_false(in_array('pg_ret', $names(false, 'analytics'), true), 'not listed where it is not sent');

	pg_audience_returning_in_use($before === null ? false : $before);
}

// The visit kept in the session makes no page personal: a site with the
// condition on one page keeps the others in the page cache. The page that
// holds it stays personal.
function test_audience_returning_visit_in_session_keeps_pages_cacheable()
{
	pg_assert_same(true, pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'audience_visit' => '1.1.1'))));
	pg_assert_same(array('vary' => array(), 'personal' => true), pg_audience_cache_rule(array('returning')));
}

// A page whose content holds the condition is drawn for each visitor: a
// copy kept for a new one never answers a returning one, whether or not the
// session holds the running visit.
function test_audience_returning_page_is_never_a_cached_copy()
{
	$spec = rtrim(strtr(base64_encode('{"j":"all","c":[["__audience_returning","not_empty",""]]}'), '+/', '-_'), '=');
	$rule = pg_audience_cache_rule(pg_audience_token_kinds(pg_audience_html_tokens('<!--pg-pf:0123456789ab:' . $spec . '-->x<!--/pg-pf:0123456789ab-->')));
	pg_assert_same(true, $rule['personal']);

	$request = array('ttl' => 60, 'method' => 'GET', 'status' => 200, 'rendered_html_page' => true, 'access_control_type' => 'public',
		'session' => array('software' => array('audience_visit' => '1.1.1')));
	pg_assert_same(array('cacheable' => false, 'reason' => 'personal_audience'), pg_page_cache_decide($request + array('personal' => 'audience')));
	pg_assert_same(true, pg_page_cache_decide($request + array('personal' => ''))['cacheable'], 'a page without it is kept');
}

// The reading follows config.page_cache_generation: each way content that
// may hold the condition is saved or taken away raises it.
function test_audience_returning_every_content_write_raises_the_generation()
{
	// Panel screens, by POST of a signed-in user.
	foreach (array('edit_page.php', 'edit_pages.php', 'edit_common_region.php', 'edit_auto_dialog.php', 'add_auto_dialog.php', 'edit_folder.php',
		'duplicate_folder.php', 'import_zip.php', 'import_design_zip.php', 'designer_import.php', 'page_bundles.php', 'page_experiments.php', 'edit_system_style.php') as $script) {
		pg_assert_true(pg_page_cache_request_dirties('POST', '/pinegrap/' . $script, true, false), $script);
	}

	// The external API.
	foreach (array('POST', 'PUT', 'PATCH', 'DELETE') as $method) {
		pg_assert_true(pg_page_cache_request_dirties($method, '/pinegrap/integration.php', false, true, '/v1/pages/5'), 'API ' . $method);
		pg_assert_true(pg_page_cache_mcp_dirties($method, false, 200), 'MCP ' . $method);
	}

	// The designer, its components, the Recycle Bin and its restore, copies.
	$row = array('write' => true, 'file' => 'designer.php');
	foreach (array('designer' => array('design_publish', 'page_delete', 'design_delete', 'import_paste', 'template_setup', 'ai_apply_page'),
		'shared_component' => array('create', 'update', 'content_update', 'from_common_region', 'delete', 'delete_many'),
		'file_explorer' => array('explorer_recycle_delete', 'explorer_recycle_restore', 'explorer_hard_delete', 'explorer_move', 'explorer_paste',
			'explorer_pages_bulk_edit', 'explorer_folder_settings_set')) as $action => $subs) {
		foreach ($subs as $sub) {
			$key = ($action === 'file_explorer') ? 'type' : 'sub_action';
			pg_assert_true(pg_page_cache_panel_dirties($action, $row, array($key => $sub)), $action . ' ' . $sub);
		}
	}

	// A Workspace proposal applied, an earlier version of a page among them.
	foreach (array('page', 'page_publish', 'page_text', 'page_restore', 'page_times', 'bundle_publish', 'auto_dialog', 'common_region') as $type) {
		pg_assert_true(pg_page_cache_ws_change_dirties($type, array('ok' => true)), 'Workspace ' . $type);
	}

	// Content imports, and the writers no request rule sees.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
	pg_assert_true(pg_import_kind_dirties_pages('page'), 'an imported page');
	foreach (array('includes/fn/designer.php' => 'pg_page_cache_mark_dirty();', 'includes/fn/page_bundles.php' => 'pg_page_cache_mark_dirty();',
		'includes/fn/experiments_sheet.php' => 'pg_page_cache_mark_dirty();', 'includes/fn/page_schedule.php' => 'pg_page_cache_bump();') as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
