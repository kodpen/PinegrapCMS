<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the application that changed a Workspace note (notes.php,
 * 2026.11.0 step 11.0.257): the save is written as the key's application,
 * the card and the versions name it ("Changed by @handle"), the API's
 * changed_by, and the migration step's two columns. The same for an
 * application a person connected by signing in (11.0.472), which writes in
 * the person's name.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');

function ws_note_app_test_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function ws_note_app_test_person()
{
	return array('id' => 7, 'name' => 'Ada Lovelace', 'username' => 'ada');
}

function ws_note_app_test_app()
{
	return array('id' => 0, 'app_id' => 12, 'name' => 'Builder (application)', 'username' => '', 'app' => true, 'agent' => true);
}

// Only a key's application is written; a person, or nothing sent, is 0.
function test_ws_note_saver_app()
{
	pg_assert_same(12, ws_note_saver_app(array('app_id' => '12')), 'the key\'s application');
	pg_assert_same(0, ws_note_saver_app(array('title' => 'x')), 'a person saved');
	pg_assert_same(0, ws_note_saver_app(array('app_id' => -4)), 'never below zero');
}

// The application is named when its key saved, the person otherwise.
function test_ws_note_changer()
{
	pg_assert_same(12, ws_note_changer(ws_note_app_test_person(), ws_note_app_test_app())['app_id'], 'the application');
	pg_assert_same(7, ws_note_changer(ws_note_app_test_person(), null)['id'], 'the person');
	pg_assert_same(null, ws_note_changer(null, null), 'nobody known');
}

// "Changed by @handle"; an application, which has no handle, by its name.
function test_ws_note_changed_by_words()
{
	pg_assert_contains('@ada', ws_note_changed_by_words(ws_note_app_test_person()), 'the person\'s handle');
	pg_assert_contains('Builder (application)', ws_note_changed_by_words(ws_note_app_test_app()), 'the application\'s name');
	pg_assert_contains('Ada Lovelace', ws_note_changed_by_words(array('id' => 7, 'name' => 'Ada Lovelace', 'username' => '')), 'a name without a handle');
	pg_assert_same('', ws_note_changed_by_words(null), 'nobody known');
}

// The API's changed_by: the application with user_id null, else the person.
function test_ws_api_note_changer()
{
	$app = ws_api_note_changer(ws_note_app_test_person(), ws_note_app_test_app());

	pg_assert_same(null, $app['user_id'], 'an application has no user id');
	pg_assert_same(12, $app['app_id'], 'its application');
	pg_assert_same(true, $app['agent'], 'an agent');

	$person = ws_api_note_changer(ws_note_app_test_person(), null);

	pg_assert_same(7, $person['user_id'], 'the person');
	pg_assert_same(null, $person['app_id'], 'no application');
	pg_assert_same(null, ws_api_note_changer(null, null), 'nobody known');
	pg_assert_same(null, ws_api_note_changer('Ada', null), 'not a person row');
}

// note_card carries changed_by, and its schema declares it.
function test_ws_api_note_card_changed_by()
{
	$map = array(5531 => array(
		'id' => 88, 'name' => 'Plan', 'excerpt' => '', 'access' => 'view', 'revision' => 2, 'updated_at' => 1767225600,
		'updated_by' => ws_note_app_test_person(), 'updated_app' => ws_note_app_test_app(),
	));
	$card = ws_api_message_note_card(array('id' => 5531, 'deleted_at' => 0), $map);

	pg_assert_same(12, $card['changed_by']['app_id'], 'the application named on the card');
	pg_assert_same('WorkspaceMessageSender?', ws_api_message_note_card_schema()['changed_by'], 'the card schema');
	pg_assert_same('WorkspaceMessageSender?', ws_api_note_schema()['changed_by'], 'the note schema');
}

