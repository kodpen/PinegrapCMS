<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the translation of a Design Canvas picture's texts: the words a
 * document's layers hold and which of them are kept, the string they share
 * with a page's same words, a flat version giving none, the reasons a file's
 * texts are dropped, the moves of a language row's state, and the hooks that
 * call the module where a picture is saved, restored or deleted and where a
 * translation is written or taken away.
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

// The source of one function in a file under the software directory.
function picture_translation_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, "\nfunction " . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

// A canvas document with the given layers.
function picture_translation_doc($layers)
{
	pg_tr_load();

	return array('v' => 1, 'artboard' => array('width' => 1080, 'height' => 1080, 'background' => '#ffffff'), 'layers' => $layers);
}

// A text layer's text and a sticker's label are read, in layer order, with
// the layer's id and the field they stand in.
function test_picture_translation_reads_text_and_label()
{
	$doc = picture_translation_doc(array(
		array('id' => 'r1', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10),
		array('id' => 't1', 'type' => 'text', 'text' => "  Free   shipping \n on every order ", 'font' => 'sans', 'size' => 40),
		array('id' => 's1', 'type' => 'sticker', 'kind' => 'burst', 'label' => 'New'),
		array('id' => 'g1', 'type' => 'glyph', 'set' => 'emoji', 'code' => 'x'),
	));

	pg_assert_same(array(
		array('node_id' => 't1', 'field' => 'text', 'text' => "Free shipping\non every order", 'hash' => pg_tr_hash("Free shipping\non every order", 'text'), 'position' => 0),
		array('node_id' => 's1', 'field' => 'label', 'text' => 'New', 'hash' => pg_tr_hash('New', 'text'), 'position' => 1),
	), pg_picture_tr_doc_words($doc), 'text and label read, normalized, in order');

	// Decoded as objects, as the editor's save hands it on.
	pg_assert_same(pg_picture_tr_doc_words($doc), pg_picture_tr_doc_words(json_decode(json_encode($doc))), 'object decode reads the same');
}

// What pg_tr_translatable() rejects never enters: no letter, a code, a
// token; a hidden layer, an empty text and a non-string are left out too.
function test_picture_translation_skips_what_is_not_words()
{
	$doc = picture_translation_doc(array(
		array('id' => 'a', 'type' => 'text', 'text' => '%50'),
		array('id' => 'b', 'type' => 'text', 'text' => '₺199'),
		array('id' => 'c', 'type' => 'text', 'text' => 'KT-1'),
		array('id' => 'd', 'type' => 'text', 'text' => '^^price^^'),
		array('id' => 'e', 'type' => 'text', 'text' => '   '),
		array('id' => 'f', 'type' => 'text', 'text' => 'Hidden words', 'hidden' => true),
		array('id' => 'g', 'type' => 'sticker', 'label' => 42),
		array('id' => 'h', 'type' => 'text', 'text' => '199 TL only'),
		array('id' => '', 'type' => 'text', 'text' => 'No id'),
	));

	$words = pg_picture_tr_doc_words($doc);

	pg_assert_same(1, count($words), 'one text kept');
	pg_assert_same('199 TL only', $words[0]['text'], 'a price inside words stays');
	pg_assert_same(0, $words[0]['position'], 'positions count the kept texts');
}

// The same words as a page's are the same string: the hash is the one a
// page's plain text gets.
function test_picture_translation_shares_the_page_string()
{
	$words = pg_picture_tr_doc_words(picture_translation_doc(array(
		array('id' => 't', 'type' => 'text', 'text' => 'Summer sale'),
	)));

	pg_assert_same(pg_tr_hash(pg_tr_normalize('Summer sale', 'text'), 'text'), $words[0]['hash'], 'same hash as a page text');
}

// A flat version (a base row, a document that could not be kept), a broken
// document or one with no layers gives no words.
function test_picture_translation_flat_gives_none()
{
	pg_assert_same(array(), pg_picture_tr_doc_words(null), 'no document');
	pg_assert_same(array(), pg_picture_tr_doc_words(''), 'empty');
	pg_assert_same(array(), pg_picture_tr_doc_words(array('v' => 1)), 'no layers');
	pg_assert_same(array(), pg_picture_tr_doc_words(array('layers' => 'x')), 'layers not a list');
	pg_assert_same(null, pg_picture_tr_row_doc(array('doc_json' => '')), 'a base row has no document');
	pg_assert_same(null, pg_picture_tr_row_doc(array('doc_json' => '{broken')), 'a broken document');
	pg_assert_same(array('v' => 1, 'layers' => array()), pg_picture_tr_row_doc(array('doc_json' => '{"v":1,"layers":[]}')), 'a save row decoded');
}

// A file's texts go when it is deleted, binned or changed outside the editor.
function test_picture_translation_prune_reasons()
{
	pg_assert_same('', pg_picture_tr_prune_reason(true, false, true), 'kept: there, not binned, document live');
	pg_assert_same('deleted', pg_picture_tr_prune_reason(false, false, false), 'deleted');
	pg_assert_same('binned', pg_picture_tr_prune_reason(true, true, true), 'binned');
	pg_assert_same('changed', pg_picture_tr_prune_reason(true, false, false), 'changed outside the editor');
}

