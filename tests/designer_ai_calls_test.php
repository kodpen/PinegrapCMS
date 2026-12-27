<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The calls of the Page Design Studio's Assistant tab: a request is read by
 * the person who asked (includes/fn/designer_ai_calls.php). Every call that
 * takes an id of a request, a proposal, a console line or a picture is
 * listed with it, asks before anything is done, and answers an id that is
 * not open as one that is not there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');

// pg_design_ai_panel() and its gate under other names, over a small site
// held in $GLOBALS['calls']; what a call runs behind the gate is only noted.
function designer_ai_calls_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$copied = array('pg_design_ai_panel', 'pg_design_ai_call_ids', 'pg_design_ai_call_open', 'pg_design_ai_request_open', 'pg_design_ai_proposal_open', 'pg_design_ai_made_by', 'pg_design_ai_proposal_app',
		'pg_design_ai_left_in_channel', 'pg_design_ai_words_open', 'pg_design_ai_change_for', 'pg_design_ai_changes_for', 'pg_design_ai_card_change_only',
		'pg_design_ai_picture_open', 'pg_design_ai_linked_request');
	$ran = '$GLOBALS["calls"]["ran"][] = __FUNCTION__; ';
	$done = $ran . 'return array("ok" => true, "error" => "", "code" => "", "request" => array("waiting" => true), "proposal" => array("id" => $GLOBALS["calls"]["item"], "summary" => "the answer"), "pages" => array(array("id" => $GLOBALS["calls"]["item"], "summary" => "the answer")), "counts" => array(), "tree" => array(), "steps" => array(), "dropped" => array(), "removed" => array(), "place" => array(), "details" => array("page" => array(), "design" => array()));';
	$answers = array(
		'pg_design_ai_user_may'        => 'return func_get_arg(0)["role"] <= 1;',
		'pg_design_ai_may_use'         => 'return true;',
		'pg_design_ai_request'         => 'return $GLOBALS["calls"]["requests"][func_get_arg(0)] ?? null;',
		'pg_design_ai_proposal'        => 'return $GLOBALS["calls"]["proposals"][func_get_arg(0)] ?? null;',
		'pg_design_ai_set_rows'        => '$id = (int) func_get_arg(0); return array_values(array_filter($GLOBALS["calls"]["proposals"], function ($row) use ($id) { return $row["request_id"] === $id; }));',
		'ws_channel'                   => 'return $GLOBALS["calls"]["channels"][func_get_arg(0)] ?? null;',
		'db_item'                      => 'return preg_match("/ws_ai_requests WHERE id = \'(\d+)\'/", func_get_arg(0), $m) ? ($GLOBALS["calls"]["requests"][(int) $m[1]] ?? null) : null;',
		'db_value'                     => 'return preg_match("/FROM files WHERE id = \'(\d+)\'/", func_get_arg(0), $m) ? ($GLOBALS["calls"]["files"][(int) $m[1]] ?? null) : null;',
		'db_items'                     => '$GLOBALS["calls"]["sql"][] = func_get_arg(0); return $GLOBALS["calls"]["proposals"];',
		'pg_file_versions_ready'       => 'return true;',
		'pg_file_versions_newest'      => 'return array("user_id" => 3, "created_at" => 1000);',
		'pg_assistant_panel_studio_keep' => $ran,
		'pg_design_ai_workspace'       => 'return $GLOBALS["calls"]["workspace"];',
		'ws_rights'                    => 'return func_get_arg(0);',
		'ws_can_read_channel'          => 'return in_array(func_get_arg(0)["id"], func_get_arg(1)["readers"], true);',
		'pg_design_ai_request_present' => '$id = func_get_arg(0)["id"]; return array("id" => $id, "message_id" => 91, "status" => "answered", "waiting" => true, "prompt" => "the words", "answer" => "the answer", "error" => "why", "records" => array(1), "by" => "Asker", "requested_by" => 3, "work" => array("read"), "attachments" => array("file"), "mine" => true, "a_later_field" => "words", "proposals" => array(array("id" => 10 + $id, "summary" => "the answer", "words" => array("before", "after"))));',
		'pg_design_ai_page_problem'    => 'return "";',
		'pg_design_ai_agents'          => 'return array();',
		'pg_design_ai_tab_agent'       => 'return "ai";',
		'pg_design_ai_tab_state'       => 'return array("talk" => null, "lines" => array(), "requests" => array(), "more" => false);',
		'pg_design_ai_usage'           => 'return null;',
		'pg_design_ai_ready'           => 'return true;',
		'pg_design_ai_set_item'        => 'return func_get_arg(0);',
		'pg_design_ai_open_pages'      => 'return array();',
		'pg_design_ai_proposal_present' => 'return array("id" => func_get_arg(0)["id"], "summary" => "the answer");',
		'pg_design_ai_revertible'      => 'return false;',
		'pg_design_ai_apply_target_page' => 'return array();',
		'pg_design_ai_apply_target_editor' => 'return array();',
		'pg_design_ai_apply_plan'      => $done,
		'pg_design_ai_preview_answer'  => 'return array("status" => "success");',
		'pg_designer_tree_encode'      => 'return "{}";',
	);

	foreach (array('ask', 'picture_take', 'status', 'console_answer', 'cancel', 'compress', 'apply_to_editor', 'apply_to_page', 'browser_tree', 'browser_save',
		'dismiss', 'set', 'set_apply', 'set_revert', 'tab_act') as $name) {
		$answers['pg_design_ai_' . $name] = $done;
	}

	$answers['ws_design_browser_panel'] = $done;

	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function calls_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'calls_$1(', $code));
}

