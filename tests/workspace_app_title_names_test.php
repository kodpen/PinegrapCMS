<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the title of a flow's request to approve a change
 * (includes/workspace/app_titles.php): what an application reads names a
 * record only with the scope that reads it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A folder's title, as the flow writes it.
function workspace_app_title_names_test_title($name = 'Zelda')
{
	return lang(array('string' => 'Approve the change: {var:1}', 'vars' => '“' . $name . '” (' . ws_change_types()['folder']['label'] . ')'));
}

// Read for a manager, whom no kind of change is closed to.
function workspace_app_title_names_test_person()
{
	return array('id' => 1, 'role' => 0, 'member' => true) + array_fill_keys(array_filter(array_column(ws_change_types(), 'right')), true) + array('contacts' => true);
}

function workspace_app_title_names_test_read($text, $scopes)
{
	return ws_app_text_as_read($text, $scopes, workspace_app_title_names_test_person());
}

function workspace_app_title_names_test_answer($answer, $scopes)
{
	return ws_app_answer_as_read($answer, $scopes, workspace_app_title_names_test_person());
}

function test_workspace_app_title_names_a_title()
{
	$title = workspace_app_title_names_test_title();
	$neutral = lang('A flow asks to approve a change');
	$without = array('workspace:read', 'tasks:read');

	pg_assert_same($title, workspace_app_title_names_test_read($title, null), 'a person');
	pg_assert_same($title, workspace_app_title_names_test_read($title, array('workspace:read', 'pages:read')), 'with the scope, as today');
	pg_assert_same($neutral, workspace_app_title_names_test_read($title, $without), 'the neutral title whole');
	pg_assert_same($neutral, workspace_app_title_names_test_read($title, array()));
	pg_assert_same('Paint the wall', workspace_app_title_names_test_read('Paint the wall', array()));

	// The name may hold what looks like another kind's end.
	$named = workspace_app_title_names_test_title('Zelda” (' . ws_change_types()['page']['label'] . ') “x');
	pg_assert_same($neutral, workspace_app_title_names_test_read($named, $without));

	// A kind that cannot be told, a title cut short.
	pg_assert_same($neutral, workspace_app_title_names_test_read('Approve the change: “Zelda” (Something else)', array('pages:read')));
	pg_assert_same($neutral, workspace_app_title_names_test_read(mb_substr($title, 0, -3), array('pages:read')));

	// A record without a name of its own.
	$numbered = lang(array('string' => 'Approve the change: {var:1}', 'vars' => ws_change_types()['folder']['label'] . ' #7'));
	pg_assert_same($numbered, workspace_app_title_names_test_read($numbered, array()), 'kind and number');
}

function test_workspace_app_title_names_in_a_text()
{
	$title = workspace_app_title_names_test_title();
	$neutral = lang('A flow asks to approve a change');
	$body = '**' . $title . "**\n\nFlow “x” proposes this change.\nChange “Zelda”: Name → “Zelda two”";

	pg_assert_same('**' . $neutral . '**', workspace_app_title_names_test_read($body, array('workspace:read')), 'its words name the record too');
	pg_assert_same($body, workspace_app_title_names_test_read($body, array('pages:read')));
	pg_assert_same('Approved: **' . $neutral . '** — Ada', workspace_app_title_names_test_read('Approved: **' . $title . '** — Ada', array()));
	pg_assert_same('The approval request “' . $neutral . '”', workspace_app_title_names_test_read('The approval request “' . $title . '” was approved.', array()));
	pg_assert_same('The approval request “' . $title . '” was approved.', workspace_app_title_names_test_read('The approval request “' . $title . '” was approved.', array('pages:read')));

	// On one line, as a discussion's name and a list's line hold it.
	$line = $title . ' Flow “x” proposes this change. Change “Zelda” (' . ws_change_types()['folder']['label'] . '): Name → “Zelda two”';
	pg_assert_same($line, workspace_app_title_names_test_read($line, array('pages:read')));
	pg_assert_same($neutral, workspace_app_title_names_test_read($line, array('workspace:read')));
	$trick = workspace_app_title_names_test_title('x” (' . ws_change_types()['product']['label'] . ') Zelda');
	pg_assert_same($neutral, workspace_app_title_names_test_read($trick . ' and on', array('products:read')), 'every kind it shows is read');

	// Two titles in one text.
	$two = 'Approved: **' . $title . '** — Ada; **' . $title . '** — Bo';
	pg_assert_same('Approved: **' . $neutral . '** — Ada; **' . $neutral . '** — Bo', workspace_app_title_names_test_read($two, array()));

	// With the scope of the record, and not of the one a value names.
	$types = ws_change_types();
	$tried = 0;

	foreach ($types as $type => $about) {
		$own = array(ws_change_own_scope($about));

		foreach ($about['fields'] as $name => $field) {
			$kind = ws_change_names_kind($type, $name, $field);

			if (($kind === '') || ws_change_kind_read($kind, $own) || (count(array_keys(array_column($types, 'label'), $about['label'])) > 1)) {
				continue;
			}

			$tried++;
			$valued = lang(array('string' => 'Approve the change: {var:1}', 'vars' => '“Zelda” (' . $about['label'] . ')'));
			$words = $field[2] . ' → “Secret”';
			pg_assert_same('**' . $valued . '**', ws_app_text_as_read('**' . $valued . "**\n\n" . $words, $own, false), $type . '.' . $name);
			pg_assert_same($neutral, ws_app_text_as_read($valued . ' ' . $words, $own, false), $type . '.' . $name . ' on one line');
		}
	}

	pg_assert_true($tried > 0);

	$numbered = lang(array('string' => 'Approve the change: {var:1}', 'vars' => $types['folder']['label'] . ' #7'));
	pg_assert_same('**' . $numbered . '**', workspace_app_title_names_test_read('**' . $numbered . "**\n\nName → “Secret”", array()));
	pg_assert_same($neutral, workspace_app_title_names_test_read($numbered . ' Name → “Secret”', array()));
	pg_assert_same($numbered, workspace_app_title_names_test_read($numbered . "\nName → “Secret”", array()));
}

