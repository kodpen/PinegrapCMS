<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the working notes of the "Complete with an assistant" flow box
 * (includes/workspace/assist_notes.php): a note as kept, the notes' cap (20,
 * the oldest dropped, the entry's text limit), the entry's tag, the setting,
 * the tool, the rule offered on the done card and that only a decider adds
 * it, and the record's lines.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_flow_assist_notes_line()
{
	pg_assert_same('Use the 2026 tariff.', ws_assist_notes_line("  Use the\n 2026   tariff. "));
	pg_assert_same('', ws_assist_notes_line(" \n "));
	pg_assert_same(WS_ASSIST_NOTE_MAX, mb_strlen(ws_assist_notes_line(str_repeat('ğ', 900))), 'cut to 500 characters');
}

function test_workspace_flow_assist_notes_lines_read()
{
	pg_assert_same(array('one', 'two'), ws_assist_notes_lines("- one\n\n- two\n"));
	pg_assert_same(array('typed by a person'), ws_assist_notes_lines("typed by a person"), 'a line without a dash is a note too');
	pg_assert_same(array(), ws_assist_notes_lines(''));
}

function test_workspace_flow_assist_notes_cap()
{
	$text = '';

	for ($i = 1; $i <= 25; $i++) {
		$text = ws_assist_notes_add($text, 'note ' . $i);
	}

	$lines = ws_assist_notes_lines($text);
	pg_assert_same(WS_ASSIST_NOTES_MAX, count($lines), '20 notes at most');
	pg_assert_same('note 6', $lines[0], 'the oldest are dropped');
	pg_assert_same('note 25', $lines[19], 'the newest is last');

	// The same note again moves to the end, once.
	$again = ws_assist_notes_lines(ws_assist_notes_add("- a\n- b\n- c", ' a '));
	pg_assert_same(array('b', 'c', 'a'), $again);

	// The entry's text limit drops the oldest too.
	$long = '';

	for ($i = 0; $i < 20; $i++) {
		$long = ws_assist_notes_add($long, $i . str_repeat('x', 490), 4000);
	}

	pg_assert_true(mb_strlen($long) <= 4000, 'the text fits the entry');
	$kept = ws_assist_notes_lines($long);
	pg_assert_same(19, (int) substr($kept[count($kept) - 1], 0, 2), 'the newest stays');

	pg_assert_same("- a", ws_assist_notes_add('', 'a'));
	pg_assert_same("- a", ws_assist_notes_add('- a', ''), 'an empty note adds nothing');
}