// Person 3 asked. Request 1 in a talk with an assistant, 2 in a public
// channel, 3 on a task, 4 in a note, 5 before the tab wrote into the talk, 7
// in a private channel person 8 reads too; proposal 10 + n is of request n,
// 16 an application's own. File 31 is the picture
// of proposal 11, 32 of proposal 12, 33 of none.
function designer_ai_calls_site()
{
	designer_ai_calls_load();
	$requests = array();
	$proposals = array();

	foreach (array(1 => array(70, 90, 0, 0), 2 => array(5, 91, 0, 0), 3 => array(70, 92, 8, 0), 4 => array(70, 93, 0, 8), 5 => array(0, 0, 0, 0), 7 => array(6, 94, 0, 0)) as $id => $at) {
		$requests[$id] = array('id' => $id, 'requested_by' => 3, 'channel_id' => $at[0], 'task_id' => $at[2], 'note_id' => $at[3], 'page_id' => 4, 'node_id' => '');
		$proposals[10 + $id] = array('id' => 10 + $id, 'request_id' => $id, 'requested_by' => 3, 'channel_id' => $at[0], 'message_id' => $at[1], 'page_id' => 4, 'agent' => 'claude', 'app_id' => 40 + $id, 'ops' => '[]');
	}

	$proposals[16] = array('id' => 16, 'request_id' => 0, 'requested_by' => 3, 'channel_id' => 0, 'message_id' => 0, 'page_id' => 4, 'agent' => 'app', 'app_id' => 46, 'ops' => '[]');
	$base = defined('PATH') ? (string) PATH : '/';

	foreach (array(31 => 11, 32 => 12) as $file => $proposal) {
		$proposals[$proposal]['ops'] = json_encode(array(array('op' => 'update', 'node' => 'sd_3', 'attrs' => array('src' => $base . 'drawn-' . $file . '.png'))));
	}

	$GLOBALS['calls'] = array('item' => 12, 'workspace' => true, 'ran' => array(), 'sql' => array(), 'requests' => $requests, 'proposals' => $proposals,
		'files' => array(31 => 'drawn-31.png', 32 => 'drawn-32.png', 33 => 'drawn-33.png'),
		'channels' => array(70 => array('id' => 70, 'kind' => 'assistant'), 5 => array('id' => 5, 'kind' => 'public', 'readers' => array()),
			6 => array('id' => 6, 'kind' => 'private', 'readers' => array(3, 8))));
}

// One call with an id: its answer, and what it ran behind the gate.
function designer_ai_calls_ask($sub, $field, $id, $person)
{
	designer_ai_calls_site();
	$answer = calls_pg_design_ai_panel($sub, array($field => $id, 'agent' => 'ai', 'call_id' => 'w1', 'version' => 1, 'page_id' => 4), $person);

	return array('answer' => $answer, 'ran' => $GLOBALS['calls']['ran']);
}