// The state moves: 0 waiting, 1 drawn, 2 out of date. A save of the source
// or a changed translation turns only a drawn row out of date; a draw makes
// any row drawn; only a drawn row is shown.
function test_picture_translation_state_moves()
{
	pg_assert_same(0, pg_picture_tr_state_after(0, 'save'), 'waiting stays waiting on a save');
	pg_assert_same(2, pg_picture_tr_state_after(1, 'save'), 'drawn goes out of date on a save');
	pg_assert_same(2, pg_picture_tr_state_after(2, 'save'), 'out of date stays');
	pg_assert_same(0, pg_picture_tr_state_after(0, 'translation'), 'waiting stays on a translation');
	pg_assert_same(2, pg_picture_tr_state_after(1, 'translation'), 'drawn goes out of date on a translation');
	pg_assert_same(1, pg_picture_tr_state_after(0, 'draw'), 'a draw from waiting');
	pg_assert_same(1, pg_picture_tr_state_after(2, 'draw'), 'a draw from out of date');
	pg_assert_same(1, pg_picture_tr_state_after(1, 'unknown'), 'an unknown event changes nothing');
	pg_assert_same(0, pg_picture_tr_state_after(9, 'save'), 'an unknown state reads as waiting');

	pg_assert_true(pg_picture_tr_shown(1), 'drawn is shown');
	pg_assert_false(pg_picture_tr_shown(0), 'waiting is not shown');
	pg_assert_false(pg_picture_tr_shown(2), 'out of date is not shown');
}

// Where a picture is saved, restored or deleted, the module is called after
// the version is written (or the rows are gone).
function test_picture_translation_editor_hooks()
{
	$after = picture_translation_body('includes/fn/image_editor.php', 'pg_file_versions_after_save');
	pg_assert_contains('pg_picture_tr_saved(', $after, 'a replace save refreshes the texts');
	pg_assert_true(strpos($after, 'pg_picture_tr_saved(') > strpos($after, 'pg_file_versions_add('), 'after the version is kept');

	$keep = picture_translation_body('includes/fn/image_editor.php', 'pg_image_editor_canvas_keep');
	pg_assert_contains('pg_picture_tr_saved(', $keep, 'a canvas save refreshes the texts');

	$delete = picture_translation_body('includes/fn/image_editor.php', 'pg_file_versions_delete_file');
	pg_assert_contains('pg_picture_tr_forget(', $delete, 'a deleted file takes its texts and rows');
	pg_assert_true(strpos($delete, 'pg_picture_tr_forget(') < strpos($delete, 'pg_file_versions_ready()'), 'even before the versions table exists');

	$restore = picture_translation_body('includes/fn/image_editor.php', 'pg_image_editor_action_restore');
	pg_assert_contains('pg_picture_tr_saved(', $restore, 'a restore refreshes the texts');

	$sweep = picture_translation_body('includes/fn/image_editor.php', 'pg_file_versions_sweep');
	pg_assert_contains('pg_picture_tr_prune(', $sweep, 'the daily sweep drops binned and changed pictures');

	// Only a canvas in Files asks for its texts; a Workspace canvas (a
	// member's or an agent's) keeps none.
	pg_assert_contains('$words = false, ', $keep, 'texts only when asked');
	$save = picture_translation_body('includes/fn/image_editor.php', 'pg_image_editor_save_canvas');
	pg_assert_contains("'saved' : 'new', true, 0, \$why)", $save, 'the Files canvas save asks');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php'), ", 'new', true)") === false, 'the Workspace canvas does not');
}

// Where a translation is written or taken away, the drawn rows of the
// pictures that use it go out of date.
function test_picture_translation_store_hooks()
{
	pg_tr_load();

	$save = picture_translation_body('includes/translate/store.php', 'pg_tr_save_translation');
	pg_assert_contains('pg_picture_tr_translation_written(', $save, 'a written translation');
	pg_assert_true(strpos($save, 'pg_picture_tr_translation_written(') < strpos($save, 'INSERT INTO translations'), 'compared before it is written');
	pg_assert_true(strpos($save, 'pg_tr_reviewed_kept(') < strpos($save, 'pg_picture_tr_translation_written('), 'not when the write is refused');

	$clear = picture_translation_body('includes/translate/store.php', 'pg_tr_clear');
	pg_assert_contains('pg_picture_tr_translations_removed(', $clear, 'Clear translations');

	$hand = picture_translation_body('includes/translate/hand_save.php', 'pg_tr_hand_save');
	pg_assert_contains('pg_picture_tr_translations_removed(', $hand, 'an emptied box on the Translations screen');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
	pg_assert_contains('pg_picture_tr_translations_removed(', $api, 'a translation set back to pending over the API');

	// The whole site counts and sends a picture's texts only within the
	// Pictures group's bound (tests/picture_translation_group_test.php);
	// without the table, none.
	pg_assert_same("u.owner_type NOT IN ('ui', 'file')", pg_tr_owner_where(array()), 'whole site leaves files out before the table');
	pg_assert_same('(0 = 1)', pg_tr_owner_where(array(array('file', '*'))), 'every file is never selected: only those with a row');
}

// The module is loaded with the rest and carries the gate.
function test_picture_translation_module_loaded()
{
	$family = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/picture_load.php');
	pg_assert_contains("/includes/fn/picture_translation.php'", $family, 'loaded with the picture files');
	pg_assert_true(function_exists('pg_picture_tr_saved'), 'loaded');
}

