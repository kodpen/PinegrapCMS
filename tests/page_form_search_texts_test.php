<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Web Browser Title and Web Browser Description rows Create
 * Page and Edit Page share (pg_page_form_search_text_rows(),
 * pg_page_form_search_text_counters() in includes/forms/page_form.php), and
 * that Create Page draws, redraws and stores both.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_write.php');

function test_page_form_search_text_rows_draw_both_boxes()
{
	$html = pg_page_form_search_text_rows('Çiçek "Evi" <b>', 'İlk & son');

	pg_assert_contains('value="' . h('Çiçek "Evi" <b>') . '" name="title" id="title" class="form-control" maxlength="255"', $html, 'the title is escaped');
	pg_assert_contains('maxlength="255" >' . h('İlk & son') . '</textarea>', $html, 'the description is escaped');
	pg_assert_true(strpos($html, 'name="title"') < strpos($html, 'name="meta_description"'), 'the title first');
	pg_assert_contains('<label for="title"', $html);
	pg_assert_contains('<label for="meta_description"', $html);
	pg_assert_false(strpos($html, 'justify-content-between') !== false, 'no button row without a button');

	$empty = pg_page_form_search_text_rows(null, null);
	pg_assert_contains('value="" name="title"', $empty, 'a column that is NULL draws an empty box');
	pg_assert_contains('maxlength="255" ></textarea>', $empty);
}

function test_page_form_search_text_rows_place_what_stands_beside()
{
	$html = pg_page_form_search_text_rows('', '', array(
		'title_button' => '<i>TB</i>', 'title_marker' => '<i>TM</i>',
		'description_button' => '<i>DB</i>', 'description_marker' => '<i>DM</i>',
	));
	list($title, $description) = explode('id="seo_c_title"', $html);

	pg_assert_contains('<i>TM</i></div><i>TB</i>', $title);
	pg_assert_contains('<i>DM</i></div><i>DB</i>', $description);
}

function test_page_form_search_text_counters_count_the_boxes_drawn()
{
	$script = pg_page_form_search_text_counters();
	$html = pg_page_form_search_text_rows('', '');

	pg_assert_same(2, preg_match_all('/sel: "#(\w+)",\s+counterId: "(\w+)"/', $script, $rules, PREG_SET_ORDER));

	foreach ($rules as $rule) {
		pg_assert_contains('id="' . $rule[1] . '"', $html);
		pg_assert_contains('<div id="' . $rule[2] . '"></div>', $html);
	}
}

function test_page_form_search_texts_on_both_screens()
{
	foreach (array('add_page.php', 'edit_page.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(1, substr_count($source, 'pg_page_form_search_text_rows('), $file . ' draws the rows');
		pg_assert_same(1, substr_count($source, 'pg_page_form_search_text_counters('), $file . ' counts them');
		pg_assert_false(strpos($source, 'id="seo_c_title"') !== false, $file . ' has no copy of its own');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_page.php');
	pg_assert_contains("pg_page_form_search_text_rows(\$form_values['title'], \$form_values['meta_description'])", $source, 'a refused save draws what was typed');
	pg_assert_contains("is_string(\$_POST['title'] ?? null) ? \$_POST['title'] : ''", $source);
	pg_assert_contains("is_string(\$_POST['meta_description'] ?? null) ? \$_POST['meta_description'] : ''", $source);

	// The INSERT binds the two right after the style values, in its columns' order.
	pg_assert_same(1, preg_match('/page_style,\s+mobile_style_id,\s+page_title,\s+page_meta_description,\s+comments_disallow_new_comment_message,/', $source));
	pg_assert_same(1, preg_match('/UNIX_TIMESTAMP\(\),(?:\s+\?,){6}\s+\$sql_noindex_values/', $source));
	pg_assert_same(1, preg_match('/\$style_values,\s+\$search_texts,\s+array\(\(string\) lang\(/', $source));
}
