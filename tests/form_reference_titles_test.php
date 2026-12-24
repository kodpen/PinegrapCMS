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

	pg_assert_contains('pg_ap_record_page($form_page_id)', $code);
	pg_assert_contains("get_access_control_type((int) \$folder_id) === 'public'", $code);
}

// The rule run on its own source, the site's facts given: $facts has 'page'
// (the public designed record page or null), 'passes' (its filters), 'classic'
// (a public classic page), 'any' (a record page of any kind) and 'record' (what
// the lookup of a Complete record's public title finds, null for none).
function _test_frt_label($facts, $may_read = null)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
	$body = function ($name) use ($source) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\([^)]*\)\s*\{(.*?)\n\}/ms', $source, $m), $name . '() is found');
		return $m[1];
	};
	$names = array('/\bpg_ap_record_page\(/', '/\bpg_sw_record_passes_filters\(/', '/\bpg_form_reference_classic_page_open\(/', '/\bpg_form_reference_has_record_page\(/');
	$open = eval('return function ($form_page_id, $form_id) use ($facts) {'
		. str_replace('static $pages', '$pages', preg_replace($names, array('$facts["page_of"](', '$facts["passes_of"](', '$facts["classic_of"](', '$facts["any_of"]('), $body('pg_form_reference_record_public'))) . '};');
	$label = eval('return function ($kind, $code, $may_read) use ($facts, $open) {'
		. preg_replace(array('/\bpg_coll_reference_lookup\(/', '/\bdb_value\(/', '/\bpg_form_reference_record_public\(/'), array('$facts["lookup"](', '$facts["id"](', '$open('), $body('pg_form_reference_label')) . '};');

	return $label(array('kind' => 'reference', 'reference_page_id' => 9), 'AAA', $may_read);
}

function test_form_reference_label_by_the_records_page()
{
	$facts = function ($page, $passes, $classic, $any, $record = array('code' => 'AAA', 'label' => 'Buying')) {
		$say = function ($value) { return function () use ($value) { return $value; }; };
		return array('page_of' => $say($page), 'passes_of' => $say($passes), 'classic_of' => $say($classic), 'any_of' => $say($any), 'lookup' => $say($record), 'id' => $say(5));
	};
	$page = array('page_id' => 3, 'cfg' => array());

	pg_assert_same('Buying', _test_frt_label($facts($page, true, false, true)), 'its public page shows it');
	pg_assert_same(null, _test_frt_label($facts($page, false, false, true)), 'the page\'s filters keep it out');
	pg_assert_same(null, _test_frt_label($facts(null, false, false, true)), 'a record page that is not public');
	pg_assert_same('Buying', _test_frt_label($facts(null, false, true, true)), 'a public classic page');
	pg_assert_same('Buying', _test_frt_label($facts(null, false, false, false)), 'no record page of any kind');
	pg_assert_same(null, _test_frt_label($facts(null, false, false, false, null)), 'not Complete, or deleted');
	pg_assert_same('AAA', _test_frt_label($facts(null, false, false, false, array('code' => 'AAA', 'label' => 'AAA'))), 'no title: the code');
	pg_assert_same('Buying', _test_frt_label($facts($page, false, false, true), function () { return true; }), 'a reader who may open it');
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