// Every call with the id it takes, but the one that only leaves the card out.
function designer_ai_calls_taking()
{
	$out = array();

	foreach (pg_design_ai_call_ids() as $sub => $ids) {
		foreach ($ids as $field => $who) {
			if ($who !== 'left_out') {
				$out[$sub] = array($field, $who);
			}
		}
	}

	return $out;
}

// The part of the dispatcher that runs one call: case label => its lines.
function designer_ai_calls_cases()
{
	$source = pg_test_function_source('pg_design_ai_panel');
	$cases = array();
	$open = array();

	foreach (explode("\n", substr($source, strpos($source, 'switch ($sub)'))) as $line) {
		if (preg_match("/^        case '([a-z_]+)':/", $line, $m)) {
			$open = (isset($label) && ($label === count($cases))) ? array_merge($open, array($m[1])) : array($m[1]);
			$cases[$m[1]] = '';
			$label = count($cases);
			continue;
		}

		$label = -1;

		foreach ($open as $name) {
			$cases[$name] .= $line . "\n";
		}
	}

	return $cases;
}

// Each call on a request of the asker's talk, task or note, by another
// designer: nothing is run, and the answer is that of an id not there.
function test_designer_ai_calls_read_by_the_asker()
{
	$other = array('id' => 4, 'role' => 1);
	$ids = array('words' => array(1, 3, 4, 5, 7), 'changes' => array(1, 3, 4, 5), 'own' => array(1, 2, 3, 4, 5, 7), 'own_or_none' => array(1, 2, 3, 4, 5, 7), 'proposal' => array(11, 13, 14, 15), 'picture' => array(31, 33));
	$taking = designer_ai_calls_taking();
	pg_assert_same(17, count($taking), 'the calls that take an id');

	foreach ($taking as $sub => $take) {
		$missing = designer_ai_calls_ask($sub, $take[0], 999, $other);
		pg_assert_same(array('status' => 'error', 'message' => lang('The request was not found.')), $missing['answer'], $sub . ': not there');
		pg_assert_same(array(), $missing['ran'], $sub . ': not there, nothing run');

		foreach ($ids[$take[1]] as $id) {
			pg_assert_same($missing, designer_ai_calls_ask($sub, $take[0], $id, $other), $sub . ' ' . $id);
		}
	}
}

// The person who asked goes on with every call, from any window.
function test_designer_ai_calls_asker_goes_on()
{
	$own = array('words' => array(1, 2, 3, 4, 5, 7), 'changes' => array(1, 2, 3, 4, 5, 7), 'own' => array(1), 'own_or_none' => array(1, 0), 'proposal' => array(11, 12, 13, 14, 15, 16, 17), 'picture' => array(31, 32, 33));

	foreach (designer_ai_calls_taking() as $sub => $take) {
		foreach ($own[$take[1]] as $id) {
			$done = designer_ai_calls_ask($sub, $take[0], $id, array('id' => 3, 'role' => 1));
			pg_assert_same('success', $done['answer']['status'], $sub . ' ' . $id);
			pg_assert_same(2, min(2, count($done['ran'])), $sub . ' ' . $id . ' is run');
		}
	}
}

// A proposal left in a channel, and one an application made by itself, stay
// open to the designers.
function test_designer_ai_calls_left_in_a_channel()
{
	$left = array('words' => array(2), 'changes' => array(2, 7), 'own' => array(), 'own_or_none' => array(), 'proposal' => array(12, 16, 17), 'picture' => array(32));

	foreach (designer_ai_calls_taking() as $sub => $take) {
		foreach ($left[$take[1]] as $id) {
			pg_assert_same('success', designer_ai_calls_ask($sub, $take[0], $id, array('id' => 4, 'role' => 1))['answer']['status'], $sub . ' ' . $id);
			// A role below a designer is refused as before.
			pg_assert_same(array('answer' => array('status' => 'error', 'message' => lang('Permission denied.')), 'ran' => array()),
				designer_ai_calls_ask($sub, $take[0], $id, array('id' => 6, 'role' => 2)), $sub . ' ' . $id . ': a content role');
		}
	}

	// A channel that is gone leaves nothing open.
	designer_ai_calls_site();
	$GLOBALS['calls']['channels'] = array();
	pg_assert_false(calls_pg_design_ai_proposal_open(array('id' => 4, 'role' => 1), $GLOBALS['calls']['proposals'][12]));
}