// Two jobs of one box keep a note at the same moment: the second waits for the
// first and adds to what it wrote.
function test_workspace_flow_assist_notes_two_jobs_at_once()
{
	if (!function_exists('PgTestNotesAtOnce\\ws_assist_notes_write')) {
		eval('namespace PgTestNotesAtOnce;
			class S { public static $entry = null, $meanwhile = null, $held = 0, $saved = array(), $refuse = false, $in_hand = array(), $saved_by_person = null; }
			function db_value($sql) {
				if (strpos($sql, "RELEASE_LOCK(") !== false) { S::$held--; return 1; }
				if (strpos($sql, "GET_LOCK(") !== false) { S::$held++; S::$entry = S::$meanwhile; return 1; }
				return null;
			}
			function ws_memory_in_hand($id, $held = true) {
				S::$in_hand[] = array((int) $id, $held);
				if ($held && S::$saved_by_person) { S::$entry = S::$saved_by_person; }
			}
			function ws_assist_told_channel() { return true; }
			function ws_assist_job() { return null; }
			function ws_channel($id) { return array("id" => $id); }
			function ws_memory_ready() { return true; }
			function ws_assist_notes_entry() { return S::$entry; }
			function ws_memory_check($viewer, $channel, $input) { return S::$refuse ? array("ok" => false, "error" => "no") : array("ok" => true, "values" => $input); }
			function ws_memory_save($channel_id, $values, $kind, $id, $current) { S::$saved[] = array("held" => S::$held, "text" => $values["text"], "on" => (int) ($current["id"] ?? 0)); }
			' . pg_test_function_source('ws_assist_notes_write'));
	}

	$job = array('id' => 1, 'flow_id' => 2, 'node_id' => 'n1', 'channel_id' => 5, 'config' => '{}');
	\PgTestNotesAtOnce\S::$meanwhile = array('id' => 9, 'text' => '- Of the other job.');
	$kept = \PgTestNotesAtOnce\ws_assist_notes_write($job, 'Of this job.', array(), 'user', 1);

	pg_assert_same(array(array('held' => 1, 'text' => "- Of the other job.\n- Of this job.", 'on' => 9)), \PgTestNotesAtOnce\S::$saved, 'one entry with both');
	pg_assert_same(2, $kept['count']);
	pg_assert_same(0, \PgTestNotesAtOnce\S::$held, 'the lock is given back');

	\PgTestNotesAtOnce\S::$refuse = true;
	pg_assert_same('no', \PgTestNotesAtOnce\ws_assist_notes_write($job, 'Again.', array(), 'user', 1)['error']);
	pg_assert_same(0, \PgTestNotesAtOnce\S::$held, 'also where it was refused');

	// Beside a person who saves the entry on the Memory screen: the note is
	// added to their text, and their lock is given back, also on a refusal.
	pg_assert_same(array(array(9, true), array(9, false), array(9, true), array(9, false)), \PgTestNotesAtOnce\S::$in_hand);
	\PgTestNotesAtOnce\S::$refuse = false;
	\PgTestNotesAtOnce\S::$saved = array();
	\PgTestNotesAtOnce\S::$saved_by_person = array('id' => 9, 'text' => '- Corrected by hand.');
	\PgTestNotesAtOnce\ws_assist_notes_write($job, 'Of this job.', array(), 'user', 1);
	pg_assert_same("- Corrected by hand.\n- Of this job.", \PgTestNotesAtOnce\S::$saved[0]['text'] ?? '');
}

function test_workspace_flow_assist_notes_key_and_title()
{
	$key = ws_assist_notes_key(12, 'assist_3');
	pg_assert_same($key, ws_assist_notes_key('12', 'assist_3'));
	pg_assert_true($key !== ws_assist_notes_key(12, 'assist_4'), 'one entry a box');
	pg_assert_true(mb_strlen($key) <= WS_MEMORY_TAG_MAX, 'a tag a memory entry may hold');
	pg_assert_same(array(), (array) ws_memory_entry_fault(array('title' => 'x', 'text' => 'y', 'tags' => array(WS_ASSIST_NOTES_TAG, $key)), time()));

	pg_assert_same('Working notes · Blog upkeep', ws_assist_notes_title('Blog upkeep'));
	pg_assert_same('Working notes', ws_assist_notes_title(''));
	pg_assert_true(mb_strlen(ws_assist_notes_title(str_repeat('b', 300))) <= WS_MEMORY_TITLE_MAX);
	pg_assert_true(ws_assist_notes_is(array('tags' => 'working-notes,' . $key)));
	pg_assert_true(!ws_assist_notes_is(array('tags' => 'blog')));
}

function test_workspace_flow_assist_notes_setting()
{
	pg_assert_true(ws_step_assist_normalize(array())['notes'], 'on by default');
	pg_assert_true(!ws_step_assist_normalize(array('notes' => false))['notes']);
	pg_assert_true(ws_step_assist_normalize(array('notes' => '1'))['notes']);
}

function test_workspace_flow_assist_notes_tool()
{
	$names = array_map(function ($tool) {
		return $tool['function']['name'];
	}, ws_assist_tools(array('blog'), array()));

	pg_assert_same('note_for_next_time', $names[count($names) - 1], 'the last tool of a job');
	$tool = ws_assist_notes_tool();
	pg_assert_same(array('note'), $tool['function']['parameters']['required']);
}

function test_workspace_flow_assist_notes_rule_offer()
{
	$line = function ($kind, $values) {
		return array('t' => 1, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => 0);
	};

	pg_assert_same(null, ws_assist_notes_rule_offer(array($line('ended', array()))));
	pg_assert_same(array('rule' => 'Leave the meta of company pages.', 'added' => false, 'by' => 0),
		ws_assist_notes_rule_offer(array($line('ended', array()), $line('rule_offered', array('rule' => 'Leave the meta of company pages.')))));
	pg_assert_same(array('rule' => 'Leave the meta of company pages.', 'added' => true, 'by' => 4),
		ws_assist_notes_rule_offer(array($line('rule_offered', array('rule' => 'Leave the meta of company pages.')), $line('rule_added', array('by' => 4)))));

	pg_assert_same('Leave the meta of company pages.', ws_assist_notes_rule_text("\"Leave the meta of company pages.\"\nBecause they are legal texts."));
	pg_assert_same('', ws_assist_notes_rule_text('NONE'));
	pg_assert_same('', ws_assist_notes_rule_text('  '));
}

function test_workspace_flow_assist_notes_rule_text_keeps_other_scripts()
{
	// The quotes are taken off as characters, not as bytes: a rule whose
	// last letter shares a byte with a curly quote (Cyrillic р, л) is kept
	// whole instead of being cut to invalid text and lost.
	pg_assert_same('Не меняй цену товар', ws_assist_notes_rule_text('Не меняй цену товар'));
	pg_assert_same('Не пиши то, что он сказал', ws_assist_notes_rule_text('«Не пиши то, что он сказал»'));
	pg_assert_same('Keep the brand’s name', ws_assist_notes_rule_text('“Keep the brand’s name”'));
	pg_assert_same('', ws_assist_notes_rule_text('"NONE."'));
}

function test_workspace_flow_assist_notes_rule_only_by_a_decider()
{
	$owner = array('kind' => 'owner', 'ids' => array(), 'need' => 'one');
	$chosen = array('kind' => 'chosen', 'ids' => array(7), 'need' => 'one');

	// The flow's owner decides; another person does not, nor one who does not write in the channel.
	pg_assert_true(ws_assist_notes_rule_may($owner, 3, 3, true, true, false));
	pg_assert_true(!ws_assist_notes_rule_may($owner, 5, 3, true, true, false));
	pg_assert_true(!ws_assist_notes_rule_may($owner, 3, 3, false, true, false));
	pg_assert_true(ws_assist_notes_rule_may($chosen, 7, 3, true, false, false));
	pg_assert_true(!ws_assist_notes_rule_may($chosen, 3, 3, true, true, false), 'the owner is no chosen decider');
	pg_assert_true(!ws_assist_notes_rule_may($owner, 0, 0, true, true, true));
}

function test_workspace_flow_assist_notes_card_html()
{
	pg_assert_same('', ws_assist_notes_card_html(null));

	$html = ws_assist_notes_card_html(array('rule' => 'Leave <b>it</b>.', 'added' => false, 'may' => true));
	pg_assert_contains('data-ws-assist="rule-add"', $html);
	pg_assert_contains('Leave &lt;b&gt;it&lt;/b&gt;.', $html);

	$read = ws_assist_notes_card_html(array('rule' => 'Leave it.', 'added' => false, 'may' => false));
	pg_assert_true(strpos($read, 'data-ws-assist="rule-add"') === false, 'no button for who does not decide');

	$added = ws_assist_notes_card_html(array('rule' => 'Leave it.', 'added' => true, 'may' => true));
	pg_assert_true(strpos($added, 'data-ws-assist="rule-add"') === false, 'added once');
}

function test_workspace_flow_assist_notes_record_lines()
{
	$context = array('names' => array(4 => 'Erdal'));

	pg_assert_same('Working note written', ws_assist_notes_record_sentence('note', array('note' => 'Use the 2026 tariff.'), $context)['text']);
	pg_assert_same(array('"Use the 2026 tariff."'), ws_assist_notes_record_sentence('note', array('note' => 'Use the 2026 tariff.'), $context)['detail']);
	pg_assert_same('Rule offered', ws_assist_notes_record_sentence('rule_offered', array('rule' => 'Leave it.'), $context)['text']);
	pg_assert_same(array('Erdal'), ws_assist_notes_record_sentence('rule_added', array('by' => 4), $context)['detail']);
	pg_assert_same('Working notes (2)', ws_assist_notes_read_title(array('title' => 'Working notes · Blog', 'tags' => WS_ASSIST_NOTES_TAG, 'text' => "- a\n- b")));
	pg_assert_same('Brand voice', ws_assist_notes_read_title(array('title' => 'Brand voice', 'tags' => 'brand', 'text' => 'x')));
}

function test_workspace_flow_assist_notes_rule_messages()
{
	$messages = ws_assist_notes_rule_messages(array('- About us (page #3): {"meta":"x"}'), 'Turkish');

	pg_assert_same('system', $messages[0]['role']);
	pg_assert_contains('Write it in Turkish.', $messages[0]['content']);
	pg_assert_contains(pg_ai_prompt_rules('writer')[0], $messages[0]['content'], 'the shared rules');
	pg_assert_contains('About us (page #3)', $messages[1]['content']);
}
