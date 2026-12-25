<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records a reference field offers a visitor
 * (includes/fn/reference_choices.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');

function pg_test_reference_view($set = array())
{
	return $set + array('access' => 'public', 'public' => true, 'viewable' => true, 'page_id' => 1, 'filters' => '');
}

function pg_test_reference_shown($views, $signed_in = false, $own = '')
{
	return pg_reference_shown_condition($views, $signed_in, $own, function ($view) {
		return $view['filters'];
	});
}

function test_a_form_without_a_public_record_view_holds_back_nothing()
{
	pg_assert_same(null, pg_test_reference_shown(array()), 'a plain list');
	pg_assert_same(null, pg_test_reference_shown(array(pg_test_reference_view(array('public' => false, 'access' => 'logged_in', 'filters' => 'a')))), 'only a view behind a sign-in');
}

function test_a_record_counts_when_any_open_view_shows_it()
{
	$live = pg_test_reference_view(array('filters' => 'live'));
	pg_assert_same('((live))', pg_test_reference_shown(array($live)));
	pg_assert_same('((live) OR (old))', pg_test_reference_shown(array($live, pg_test_reference_view(array('filters' => 'old')))));
	pg_assert_same('((live))', pg_test_reference_shown(array($live, $live)), 'one view on two pages');
	pg_assert_same(null, pg_test_reference_shown(array($live, pg_test_reference_view())), 'a view without filters shows every record');
	pg_assert_same('(0 = 1)', pg_test_reference_shown(array(pg_test_reference_view(array('filters' => 'live', 'viewable' => false)))), 'no page the visitor may open');
}

function test_a_view_behind_a_sign_in_counts_for_who_may_open_it()
{
	$views = array(
		pg_test_reference_view(array('filters' => 'live')),
		pg_test_reference_view(array('access' => 'logged_in', 'public' => false, 'filters' => 'members')),
		pg_test_reference_view(array('access' => 'submitter_only', 'public' => false)),
	);
	pg_assert_same('((live))', pg_test_reference_shown($views), 'nobody signed in');
	pg_assert_same('((live) OR (members) OR (mine))', pg_test_reference_shown($views, true, 'mine'), 'signed in');

	$views[2]['filters'] = 'new';
	pg_assert_same('((live) OR (members) OR (mine AND new))', pg_test_reference_shown($views, true, 'mine'), 'their own, under its filters');
}

function test_a_stored_choice_stays_a_choice()
{
	$label = function ($code) {
		return $code;
	};
	pg_assert_same(array('AAA' => 'Flat', 'BBB' => 'BBB', 'CCC' => 'CCC'), pg_reference_with_stored(array('AAA' => 'Flat'), array('BBB, AAA', 'CCC', ''), $label));
	pg_assert_same(array('AAA' => 'Flat'), pg_reference_with_stored(array('AAA' => 'Flat'), array(null, array('x')), $label));
}

function test_the_visitor_doors_ask_what_the_visitor_is_shown()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};
	pg_assert_contains('$collection_kinds = pg_reference_visitor_kinds(', $read('custom_form.php'), 'the send');
	pg_assert_contains('pg_reference_visitor_options(', $read('includes/fn/custom_form.php'), 'the form');
	pg_assert_contains('pg_reference_visitor_kinds(pg_coll_field_kinds((int) $page_id), $stored_answers)', $read('edit_submitted_form.php'), 'an edit from a form item view page');
	pg_assert_same(2, substr_count($read('includes/fn/record_edit.php'), '= pg_reference_visitor_options(') + substr_count($read('includes/fn/record_edit.php'), '? pg_reference_visitor_options('), 'record edit in place');
	pg_assert_same(3, substr_count($read('includes/fn/collection_rows.php'), 'pg_reference_visitor_rows_spec('), 'the rows of a record');
	pg_assert_contains('pg_reference_told_loaded(', $read('includes/fn/collections.php'), 'a referenced record printed on a page');

	foreach (array('includes/forms/submitted_form_form.php', 'includes/import/write_record.php', 'includes/api/resources/forms.php') as $panel) {
		pg_assert_false(strpos($read($panel), 'pg_reference_visitor_options('), 'the panel offers every record: ' . $panel);
	}
}