// The save writes the application beside the person, on a new note and on
// a change, and the version it keeps carries the one that saved that state.
function test_ws_note_save_writes_the_application()
{
	$save = ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_save');

	pg_assert_contains('$app_id = ws_note_saver_app($data);', $save, 'read from the save');
	pg_assert_contains("'updated_app_id, '", $save, 'on a new note');
	pg_assert_contains('"updated_app_id = \'" . $app_id . "\'"', $save, 'on a change');
	pg_assert_contains('ws_note_version_keep($viewer, $note, $sets, $app_id, ', $save, 'the version keeps it');

	$keep = ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_version_keep');

	pg_assert_contains("'app_id, '", $keep, 'the version\'s column');
	pg_assert_contains("\$note['updated_app_id']", $keep, 'the state\'s saver');

	pg_assert_contains('updated_app_id = 0', ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_claude_deliver'), 'an answer the screen writes names no application');
	pg_assert_contains("'app_id'        => (int) (\$data['app_id'] ?? 0)", ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_channel_write'), 'a note written in a channel');
}

// The API's note writes pass the key's application; the panel's never do.
function test_ws_note_app_only_from_the_api()
{
	foreach (array('ws_api_notes_create', 'ws_api_notes_update') as $route) {
		pg_assert_contains('ws_note_save($viewer, $data + ws_api_message_writer());', ws_note_app_test_source('includes/workspace/api_resources.php', $route), $route);
	}

	pg_assert_contains('$note_id, $text, ws_api_message_writer());', ws_note_app_test_source('includes/workspace/api_resources.php', 'ws_api_messages_forward_into_note'), 'messages forwarded into a note');
	pg_assert_contains('ws_note_copy_mine($viewer, $note, ws_api_message_writer());', ws_note_app_test_source('includes/workspace/api_channel_notes.php', 'ws_api_notes_copy_mine'), 'a copy');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_note_save':");

	pg_assert_true($start !== false, 'the panel save');
	pg_assert_false(strpos(substr($actions, $start, strpos($actions, 'ws_note_save($viewer, $data);', $start) - $start), 'app_id') !== false, 'the panel sends no application');
	pg_assert_false(strpos(substr($actions, $start, strpos($actions, 'ws_note_save($viewer, $data);', $start) - $start), 'via_client_id') !== false, 'and no connection');
}

// The step adds both columns with the idempotent helper, labelled and called.
function test_ws_note_app_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_ws_note_app();             // 11.0.257', $file, 'called with its label');

	$step = ws_note_app_test_source('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_ws_note_app');

	pg_assert_contains("install_add_column('ws_notes', 'updated_app_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step, 'the note\'s column');
	pg_assert_contains("install_add_column('ws_note_versions', 'app_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step, 'the version\'s column');
	pg_assert_contains('install_note(', $step, 'a line for the operator');
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no hand-written ALTER');
}

// An application connected by sign-in writes in the person's name: the
// person is named with it, by handle on the card and by name elsewhere.
function test_ws_note_changer_through_a_connection()
{
	pg_assert_same(31, ws_note_saver_via(array('via_client_id' => '31')), 'the connection');
	pg_assert_same(0, ws_note_saver_via(array('title' => 'x')), 'a person saved');
	pg_assert_same(0, ws_note_saver_via(array('via_client_id' => -4)), 'never below zero');
	pg_assert_same('', ws_note_via_name(0), 'no connection, no name');

	$changer = ws_note_changer(ws_note_app_test_person(), null, 'ChatGPT');

	pg_assert_same(7, $changer['id'], 'still the person');
	pg_assert_same(lang(array('string' => '{var:1} via {var:2}', 'vars' => array('Ada Lovelace', 'ChatGPT'))), ws_note_changer_name($changer), 'the name');
	pg_assert_contains(lang(array('string' => '{var:1} via {var:2}', 'vars' => array('@ada', 'ChatGPT'))), ws_note_changed_by_words($changer), 'the card\'s words');
	pg_assert_same('Ada Lovelace', ws_note_changer_name(ws_note_changer(ws_note_app_test_person(), null, '')), 'a person\'s own save');
	pg_assert_same('Builder (application)', ws_note_changer_name(ws_note_changer(ws_note_app_test_person(), ws_note_app_test_app(), 'ChatGPT')), 'a key\'s application stands alone');
	pg_assert_same('', ws_note_changer_name(ws_note_changer(null, null, 'ChatGPT')), 'nobody known');
}

// The API's changed_by keeps its shape: the person's user_id, the name with
// the connection.
function test_ws_api_note_changer_through_a_connection()
{
	$by = ws_api_note_changer(ws_note_app_test_person(), null, 'ChatGPT');

	pg_assert_same(array('user_id', 'name', 'app_id', 'agent', 'claude', 'ai'), array_keys($by), 'the same fields');
	pg_assert_same(7, $by['user_id'], 'the person');
	pg_assert_same(null, $by['app_id'], 'no key\'s application');
	pg_assert_contains('ChatGPT', $by['name'], 'the connection named');

	$card = ws_api_message_note_card(array('id' => 5531, 'deleted_at' => 0), array(5531 => array(
		'id' => 88, 'name' => 'Plan', 'excerpt' => '', 'access' => 'view', 'revision' => 2, 'updated_at' => 1767225600,
		'updated_by' => ws_note_app_test_person(), 'updated_app' => null, 'updated_via' => 'ChatGPT',
	)));

	pg_assert_contains('ChatGPT', $card['changed_by']['name'], 'on the card of a message');
}

// A version is kept when the connection changes, not at each save of one.
function test_ws_note_version_worth_when_the_connection_changes()
{
	$now = 1800000000;
	$sets = array('body' => 'The next text of the note, long enough.');
	$last = array('created_at' => $now - 60);
	$note = array('updated_by' => 7, 'updated_app_id' => 0, 'updated_via_client_id' => 31, 'body' => 'The text of the note, long enough.');

	pg_assert_false(ws_note_version_worth($note, $sets, $last, 7, 0, false, $now, 31), 'the same connection writing on');
	pg_assert_true(ws_note_version_worth($note, $sets, $last, 7, 0, false, $now), 'the person over the connection\'s words');
	pg_assert_true(ws_note_version_worth($note, $sets, $last, 7, 0, false, $now, 32), 'another connection');
	pg_assert_true(ws_note_version_worth(array('updated_via_client_id' => 0) + $note, $sets, $last, 7, 0, false, $now, 31), 'the connection over the person\'s words');
}

// Each write names the connection only once the columns are there.
function test_ws_note_save_writes_the_connection()
{
	$save = ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_save');

	pg_assert_contains('$via = $via_ready ? ws_note_saver_via($data) : 0;', $save, '0 before the step');
	pg_assert_contains("(\$via_ready ? 'updated_via_client_id, ' : '')", $save, 'on a new note');
	pg_assert_contains('"updated_via_client_id = \'" . $via . "\'"', $save, 'on a change');

	$keep = ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_version_keep');

	pg_assert_contains("(\$by_via ? 'via_client_id, ' : '')", $keep, 'the version\'s column');
	pg_assert_contains("\$note['updated_via_client_id']", $keep, 'the state\'s connection');

	pg_assert_contains('updated_via_client_id = 0', ws_note_app_test_source('includes/workspace/notes.php', 'ws_note_claude_deliver'), 'an answer the screen writes');

	foreach (array('notes.php' => array('ws_note_channel_write', 'ws_note_copy_mine'), 'forward.php' => array('ws_forward_to_note')) as $file => $functions) {
		foreach ($functions as $function) {
			pg_assert_contains("'via_client_id' => (int) (\$", ws_note_app_test_source('includes/workspace/' . $file, $function), $function);
		}
	}
}

// Every answer that a note was changed meanwhile says what to do next.
function test_ws_api_note_changed_meanwhile_says_what_to_do()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

	pg_assert_same(1, substr_count($source, "api_fail(409, 'changed_meanwhile', "), 'answered in one place');
	pg_assert_contains('Read the note again and send your change with its new revision.', ws_note_app_test_source('includes/workspace/api_resources.php', 'ws_api_note_changed_meanwhile'));
	pg_assert_contains('ws_api_note_changed_meanwhile(', ws_note_app_test_source('includes/workspace/api_resources.php', 'ws_api_note_refused'), 'a change of a note');
	pg_assert_same(2, substr_count(ws_note_app_test_source('includes/workspace/api_resources.php', 'ws_api_messages_forward_into_note'), 'ws_api_note_changed_meanwhile('), 'messages forwarded into a note');
}

// The notes screen names whoever the card names.
function test_ws_note_screen_names_the_changer()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_same(0, preg_match_all("/t\\('notes_last_change', [a-z]+\\.updated_by/", $script), 'no last change by the person alone');
	pg_assert_same(2, preg_match_all("/t\\('notes_last_change', [a-z]+\\.changer/", $script), 'the window and the note\'s head');
}

function test_ws_note_via_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_ws_note_via();            // 11.0.472', $file, 'called with its label');

	$step = ws_note_app_test_source('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_ws_note_via');

	pg_assert_contains("install_add_column('ws_notes', 'updated_via_client_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step, 'the note\'s column');
	pg_assert_contains("install_add_column('ws_note_versions', 'via_client_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step, 'the version\'s column');
	pg_assert_contains("install_table_exists('ws_notes')", $step, 'a site without notes is passed over');

	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	pg_assert_contains('`updated_via_client_id` int(10) unsigned NOT NULL DEFAULT 0', $baseline, 'a new site');
}