// Runs $script with a script of assets/js (the editor's model unless named)
// as $name, M by default, and answers its JSON; null without Node. The script
// goes through a file, never `node -e`: on Windows the shell's quoting turns
// the double quotes of an inline script into spaces.
function picture_translation_node($script, $module = 'pg_image_editor_model.js', $name = 'M')
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpictr');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var ' . $name . ' = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/' . $module) . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A translated text is fitted to the source's box: it shrinks to fit, never
// under 70% of the source's size; one that still does not fit is drawn at
// 70% and marked.
function test_picture_translation_fit_floor_and_mark()
{
	$r = picture_translation_node('console.log(JSON.stringify(['
		. ' M.languageFit(200, 50, 180, 50),'
		. ' M.languageFit(200, 50, 250, 50),'
		. ' M.languageFit(200, 70, 200, 100),'
		. ' M.languageFit(200, 50, 400, 50),'
		. ' M.languageFit(0, 0, 0, 0)'
		. ']));');

	if ($r === null) {
		pg_assert_true(true, 'Node is not available');
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'model loaded');
	pg_assert_same(array('scale' => 1, 'mark' => false), $r[0], 'a shorter text keeps its size');
	pg_assert_same(array('scale' => 0.8, 'mark' => false), $r[1], 'a longer one shrinks to the width');
	pg_assert_same(array('scale' => 0.7, 'mark' => false), array('scale' => round($r[2]['scale'], 4), 'mark' => $r[2]['mark']), 'more lines shrink to the height, 70% still fits');
	pg_assert_same(array('scale' => 0.7, 'mark' => true), $r[3], 'never under 70%, and marked');
	pg_assert_same(array('scale' => 1, 'mark' => false), $r[4], 'an empty box is left alone');
}

// The language's words go into the layers by id and field; a text with no
// translation keeps the source's words; the source layers are kept apart.
// Draw all takes the languages that are translated or out of date.
function test_picture_translation_language_doc()
{
	$r = picture_translation_node('var doc = { v: 1, artboard: { width: 100, height: 50 }, layers: ['
		. ' { id: "t1", type: "text", text: "Sale", size: 40 },'
		. ' { id: "t2", type: "text", text: "199 TL only", size: 20 },'
		. ' { id: "s1", type: "sticker", label: "New" },'
		. ' { id: "r1", type: "rect" } ] };'
		. 'var put = M.languageDoc(doc, [{ id: "t1", field: "text", text: "Rebajas" }, { id: "t2", field: "text", text: null }, { id: "s1", field: "label", text: "Nuevo" }, { id: "x", field: "text", text: "Lost" }]);'
		. 'console.log(JSON.stringify({'
		. ' texts: put.doc.layers.map(function (l) { return l.text || l.label || ""; }),'
		. ' fitted: Object.keys(put.source),'
		. ' kept: doc.layers[0].text,'
		. ' none: M.languageDoc(null, []),'
		. ' drawable: [M.languageDrawable({ total: 2, translated: 2 }), M.languageDrawable({ total: 2, translated: 1 }), M.languageDrawable({ total: 0, translated: 0 }), M.languageDrawable({ total: 2, translated: 2, rtl: true })],'
		. ' all: M.languagesToDraw([{ code: "de", state: "translated", total: 2, translated: 2 }, { code: "fr", state: "out_of_date", total: 2, translated: 2 }, { code: "es", state: "drawn", total: 2, translated: 2 }, { code: "it", state: "not_translated", total: 2, translated: 1 }, { code: "ar", state: "translated", rtl: true, total: 2, translated: 2 }, { code: "nl", state: "look", total: 2, translated: 2 }, { code: "pt", state: "out_of_date", total: 2, translated: 1 }, { code: "sv", state: "translated", total: 0, translated: 0 }])'
		. '}));');

	if ($r === null) {
		pg_assert_true(true, 'Node is not available');
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'model loaded');
	pg_assert_same(array('Rebajas', '199 TL only', 'Nuevo', ''), $r['texts'], 'translations in place, an untranslated text kept');
	pg_assert_same(array('t1'), $r['fitted'], 'only a text layer whose words changed is fitted');
	pg_assert_same('Sale', $r['kept'], 'the source document is not changed');
	pg_assert_same(null, $r['none'], 'no document, nothing to draw');
	pg_assert_same(array(true, false, false, false), $r['drawable'], 'Draw: only with every text translated, never right to left');
	pg_assert_same(array('de', 'fr'), $r['all'], 'Draw all: translated and out of date, never right to left');
	pg_assert_false(in_array('pt', $r['all'], true), 'Draw all: an out-of-date language with a text not translated is left out');
}

// The list's state of a language: from its row when drawn or out of date,
// else from how many of the texts are translated; after a draw the row is
// Drawn, or Look by hand when a text did not fit.
function test_picture_translation_list_states()
{
	pg_assert_same('not_translated', pg_picture_tr_list_state(null, 3, 0), 'no row, nothing translated');
	pg_assert_same('not_translated', pg_picture_tr_list_state(array('state' => 0, 'fit' => 0), 3, 2), 'partly translated');
	pg_assert_same('translated', pg_picture_tr_list_state(array('state' => 0, 'fit' => 0), 3, 3), 'every text translated, not drawn');
	pg_assert_same('not_translated', pg_picture_tr_list_state(null, 0, 0), 'no texts');
	pg_assert_same('out_of_date', pg_picture_tr_list_state(array('state' => 2, 'fit' => 0), 3, 3), 'out of date');

	foreach (array(0, 1, 2) as $before) {
		pg_assert_same('drawn', pg_picture_tr_list_state(array('state' => pg_picture_tr_state_after($before, 'draw'), 'fit' => 0), 3, 3), 'a draw from ' . $before . ' is Drawn');
		pg_assert_same('look', pg_picture_tr_list_state(array('state' => pg_picture_tr_state_after($before, 'draw'), 'fit' => 1), 3, 1), 'a draw that did not fit is Look by hand');
	}

	pg_assert_same('out_of_date', pg_picture_tr_list_state(array('state' => pg_picture_tr_state_after(1, 'save'), 'fit' => 1), 3, 3), 'a save after a draw: out of date');
}

