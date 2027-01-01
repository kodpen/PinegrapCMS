<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who may put an earlier version of a canvas back
 * (ws_canvas_restore_may(), includes/workspace/canvas_card.php): the rule
 * for every kind of message, canvas and caller, and the panel's writer and
 * the external API's handler asking it.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvases.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_workspace_canvas_restore_rule()
{
	foreach (array('user', 'guest', 'mail', 'system') as $kind) {
		pg_assert_same(true, ws_canvas_restore_may($kind, true, true), $kind . ': whoever may edit the part');
		pg_assert_same(false, ws_canvas_restore_may($kind, true, false), $kind . ': nobody else');
		pg_assert_same(false, ws_canvas_restore_may($kind, false, true), $kind . ': nor who may no longer write there');
	}

	pg_assert_same(true, ws_canvas_restore_may('app', true, false), 'an application\'s: whoever may write');
	pg_assert_same(false, ws_canvas_restore_may('app', false, false));
}

// What the drawer and the card offer a reader, part by part.
function test_workspace_canvas_restore_parts_offered()
{
	pg_assert_same(array('drawing' => true, 'page' => true), ws_canvas_restore_parts('user', true, true), 'the writer: both');
	pg_assert_same(array('drawing' => false, 'page' => true), ws_canvas_restore_parts('user', true, false), 'another member: the page, which they may change as its Undo does');
	pg_assert_same(array('drawing' => false, 'page' => true), ws_canvas_restore_parts('guest', true, false), 'a guest\'s drawing is no application\'s');
	pg_assert_same(array('drawing' => true, 'page' => true), ws_canvas_restore_parts('app', true, false), 'an application\'s: both');

	foreach (array('user', 'app', 'guest') as $kind) {
		pg_assert_same(array('drawing' => false, 'page' => false), ws_canvas_restore_parts($kind, false, false), $kind . ': a reader none');
	}
}

/**
 * The answers of the panel's writer and of the API's dry run to every
 * caller, over a canvas whose version 1 may be put back: 'ok' or the status
 * with the first words of the reason.
 *
 * @return array|null null where PHP cannot be started again
 */
