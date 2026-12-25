<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the titles of what a form's answers point at
 * (includes/fn/form_reference_titles.php): how the stored rows of an answer
 * become titles, and who is told a title (the rule in the source).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_form_reference_titles_of_stored_rows()
{
	$asked = array();
	$label = function ($kind, $code, $may_read) use (&$asked) {
		$asked[] = $may_read;
		$titles = array('AAA' => 'Flat, by the sea', 'BBB' => 'Taş ev', '12' => '0');
		return $titles[$code] ?? null;
	};
	$titles = function ($values, $may_read = null) use ($label) {
		return pg_form_reference_titles(array('kind' => 'reference', 'reference_page_id' => 9), $values, $may_read, $label);
	};

	pg_assert_same('Flat, by the sea', $titles(array('AAA')));
	pg_assert_same('Flat, by the sea, Taş ev', $titles(array('AAA', 'BBB')), 'one row each');
	pg_assert_same('Flat, by the sea, Taş ev', $titles(array('AAA, BBB')), 'one row of several codes');
	pg_assert_same('Taş ev, GONE', $titles(array('BBB', '', 'GONE')), 'one with no title to tell keeps its code');
	pg_assert_same('0', $titles(array('12')), 'a title of one zero');
	pg_assert_same('two words, AAA', $titles(array('two words, AAA')), 'what is no list of codes is told whole');
	pg_assert_same('', $titles(array('')));
	pg_assert_same('', $titles(array()));

	$many = array_map(function ($n) { return 'C' . $n; }, range(1, pg_coll_ref_max() + 5));
	pg_assert_same(implode(', ', $many), $titles($many), 'more rows than one value is read for');
	pg_assert_same(implode(', ', $many), $titles(array(implode(', ', $many))), 'more codes in one value: none is lost');

	$asked = array();
	$reader = function () { return true; };
	$titles(array('AAA'), $reader);
	pg_assert_true($asked === array($reader), 'the reader is asked for each');
}

// Who is signed in as an e-mail is written says nothing of who reads it.
function test_form_reference_label_never_asks_the_session()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');

	foreach (array('check_view_access', 'check_edit_access', 'USER_ID', 'USER_LOGGED_IN', '$_SESSION', 'pg_coll_ref_load_pages', 'pg_sw_feed_reference_label') as $word) {
		pg_assert_false(strpos($code, $word), $word);
	}

	pg_assert_contains('pg_reference_shown_sql($form_page_id, true)', $code, 'judged for a visitor not signed in');
	pg_assert_contains("get_access_control_type((int) \$folder_id) === 'public'", $code);
}

// The rule run on its own source, the site's facts given: $shown is what the
// form's record views show a visitor not signed in (null for a form without
// one), $passes whether the record is among it, $record what the lookup of a
// Complete record's public title finds, null for none.
function _test_frt_label($shown, $passes, $record = array('code' => 'AAA', 'label' => 'Buying'), $may_read = null)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
	$body = function ($name) use ($source) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\([^)]*\)\s*\{(.*?)\n\}/ms', $source, $m), $name . '() is found');
		return $m[1];
	};
	$shown_of = function ($form, $for_everyone) use ($shown) {
		pg_assert_true($for_everyone, 'the reader is everyone');
		return $shown;
	};
	$count = function ($sql) use ($shown, $passes) {
		pg_assert_contains((string) $shown, $sql);
		return $passes ? '1' : '0';
	};
	$lookup = function () use ($record) {
		return $record;
	};
	$id = function () {
		return 5;
	};
	$open = eval('return function ($form_page_id, $form_id) use ($shown_of, $count) {'
		. preg_replace(array('/\bpg_reference_shown_sql\(/', '/\bdb_value\(/'), array('$shown_of(', '$count('), $body('pg_form_reference_record_public')) . '};');
	$label = eval('return function ($kind, $code, $may_read) use ($lookup, $id, $open) {'
		. preg_replace(array('/\bpg_coll_reference_lookup\(/', '/\bdb_value\(/', '/\bpg_form_reference_record_public\(/'), array('$lookup(', '$id(', '$open('), $body('pg_form_reference_label')) . '};');

	return $label(array('kind' => 'reference', 'reference_page_id' => 9), 'AAA', $may_read);
}

function test_form_reference_label_by_what_a_visitor_is_shown()
{
	pg_assert_same('Buying', _test_frt_label('((live))', true), 'a record view everyone may open shows it');
	pg_assert_same(null, _test_frt_label('((live))', false), 'the view\'s filters keep it out');
	pg_assert_same(null, _test_frt_label('(0 = 1)', false), 'a record view that nobody may open');
	pg_assert_same('Buying', _test_frt_label(null, false), 'no record view of any kind');
	pg_assert_same(null, _test_frt_label(null, false, null), 'not Complete, or deleted');
	pg_assert_same('AAA', _test_frt_label(null, false, array('code' => 'AAA', 'label' => 'AAA')), 'no title: the code');
	pg_assert_same('Buying', _test_frt_label('(0 = 1)', false, array('code' => 'AAA', 'label' => 'Buying'), function () { return true; }), 'a reader who may open it');
}

// What the lookup tells is what the form's own choices offer: Complete
// records, and no title kept for office use.
function test_form_reference_lookup_offers_what_the_choices_do()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');

	foreach (array('pg_coll_reference_options', 'pg_coll_reference_lookup') as $name) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m), $name);
		pg_assert_contains('forms.complete = 1', $m[1], $name);
		pg_assert_contains("form_fields.rss_field = 'title'", $m[1], $name);
		pg_assert_contains('form_fields.office_use_only = 0', $m[1], $name);
	}
}
