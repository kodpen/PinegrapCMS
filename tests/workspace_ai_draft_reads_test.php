<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the drafts an assistant reads for the person who asked
 * (includes/workspace/ai_draft_reads.php): who is given a draft and who is told
 * the words of "there is none", in which windows the word "drafts" is there,
 * how a row is marked, and that Claude's route holds to the asker.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_ai_draft_reads_people()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ai_draft_reads_run.php') . ' 2>&1');
		$marker = strrpos($output, '@@RESULT@@');
		$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		pg_assert_true(is_array($result), 'the helper answers: ' . substr($output, 0, 600));
	}

	return (array) $result;
}

// A saved-for-later submission: as edit_submitted_form.php opens it.
function test_workspace_ai_draft_reads_submissions_follow_the_screen()
{
	$people = workspace_ai_draft_reads_people();
	$none = array('drafts' => array(), 'drafts_note' => WS_AI_DRAFT_READS_NONE);

	foreach (array('administrator', 'designer', 'manager', 'contributor', 'erp_reads_only') as $name) {
		pg_assert_same(array(9), array_column($people[$name]['submissions']['drafts'], 'id'), $name . ' is given the draft');
		pg_assert_same('Draft', $people[$name]['submissions']['drafts'][0]['mark'], $name . ': marked');
	}

	foreach (array('other_folder', 'without_module', 'disabled', 'taken_away') as $name) {
		pg_assert_same($none, $people[$name]['submissions'], $name . ' is told there is none');
	}

	pg_assert_same($none, $people['no_form'], 'a form that is not there is answered with the same words');
}

function test_workspace_ai_draft_reads_invoices_follow_the_screen()
{
	$people = workspace_ai_draft_reads_people();
	$none = array('drafts' => array(), 'drafts_note' => WS_AI_DRAFT_READS_NONE);

	foreach (array('administrator', 'manager', 'contributor') as $name) {
		pg_assert_same(array(9), array_column($people[$name]['invoices']['drafts'], 'id'), $name . ' is given the draft');
	}

	foreach (array('without_module', 'erp_reads_only', 'disabled') as $name) {
		pg_assert_same($none, $people[$name]['invoices'], $name . ' is told there is none');
	}

	pg_assert_same(null, $people['next_page'], 'a later page does not tell them again');
	pg_assert_same(null, $people['by_status'], 'a list asked by status answers by status');
}

// A change that waits is its editor's and the approver's, nobody else's.
function test_workspace_ai_draft_reads_waiting_change_is_the_editors_and_the_approvers()
{
	$people = workspace_ai_draft_reads_people();

	foreach (array('administrator', 'designer') as $name) {
		pg_assert_same(array(5, 3, 1), $people[$name]['changes'], $name . ' decides: every waiting change of a page that is there');
	}

	pg_assert_same(array(1), $people['contributor']['changes'], 'their own, on a page whose folder they may still edit');
	pg_assert_same(array(), $people['manager']['changes'], 'a manager is neither its editor nor its approver');
	pg_assert_same(array(), $people['other_folder']['changes'], 'their own change on a page they may no longer edit');
	pg_assert_same(array(), $people['disabled']['changes']);
	pg_assert_same(array(), $people['narrow_app']['changes'], 'an application without the pages permission');
	pg_assert_same(array(), $people['taken_away']['changes'], 'asked again after the right was taken');
	pg_assert_same(array('changes' => array(), 'proposal' => null), $people['narrow_assistant'], 'Pinegrap AI\'s own application without the pages permission');
	pg_assert_same('Waiting for approval', $people['contributor']['mark']);
	pg_assert_same(array(array('what' => 'Text', 'now' => 'old words', 'proposed' => 'NEW WORDS')), $people['contributor']['words']);
}

function test_workspace_ai_draft_reads_studio_proposal_is_its_talks()
{
	$people = workspace_ai_draft_reads_people();

	pg_assert_same('s34', $people['administrator']['proposal']);
	pg_assert_same(array('121' => array('s34')), $people['administrator']['told'], 'told under its answer');

	foreach (array('manager', 'contributor', 'without_module', 'disabled', 'narrow_app') as $name) {
		pg_assert_same(null, $people[$name]['proposal'], $name . ' may not use the Studio');
		pg_assert_same(array(), $people[$name]['told'], $name . ' is not told of it');
	}

	foreach ($people as $name => $given) {
		if (isset($given['told'])) {
			pg_assert_same(null, $given['older'], $name . ': before the last New conversation');
			pg_assert_same(null, $given['not_theirs'], $name . ': another talk\'s');
			pg_assert_same(null, $given['editors_row'], $name . ': an editor\'s waiting change is no card');
			pg_assert_same(null, $given['none'], $name);
		}
	}
}

function test_workspace_ai_draft_reads_handle()
{
	pg_assert_same('s34', ws_ai_card_handle('s', 34));
	pg_assert_same(array('letter' => 's', 'id' => 34, 'n' => 0), ws_ai_card_handle_parse('S34'));
	pg_assert_same(null, ws_ai_card_handle_parse('s34.1'));
	pg_assert_same(null, ws_change_new_replaces('s34'), 'a Studio proposal is not replaced by a record\'s card');
}

