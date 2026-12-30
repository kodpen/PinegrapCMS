<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A translator working on the Translations screen beside its owner and other
 * translators: a correction made meanwhile is not overwritten unseen, words
 * typed during a save stay, a sign in a plain text is not cut, and the
 * earlier wording leads to a translation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

// Presses Save on a row of translations.js drawn with "Alt": the box holds
// $typed, $during is typed before the answer $answer comes back. Answers what
// was sent and what the row holds afterwards; null without Node.
function outside_translator_test_save($typed, $during, array $answer)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/translations.js'));
	$functions = '';

	foreach (array('setBox', 'saveRow') as $name) {
		if (preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match)) {
			$functions .= $match[0];
		}
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = 'var box = { defaultValue: "Alt", value: ' . json_encode($typed) . ', focus: function () {} };
var dirty = true, why = "", sent = null, answer = ' . json_encode($answer) . ';
var row = { getAttribute: function () { return "7"; }, querySelector: function () { return box; },
	classList: { add: function () { dirty = true; }, remove: function () { dirty = false; } } };
function rowState() { dirty = false; why = ""; }
function refuse(r, message) { why = message; }
function toast() {}
function text(key) { return key; }
function nearBox() { return null; }
function call(payload) {
	sent = payload;
	return Promise.resolve().then(function () {
		' . (($during !== null) ? 'box.value = ' . json_encode($during) . ';' : '') . '
		if (answer.status !== "success") { var error = new Error(answer.message); error.row = answer.row || null; throw error; }
		return answer;
	});
}
' . $functions . '
saveRow(row, {}, "reviewed");
setTimeout(function () { console.log(JSON.stringify({ sent: sent, value: box.value, known: box.defaultValue, dirty: dirty, why: why })); }, 20);';

	$file = tempnam(sys_get_temp_dir(), 'pgtrsave');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the script runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Two people had one row open: the second save put its words over the
// first one's correction without a word.
function test_outside_translator_a_changed_translation_is_not_overwritten_unseen()
{
	$reviewed = array('text' => 'Neu', 'status' => 'reviewed');
	$machine = array('text' => 'Neu', 'status' => 'machine');

	pg_assert_true(pg_tr_screen_row_changed('Alt', $reviewed, 'Meins'), 'a colleague corrected it');
	pg_assert_true(pg_tr_screen_row_changed('', $reviewed, 'Meins'), 'it was pending when drawn');
	pg_assert_true(pg_tr_screen_row_changed('Alt', $reviewed, ''), 'an emptied box deletes nothing unseen');
	pg_assert_false(pg_tr_screen_row_changed('Alt', $reviewed, 'Neu'), 'both wrote the same');
	pg_assert_false(pg_tr_screen_row_changed('Neu', $reviewed, 'Meins'), 'nobody changed it');
	pg_assert_false(pg_tr_screen_row_changed("Neu\r\n", $reviewed, 'Meins'), 'a line break the box writes its own way');
	pg_assert_false(pg_tr_screen_row_changed('Alt', $machine, 'Meins'), 'hand-written words replace an engine\'s');
	pg_assert_false(pg_tr_screen_row_changed('Alt', null, 'Meins'), 'deleted since: nothing to lose');
	pg_assert_false(pg_tr_screen_row_changed(null, $reviewed, 'Meins'), 'a caller that does not say');
}

// An approval marked wording its reader never saw.
function test_outside_translator_an_approval_is_of_the_wording_shown()
{
	pg_assert_true(pg_tr_screen_row_changed('Alt', array('text' => 'Neu', 'status' => 'machine')), 'an engine wrote another wording');
	pg_assert_true(pg_tr_screen_row_changed('Alt', null), 'deleted since');
	pg_assert_false(pg_tr_screen_row_changed('Alt', array('text' => 'Alt', 'status' => 'machine')), 'the wording shown');
}

function test_outside_translator_the_screen_asks_before_it_writes()
{
	$action = file_get_contents(PG_FUNCTIONS_DIR . '/translations_action.php');
	$hand = pg_test_function_source('pg_tr_hand_save');
	$save = strpos($hand, 'pg_tr_screen_row_changed($drawn, $stored, $clean)');

	pg_assert_contains("isset(\$request['drawn'])", $action, 'the screen hands over what the row showed');
	pg_assert_true($save !== false, 'a save asks');
	pg_assert_true($save < strpos($hand, 'DELETE FROM translations WHERE string_id'), 'before an emptied box deletes');
	pg_assert_true((bool) preg_match('/translations_require_unchanged\(\$string_id, \$language, \$request\);\s+pg_tr_set_status\(/', $action), 'an approval asks');

	$result = outside_translator_test_save('Meins', null, array('status' => 'error', 'message' => 'changed', 'row' => array('text' => 'Neu')));

	if ($result === null) {
		return;
	}

	pg_assert_same('Alt', $result['sent']['drawn'], 'the save says what the row showed');
	pg_assert_same('Meins', $result['value'], 'the typing stays');
	pg_assert_same('Neu', $result['known'], 'the next save knows the new wording');
	pg_assert_same('changed', $result['why'], 'the row says why');
	pg_assert_true($result['dirty'], 'still not saved');
}

