<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a rich text that stays as wide as its place on a phone
 * (includes/fn/rich_text_fit.php): what is marked and how, that a mark is
 * printed and never stored, the page's rules, an e-mail without them, and
 * every place that prints a record's rich text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');

function test_rich_text_fit_marks_a_picture()
{
	foreach (array(
		'<img src="a.png">' => '<img data-pg-fit="" src="a.png">',
		'<img width="1600" src="a.png" />' => '<img data-pg-fit="" width="1600" src="a.png" />',
		// The height follows the file's proportions.
		'<img width="1600" height="900" src="a.png">' => '<img data-pg-fit="attr" width="1600" height="900" src="a.png">',
		// Fits any phone: its size stays as written.
		'<img width="200" height="100" src="a.png">' => '<img data-pg-fit="" width="200" height="100" src="a.png">',
		'<img height="700" src="a.png">' => '<img data-pg-fit="height" height="700" src="a.png">',
		// The editor's own way of writing a size: the shape is kept.
		'<img style="width:1600px;height:900px" src="a.png">' => '<img data-pg-fit="style" style="--pg-fit:1600/900;width:1600px;height:900px" src="a.png">',
		'<img width="1600" style="height: 900px" src="a.png">' => '<img data-pg-fit="style" width="1600" style="--pg-fit:1600/900;height: 900px" src="a.png">',
		// A width that is no length in px, a height the browser works out.
		'<img style="width:50%;height:900px" src="a.png">' => '<img data-pg-fit="" style="width:50%;height:900px" src="a.png">',
		'<img width="1600" height="900" style="max-width:100%;height:auto" src="a.png">' => '<img data-pg-fit="" width="1600" height="900" style="max-width:100%;height:auto" src="a.png">',
		'<img alt="a > b" src="a.png">' => '<img data-pg-fit="" alt="a > b" src="a.png">',
	) as $html => $marked) {
		pg_assert_same($marked, pg_rich_text_fit($html), $html);
	}
}

function test_rich_text_fit_marks_what_else_can_be_wide()
{
	pg_assert_same('<table data-pg-fit="" style="width:900px"><tr><td>a</td></tr></table>', pg_rich_text_fit('<table style="width:900px"><tr><td>a</td></tr></table>'));
	pg_assert_same('<pre data-pg-fit="">x</pre><iframe data-pg-fit="" src="/v"></iframe>', pg_rich_text_fit('<pre>x</pre><iframe src="/v"></iframe>'));

	$long = str_repeat('a', 30);
	pg_assert_same('<p data-pg-fit="word">' . $long . '</p>', pg_rich_text_fit('<p>' . $long . '</p>'), 'a long word may break');
	pg_assert_same('<p>' . substr($long, 1) . '</p>', pg_rich_text_fit('<p>' . substr($long, 1) . '</p>'), 'other texts carry no mark');
	pg_assert_same('<p><a href="/' . $long . '">x</a></p>', pg_rich_text_fit('<p><a href="/' . $long . '">x</a></p>'), 'an address in a tag is no word');
}

function test_rich_text_fit_leaves_the_rest()
{
	foreach (array('', 'Plain words', '<p>Short</p>', '<!-- <img src="a.png"> -->', '<script>var a = "<img src=x>";</script>', '<imgx>', '<prefix>') as $html) {
		pg_assert_same($html, pg_rich_text_fit($html), $html);
	}

	$once = pg_rich_text_fit('<p><img src="a.png"></p>');
	pg_assert_same($once, pg_rich_text_fit($once), 'marked once');
}

function test_rich_text_fit_gives_the_page_its_rules()
{
	$page = '<!-- <head> --><html><head><meta charset="utf-8"><title>T</title></head><body>' . pg_rich_text_fit('<img style="width:9px;height:9px" src="a.png">') . '</body></html>';
	$drawn = pg_rich_text_fit_page($page);

	pg_assert_contains('<!-- <head> --><html><head><meta charset="utf-8"><style data-pg-fit-rules>@layer pg-fit{', $drawn, 'before the site\'s stylesheets');
	pg_assert_same($drawn, pg_rich_text_fit_page($drawn), 'once');

	$mail = pg_rich_text_fit_page($page, true);
	pg_assert_contains('<body><img style="width:9px;height:9px" src="a.png"></body>', $mail, 'an e-mail as written');
	pg_assert_same(false, strpos($mail, 'pg-fit'));

	// No rule without :where(): the site's own rules win over each of them.
	$rules = preg_replace('~^<style data-pg-fit-rules>@layer pg-fit\{|\}</style>$|@media \([^)]*\)\{~', '', pg_rich_text_fit_head());
	foreach (array_filter(explode('}', $rules)) as $rule) {
		pg_assert_same(0, strpos($rule, ':where('), $rule);
	}
}

function test_rich_text_fit_stands_where_a_text_is_printed()
{
	foreach (array(
		'includes/fn/widgets.php' => array("pg_rich_text_fit(pg_defuse_php_tags(pg_sanitize_rich_text(\$data, \$custom[\$name]['rich_profile'] ?? 'visitor')))", "'__description', '__details', '__active_cat_description', '__event_description', '__event_notes'"),
		'get_form_item_view.php' => array('pg_rich_text_fit(pg_sanitize_rich_text('),
		'get_form_list_view.php' => array('pg_rich_text_fit(pg_sanitize_rich_text('),
		'get_custom_form_confirmation_screen_content.php' => array('pg_rich_text_fit(pg_sanitize_rich_text('),
		'get_catalog.php' => array('pg_rich_text_fit($full_description)'),
		'get_catalog_detail.php' => array("pg_rich_text_fit(\$item['full_description'])", "pg_rich_text_fit(\$item['details'])"),
		'get_order_form.php' => array("pg_rich_text_fit(\$product['full_description'])"),
		'get_calendar_event_view_screen_content.php' => array("pg_rich_text_fit(\$calendar_event['full_description'])"),
		'includes/fn/widgets_catalog.php' => array("pg_rich_text_fit(pg_version_html_answer(\$_vr['product_full_desc']))"),
		'includes/panel/commerce.php' => array('pg_rich_text_fit($product[$_pg_html_field])'),
		'get_page_content.php' => array('pg_rich_text_fit_page($content, $email)'),
	) as $file => $calls) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		foreach ($calls as $call) {
			pg_assert_contains($call, $source, $file);
		}
		pg_assert_contains("/includes/fn/rich_text_fit.php'", $source, $file . ' loads it');
	}

	// What stores or edits a text never marks it.
	foreach (array('includes/fn/editor.php', 'includes/fn/record_edit.php', 'custom_form.php', 'includes/forms/submitted_form_form.php') as $file) {
		pg_assert_same(false, strpos(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_rich_text_fit('), $file);
	}
}