// The list opened with a proposal's id: the card of an open one joins it,
// another's is left out as one that is not there.
function test_designer_ai_calls_state_leaves_out()
{
	foreach (array(11 => 0, 13 => 0, 14 => 0, 999 => 0, 12 => 1, 17 => 1) as $id => $cards) {
		pg_assert_same($cards, count(designer_ai_calls_ask('ai_state', 'proposal_id', $id, array('id' => 4, 'role' => 1))['answer']['requests']), 'proposal ' . $id);
	}
}

// Outside a public channel the words of a request go to who reads the
// channel; the change on the page stays in sight and to be applied by every
// designer.
function test_designer_ai_calls_words_by_the_channel()
{
	$closed = array('id' => 17, 'summary' => '', 'words' => array('before', 'after'));
	$card = designer_ai_calls_ask('ai_state', 'proposal_id', 17, array('id' => 4, 'role' => 1))['answer']['requests'][0];
	pg_assert_same(array('id' => 7, 'message_id' => 0, 'status' => 'answered', 'waiting' => false, 'prompt' => lang('A channel you do not read'), 'answer' => '', 'error' => '',
		'records' => null, 'by' => '', 'requested_by' => 0, 'work' => array(), 'attachments' => array(), 'mine' => false, 'a_later_field' => '', 'proposals' => array($closed), 'linked' => true), $card);

	// Who reads the channel, and any designer for a public one: the words.
	foreach (array(17 => array(3, 8), 12 => array(3, 4, 8)) as $id => $people) {
		foreach ($people as $person) {
			pg_assert_same('the words', designer_ai_calls_ask('ai_state', 'proposal_id', $id, array('id' => $person, 'role' => 1))['answer']['requests'][0]['prompt'], $id . ' ' . $person);
		}
	}

	pg_assert_same('success', designer_ai_calls_ask('ai_status', 'request_id', 7, array('id' => 8, 'role' => 1))['answer']['status']);

	// The calls that answer the change answer it without the words too.
	designer_ai_calls_site();

	foreach (array('ai_apply_page' => 'proposal', 'ai_check_save' => 'proposal', 'ai_dismiss' => 'proposal', 'ai_set' => 'pages', 'ai_set_apply' => 'pages', 'ai_set_revert' => 'pages') as $sub => $in) {
		foreach (array(4 => '', 8 => 'the answer') as $person => $summary) {
			$GLOBALS['calls']['item'] = 17;
			$answer = calls_pg_design_ai_panel($sub, array('proposal_id' => 17, 'request_id' => 7), array('id' => $person, 'role' => 1));
			pg_assert_same($summary, ($in === 'pages') ? $answer['pages'][0]['summary'] : $answer['proposal']['summary'], $sub . ' ' . $person);
		}
	}

	// With the Workspace off nobody reads a channel of it but the asker.
	$GLOBALS['calls']['workspace'] = false;
	pg_assert_false(calls_pg_design_ai_words_open(array('id' => 8, 'role' => 1), $GLOBALS['calls']['proposals'][17], $GLOBALS['calls']['requests'][7]));
}

// An application asks with its owner and its own id: its own proposals.
function test_designer_ai_calls_application()
{
	designer_ai_calls_site();
	pg_assert_true(calls_pg_design_ai_proposal_open(array('id' => 4, 'role' => 1, 'app_id' => 41), $GLOBALS['calls']['proposals'][11]));
	pg_assert_false(calls_pg_design_ai_proposal_open(array('id' => 4, 'role' => 1, 'app_id' => 43), $GLOBALS['calls']['proposals'][11]));
	pg_assert_false(calls_pg_design_ai_proposal_open(array('id' => 4, 'role' => 1, 'app_id' => 0), array('app_id' => 0) + $GLOBALS['calls']['proposals'][11]));
	// The words of its own as well: it wrote them.
	pg_assert_true(calls_pg_design_ai_words_open(array('id' => 4, 'role' => 1, 'app_id' => 47), $GLOBALS['calls']['proposals'][17], $GLOBALS['calls']['requests'][7]));
	pg_assert_false(calls_pg_design_ai_words_open(array('id' => 4, 'role' => 1, 'app_id' => 43), $GLOBALS['calls']['proposals'][17], $GLOBALS['calls']['requests'][7]));
}

