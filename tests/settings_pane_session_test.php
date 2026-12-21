<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * settings_pane.php lets go of the session before a read builds its cards, so
 * the browser's other requests stop waiting in session_start() behind it; a
 * save keeps it. What the build still takes out of the session is written
 * back part by part (includes/fn/session_release.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

function test_session_changed_paths_names_each_changed_part()
{
	$before = array(
		'sessionusername' => 'admin',
		'software' => array(
			'token' => 'abc',
			'connect_flash' => array('kind' => 'notice', 'text' => 'Connected.'),
			'welcome' => array('widget' => array('refresh' => 60, 'reset' => 1)),
			'liveforms' => array('settings' => array(0 => array('x' => array('value' => 'a'))), 'other' => array()),
		),
	);
	$after = $before;
	unset($after['software']['connect_flash']);
	unset($after['software']['welcome']['widget']['reset']);
	$after['software']['liveforms']['settings'][0]['y'] = array('value' => 'b');
	$after['software']['ws_mail_add'] = array('step' => 'details', 'shown' => true);

	$paths = pg_session_changed_paths($before, $after, array('software/liveforms/settings'));

	pg_assert_same(array(
		array('software', 'connect_flash'),
		array('software', 'welcome', 'widget'),
		array('software', 'ws_mail_add'),
	), $paths, 'a taken flash, a cleared flag and a new part; the skipped form is left out');

	pg_assert_same(array(), pg_session_changed_paths($before, $before), 'an untouched session has no changes');
}

function test_session_changed_paths_keeps_a_skip_under_a_new_part()
{
	$paths = pg_session_changed_paths(array('software' => array()), array('software' => array('liveforms' => array('settings' => array(1)))),
		array('software/liveforms/settings'));

	pg_assert_same(array(), $paths, 'the form under a part made by the build is still skipped');

	$paths = pg_session_changed_paths(array(), array('software' => array('ws_mcp_kept' => array('a' => 1))));

	pg_assert_same(array(array('software')), $paths, 'a whole new part is one change');
}

function test_session_apply_paths_writes_only_the_changed_parts()
{
	// The stored session gained a value from another request meanwhile.
	$stored = array('software' => array('token' => 'abc', 'connect_flash' => array('text' => 'x'), 'nonce' => 'other request'));
	$memory = array('software' => array('token' => 'abc', 'ws_mail_add' => array('shown' => true)));

	$merged = pg_session_apply_paths($stored, $memory, array(array('software', 'connect_flash'), array('software', 'ws_mail_add'), array('gone', 'deep')));

	pg_assert_same(array('software' => array('token' => 'abc', 'nonce' => 'other request', 'ws_mail_add' => array('shown' => true))), $merged,
		'the taken flash goes, the new part comes, the other request\'s write stays, a missing part is no error');
}

function test_session_release_without_a_session_is_nothing()
{
	pg_assert_same(null, pg_session_release(), 'no open session, nothing written');
	pg_assert_same(0, pg_session_settle(null), 'and nothing to settle');
}

function test_settings_pane_lets_go_before_the_build()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/settings_pane.php');

	$gate     = strpos($source, 'pg_settings_may_open($pane, $user, $reader)');
	$stale    = strpos($source, 'pg_js_stamp_stale(');
	$let_go   = strpos($source, 'pg_settings_pane_let_go(true);');
	$build    = strpos($source, '$fragment = pg_settings_fragment(');
	$search_let_go = strpos($source, 'pg_settings_pane_let_go(false);');
	$search_build  = strpos($source, 'pg_settings_search_build(');
	$save     = strpos($source, '// ── the save');
	$apply    = strpos($source, 'pg_settings_apply(');

	pg_assert_true($let_go !== false && $build !== false, 'the pane read lets go and builds');
	pg_assert_true($gate < $let_go && $stale < $let_go, 'after the gate and the stale-page answer');
	pg_assert_true($let_go < $build, 'before the cards are built');
	pg_assert_true($search_let_go !== false && $search_let_go < $search_build, 'the search index lets go before it draws every pane');
	pg_assert_true($save > $let_go && strpos(substr($source, $save), 'let_go') === false, 'a save keeps the session');
	pg_assert_true($apply > $save, 'the save is after the reads');

	$respond = strpos($source, 'function pg_settings_pane_respond(');
	$settle  = strpos($source, 'pg_session_settle(', $respond);
	$print   = strpos($source, 'print json_encode', $respond);

	pg_assert_true($settle !== false && $settle < $print, 'every answer writes back what the build took first');
	pg_assert_true(strpos($source, "array('software/liveforms/settings')", $respond) !== false, 'but never the settings form');
}

function test_settings_pane_answers_an_ended_session_in_json()
{
	// A session that ended while the dialog was open (a sign-out in another
	// tab) must get the dialog's expired answer, not validate_user()'s
	// redirect to the login screen, which the dialog read as a broken answer.
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/settings_pane.php');

	$check    = strpos($source, 'pg_session_user_id(isset($_SESSION)');
	$validate = strpos($source, '$user = validate_user();');

	pg_assert_true($check !== false && $validate !== false && $check < $validate, 'the signed-out check comes before validate_user()');
	pg_assert_true(strpos(substr($source, $check, 900), "'expired' => true") !== false, 'and answers expired, which the dialog reloads on');
	pg_assert_true(strpos(substr($source, $check, 900), 'set_response_code(401)') !== false, 'with 401');

	$later = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/settings/later.php');

	pg_assert_true(strpos($later, 'answer.message') !== false, 'a later part shows the server\'s sentence when it gives one');
}

function test_settings_pane_build_that_fails_keeps_the_form()
{
	// The pane read drops the settings form from the stored session when it
	// lets go; a build that throws never hands its notices over, so the form
	// (a tool's sentence waiting for the first pane) is written back, as it
	// stayed in the session before the read let go.
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/settings_pane.php');

	$build = strpos($source, '$fragment = pg_settings_fragment(');
	$catch = strpos($source, 'catch (Throwable $error)', $build);
	$end   = strpos($source, '}', strpos($source, 'pg_settings_pane_respond(', $catch));

	pg_assert_true($build !== false && $catch !== false, 'the pane build has its catch');
	pg_assert_true(strpos(substr($source, $catch, $end - $catch), ', 500, true)') !== false, 'which answers keeping the form');
	pg_assert_true(strpos($source, 'function pg_settings_pane_respond($payload, $status = 200, $keep_form = false)') !== false, 'respond can keep it');

	// The settle against a stored copy without the form writes it back
	// when nothing is skipped.
	$written = array('software' => array('token' => 'abc', 'liveforms' => array()));
	$memory  = array('software' => array('token' => 'abc', 'liveforms' => array('settings' => array(0 => array('notice' => 'Saved in Cloudflare.')))));

	pg_assert_same(array(array('software', 'liveforms', 'settings')), pg_session_changed_paths($written, $memory, array()), 'kept: the form is one part');
	pg_assert_same(array(), pg_session_changed_paths($written, $memory, array('software/liveforms/settings')), 'skipped: lost');
}
