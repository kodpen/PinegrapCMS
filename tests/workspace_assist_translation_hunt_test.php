<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the translations an assistant's job writes
 * (includes/workspace/assist_translation.php).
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

function test_workspace_assist_translation_hunt_blank_text_refused()
{
	// A translation of nothing but a space PHP's trim() does not know (an
	// ideographic or no-break space, a zero-width space) passed the store's
	// check and hid the text on the live page in that language.
	pg_tr_load();

	foreach (array("\u{3000}", "\u{00a0}", "\u{200b}", " \u{3000}\u{200b} ", '<b>&nbsp;</b>') as $blank) {
		pg_assert_same('empty', ws_assist_tr_text_error('Hello', $blank, 'text'), 'a blank text: ' . json_encode($blank));
	}

	pg_assert_same('empty', ws_assist_tr_text_error('Hi <b>you</b>', "<b>\u{3000}</b>", 'inline'), 'only blank inside the markup');
	pg_assert_same('', ws_assist_tr_text_error('Hello', "Merhaba\u{3000}dünya", 'text'), 'a blank inside words is kept');
	pg_assert_same('', ws_assist_tr_text_error("\u{00a0}", "\u{00a0}", 'text'), 'a blank source may stay blank');
	pg_assert_same('placeholders', ws_assist_tr_text_error('Hello {name}', 'Merhaba', 'text'), 'the store\'s own check still runs');
	pg_assert_same('', ws_assist_tr_text_error('Hello {name}', 'Merhaba {name}', 'text'));
}

function test_workspace_assist_translation_hunt_from_engines()
{
	// A change keeps the engine of each text it replaces, so Undo can put it
	// back: an engine's own text keeps the mark its terms ask for.
	$engines = array(5 => 'google', 6 => 'assistant', 7 => 'google', 8 => 'deepl');
	$from = array(5 => 'Hallo', 6 => 'Welt', 7 => 'Gleich', 8 => '', 9 => 'Ohne');
	$to = array(5 => 'Hallo!', 6 => 'Welt!', 7 => 'Gleich', 8 => 'Neu', 9 => 'Ohne!');

	pg_assert_same(array(5 => 'google', 6 => 'assistant'), ws_assist_tr_from_engines($engines, $from, $to), 'only texts the change replaces, and only those with an engine');
	pg_assert_same(array(), ws_assist_tr_from_engines(array(5 => 'bad engine!'), array(5 => 'A'), array(5 => 'B')), 'a name the store would not write is left out');
	pg_assert_same(array(), ws_assist_tr_from_engines(array(), $from, $to));
}

function test_workspace_assist_translation_hunt_undo_restores_engine()
{
	$types = array('translation' => array(
		'label' => 'Translation', 'actions' => array('update'),
		'fields' => array('de' => array('texts', array(300, 20000), 'German', '__tr:de')),
	));
	$row = array(
		'record_type' => 'translation', 'action' => 'update', 'record_id' => 7,
		'status' => 'applied', 'applied_by_kind' => 'assist', 'decided_at' => 1000,
	);

	// An engine's text changed by the job comes back with that engine.
	$row['fields'] = json_encode(array(array('name' => 'de', 'from' => array(5 => 'Hallo', 6 => 'Welt'), 'to' => array(5 => 'Hallo!', 6 => 'Welt!'), 'from_engines' => array(5 => 'google', 6 => 'assistant'))));
	$reverse = ws_agent_undo_reverse($row, $types);
	pg_assert_same(array(5 => 'google', 6 => 'assistant'), $reverse['fields'][0]['to_engines'], 'Undo carries the engines it writes back with');

	$values = ws_assist_tr_values_engines(array('de' => array(5 => 'Hallo', 6 => 'Welt')), $reverse['fields']);
	pg_assert_same('google', ws_assist_tr_engine_for($values, 'de', 5), 'an engine-written text is written back with its engine');
	pg_assert_same('assistant', ws_assist_tr_engine_for($values, 'de', 6), 'an assistant-written text stays assistant');

	// A change stored before the field: written back as before.
	$row['fields'] = json_encode(array(array('name' => 'de', 'from' => array(5 => 'Hallo'), 'to' => array(5 => 'Hallo!'))));
	$reverse = ws_agent_undo_reverse($row, $types);
	pg_assert_same(array(array('name' => 'de', 'from' => array(5 => 'Hallo!'), 'to' => array(5 => 'Hallo'))), $reverse['fields'], 'an old record reverses as before');
	$values = ws_assist_tr_values_engines(array('de' => array(5 => 'Hallo')), $reverse['fields']);
	pg_assert_same(array('de' => array(5 => 'Hallo')), $values, 'no engines to carry');
	pg_assert_same(WS_ASSIST_TR_ENGINE, ws_assist_tr_engine_for($values, 'de', 5), 'an old record writes the assistant engine');

	// An applied change (not an Undo) never writes the engines it replaced.
	$applied = array(array('name' => 'de', 'from' => array(5 => 'Hallo'), 'to' => array(5 => 'Hallo!'), 'from_engines' => array(5 => 'google')));
	pg_assert_same(WS_ASSIST_TR_ENGINE, ws_assist_tr_engine_for(ws_assist_tr_values_engines(array('de' => array(5 => 'Hallo!')), $applied), 'de', 5));
	pg_assert_same(WS_ASSIST_TR_ENGINE, ws_assist_tr_engine_for(array('__engines' => array('de' => array(5 => 'no good!'))), 'de', 5), 'a bad name is not written');
}