// The three places that name the tab's calls and the list with their ids
// hold the same calls; one that is not listed is not run.
function test_designer_ai_calls_all_listed()
{
	$listed = array_keys(pg_design_ai_call_ids());
	sort($listed);

	$cases = array_keys(designer_ai_calls_cases());
	sort($cases);
	pg_assert_same($listed, $cases, 'pg_design_ai_panel()');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	preg_match("/in_array\(\\\$sub, array\(('ai_state'.*?)\), true\)/s", $panel, $m);
	preg_match_all("/'(ai_[a-z_]+)'/", $m[1] ?? '', $sent);
	sort($sent[1]);
	pg_assert_same($listed, $sent[1], 'includes/panel/designer.php');

	// The calls answered beside the dispatcher take no id of a request.
	preg_match_all("/case '(ai_[a-z_]+)'/", $panel, $beside);
	pg_assert_same(array('ai_site_add', 'ai_photo_keep'), $beside[1], 'a new call goes into pg_design_ai_panel()');

	preg_match_all("/'(ai_[a-z_]+)'/", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php'), $cache);
	$known = array_values(array_intersect(array_unique($cache[1]), array_merge($listed, $beside[1])));
	sort($known);
	$all = array_merge($listed, $beside[1]);
	sort($all);
	pg_assert_same($all, $known, 'includes/fn/page_cache.php');

	designer_ai_calls_site();
	pg_assert_same('error', calls_pg_design_ai_panel('ai_new_call', array(), array('id' => 3, 'role' => 1))['status']);
	pg_assert_same(array(), $GLOBALS['calls']['ran']);
}

// A field a call reads is either one that names nothing of a request or
// listed with who may use it: a new id that is not asked about fails here.
function test_designer_ai_calls_every_id_asked()
{
	// page_id and node_id are the canvas's, kind and id the file picker's,
	// before and line a line of the person's own talk; call_id goes with
	// request_id.
	$plain = array('page_id', 'node_id', 'scope', 'agent', 'prompt', 'tree_json', 'mode', 'attachments', 'console_json', 'fix', 'findings_json', 'size',
		'kind', 'id', 'version', 'picture', 'call_id', 'outcome', 'rows_json', 'before', 'line', 'details_json', 'result_json', 'look', 'look_picture', 'screen_view', 'screen_picture');
	$ids = pg_design_ai_call_ids();

	// The shared component open on its own, for the words of a refusal.
	$plain[] = 'component_id';

	foreach (designer_ai_calls_cases() as $sub => $body) {
		preg_match_all("/\\\$request\['([a-z_]+)'\]/", $body, $m);
		$taken = array_values(array_unique(array_diff($m[1], $plain)));
		$known = array_keys($ids[$sub]);
		sort($taken);
		sort($known);
		pg_assert_same($known, $taken, $sub . ' lists the ids it reads');
		pg_assert_same(0, preg_match('/\$request\b(?!\[\')/', $body), $sub . ' hands the whole body to nothing');
		pg_assert_true(!in_array('id', $m[1], true) || ($sub === 'ai_attach_check'), $sub . ' names its id by what it is of');
	}

	// Asked before the first thing the dispatcher does.
	$source = pg_test_function_source('pg_design_ai_panel');
	$gate = strpos($source, 'if (!pg_design_ai_call_open($user, $sub, $request))');
	pg_assert_true(($gate !== false) && ($gate < strpos($source, 'pg_assistant_panel_studio_keep(')) && ($gate < strpos($source, 'switch ($sub)')));
}

// The search for a picture's proposal never reads the editors' own changes.
function test_designer_ai_calls_picture_search()
{
	designer_ai_calls_site();
	calls_pg_design_ai_picture_open(array('id' => 4, 'role' => 1), 32);
	pg_assert_contains(PG_DESIGN_AI_ROWS, $GLOBALS['calls']['sql'][0]);
	pg_assert_contains("LIKE '%drawn-32.png%'", $GLOBALS['calls']['sql'][0]);
}
