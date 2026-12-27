<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sentence a page without a style shows to whoever may edit it
 * (includes/fn/page_no_design.php): who reads it, what it says to a manager
 * and to a basic user, that every other answer stays as it was drawn, and
 * that no cache keeps it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_no_design.php');

// pg_page_no_design_inject() with the database faked: page 7 names no style,
// 8 names style 4, 9 none but has a layout of its own; folder 2 has a style.
// Returns the answer, and in $seen the reads and the cache's mark.
function _page_no_design_answer($page_id, $folder_id, array $view, &$seen = null)
{
	if (!function_exists('PgPageNoDesign\\pg_page_no_design_inject')) {
		eval('namespace PgPageNoDesign;
			class Seen { public static $reads = 0; public static $personal = ""; }
			const PATH = "/";
			const SOFTWARE_DIRECTORY = "pinegrap";
			function db_value($sql) {
				Seen::$reads++;
				$id = (int) preg_replace("/^.*page_id = \'(\\\\d+)\'.*$/s", "$1", $sql);
				if (strpos($sql, "SELECT page_style") === 0) { return ($id === 8) ? "4" : null; }
				return ($id === 9) ? "<div></div>" : null;
			}
			function get_style($folder_id) { Seen::$reads++; return ($folder_id === 2) ? "20" : 0; }
			function pg_schema_has($table, $column) { return true; }
			function pg_page_cache_personal($why) { Seen::$personal = $why; }
			function function_exists($name) { return true; }
			function headers_sent() { return true; }
			' . implode("\n", array_map('pg_test_function_source', array('pg_page_form_design_missing', 'pg_page_design_missing_stored',
				'pg_page_no_design_text', 'pg_page_no_design_told', 'pg_page_no_design_html', 'pg_page_no_design_inject'))));
	}

	\PgPageNoDesign\Seen::$reads = 0;
	\PgPageNoDesign\Seen::$personal = '';

	$answer = call_user_func('PgPageNoDesign\\pg_page_no_design_inject', '<script>var drawn;</script>',
		array('page_id' => $page_id, 'page_folder' => $folder_id, 'title' => 'A <b> page'),
		$view + array('toolbar' => true, 'edit_access' => true, 'email' => false, 'style_id' => 0, 'role' => 0));

	$seen = array('reads' => \PgPageNoDesign\Seen::$reads, 'personal' => \PgPageNoDesign\Seen::$personal);

	return $answer;
}

function test_page_no_design_tells_whoever_may_choose_a_style()
{
	foreach (array(0, 1, 2) as $role) {
		$answer = _page_no_design_answer(7, 1, array('role' => $role), $seen);

		pg_assert_contains(h(lang('This page has no page style, so visitors see an empty page.')) . '</p>', $answer, 'role ' . $role);
		pg_assert_contains('href="/pinegrap/edit_page.php?id=7#folder"', $answer, 'the way to the pickers, role ' . $role);
		pg_assert_same('page_no_design', $seen['personal'], 'no cache keeps it');
	}

	pg_assert_contains('id="folder"', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_page.php'), 'the field the link opens at');
}

function test_page_no_design_tells_a_basic_user_who_to_ask()
{
	$answer = _page_no_design_answer(7, 1, array('role' => 3), $seen);

	pg_assert_contains(h(pg_page_no_design_text(false)), $answer);
	pg_assert_false(strpos($answer, '<a ') !== false, 'no link to a choice this person does not have');
	pg_assert_same('page_no_design', $seen['personal']);

	// Edit Page shows a basic user no pickers, so it does not say "here".
	pg_assert_same(pg_page_no_design_text(false), pg_page_form_design_missing_text(false));
	pg_assert_true(pg_page_form_design_missing_text(true) !== pg_page_form_design_missing_text(false));
	pg_assert_contains("pg_page_form_design_missing_text(\$user['role'] < 3)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_page.php'));
}

function test_page_no_design_leaves_every_other_answer_as_drawn()
{
	$others = array(
		'no toolbar: a visitor, a member, a crawler, ?edit=no' => array('toolbar' => false),
		'a toolbar without the right to this page' => array('edit_access' => false, 'role' => 3),
		'an e-mail preview' => array('email' => true),
		'drawn with a style' => array('style_id' => '718'),
	);

	foreach ($others as $label => $view) {
		pg_assert_same('<script>var drawn;</script>', _page_no_design_answer(7, 1, $view, $seen), $label);
		pg_assert_same(array('reads' => 0, 'personal' => ''), $seen, $label . ': nothing is read or marked');
	}

	// The render's word alone is not enough: the rule Edit Page asks decides.
	pg_assert_same('<script>var drawn;</script>', _page_no_design_answer(8, 1, array()), 'the page names a style');
	pg_assert_same('<script>var drawn;</script>', _page_no_design_answer(7, 2, array()), 'its folder has one');
	pg_assert_same('<script>var drawn;</script>', _page_no_design_answer(9, 1, array()), 'it has a layout of its own');
}

function test_page_no_design_document()
{
	$answer = _page_no_design_answer(7, 1, array());

	pg_assert_same(0, strpos($answer, '<!DOCTYPE html><html lang="'));
	pg_assert_contains('name="viewport"', $answer, 'drawn at the phone\'s width');
	pg_assert_contains('<title>A &lt;b&gt; page</title>', $answer);
	pg_assert_contains('<p role="status">', $answer, 'a screen reader reads it');
	pg_assert_contains('<script>var drawn;</script></body></html>', $answer, 'what was drawn stays');
	pg_assert_contains('color-scheme:light dark', $answer);

	// The toolbar goes in right after the body tag, beside the sentence, whose
	// dark colours are chosen by that neighbour.
	pg_assert_contains('<body><i></i><main id="software_page_no_design">', pg_insert_after_open_tag($answer, '<i></i>'));

	$seo = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/seo.php');
	pg_assert_contains("#software_page_no_design,\n            #software_pinegrap_button_container,", $seo);
	pg_assert_contains('#software_pinegrap_button_container.pg_seo_tb_dark ~ #software_page_no_design,', $seo);
}

// Only the page view of a person with the toolbar loads it: the render itself
// (the Site API, the search index, the SEO pass, e-mails) never says it.
function test_page_no_design_is_asked_by_the_page_view_alone()
{
	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');
	$toolbar = strpos($view, "if (\$toolbar == true)\n");
	$load = strpos($view, 'page_no_design.php');

	pg_assert_true(($toolbar !== false) && ($load > $toolbar), 'loaded for the toolbar only');
	pg_assert_true($load < strpos($view, 'pg_seo_page_toolbar('), 'before the toolbar is put in');
	pg_assert_true($load < strpos($view, 'pg_page_cache_apply('), 'before the page cache is asked');
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php'), 'page_no_design') !== false);
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'page_no_design') !== false);
}