// The answer put the text that was sent back into the box, over the words
// typed while it was on its way, and called the row saved.
function test_outside_translator_words_typed_during_a_save_stay()
{
	$saved = array('status' => 'success', 'text' => 'Erste Fassung', 'state' => 'reviewed', 'engine' => 'manual', 'suspicious' => 0);
	$typing = outside_translator_test_save('Erste Fassung', 'Erste Fassung und mehr', $saved);

	if ($typing === null) {
		return;
	}

	pg_assert_same('Erste Fassung und mehr', $typing['value'], 'the later words stay');
	pg_assert_same('Erste Fassung', $typing['known'], 'the stored wording is known');
	pg_assert_true($typing['dirty'], 'the row is still to be saved');

	$done = outside_translator_test_save(' Erste  Fassung', null, $saved);

	pg_assert_same('Erste Fassung', $done['value'], 'nothing typed since: the box shows what was stored');
	pg_assert_false($done['dirty'], 'the row is saved');
}

// strip_tags() read "<5" as a tag and took the rest of the sentence with it.
function test_outside_translator_a_sign_in_a_plain_text_is_not_cut()
{
	foreach (array('Gewicht <5 kg: frei', 'Preis < 5 €', '3<4 und 6>5', 'Ich <3 Tee', 'Lieferung <=2 Tage') as $text) {
		pg_assert_same($text, pg_tr_sanitize_incoming($text, 'text'), $text);
		pg_assert_false(pg_tr_text_loses_words($text, 'text'), 'kept whole: ' . $text);
	}

	pg_assert_same('Fett', pg_tr_sanitize_incoming('<b>Fett</b>', 'text'), 'a tag still goes');
	pg_assert_same('a & b', pg_tr_sanitize_incoming('a &amp; b', 'text'), 'an entity is still resolved');
	pg_assert_same('', pg_tr_sanitize_incoming('<!--pg-login-->', 'text'), 'a marker still goes');
	pg_assert_same('<b>Bis</b> &lt;5 kg', pg_tr_sanitize_incoming('<b>Bis</b> <5 kg', 'inline'), 'inline text as before');
}

// "<M>" cannot be told from a tag. Typed by hand it is refused with a reason,
// where it was dropped, and the translation deleted when nothing else was left.
function test_outside_translator_words_that_read_as_a_tag_are_refused()
{
	pg_assert_true(pg_tr_text_loses_words('Größe <M>', 'text'), 'a word in angle brackets');
	pg_assert_true(pg_tr_text_loses_words('<M>', 'text'), 'nothing else in the box');
	pg_assert_true(pg_tr_text_loses_words('x<y und y>z', 'text'), 'between two signs');
	pg_assert_false(pg_tr_text_loses_words("  Ev  &amp; Yaşam\r\n", 'text'), 'spaces and entities are no words');
	pg_assert_false(pg_tr_text_loses_words('', 'text'), 'an emptied box');
	pg_assert_false(pg_tr_text_loses_words('<b>Fett</b>', 'inline'), 'an inline text is checked by its tags');

	$hand = pg_test_function_source('pg_tr_hand_save');
	$check = strpos($hand, 'pg_tr_text_loses_words($text');

	pg_assert_true(($check !== false) && ($check < strpos($hand, 'DELETE FROM translations WHERE string_id')), 'a save checks before an emptied box deletes');
}

// The owner changed a text twice before anybody translated it: "Earlier
// wording" showed the wording in between, which has no translation, and the
// translated one was gone from the row and from what the engines are told.
function test_outside_translator_the_earlier_wording_is_the_translated_one()
{
	$use = array('string_id' => 2, 'prev_string_id' => 1);

	pg_assert_same(1, pg_tr_use_previous_id($use, 3, array(1 => true)), 'the text in between was never translated');
	pg_assert_same(2, pg_tr_use_previous_id($use, 3, array(1 => true, 2 => true)), 'it was: it is the earlier wording');
	pg_assert_same(2, pg_tr_use_previous_id($use, 3, array()), 'neither was: the last wording');
	pg_assert_same(1, pg_tr_use_previous_id($use, 2, array()), 'the text did not change');
	pg_assert_same(2, pg_tr_use_previous_id($use, 1, array(1 => true)), 'back to the first wording: not its own earlier one');
	pg_assert_same(2, pg_tr_use_previous_id(array('string_id' => 2, 'prev_string_id' => 0), 3, array()), 'the first change');
	pg_assert_same(0, pg_tr_use_previous_id(null, 3, array()), 'a new place');
}

