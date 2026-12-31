<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture's texts written from the Artifact Canvas's Languages
 * list: who may write, which strings and languages are taken, what each text
 * is answered, that a colleague's correction is not written over, and the
 * one save it shares with the Translations screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/php_run.php';

// What $script printed over the site of picture_language_texts_world.php, or
// null where the server cannot run it.
function picture_language_texts_run($script)
{
	$r = pg_test_php_run('require ' . var_export(__DIR__ . '/helpers/picture_language_texts_world.php', true) . ";\n" . $script);

	if (($r !== null) && isset($r['error'])) {
		pg_assert_same('', $r['error'], 'the script runs');

		return null;
	}

	return $r;
}

function test_picture_language_texts_a_manager_writes()
{
	$r = picture_language_texts_run('echo json_encode(test_ask(array(
		array("string" => 1, "text" => "Sommerschlussverkauf", "drawn" => "Sommer Verkauf"),
		array("string" => 2, "text" => "  Nur   heute ", "drawn" => ""),
	)));');

	if ($r === null) {
		return;
	}

	pg_assert_same(200, $r['http']);
	pg_assert_same(array(array('string' => 1, 'result' => 'saved', 'text' => 'Sommerschlussverkauf'), array('string' => 2, 'result' => 'saved', 'text' => 'Nur heute')), $r['results']);
	pg_assert_same('Sommerschlussverkauf', $r['rows'][1]['text']);
	pg_assert_same(array('manual', 'reviewed', '5'), array($r['rows'][1]['engine'], $r['rows'][1]['status'], (string) $r['rows'][1]['updated_by']), 'typed by hand, by this person');

	// The language's row, as picture_languages gives it.
	pg_assert_same(array('de', 2, 2, 'out_of_date'), array($r['language']['code'], $r['language']['translated'], $r['language']['total'], $r['language']['state']), 'the drawn picture is out of date');
	pg_assert_same(array('id' => 'b', 'field' => 'text', 'text' => 'Nur heute', 'string' => 2, 'source' => 'Only today', 'status' => 'reviewed'), $r['language']['texts'][1]);
}