// A draw names the picture by a stamp of the file, the language, the
// document and the words it was given: another file, another language, a
// changed document or changed words do not match it.
function test_picture_translation_draw_refusals()
{
	$texts = array(array('id' => 't1', 'field' => 'text', 'text' => 'Rebajas'), array('id' => 't2', 'field' => 'text', 'text' => null));
	$stamp = pg_picture_tr_stamp(7, 'es', str_repeat('a', 40), $texts);
	$facts = array('access' => true, 'language' => true, 'rtl' => false, 'live' => true, 'sent' => $stamp, 'stamp' => $stamp);

	pg_assert_same(40, strlen($stamp), 'a SHA-1');
	pg_assert_false($stamp === pg_picture_tr_stamp(8, 'es', str_repeat('a', 40), $texts), 'another file');
	pg_assert_false($stamp === pg_picture_tr_stamp(7, 'de', str_repeat('a', 40), $texts), 'another language');
	pg_assert_false($stamp === pg_picture_tr_stamp(7, 'es', str_repeat('b', 40), $texts), 'another document');
	pg_assert_false($stamp === pg_picture_tr_stamp(7, 'es', str_repeat('a', 40), array($texts[0])), 'other words');

	pg_assert_same('', pg_picture_tr_draw_refusal($facts), 'a right draw goes through');
	pg_assert_same('access', pg_picture_tr_draw_refusal(array_merge($facts, array('access' => false))), 'no right to the folder');
	pg_assert_same('language', pg_picture_tr_draw_refusal(array_merge($facts, array('language' => false))), 'not a target language');
	pg_assert_same('rtl', pg_picture_tr_draw_refusal(array_merge($facts, array('rtl' => true))), 'right to left is not drawn');
	pg_assert_same('changed', pg_picture_tr_draw_refusal(array_merge($facts, array('live' => false))), 'no live canvas document');
	pg_assert_same('stamp', pg_picture_tr_draw_refusal(array_merge($facts, array('sent' => pg_picture_tr_stamp(8, 'es', str_repeat('a', 40), $texts)))), 'the picture of another file');
	pg_assert_same('stamp', pg_picture_tr_draw_refusal(array_merge($facts, array('sent' => pg_picture_tr_stamp(7, 'de', str_repeat('a', 40), $texts)))), 'the picture of another language');
	pg_assert_same('stamp', pg_picture_tr_draw_refusal(array_merge($facts, array('sent' => ''))), 'no stamp');
	pg_assert_same('untranslated', pg_picture_tr_draw_refusal(array_merge($facts, array('missing' => 1))), 'a text not translated into the language');
	pg_assert_same(1, pg_picture_tr_untranslated($texts), 'one text without a translation');
	pg_assert_same(0, pg_picture_tr_untranslated(array($texts[0])), 'every text translated');
	pg_assert_same(1, pg_picture_tr_untranslated(array(array('id' => 'a', 'field' => 'text', 'text' => ''))), 'an empty translation is none');

	// The draw asks the editor's file check (the folder's edit right)
	// before it reads or writes anything.
	$body = picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_draw_answer');
	$check = strpos($body, 'pg_image_editor_file(');

	pg_assert_true($check !== false, 'the draw checks the file and the right');
	pg_assert_true($check < strpos($body, 'pg_picture_tr_draw_canvas('), 'before a canvas\'s picture is taken');
	pg_assert_true($check < strpos($body, 'pg_picture_tr_draw_photo('), 'before a photo\'s is drawn');
	pg_assert_true(strpos($body, 'pg_picture_tr_keep(') > strpos($body, 'pg_picture_tr_draw_refusal('), 'a draw is kept once it is taken');
	pg_assert_true(strpos(picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_keep_write'), 'pg_page_cache_mark_dirty()') !== false, 'a draw marks the page cache');
	pg_assert_true(strpos($body, "'missing'  => pg_picture_tr_untranslated(\$texts)") !== false, 'the draw counts the texts not translated');
	pg_assert_true(strpos($body, 'count($texts), count($texts) - pg_picture_tr_untranslated($texts))') !== false, 'the state after a draw is read from the real count');

	// The target languages live in a translate file only pg_tr_load() reads.
	foreach (array('pg_picture_tr_draw_answer', 'pg_picture_tr_languages_answer') as $function) {
		$code = picture_translation_body('includes/fn/picture_translation.php', $function);
		$load = strpos($code, 'pg_tr_load()');

		pg_assert_true(($load !== false) && ($load < strpos($code, 'pg_tr_target_languages()')), $function . ' loads the translate files first');
	}
}

// A language's picture has a name beside its source's and is left out of
// the File Manager, the file pickers and Where used.
function test_picture_translation_pictures_hidden()
{
	pg_assert_same('banner-de.png', pg_picture_tr_picture_name('banner.jpg', 'de'), 'the stem and the language');
	pg_assert_same('banner-pt-br.png', pg_picture_tr_picture_name('banner.png', 'pt-BR'), 'lower case');
	pg_assert_same('', pg_picture_tr_hidden_sql('files.id', false), 'nothing before the table');
	pg_assert_same(' AND (files.id NOT IN (SELECT picture_file_id FROM file_translation))', pg_picture_tr_hidden_sql('files.id', true), 'the table\'s pictures left out');

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_list.php');
	pg_assert_same(2, substr_count($list, "pg_picture_tr_hidden_sql('files.id')"), 'both File Manager lists');
	pg_assert_true(strpos(picture_translation_body('includes/fn/picker.php', 'pg_picker_where_for'), 'pg_picture_tr_hidden_sql(') !== false, 'the file pickers');
	pg_assert_true(strpos(picture_translation_body('includes/fn/image_editor.php', 'pg_image_editor_action_sticker_files'), 'pg_picture_tr_hidden_sql(') !== false, 'the Design Canvas\'s pictures from Files');
	pg_assert_true(strpos(picture_translation_body('includes/explorer/handle_file_usage.php', 'pg_explorer_handle_file_usage'), 'pg_picture_tr_is_picture(') !== false, 'Where used');
}

// A photo with text layers is drawn as well as a canvas: its live document
// is the newest save over a base row; the language's picture keeps the
// photo's format.
function test_picture_translation_photo_kinds()
{
	$canvas = picture_translation_doc(array());
	$photo = array('v' => 1, 'source' => array('fileId' => 7, 'width' => 800, 'height' => 600, 'base' => 2), 'geometry' => array('rot' => 0), 'layers' => array());

	pg_assert_same('canvas', pg_picture_tr_doc_kind($canvas), 'an artboard is a canvas');
	pg_assert_same('photo', pg_picture_tr_doc_kind($photo), 'a source picture is a photo');
	pg_assert_same('photo', pg_picture_tr_doc_kind(json_decode(json_encode($photo))), 'decoded as objects too');
	pg_assert_same('', pg_picture_tr_doc_kind(array('v' => 1, 'geometry' => array())), 'neither');
	pg_assert_same('', pg_picture_tr_doc_kind(null), 'no document');
	pg_assert_same('', pg_picture_tr_doc_kind(array('v' => 1, 'source' => array('base' => 2), 'artboard' => array('width' => 9, 'height' => 9))), 'both is neither');

	pg_assert_same('summer-de.jpg', pg_picture_tr_picture_name('summer.jpg', 'de', 'jpg'), 'a photo keeps its format');
	pg_assert_same('summer-de.webp', pg_picture_tr_picture_name('summer.jpg', 'de', 'webp'), 'or the export\'s');
	pg_assert_same('summer-de.png', pg_picture_tr_picture_name('summer.jpg', 'de'), 'a canvas is a PNG');

	// The pixels are made from the base the live document names, never a
	// base the request names, through the save's own steps.
	$body = picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_draw_photo');
	pg_assert_true(strpos($body, 'pg_image_editor_photo_parts(') !== false, 'the browser\'s overlay and masks taken as a save takes them');
	pg_assert_true(strpos($body, 'pg_image_editor_photo_pixels(') !== false, 'drawn on the base as a save draws');
	pg_assert_true(strpos($body, "\$live['base']") !== false, 'from the live document\'s base');
	pg_assert_false(strpos($body, "\$request['base']") !== false, 'not one the request names');
	pg_assert_true(strpos($body, "'first_frame'] = true") !== false, 'an animated photo gives its first frame');

	// The save reads the redaction from its recipe after the parts moved out.
	pg_assert_true(strpos(picture_translation_body('includes/fn/image_editor.php', 'pg_image_editor_save'), "!empty(\$edit['redact'])") !== false, 'a redacted save is still marked');

	$r = picture_translation_node('var doc = { v: 1, source: { fileId: 3, width: 800, height: 600, base: 2 }, geometry: { rot: 0 }, layers: [ { id: "t1", type: "text", text: "Sale" } ] };'
		. 'var put = M.languageDoc(M.versionOpenDoc(doc, 9), [{ id: "t1", field: "text", text: "Rebajas" }]);'
		. 'console.log(JSON.stringify({ text: put.doc.layers[0].text, file: put.doc.source.fileId, base: put.doc.source.base === undefined, fitted: Object.keys(put.source) }));');

	if ($r === null) {
		pg_assert_true(true, 'Node is not available');
		return;
	}

	pg_assert_same(array('text' => 'Rebajas', 'file' => 9, 'base' => true, 'fitted' => array('t1')), $r, 'a photo\'s document takes the words as a canvas\'s does');
}

// The queue: the languages' rows waiting or out of date whose every text is
// translated, of the languages that are drawn (no right to left), in a
// bounded list.
function test_picture_translation_queue_sql()
{
	$sql = pg_picture_tr_queue_sql(array('de', 'fr'), 200);

	pg_assert_contains('ft.state IN (0, 2)', $sql, 'waiting and out of date rows');
	pg_assert_contains("ft.language IN ('de', 'fr')", $sql, 'only the languages drawn');
	pg_assert_contains("NOT EXISTS (SELECT 1 FROM translations t WHERE t.string_id = u.string_id AND t.language = ft.language AND t.text <> '')", $sql, 'a row with an untranslated text is left out');
	pg_assert_contains('EXISTS (SELECT 1 FROM translation_uses', $sql, 'a picture with texts');
	pg_assert_contains('LIMIT 200', $sql, 'bounded');
	pg_assert_same('', pg_picture_tr_queue_sql(array(), 200), 'no language, no query');
	pg_assert_contains("ft.language IN ('pt-BR')", pg_picture_tr_queue_sql(array('pt-BR'), 5), 'a code with a region');
	pg_assert_false(strpos(pg_picture_tr_queue_sql(array("x' OR '1"), 5), "OR '1") !== false, 'a code with a quote does not reach the query');

	// The Pictures group offers the queue; its view prints the editor and
	// the queue's own script.
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/translations.php');
	pg_assert_contains("'draw' => 1", $screen, 'a link to the queue');
	pg_assert_contains('assets/js/picture_queue.js', $screen, 'the queue\'s script');
	pg_assert_contains('pg_picture_tr_queue(', $screen, 'the queue\'s rows');
	pg_assert_contains('data-pq-reason="1"', $screen, 'the reason a row waits is its own part, dropped once drawn');
	pg_assert_contains('pg-list-row-head pg-list-row-head-wrap', $screen, 'the pill goes under a name it would cut');
	pg_assert_contains('data-pq-edit="1"\' . ($queue_large ? \'\' : \' hidden\')', $screen, 'a row to look at by hand offers the Design Canvas, hidden until the run ends');
	pg_assert_contains('data-pg-image-edit="\' . h($queue_item[\'name\'])', $screen, 'the button opens the row\'s picture');
	pg_assert_contains('class="pg-button pg-button-quiet" id="pg_pq_stop"', $screen, 'Stop is quiet');
	pg_assert_contains('class="pg-button pg-button-quiet pg-button-sm" href="\' . h($url(array(\'draw\' => 1', $screen, 'the group\'s button is quiet');
}

// The queue's script: the count left, a row's reason, edit link, button and
// end line. The state a draw's answer gives is the shared drawing's
// (tests/picture_auto_test.php).
function test_picture_translation_queue_script()
{
	$r = picture_translation_node('console.log(JSON.stringify({'
		. ' left: Q.left([{ status: "waiting" }, { status: "drawing" }, { status: "drawn" }, { status: "failed" }, { status: "waiting" }]),'
		. ' reason: ["waiting", "drawing", "drawn", "look", "skipped", "failed"].map(Q.reasonShown),'
		. ' edit: [Q.editShown("look", false), Q.editShown("look", true), Q.editShown("drawn", false), Q.editShown("failed", false)],'
		. ' tone: [Q.buttonTone(true), Q.buttonTone(false)],'
		. ' end: [[{ status: "drawn" }], [{ status: "drawn" }, { status: "look" }, { status: "look" }], [{ status: "failed" }, { status: "look" }]].map(function (rows) {'
		. '  return Q.endText(rows, { done: "D", doneLook: "L{n}", doneFailed: "F{n}" }); })'
		. '}));', 'picture_queue.js', 'Q');

	if ($r === null) {
		pg_assert_true(true, 'Node is not available');
		return;
	}

	pg_assert_same(array('left' => 3,
		'reason' => array(true, true, false, false, false, false), 'edit' => array(true, false, false, false),
		'tone' => array('pg-button-quiet', 'pg-button-fill'), 'end' => array('D', 'L2', 'F1')), $r, 'left counts what is waiting or drawing; the reason goes once drawn; Look by hand offers the editor once the run ends; Stop is quiet, Continue the fill; the end line counts the rows to look at by hand, after the failed ones');
}

// The words of a list of words, as node id => text.
function picture_translation_nodes($words)
{
	$out = array();

	foreach ($words as $word) {
		$out[$word['node_id']] = $word['text'];
	}

	return $out;
}

// A text wholly off the artboard is not counted: left, below, turned out of
// a corner; one partly on is. With no artboard (a photo) every layer counts.
function test_picture_translation_off_the_artboard()
{
	$doc = picture_translation_doc(array(
		array('id' => 'on', 'type' => 'text', 'text' => 'On the board', 'x' => 100, 'y' => 100, 'w' => 300, 'h' => 60),
		array('id' => 'left', 'type' => 'text', 'text' => 'Left of it', 'x' => -400, 'y' => 100, 'w' => 300, 'h' => 60),
		array('id' => 'below', 'type' => 'sticker', 'label' => 'Below it', 'x' => 100, 'y' => 1100, 'w' => 200, 'h' => 200),
		array('id' => 'edge', 'type' => 'text', 'text' => 'Touching the edge', 'x' => 1080, 'y' => 100, 'w' => 300, 'h' => 60),
		array('id' => 'part', 'type' => 'text', 'text' => 'Partly on', 'x' => 1000, 'y' => 100, 'w' => 300, 'h' => 60),
		array('id' => 'no-box', 'type' => 'text', 'text' => 'No box known'),
	));

	pg_assert_same(array('on' => 'On the board', 'part' => 'Partly on', 'no-box' => 'No box known'), picture_translation_nodes(pg_picture_tr_doc_words($doc)), 'off the artboard left out, partly on kept');
	pg_assert_same(array(0, 1, 2), array_map(function ($w) { return $w['position']; }, pg_picture_tr_doc_words($doc)), 'positions count only the kept words');

	// Turned: a long bar whose upright box reaches the board but whose turned
	// shape lies wholly beyond its corner, and one turned onto the board.
	$turned = picture_translation_doc(array(
		array('id' => 'corner', 'type' => 'text', 'text' => 'Past the corner', 'x' => 1040, 'y' => -110, 'w' => 300, 'h' => 20, 'rot' => 45),
		array('id' => 'into', 'type' => 'text', 'text' => 'Turned onto it', 'x' => -140, 'y' => 500, 'w' => 300, 'h' => 20, 'rot' => 90),
		array('id' => 'away', 'type' => 'text', 'text' => 'Turned away', 'x' => -310, 'y' => 500, 'w' => 300, 'h' => 20, 'rot' => 0),
	));

	pg_assert_same(array('into' => 'Turned onto it'), picture_translation_nodes(pg_picture_tr_doc_words($turned)), 'the turn is taken into the test');

	$photo = array('v' => 1, 'source' => array('fileId' => 7, 'width' => 800, 'height' => 600), 'geometry' => array('rot' => 0),
		'layers' => array(array('id' => 'far', 'type' => 'text', 'text' => 'Far away', 'x' => -5000, 'y' => -5000, 'w' => 100, 'h' => 40)));

	pg_assert_same(array('far' => 'Far away'), picture_translation_nodes(pg_picture_tr_doc_words($photo)), 'no artboard keeps every layer');

	// A still is drawn at rest: a key that would bring a text in is not read.
	$keyed = picture_translation_doc(array(array('id' => 'k', 'type' => 'text', 'text' => 'Comes in', 'x' => -400, 'y' => 100, 'w' => 300, 'h' => 60,
		'anim' => array('keys' => array(array('t' => 0, 'x' => 0, 'y' => 0), array('t' => 1000, 'x' => 500, 'y' => 0))))));

	pg_assert_same(array(), pg_picture_tr_doc_words($keyed), 'a still reads the rest only');
}

// An animation's words: the scenes in play order (the open one from
// doc.layers, a closed one from its entry), visible, on the artboard at rest
// or at one of the layer's keys, each node unique, one word once.
function test_picture_translation_animation_words()
{
	$doc = picture_translation_doc(array(
		array('id' => 'l1', 'type' => 'text', 'text' => 'Second scene', 'x' => 10, 'y' => 10, 'w' => 300, 'h' => 60),
		array('id' => 'l2', 'type' => 'text', 'text' => 'Spring sale', 'x' => 10, 'y' => 100, 'w' => 300, 'h' => 60),
	));
	$doc['scene'] = 's2';
	$doc['scenes'] = array(
		array('id' => 's1', 'name' => '', 'layers' => array(
			array('id' => 'l1', 'type' => 'text', 'text' => 'First scene', 'x' => 10, 'y' => 10, 'w' => 300, 'h' => 60),
			array('id' => 'l2', 'type' => 'text', 'text' => 'Spring sale', 'x' => 10, 'y' => 100, 'w' => 300, 'h' => 60),
			array('id' => 'l3', 'type' => 'text', 'text' => 'Never on', 'x' => -900, 'y' => 10, 'w' => 300, 'h' => 60),
			array('id' => 'l4', 'type' => 'text', 'text' => 'Keyed in', 'x' => -900, 'y' => 10, 'w' => 300, 'h' => 60,
				'anim' => array('keys' => array(array('t' => 0, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0), array('t' => 2000, 'x' => 1000, 'y' => 0, 'scale' => 1, 'rot' => 0)))),
			array('id' => 'l5', 'type' => 'sticker', 'label' => 'Hidden one', 'hidden' => true, 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 100),
		)),
		array('id' => 's2', 'name' => ''),
		array('id' => 's3', 'name' => '', 'layers' => array(
			array('id' => 'l1', 'type' => 'sticker', 'label' => 'Third scene', 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 100),
		)),
	);

	$words = pg_picture_tr_anim_words($doc);

	pg_assert_same(array('s1:l1' => 'First scene', 's1:l2' => 'Spring sale', 's1:l4' => 'Keyed in', 's2:l1' => 'Second scene', 's3:l1' => 'Third scene'),
		picture_translation_nodes($words), 'scenes in play order, a key bringing a layer in, a repeated layer id unique, one word once');
	pg_assert_same(array(0, 1, 2, 3, 4), array_map(function ($w) { return $w['position']; }, $words), 'positions over every scene');
	pg_assert_same('label', $words[4]['field'], 'a sticker\'s label');
	pg_assert_same(pg_tr_hash('Spring sale', 'text'), $words[1]['hash'], 'the same hash as a page\'s words');
	pg_assert_same($words, pg_picture_tr_anim_words(json_decode(json_encode($doc))), 'object decode reads the same');

	// No scenes, one scene or an open scene not among them: doc.layers alone,
	// by the layer's own id as a still.
	$one = picture_translation_doc(array(array('id' => 't1', 'type' => 'text', 'text' => 'Only words', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 40)));
	pg_assert_same(array('t1' => 'Only words'), picture_translation_nodes(pg_picture_tr_anim_words($one)), 'no scenes');
	$one['scenes'] = array(array('id' => 's1'), array('id' => 's2', 'layers' => array(array('id' => 'x', 'type' => 'text', 'text' => 'Not played', 'x' => 0, 'y' => 0, 'w' => 9, 'h' => 9))));
	$one['scene'] = 's9';
	pg_assert_same(array('t1' => 'Only words'), picture_translation_nodes(pg_picture_tr_anim_words($one)), 'an open scene not among them is no scenes, as the editor opens it');

	// A layer in a group that moves by keys is counted wherever it rests.
	$grouped = picture_translation_doc(array(array('id' => 'g1', 'type' => 'text', 'text' => 'Group moves it', 'x' => -900, 'y' => 0, 'w' => 100, 'h' => 40,
		'grp' => array('a'), 'gfx' => array('a' => array('keys' => array(array('t' => 0, 'x' => 0), array('t' => 900, 'x' => 1000)))))));
	pg_assert_same(array('g1' => 'Group moves it'), picture_translation_nodes(pg_picture_tr_anim_words($grouped)), 'a group\'s keys count the layer');
}

// The node ids: a scene's id and the layer's, within 64 characters, never
// the same for two (scene, layer) pairs.
function test_picture_translation_animation_node_ids()
{
	pg_assert_same('l3', pg_picture_tr_anim_node_id('', 'l3'), 'no scenes: the layer\'s own id');
	pg_assert_same('s2:l3', pg_picture_tr_anim_node_id('s2', 'l3'), 'scene and layer');
	pg_assert_same('s2:a:b', pg_picture_tr_anim_node_id('s2', 'a:b'), 'a colon in the layer id');

	$long = pg_picture_tr_anim_node_id('s2', str_repeat('x', 64));
	pg_assert_true(strlen($long) <= 64, 'a long pair stays within 64');
	pg_assert_same(':', $long[0], 'hashed, never like a plain pair');
	pg_assert_true(pg_picture_tr_anim_node_id('a:b', 'c') !== pg_picture_tr_anim_node_id('a', 'b:c'), 'a colon in a scene id never joins two pairs');
	pg_assert_true(pg_picture_tr_anim_node_id('s1', str_repeat('x', 64)) !== $long, 'two long pairs differ');
}

// animation.save: the Save animation dialog's choices, numbers and known
// names only; the validator refuses any other, the kept document carries
// only a valid one.
function test_picture_translation_animation_save()
{
	$save = array('edge' => 480, 'fps' => 15, 'loop' => 0, 'dither' => true, 'sound' => false);
	$doc = picture_translation_doc(array());

	$doc['animation'] = array('save' => $save);
	pg_assert_same('', pg_image_edit_validate($doc)['error'], 'a valid save');
	pg_assert_true(pg_image_editor_animation_save_valid(array('edge' => 1280, 'fps' => 30)), 'only size and rate');

	$bad = array(
		'not an object'  => 'gif',
		'empty'          => array(),
		'no rate'        => array('edge' => 480),
		'an unknown rate' => array('edge' => 480, 'fps' => 7),
		'a string edge'  => array('edge' => '480', 'fps' => 15),
		'a fraction'     => array('edge' => 480.5, 'fps' => 15),
		'too large'      => array('edge' => 9000, 'fps' => 15),
		'a negative loop' => array('edge' => 480, 'fps' => 15, 'loop' => -1),
		'dither as text' => array('edge' => 480, 'fps' => 15, 'dither' => 'yes'),
		'sound as 1'     => array('edge' => 480, 'fps' => 15, 'sound' => 1),
		'an unknown name' => array('edge' => 480, 'fps' => 15, 'codec' => 'x'),
	);

	foreach ($bad as $label => $value) {
		$doc['animation'] = array('save' => $value);
		pg_assert_same('animation', pg_image_edit_validate($doc)['error'], 'refused: ' . $label);
	}

	// A browser's animation member without a save is left to the strip.
	$doc['animation'] = array('source' => 7, 'base' => 2, 'format' => 'gif');
	pg_assert_same('', pg_image_edit_validate($doc)['error'], 'an opened animation\'s member');

	// Kept: the server's source, base and format with the valid save.
	$sent = json_decode(json_encode(array('v' => 1, 'artboard' => array('width' => 100, 'height' => 100), 'layers' => array(), 'animation' => array('source' => 99, 'save' => $save))));
	$kept = json_decode(pg_image_editor_animation_doc_json($sent, 7, 2, 'gif'), true);
	pg_assert_same(array('source' => 7, 'base' => 2, 'format' => 'gif', 'save' => $save), $kept['animation'], 'the save kept beside the server\'s marker');
	pg_assert_same($save, pg_image_editor_animation_save_of($kept), 'read back');

	$sent->animation->save = (object) array('edge' => 480, 'fps' => 7);
	$kept = json_decode(pg_image_editor_animation_doc_json($sent, 7, 2, 'gif'), true);
	pg_assert_same(array('source' => 7, 'base' => 2, 'format' => 'gif'), $kept['animation'], 'an invalid save is not kept');
	pg_assert_same(null, pg_image_editor_animation_save_of($kept), 'saved before: none');
	pg_assert_same(null, pg_image_editor_animation_save_of(null), 'no document');

	// The dialog sends its choices with the document.
	$render = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_render.js');
	pg_assert_contains('animation: { save: ', $render, 'Save to Files sends the dialog\'s choices');
}

// The live document of an animation is of kind animation: only a version
// the animation action wrote, in a format a copy is made in; a canvas's or a
// photo's kind is as before.
function test_picture_translation_animation_kind()
{
	$canvas = picture_translation_doc(array());
	$animation = $canvas;
	$animation['animation'] = array('source' => 7, 'base' => 0, 'format' => 'webm');

	pg_assert_same('animation', pg_picture_tr_version_kind(array('source' => 'animation', 'doc_json' => json_encode($animation)), json_decode(json_encode($animation))), 'an animation');
	pg_assert_same('canvas', pg_picture_tr_version_kind(array('source' => 'save', 'doc_json' => json_encode($animation)), json_decode(json_encode($animation))), 'the member alone proves nothing');
	pg_assert_same('canvas', pg_picture_tr_version_kind(array('source' => 'save', 'doc_json' => json_encode($canvas)), json_decode(json_encode($canvas))), 'a canvas');

	$animation['animation']['format'] = 'pdf';
	pg_assert_same('', pg_picture_tr_version_kind(array('source' => 'animation', 'doc_json' => json_encode($animation)), json_decode(json_encode($animation))), 'a PDF of the scenes is no animation to copy');

	$live = picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_live_doc');
	pg_assert_contains('pg_picture_tr_version_kind(', $live, 'the live document asks the version\'s kind');
	pg_assert_contains("'save'", $live, 'and answers the animation\'s save');

	// The Languages list names an animation (its copy is made by its own
	// action); a still's draw never takes one.
	pg_assert_contains("'animation'", picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_languages_answer'), 'the Languages list');
	pg_assert_contains("'animation'", picture_translation_body('includes/fn/picture_translation.php', 'pg_picture_tr_draw_answer'), 'the panel\'s draw');

	// The prune keeps a live animation (its bytes match its newest version,
	// a video's with no size) and drops it once changed outside the editor.
	$row = array('doc_json' => json_encode($animation), 'size' => 5000, 'width' => 0, 'height' => 0);
	pg_assert_true(pg_picture_tr_holds_version($row, '/x.webm', null, function () { return true; }), 'an animation holding its bytes is live');
	pg_assert_same('', pg_picture_tr_prune_reason(true, false, true), 'kept');
	pg_assert_false(pg_picture_tr_holds_version($row, '/x.webm', null, function () { return false; }), 'changed outside the editor');
	pg_assert_true(pg_picture_tr_holds_version($row, '', 5000, null), 'in the object store, by its size');
}