// The word is there in the person's own windows alone.
function test_workspace_ai_draft_reads_only_in_the_persons_own_windows()
{
	$own = array('kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 3);

	foreach (array('talk', 'canvas', 'studio') as $kind) {
		pg_assert_true(ws_ai_draft_reads_window_of($kind, array('requested_by' => 3), $own), $kind);
		pg_assert_false(ws_ai_draft_reads_window_of($kind, array('requested_by' => 4), $own), $kind . ' of somebody else');
	}

	foreach (array('channel', 'task', 'note', 'job', '') as $kind) {
		pg_assert_false(ws_ai_draft_reads_window_of($kind, array('requested_by' => 3), $own), $kind);
	}

	pg_assert_false(ws_ai_draft_reads_window_of('talk', array('requested_by' => 3), null), 'a channel that is gone');
	pg_assert_false(ws_ai_draft_reads_window_of('talk', array('requested_by' => 0), array('created_by' => 0)), 'nobody asked');

	$tools = array();

	foreach (array('read_posts', 'read_site', 'read_module', 'read_card') as $name) {
		$tools[] = array('type' => 'function', 'function' => array('name' => $name, 'parameters' => array('type' => 'object', 'properties' => (object) array('kind' => array('type' => 'string')))));
	}

	$told = ws_ai_draft_reads_added($tools);

	foreach (array(0, 1, 2) as $i) {
		$properties = (array) $told[$i]['function']['parameters']['properties'];
		pg_assert_same(array('kind', 'drafts'), array_keys($properties));
		pg_assert_same('boolean', $properties['drafts']['type']);
	}

	pg_assert_same($tools[3], $told[3], 'any other tool as it was');
	pg_assert_contains('ws_ai_draft_reads_told($tools, $row)', pg_test_function_source('ws_ai_tools'));
}

function test_workspace_ai_draft_reads_marks()
{
	$now = strtotime('2026-12-10 12:00:00');
	$mark = function ($key, $row) use ($now) {
		return ws_ai_draft_reads_mark($key, $row, $now);
	};

	pg_assert_same('Draft', $mark('pages', array('draft' => true)));
	pg_assert_same('Scheduled', $mark('pages', array('draft' => true, 'publish_at' => $now + 60)));
	pg_assert_same('', $mark('pages', array('draft' => false)));
	pg_assert_same('Waiting for approval', $mark('comments', array('status' => 'pending')));
	pg_assert_same('Scheduled', $mark('comments', array('status' => 'scheduled')));
	pg_assert_same('', $mark('comments', array('status' => 'published')));
	pg_assert_same('Scheduled', $mark('offers', array('enabled' => true, 'start_date' => '2026-12-11')));
	pg_assert_same('', $mark('offers', array('enabled' => true, 'start_date' => '2026-12-10')));
	pg_assert_same('Draft', $mark('calendar_events', array('published' => false)));
	pg_assert_same('Draft', $mark('form_submissions', array('complete' => false)));
	pg_assert_same('', $mark('form_submissions', array('complete' => true)));
	pg_assert_same('Draft', $mark('sms_campaigns', array('status' => 'draft')));
	pg_assert_same('Scheduled', $mark('campaigns', array('status' => 'ready', 'send_at' => '2026-12-11T10:00:00+00:00')));
	pg_assert_same('', $mark('campaigns', array('status' => 'ready', 'send_at' => '2026-12-09T10:00:00+00:00')));
	pg_assert_same('Not sent', $mark('campaigns', array('status' => 'paused', 'send_at' => null)));
	pg_assert_same('Draft', $mark('purchase_orders', array('status' => 'draft')));
	pg_assert_same('', $mark('orders', array('status' => 'complete')));

	$body = ws_ai_draft_reads_marked('quotes', array('data' => array(array('id' => 1, 'status' => 'draft'), array('id' => 2, 'status' => 'open'))), $now);
	pg_assert_same(array(array('mark' => 'Draft', 'id' => 1, 'status' => 'draft'), array('id' => 2, 'status' => 'open')), $body['data'], 'no row lost, the draft marked');
}

// Each half reads through the same functions, and the word is asked first.
function test_workspace_ai_draft_reads_doors()
{
	foreach (array('ws_ai_reads_read', 'ws_ai_module_reads_read', 'ws_ai_posts_tool_run') as $door) {
		pg_assert_contains('ws_ai_draft_reads_asked($row, $args)', pg_test_function_source($door), $door);
	}

	pg_assert_contains("\$out['draft'] = true", pg_test_function_source('pg_design_ai_tool_run'), 'read_page says a draft is one');

	// Pinegrap AI and Claude read a card through one door.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');
	$run = pg_test_function_source('ws_talk_kept_card_read');
	pg_assert_contains("=== 's'", $run);
	pg_assert_true(strpos($run, "=== 's'") < strpos($run, 'ws_ai_card_read('), 'a channel is refused a Studio proposal before it is read');

	foreach (array('ws_ai_card_tool_run', 'ws_api_claude_talk_card') as $door) {
		pg_assert_contains('ws_ai_card_read_for($row,', pg_test_function_source($door), $door);
	}

	$claude = pg_test_function_source('ws_api_claude_drafts');

	foreach (array('ws_api_claude_guard(', 'ws_api_claude_request_for_caller(', 'ws_ai_draft_reads_window(', "ws_ai_viewer((int) \$row['requested_by'])", 'api_fail_not_found(') as $call) {
		pg_assert_contains($call, $claude);
	}

	pg_assert_same(array('talk', 'canvas', 'studio'), ws_assistant_claude_routes()['workspace.claude.requests.drafts']['kinds']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
	pg_assert_same(0, preg_match('/function_exists\(|is_callable\(/', $source), 'no right is chosen by whether a function is loaded');
}
