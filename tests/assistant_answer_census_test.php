<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The census of what an assistant answer carries
 * (docs/memory/workspace/assistant-answer-census.md): one row a thing, one
 * column a place that draws the talk, each cell saying whether the person
 * finishes it there, is linked on, or meets a dead end filed as a bug issue.
 * These tests read the table and lay the code against it: every card shape
 * ws_changes_map() makes and every piece ws_talk_extras() puts under an
 * answer has its row, so a shape added later fails until it is placed; and
 * a proposed change is never left out of a place.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * The places that draw an answer, as the table's columns name them.
 *
 * @return string[]
 */
function assistant_answer_census_places()
{
	return array('Panel', 'Workspace', 'Channel', 'Studio', 'Canvas tab', 'Dashboard');
}

/**
 * The census table, read from its memory file.
 *
 * @return array thing => place => cell
 */
function assistant_answer_census_table()
{
	$text = (string) file_get_contents(dirname(__DIR__) . '/docs/memory/workspace/assistant-answer-census.md');
	$head = null;
	$rows = array();

	foreach (preg_split('/\R/', $text) as $line) {
		if (strpos($line, '|') !== 0) {
			continue;
		}

		$cells = array_map('trim', explode('|', trim($line, " |")));

		if ($head === null) {
			$head = $cells;
			continue;
		}

		if (preg_match('/^-+$/', $cells[0])) {
			continue;
		}

		$thing = trim($cells[0], '`');
		$rows[$thing] = array();

		foreach (array_slice($head, 1) as $i => $place) {
			$rows[$thing][$place] = $cells[$i + 1] ?? '';
		}
	}

	return array('head' => (array) $head, 'rows' => $rows);
}

/**
 * The card shapes a proposed change takes: a record's change (every kind of
 * ws_change_types()), each type ws_changes_map() handles that is no record
 * kind, and each action it handles that no kind lists.
 *
 * @return string[]
 */
function assistant_answer_census_change_shapes()
{
	// The agenda's kinds, the content kinds (a menu item) and a subscription's
	// stand in files of their own.
	$kinds = pg_test_ws_change_types() + ws_ai_agenda_kinds(true) + ws_ai_content_kinds() + array('subscription' => ws_subscription_kind(ws_ai_store_scopes()['subscription']));
	$actions = array();

	// The Workspace's kinds (an e-mail answer, a conversation's status) are
	// listed only with their tables there; their scopes name them always.
	$kinds += ws_ai_wk_scopes();

	foreach ($kinds as $kind) {
		foreach ((array) ($kind['actions'] ?? array()) as $action) {
			$actions[(string) $action] = true;
		}
	}

	$source = pg_test_function_source('ws_changes_map');
	$shapes = array('record');

	preg_match_all("/\\\$type === '([a-z_]+)'/", $source, $types);
	preg_match_all("/\\\$action === '([a-z_]+)'/", $source, $acts);

	foreach (array_unique($types[1]) as $type) {
		if (!isset($kinds[$type])) {
			$shapes[] = $type;
		}
	}

	foreach (array_unique($acts[1]) as $action) {
		if (!isset($actions[$action])) {
			$shapes[] = $action;
		}
	}

	return $shapes;
}

function test_assistant_answer_census_table_shape()
{
	$table = assistant_answer_census_table();

	pg_assert_same(array_merge(array('Thing'), assistant_answer_census_places()), $table['head'], 'the table has one column a place');
	pg_assert_true(count($table['rows']) > 0, 'the table has rows');

	foreach ($table['rows'] as $thing => $cells) {
		foreach ($cells as $place => $cell) {
			pg_assert_true((bool) preg_match('/^(act|link|—|dead #[0-9]+|fixed by #[0-9]+)$/u', $cell), $thing . ' on ' . $place . ' says act, link, —, dead #n or fixed by #n (got "' . $cell . '")');
		}
	}
}

function test_assistant_answer_census_every_change_shape_has_a_row()
{
	$table = assistant_answer_census_table();
	$shapes = assistant_answer_census_change_shapes();

	pg_assert_true(in_array('bulk', $shapes, true) && in_array('mcp_call', $shapes, true), 'the shapes are read from ws_changes_map()');

	foreach ($shapes as $shape) {
		pg_assert_true(isset($table['rows'][$shape]), 'the card shape ' . $shape . ' has its row in assistant-answer-census.md');
	}
}

function test_assistant_answer_census_a_change_reaches_every_place()
{
	$table = assistant_answer_census_table();

	foreach (array_merge(assistant_answer_census_change_shapes(), array('task_draft')) as $shape) {
		foreach ((array) ($table['rows'][$shape] ?? array()) as $place => $cell) {
			pg_assert_true($cell !== '—', 'a proposed ' . $shape . ' is decided, linked on, or filed as a dead end on ' . $place);
		}
	}
}

function test_assistant_answer_census_every_piece_has_a_row()
{
	$table = assistant_answer_census_table();
	preg_match_all("/\\\$lines\\[\\\$index\\]\\['([a-z_]+)'\\]/", pg_test_function_source('ws_talk_extras'), $keys);

	// What ws_talk_extras() gives an answer that is no thing to finish, or is
	// one counted under another row.
	$not_things = array(
		'steps'  => 'the work list: what the request did, nothing to finish',
		'cards'  => 'the change cards: their shapes are the change rows',
		'bulk'   => '"Apply all" over the change cards',
		'leave'  => 'the job\'s leave card, asked before the changes it covers',
		'go_on'  => '"Go on" of a job, asked in the talk itself',
		'stopped' => 'why a job did not go on by itself, above its "Go on"',
		'on'     => 'whether the job goes on by itself, no thing drawn',
		'canvas' => 'operations run on the open canvas by the answer itself',
		'fill'   => 'values written into the open form by the answer itself, saved by the person',
		'asked'  => 'the line the answer replies to',
		'voices' => 'a voice message the person asked for in so many words, heard on its card and kept in the talk alone',
		'drawing' => 'whether a piece is still to be drawn, no thing drawn',
		'redrawn' => 'the design of an earlier answer this one changed, drawn on the card where it stands',
	);
	$rows = array('pictures' => 'picture', 'videos' => 'video', 'documents' => 'document', 'designs' => 'design', 'pages' => 'live_page', 'links' => 'links', 'feedback' => 'feedback', 'permission' => 'permission');

	foreach (array_unique($keys[1]) as $key) {
		if (isset($not_things[$key])) {
			continue;
		}

		pg_assert_true(isset($rows[$key]) && isset($table['rows'][$rows[$key]]), 'the piece ' . $key . ' of ws_talk_extras() has its row in assistant-answer-census.md, or its reason in $not_things');
	}
}
