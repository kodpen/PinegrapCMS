<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a text without a translation on a translated page: how it is told
 * from the software's own wording, and what is read for that
 * (pg_tr_render_software_text(), pg_tr_untranslated_in_use(),
 * pg_tr_software_wording_known(); helpers/untranslated_text_run.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');

/** What the helper drew, one case or all of them. */
function _untranslated_text_run($case)
{
	static $out = null;

	if ($out === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/untranslated_text_run.php') . ' 2>&1', $lines);
		$out = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($out), 'the helper answers: ' . implode("\n", $lines));
	}

	return $out[$case];
}

// A text of the site is answered by the store; the software's wording, some
// 70 MB with its index, is not touched.
function test_untranslated_text_of_the_site_reads_no_wording()
{
	$one = _untranslated_text_run('one');

	pg_assert_same(array('Site text number 1', 'Willkommen'), $one['drawn'], 'drawn as written, and translated');
	pg_assert_same(array('missing', 'translated'), $one['states'], 'its state');
	pg_assert_same(array(2, 1), array($one['total'], $one['hits']), 'counted as missing');
	pg_assert_same(0, $one['wording'], 'the wording is not read');
	pg_assert_same(1, $one['queries'], 'one read of the store');

	$worded = _untranslated_text_run('worded');
	pg_assert_same(array('missing'), $worded['states'], 'a text of the site worded like the software is the site\'s');
	pg_assert_same(1, $worded['total'], 'and counts');
	pg_assert_same(0, $worded['wording'], 'without the wording');

	pg_assert_same(0, _untranslated_text_run('translated')['queries'], 'a translated text asks nothing');
}

// A page with many of them asks the store once for all, not once a text.
function test_untranslated_texts_share_one_read()
{
	$many = _untranslated_text_run('many');

	pg_assert_same(38, $many['total'], 'every text counts');
	pg_assert_same(0, $many['hits'], 'none has a translation');
	pg_assert_same(array('missing'), array_values(array_unique($many['states'])), 'all missing');
	pg_assert_true($many['queries'] <= PG_TR_UNTRANSLATED_SINGLE_READS + 1, 'reads of the store: ' . $many['queries']);
	pg_assert_same(0, $many['wording'], 'the wording is not read');
}

// A list's or a mail's text counts as data, which no verdict reads.
function test_untranslated_data_text_asks_nothing()
{
	$data = _untranslated_text_run('data');

	pg_assert_same(array('Nobody stored this', 'Produkte suchen'), $data['drawn'], 'drawn as written');
	pg_assert_same(array(0, 0), array($data['wording'], $data['queries']), 'neither the wording nor the store is read');
	pg_assert_same(array(0, 2), array($data['total'], $data['data_total']), 'off the page\'s own words');
}

// The software's wording is still told apart, plain or with a value in it, in
// the language and in English, in every shape a language is kept in.
function test_untranslated_software_wording_is_not_counted()
{
	$plain = _untranslated_text_run('plain');
	pg_assert_same(array('skipped', 'skipped', 'skipped', 'skipped'), $plain['states'], 'plain wordings');
	pg_assert_same(0, $plain['total'], 'none counts');

	$filled = _untranslated_text_run('filled');
	pg_assert_same(array('skipped', 'skipped', 'missing', 'missing'), $filled['states'], 'a value filled in, a space around it, a text of neither, half a wording');
	pg_assert_same(2, $filled['total'], 'the two others count');

	pg_assert_same(array('skipped', 'skipped', 'missing', 'missing'), _untranslated_text_run('by_hand')['states'], 'a language added by hand as one file');
	pg_assert_same(array('skipped', 'missing'), _untranslated_text_run('no_file')['states'], 'a language with no file speaks English');
}

// The quick look into the files knows the wordings the whole index knows.
function test_untranslated_wording_printed_in_the_real_files()
{
	foreach (array('Search products' => '', pg_lang_wording('Search products', 'de') => 'de', pg_lang_wording('Search products', 'tr') => 'tr') as $text => $code) {
		pg_assert_true(pg_tr_software_wording_printed($text, $code), $text);
	}

	pg_assert_false(pg_tr_software_wording_printed(pg_lang_wording('Search products', 'de'), ''), 'no German without the German file');
	pg_assert_false(pg_tr_software_wording_printed('Our bakery opened in 1974', 'de'), 'a text of the site');
	pg_assert_false(pg_tr_software_wording_printed('{var:1} items', 'de'), 'a template is no printed text');
}