function test_picture_language_texts_the_role_is_asked()
{
	$r = picture_language_texts_run('$t = array(array("string" => 1, "text" => "Neu", "drawn" => "Sommer Verkauf"));
		$out = array(test_ask($t, array("id" => 9, "role" => 3)), test_ask($t, array("id" => 9)), test_ask($t, array("id" => 9, "role" => 1)));
		$test_refusal = pg_image_editor_refusal("Access denied", 403);
		$out[] = test_ask($t, array("id" => 9, "role" => 0));
		$out[] = test_ask($t, array("id" => 9, "role" => 3));
		$test_refusal = null;
		foreach (array(3, 2) as $role) {
			list($list) = pg_picture_tr_languages_answer(array("file_id" => 7), array("id" => 9, "role" => $role));
			$out[] = array($list["may_write"], $list["words_url"] !== "", $list["source_name"]);
		}
		echo json_encode($out);');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(403, 0), array($r[0]['http'], $r[0]['writes']), 'a member who may edit the file but not translate');
	pg_assert_same('Sommer Verkauf', $r[0]['rows'][1]['text']);
	pg_assert_same(array(403, 0), array($r[1]['http'], $r[1]['writes']), 'no role known');
	pg_assert_same(200, $r[2]['http'], 'a designer');
	pg_assert_same(array(403, 'Access denied', 0), array($r[3]['http'], $r[3]['message'], $r[3]['writes']), 'a file without the edit right: the list\'s own refusal');
	pg_assert_same(403, $r[4]['http']);
	pg_assert_same(array(false, false, 'English'), $r[5], 'the list says it to a member');
	pg_assert_same(array(true, true, 'English'), $r[6], 'and to a manager');
}

function test_picture_language_texts_only_this_files_strings()
{
	$r = picture_language_texts_run('$mine = array("string" => 1, "text" => "Neu", "drawn" => "Sommer Verkauf");
		$out = array(test_ask(array($mine, array("string" => 3, "text" => "Meins", "drawn" => "Herbstkarte"))), test_ask(array($mine, $mine, $mine)));
		foreach (array(array(), "x", array("x"), array(array("string" => 1)), array(array("string" => array(1), "text" => "x")), array(array("string" => 1, "text" => array("x"))), array(array("string" => 1, "text" => "x", "drawn" => array()))) as $bad) {
			$out[] = test_ask($bad);
		}
		$test_live = null;
		$out[] = test_ask(array($mine));
		list($changed) = pg_picture_tr_texts_answer(array("file_id" => 7, "language" => "de", "texts" => array($mine)), array("id" => 5, "role" => 2));
		$out[] = !empty($changed["changed"]);
		echo json_encode($out);');

	if ($r === null) {
		return;
	}

	pg_assert_same(true, end($r), 'the list is told that its texts are not the picture\'s any more');
	pg_assert_same(array(409, 0), array($r[0]['http'], $r[0]['writes']), 'a string of another file: nothing is written, not even this file\'s');
	pg_assert_same('Herbstkarte', $r[0]['rows'][3]['text']);

	foreach (array_slice($r, 1, 8) as $i => $bad) {
		pg_assert_same(array('Invalid request.', 0), array($bad['message'], $bad['writes']), ($i === 0) ? 'more texts than the file has' : 'malformed texts ' . $i);
	}

	pg_assert_same(array(409, 0), array($r[9]['http'], $r[9]['writes']), 'the file no longer holds its document');
}

function test_picture_language_texts_only_a_language_that_is_drawn()
{
	$r = picture_language_texts_run('$out = array();
		foreach (array("ar", "en", "it", "") as $code) {
			$out[] = test_ask(array(array("string" => 2, "text" => "x", "drawn" => "")), array("id" => 5, "role" => 0), array("language" => $code));
		}
		echo json_encode($out);');

	if ($r === null) {
		return;
	}

	foreach (array('right to left', 'the source language', 'not a language of the site', 'none') as $i => $label) {
		pg_assert_same(array('Invalid request.', 0), array($r[$i]['message'], $r[$i]['writes']), $label);
	}
}

function test_picture_language_texts_an_emptied_box_removes()
{
	$r = picture_language_texts_run('$empty = array(array("string" => 1, "text" => " ", "drawn" => "Sommer Verkauf"), array("string" => 2, "text" => "", "drawn" => ""));
		echo json_encode(test_ask($empty));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('string' => 1, 'result' => 'removed', 'text' => ''), array('string' => 2, 'result' => 'unchanged', 'text' => '')), $r['results']);
	pg_assert_false(isset($r['rows'][1]), 'the row is gone');
	pg_assert_same('Herbstkarte', $r['rows'][3]['text'], 'no other row');
	pg_assert_same(array('out_of_date', 0, null, ''), array($r['language']['state'], $r['language']['translated'], $r['language']['texts'][0]['text'], $r['language']['texts'][0]['status']));
}

function test_picture_language_texts_a_colleagues_correction_stays()
{
	$r = picture_language_texts_run('db("UPDATE translations SET text = \'Sommeraktion\', status = \'reviewed\', engine = \'manual\' WHERE string_id = 1");
		$ask = function ($text, $drawn = null) { return test_ask(array(array("string" => 1, "text" => $text) + (($drawn === null) ? array() : array("drawn" => $drawn)))); };
		echo json_encode(array($ask("Meins", "Sommer Verkauf"), $ask("", "Sommer Verkauf"), $ask("Meins"), $ask("Sommeraktion", "Sommer Verkauf"), $ask("Meins", "Sommeraktion")));');

	if ($r === null) {
		return;
	}

	foreach (array('written over', 'emptied', 'without what the box showed') as $i => $label) {
		pg_assert_same(array(array('string' => 1, 'result' => 'changed_elsewhere', 'text' => 'Sommeraktion')), $r[$i]['results'], $label);
		pg_assert_same(array(0, 'Sommeraktion'), array($r[$i]['writes'], $r[$i]['rows'][1]['text']), $label);
	}

	pg_assert_same(array('unchanged', 0), array($r[3]['results'][0]['result'], $r[3]['writes']), 'the same words typed by both');
	pg_assert_same('saved', $r[4]['results'][0]['result'], 'once the box showed the newer text');
}

// Each text is judged by itself; the refused one says why, as the
// Translations screen does.
function test_picture_language_texts_a_refused_text_says_why()
{
	$r = picture_language_texts_run('db("UPDATE translation_strings SET source_text = \'Only {name}\' WHERE id = 2");
		echo json_encode(array(
			test_ask(array(array("string" => 1, "text" => "Größe <M>", "drawn" => "Sommer Verkauf"), array("string" => 2, "text" => "Nur {name}", "drawn" => ""))),
			test_ask(array(array("string" => 1, "text" => "\u{200B}", "drawn" => "Sommer Verkauf"), array("string" => 2, "text" => "Nur du", "drawn" => "Nur {name}"))),
		));');

	if ($r === null) {
		return;
	}

	pg_assert_same('refused', $r[0]['results'][0]['result'], 'words that read as a tag');
	pg_assert_contains('reads as an HTML tag', $r[0]['results'][0]['message']);
	pg_assert_same('saved', $r[0]['results'][1]['result'], 'the text beside it is saved');
	pg_assert_same('Sommer Verkauf', $r[0]['rows'][1]['text'], 'the stored text stays');
	pg_assert_same('refused', $r[1]['results'][0]['result'], 'nothing to see');
	pg_assert_contains('The translation shows nothing', $r[1]['results'][0]['message']);
	pg_assert_contains('({name})', $r[1]['results'][1]['message'], 'a lost placeholder is named');
}

// The Translations screen passes no "skip_same": a press on Save there marks
// the same words reviewed again and answers success, as before.
function test_picture_language_texts_one_save_for_both_screens()
{
	$r = picture_language_texts_run('$string = db_item("SELECT * FROM translation_strings WHERE id = 1");
		$out = array(
			pg_tr_hand_save($string, "de", "Neu", 5),
			pg_tr_hand_save($string, "de", "Neu", 5),
			pg_tr_hand_save($string, "de", "Neu", 5, array("skip_same" => true)),
			pg_tr_hand_save($string, "de", "Entwurf", 5, array("status" => "machine")),
			pg_tr_hand_save($string, "de", "", 5),
			pg_tr_hand_save($string, "de", "", 5),
			pg_tr_hand_save(array("id" => 1, "source_text" => "<b>Sale</b>", "format" => "inline"), "de", "Aktion", 5, array("words" => true)),
		);
		echo json_encode($out);');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('saved', 'saved', 'unchanged', 'saved', 'removed', 'removed', 'refused'), array_column($r, 'result'));
	pg_assert_same('machine', $r[3]['status'], 'a draft');
	pg_assert_contains('keep the bold words', $r[6]['message']);

	$action = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/translations_action.php');
	pg_assert_contains('pg_tr_hand_save(', $action, 'the screen saves through it');
	pg_assert_false(strpos($action, 'pg_tr_result_check(') !== false, 'and keeps no check of its own');
	pg_assert_contains('pg_picture_tr_texts_answer($request, $user)', pg_test_function_source('pg_image_editor_action_picture_language_texts'), 'the editor\'s action');
}

// The list may have been read from an earlier save of the picture: the
// answer says which document its row is of.
function test_picture_language_texts_the_answer_names_its_document()
{
	$r = picture_language_texts_run('$ask = function () {
			list($payload) = pg_picture_tr_texts_answer(array("file_id" => 7, "language" => "de", "texts" => array(array("string" => 2, "text" => "Nur heute", "drawn" => ""))), array("id" => 5, "role" => 2));

			return isset($payload["hash"]) ? $payload["hash"] : null;
		};
		$out = array($ask());
		$test_live["hash"] = str_repeat("b", 40);
		$out[] = $ask();
		list($list) = pg_picture_tr_languages_answer(array("file_id" => 7), array("id" => 5, "role" => 2));
		$out[] = $list["hash"];
		echo json_encode($out);');

	if ($r !== null) {
		pg_assert_same(array(str_repeat('a', 40), str_repeat('b', 40), str_repeat('b', 40)), $r);
	}
}

// Two layers with the same words are one text, one box: the row counts what
// the open row shows.
function test_picture_language_texts_the_same_words_twice_count_once()
{
	$r = picture_language_texts_run('db("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field, position) VALUES (2, \'file\', 7, \'c\', \'text\', 2)");
		$row = function () {
			list($list) = pg_picture_tr_languages_answer(array("file_id" => 7), array("id" => 5, "role" => 2));

			return array($list["languages"][0]["translated"], $list["languages"][0]["total"], count($list["languages"][0]["texts"]));
		};
		$out = array($row());
		$out[] = test_ask(array(array("string" => 2, "text" => "Nur heute", "drawn" => "")))["language"]["total"];
		$out[] = $row();
		echo json_encode($out);');

	if ($r !== null) {
		pg_assert_same(array(array(1, 2, 3), 2, array(2, 2, 3)), $r, 'both layers are still drawn');
	}
}