// A text used in two places, one of which replaced an untranslated wording.
function test_outside_translator_details_prefer_a_translated_earlier_wording()
{
	$rows = array(
		5 => array('source_text' => 'Two', 'text' => null),
		9 => array('source_text' => 'One', 'text' => 'Eins'),
	);

	pg_assert_same(array('source' => 'One', 'translation' => 'Eins'), pg_tr_screen_earlier(array(5, 9), $rows), 'the translated one');
	pg_assert_same(array('source' => 'Two', 'translation' => ''), pg_tr_screen_earlier(array(5), $rows), 'none translated: the first');
	pg_assert_same(null, pg_tr_screen_earlier(array(), $rows), 'nothing replaced');
}

// The Arabic of an earlier wording was drawn left to right, its full stop on
// the wrong side.
function test_outside_translator_the_earlier_wording_reads_in_its_direction()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/translations.js');

	pg_assert_contains("was.dir = row.querySelector('.pg-tr-source').dir;", $source, 'the source as the row draws its source');
	pg_assert_contains("wasTranslated.dir = row.querySelector('.pg-tr-target').dir;", $source, 'the translation as its box');

	$action = file_get_contents(PG_FUNCTIONS_DIR . '/translations_action.php');
	pg_assert_contains('"\u{2068}" . $saved[\'text\'] . "\u{2069}"', $action, 'the stored wording isolated inside the refusal');
}

// ---------------------------------------------------------------------------
// An exported file sent back
// ---------------------------------------------------------------------------

// The export marks each translation, so the import can tell a row nobody
// touched from one edited in the file.
function test_outside_translator_an_untouched_row_of_a_file_is_known()
{
	$mark = pg_tr_csv_mark('de', "Zeile eins\nZeile zwei");

	pg_assert_true(pg_tr_csv_row_untouched($mark, 'de', "Zeile eins\r\nZeile zwei "), 'line breaks and the end as a spreadsheet writes them');
	pg_assert_true(!pg_tr_csv_row_untouched($mark, 'de', "Zeile eins\nZeile drei"), 'edited in the file');
	pg_assert_true(!pg_tr_csv_row_untouched('', 'de', "Zeile eins\nZeile zwei"), 'a file without the column');
	pg_assert_true(!pg_tr_csv_row_untouched($mark, 'fr', "Zeile eins\nZeile zwei"), 'a file read into another language');
	pg_assert_true(!pg_tr_csv_row_untouched(pg_tr_csv_mark('de', 'Andere Zeile'), 'de', "Zeile eins\nZeile zwei"), 'a mark moved to another row');
}

function test_outside_translator_the_export_writes_the_mark()
{
	$row = array('hash' => str_repeat('a', 40), 'format' => 'text', 'source_text' => 'One', 'text' => '=Eins', 'status' => 'reviewed');
	$lines = explode("\n", trim(pg_tr_csv_build(array($row, array('text' => null) + $row), 'de')));

	pg_assert_contains('exported', $lines[0], 'its own column');
	pg_assert_contains(pg_tr_csv_mark('de', '=Eins'), $lines[1], 'of the wording without the formula guard');
	pg_assert_true(strpos($lines[2], pg_tr_csv_mark('de', '')) === false, 'none for a pending text');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
	pg_assert_contains("pg_tr_csv_row_untouched(isset(\$columns['exported'])", $source, 'the import asks');
}

// ---------------------------------------------------------------------------
// Records
// ---------------------------------------------------------------------------

function test_outside_translator_a_record_keeps_the_translated_earlier_wording()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$start = strpos($source, 'function pg_tr_store_owner_type(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('pg_tr_translated_ids(', $body, 'which wordings were translated');
	pg_assert_contains('pg_tr_use_previous_id(', $body, 'the rule of the pages');
}

function test_outside_translator_the_out_of_stock_message_is_offered()
{
	pg_assert_true(in_array('out_of_stock_message', pg_tr_catalog_text_fields('product'), true), 'a product');
	pg_assert_true(!in_array('out_of_stock_message', pg_tr_catalog_text_fields('product_group'), true), 'not a group');
}