function workspace_canvas_restore_rule_test_answers()
{
	$sources = implode("\n", array_map('pg_test_function_source', array(
		'ws_canvas_restore_may', 'ws_canvas_part_restore', 'ws_message_is_own', 'ws_canvas_part_names',
		'ws_api_canvas_refusal_code', 'ws_api_canvas_refused', 'ws_api_canvases_version_restore',
		'ws_canvas_restore_signed', 'ws_canvas_doc_mark', 'ws_canvas_doc_pending', 'ws_api_canvas_restorer',
		'ws_canvas_part_message', 'ws_api_device_writes_as_person', 'ws_file_can_replace',
	)));

	return pg_test_php_run($sources . "\n" . <<<'PHP'
class stopped extends Exception {}
$device = null; $viewer = array('id' => 0); $message = array(); $files = array('drawing' => 3, 'page' => 0); $may_post = true; $agent = null; $kept = null; $told = array(); $touched = 0; $doc = '{"layers":[]}'; $source = 'saved';
function lang($text) { return $text; }
function ws_channel($id) { return array('id' => $id); }
function ws_can_post_channel($viewer, $channel) { return $GLOBALS['may_post']; }
function ws_message_edit_check($viewer, $message, $body) { return empty($message['locked']) ? array('ok' => true, 'error' => '') : array('ok' => false, 'error' => 'Locked'); }
function ws_canvas_part_file($message, $part) { return $GLOBALS['files'][$part] ?? 0; }
function db_item($sql) { return array('version_no' => 1, 'doc_json' => $GLOBALS['doc'], 'source' => $GLOBALS['source'], 'redacted' => 0); }
function pg_picture_load() {}
function pg_file_versions_newest($id) { return array('version_no' => 2); }
function pg_file_versions_path($row) { return __FILE__; }
function pg_image_editor_canvas_doc_json($doc) { return json_encode($doc); }
function pg_image_editor_put($path, $data) { return true; }
function pg_file_versions_add($id, $path, $json, $source, $user_id, $redacted) { $GLOBALS['kept'] = array($source, json_decode($json, true)); return true; }
function pg_file_versions_prune($id) {}
function pg_file_next_stamp_sql() { return '1'; }
function db_q($sql, $with) {}
function db_value($sql) { return 'a.png'; }
function ws_message_touch($id) { $GLOBALS['touched']++; }
function ws_notify($user_id, $kind, $with) { $GLOBALS['told'][] = array($user_id, $kind); }
function ws_api_is_claude() { return false; }
function ws_api_reaching_agent($channel) { return $GLOBALS['agent']; }
define('FILE_DIRECTORY_PATH', '/none');
function ws_page_version_maker($json) { return null; }
function ws_page_version_libraries($json) { return array(); }
function ws_page_write($message, $html, $by, $user_id, $libraries, $source) { $GLOBALS['kept'] = array($source, $message['file_id']); return true; }
function api_current_device() { return $GLOBALS['device']; }
function ws_api_viewer() { return $GLOBALS['viewer']; }
function ws_api_canvas_one_write_target($viewer, $id) { return array('message' => $GLOBALS['message'], 'channel' => array('id' => 1)); }
function api_fail($status, $code, $error) { throw new stopped($status . ' ' . $code . ': ' . $error); }
function api_dry_run_stop($would, $type, $with) { throw new stopped('ok'); }

$out = array();
$callers = array(
	'writer' => array(10, array('oauth_client_id' => 0)), 'member' => array(11, array('oauth_client_id' => 0)),
	'oauth of writer' => array(10, array('oauth_client_id' => 5)), 'oauth of member' => array(11, array('oauth_client_id' => 5)),
	// A connection whose application is an agent of the channel too.
	'oauth of member, agent' => array(11, array('oauth_client_id' => 5), true),
	'agent with its key' => array(11, null, true),
	// The key's owner is the message's writer, and the key is still no person.
	'key, no agent' => array(10, null),
);

foreach (array('user' => 10, 'app' => 7, 'guest' => 10) as $kind => $sender) {
	foreach (array('drawing alone' => array(3, 0), 'page alone' => array(0, 4), 'both' => array(3, 4)) as $what => $held) {
		$files = array('drawing' => $held[0], 'page' => $held[1]);

		foreach (array_keys(array_filter($files)) as $part) {
			foreach ($callers as $name => $caller) {
				$viewer = array('id' => $caller[0]);
				$device = $caller[1];
				$agent = empty($caller[2]) ? null : array('id' => 7, 'kind' => 'app', 'handle' => 'helper');
				$message = array('id' => 1, 'channel_id' => 1, 'deleted_at' => 0, 'sender_kind' => $kind, 'sender_id' => $sender, 'body' => '');
				try {
					ws_api_canvases_version_restore(array('id' => 1, 'n' => 1, 'part' => $part));
					$api = 'not stopped';
				} catch (stopped $e) {
					$api = $e->getMessage();
				}

				$out['api'][$kind . ', ' . $what . ', ' . $part][$name] = $api;

				// The panel's own call, where the caller is a person there.
				if (in_array($name, array('writer', 'member'), true)) {
					$panel = ws_canvas_part_restore($viewer, $message, $part, 1, true);
					$out['panel'][$kind . ', ' . $what . ', ' . $part][$name] = $panel['ok'] ? 'ok' : $panel['status'] . ' forbidden: ' . $panel['error'];
				}
			}
		}
	}
}

$viewer = array('id' => 10);
$locked = array('id' => 1, 'channel_id' => 1, 'deleted_at' => 0, 'sender_kind' => 'user', 'sender_id' => 10, 'body' => '', 'locked' => 1);
$files = array('drawing' => 3, 'page' => 4);
$out['locked'] = ws_canvas_part_restore($viewer, $locked, 'drawing', 1, true)['error'];
$out['locked, page'] = ws_canvas_part_restore($viewer, $locked, 'page', 1, true)['ok'];
$kept = null;
$out['member, page'] = array(ws_canvas_part_restore(array('id' => 11), $locked, 'page', 1)['ok'], $kept);

// What is kept of an agent's restore and of the writer's own.
$message = array('locked' => 0) + $locked;
$agent = array('id' => 7, 'kind' => 'app', 'handle' => 'helper');
$doc = '{"by":{"id":9,"kind":"app","handle":"older"},"picture":"pending","layers":[1]}';
$restore = function ($viewer_id, $by, $kind = 'user') use ($message) {
	$GLOBALS['told'] = array();
	$GLOBALS['touched'] = 0;
	$GLOBALS['kept'] = null;
	$done = ws_canvas_part_restore(array('id' => $viewer_id), array('sender_kind' => $kind) + $message, 'drawing', 1, false, $by);

	return array($done['ok'], $GLOBALS['kept'], $GLOBALS['told'], $GLOBALS['touched']);
};
$out['agent'] = $restore(11, $agent);
$out['agent of the writer'] = $restore(10, $agent)[2];
$out['agent, application\'s'] = $restore(11, $agent, 'app');
$out['writer'] = $restore(10, null);
$doc = '';
$out['no document'] = $restore(11, $agent);

$may_post = false;
$out['reader'] = ws_canvas_part_restore($viewer, array('sender_kind' => 'app', 'sender_id' => 7) + $locked, 'drawing', 1, true)['status'];
$out['reader, page'] = ws_canvas_part_restore($viewer, $locked, 'page', 1, true)['status'];

echo json_encode($out);
PHP
	);
}