// A text written in any language the product ships reads the same.
function test_workspace_app_title_names_every_language()
{
	$found = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*', GLOB_ONLYDIR) as $folder) {
		foreach (glob($folder . '/*.json') as $file) {
			$words = json_decode((string) file_get_contents($file), true);

			if (isset($words['Approve the change: {var:1}'])) {
				$found++;
				$text = str_replace('{var:1}', '“Zelda” (X)', $words['Approve the change: {var:1}']);
				pg_assert_same(lang('A flow asks to approve a change'), workspace_app_title_names_test_read($text, array()), basename($folder));
			}
		}
	}

	pg_assert_true($found >= 4);
}

function test_workspace_app_title_names_an_answer()
{
	$title = workspace_app_title_names_test_title();
	$answer = array('data' => array(array('id' => 4, 'title' => $title, 'text' => 'Change “Zelda”: Name → “Zelda two”', 'asker' => 'Ada'), array('title' => 'Paint', 'text' => 'Zelda paints')));
	$read = workspace_app_title_names_test_answer($answer, array('workspace:read'));

	pg_assert_same(array('id' => 4, 'title' => lang('A flow asks to approve a change'), 'text' => '', 'asker' => 'Ada'), $read['data'][0]);
	pg_assert_same($answer['data'][1], $read['data'][1], 'another text is left as it is');
	pg_assert_same($answer, workspace_app_title_names_test_answer($answer, array('pages:read')), 'with the scope');
	pg_assert_same($answer, workspace_app_title_names_test_answer($answer, null), 'a person');

	$object = (object) array('title' => $title);
	pg_assert_same(false, strpos(json_encode(workspace_app_title_names_test_answer(array('x' => $object), array())), 'Zelda'));
	pg_assert_contains('Zelda', $object->title, 'the thing read is not changed');
}

// Everything an application is given goes through the one reading.
function test_workspace_app_title_names_wired()
{
	foreach (array('api_send' => 'ws_app_answer_as_read(', 'api_webhook_enqueue' => 'ws_app_answer_as_read(', 'ws_rows_as_read' => 'ws_titles_as_read(',
		'ws_change_scoped_message' => 'ws_app_text_as_read(', 'ws_channel_export_collect' => 'ws_titles_as_read(', 'ws_api_channel_export' => 'ws_titles_as_read(',
		'ws_forward_to_note_check' => 'ws_forward_body_as_read(') as $function => $call) {
		pg_assert_contains($call, pg_test_function_source($function), $function);
	}
}

// A tag in the words of a missing row is whole or left out.
function test_workspace_app_title_names_a_cut_tag()
{
	foreach (array('key', 'id') as $by) {
		$text = ws_step_row_missing_text($by, str_repeat('a', 52) . '<#contact:12>', 'Stock');

		pg_assert_same(false, strpos($text, '<#'), $by);
		pg_assert_contains(str_repeat('a', 52), $text);
		pg_assert_contains('<#contact:12>', ws_step_row_missing_text($by, 'x <#contact:12>', 'Stock'));
	}
}

// A row of the daily summary gives the title in quotes: the rows after it
// are read whatever the scopes, and a name that holds such a quote is not cut.
function test_workspace_app_title_in_a_row_leaves_the_other_rows()
{
	$label = ws_change_types()['contact_group']['label'];
	$last = "\n- [waiting] An agent's question waits for an answer: today. <#message:9>";

	foreach (array('Zelda Quux', 'Zelda") Quux') as $name) {
		$row = '- [waiting] An approval asked for ("%s") waits for an answer: 3 days. <#message:8>' . $last;
		$title = lang(array('string' => 'Approve the change: {var:1}', 'vars' => '“' . $name . '” (' . $label . ')'));

		pg_assert_same(sprintf($row, $title), workspace_app_title_names_test_read(sprintf($row, $title), array('workspace:read', 'contact_groups:read')));
		pg_assert_same(sprintf($row, lang('A flow asks to approve a change')), workspace_app_title_names_test_read(sprintf($row, $title), array('workspace:read')));
		pg_assert_same(sprintf($row, lang('A flow asks to approve a change')), workspace_app_title_names_test_read(sprintf($row, mb_substr($title, 0, 30) . '…'), array('workspace:read')));
	}
}