function test_workspace_canvas_restore_panel_and_api_ask_the_rule()
{
	$ran = workspace_canvas_restore_rule_test_answers();

	if ($ran === null) {
		return;
	}

	$no = '403 forbidden: Only the person who posted this drawing, or an agent of the channel with its own key, can put an earlier version of it back.';
	$no_page = '403 forbidden: An application can put an earlier version of this page back only as an agent of the channel, or when the person who posted the page signed in to it.';
	$all = array_fill_keys(array('writer', 'member', 'oauth of writer', 'oauth of member', 'oauth of member, agent', 'agent with its key', 'key, no agent'), 'ok');
	// Who may not, by the kind of message and the part; what stands beside
	// the part changes nothing.
	$refused = array(
		'user, drawing'  => array_fill_keys(array('member', 'oauth of member', 'oauth of member, agent', 'key, no agent'), $no),
		'user, page'     => array_fill_keys(array('oauth of member', 'key, no agent'), $no_page),
		'app, drawing'   => array(),
		'app, page'      => array(),
		'guest, drawing' => array_fill_keys(array('writer', 'member', 'oauth of writer', 'oauth of member', 'oauth of member, agent', 'key, no agent'), $no),
		'guest, page'    => array_fill_keys(array('oauth of writer', 'oauth of member', 'key, no agent'), $no_page),
	);

	pg_assert_same(12, count($ran['api'] ?? array()), 'every kind of message and canvas ran: ' . json_encode($ran));

	foreach ($ran['api'] as $case => $answers) {
		list($kind, , $part) = explode(', ', $case);
		$expected = array_merge($all, $refused[$kind . ', ' . $part]);

		pg_assert_same($expected, $answers, 'the API: ' . $case);
		pg_assert_same(array_intersect_key($expected, array('writer' => 1, 'member' => 1)), $ran['panel'][$case], 'the panel: ' . $case);
	}

	pg_assert_same(true, $ran['locked, page'], 'a page is changed as its Undo is');
	pg_assert_same(array(true, array('restore', 4)), $ran['member, page'], 'the page\'s own file is written');
	pg_assert_same(403, $ran['reader, page'], 'a reader puts no page back');
	pg_assert_same('Locked', $ran['locked'], 'the writer reads why their own message is held');
	pg_assert_same(403, $ran['reader'], 'somebody who may not write in the channel');

	$signed = array('layers' => array(1), 'by' => array('id' => 7, 'kind' => 'app', 'handle' => 'helper'));
	$asked = array('by' => array('id' => 9, 'kind' => 'app', 'handle' => 'older'), 'picture' => 'pending', 'layers' => array(1));

	pg_assert_same(array(true, array('agent', $signed), array(array(10, 'canvas_edited')), 1), $ran['agent'], 'an agent\'s restore is its edit: signed, its author told');
	pg_assert_same(array(), $ran['agent of the writer'], 'the author who owns the application is not told of it');
	pg_assert_same(array(true, array('restore', $asked), array(), 1), $ran['agent, application\'s'], 'in an application\'s message a restore');
	pg_assert_same(array(true, array('restore', $asked), array(), 1), $ran['writer'], 'the writer\'s own stays a restore');
	pg_assert_same(array(false, null, array(), 0), $ran['no document'], 'nothing to sign: nothing is written');
}

// The panel's action leaves the rule to the writer, so the two cannot part.
function test_workspace_canvas_restore_panel_has_no_rule_of_its_own()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = substr($source, (int) strpos($source, "case 'ws_canvas_restore':"), 900);

	pg_assert_contains('ws_canvas_part_restore($viewer, $message,', $case);
	pg_assert_contains('ws_canvas_restore_may(', pg_test_function_source('ws_canvas_part_restore'));
	pg_assert_contains('ws_canvas_restore_may(', pg_test_function_source('ws_canvas_restore_parts'));

	foreach (array('ws_canvas_versions_offer', 'ws_canvas_joined_card') as $name) {
		pg_assert_contains('ws_canvas_restore_parts(', pg_test_function_source($name), $name . ' offers by the same rule');
	}

	$drawer = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');
	pg_assert_contains('listed.can_restore[row.part]', $drawer, 'the drawer offers each version by its part');
}
