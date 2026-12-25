<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_form_list_mark_field_links() and pg_form_list_drop_blank_links()
 * in includes/fn/form_list_links.php: a link of a form list's layout that holds nothing
 * but fields is not printed for a record whose fields come out blank, where
 * the keyboard stopped on a link nobody sees.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_list_links.php');

// What a visitor gets for $layout when every ^^field^^ reads $value.
function form_list_empty_link_output($layout, $value)
{
	$marked = pg_form_list_mark_field_links($layout);

	return pg_form_list_drop_blank_links(preg_replace_callback('/\^\^.*?\^\^(%%.*?%%)?/', function () use ($value) {
		return $value;
	}, $marked));
}

function test_form_list_empty_link_is_not_printed()
{
	foreach (array('', '<p></p>', "<p>\n</p>", '<p>&nbsp;</p>', '<p><br /></p>', '<p>&#160;</p>') as $blank) {
		pg_assert_same('<div></div>', form_list_empty_link_output('<div><a href="/blog/a?r=1&amp;b=2">^^media^^</a></div>', $blank), 'blank: ' . $blank);
	}

	pg_assert_same('<h4></h4>', form_list_empty_link_output("<h4><a target=\"_blank\" href=\"#\">\r\n  ^^date^^%%M%% ^^time^^\r\n</a></h4>", ''), 'line breaks and a date format');
}

function test_form_list_empty_link_stays_when_something_shows()
{
	foreach (array('Text', '0', '<p><img alt="" src="/a.jpg" /></p>', '<hr />', '<blockquote>x</blockquote>') as $value) {
		pg_assert_same('<a href="/a">' . $value . '</a>', form_list_empty_link_output('<a href="/a">^^media^^</a>', $value), 'shows: ' . $value);
	}
}

// A link the layout draws itself is the site owner's: one with a class, a
// style, a name or something beside the field, and an anchor without href.
function test_form_list_empty_link_leaves_the_owners_links()
{
	foreach (array(
		'<a class="tile" href="/a">^^media^^</a>',
		'<a href="/a" style="background: url(a.png)">^^media^^</a>',
		'<a href="/a" aria-label="Open">^^media^^</a>',
		'<a id="top">^^media^^</a>',
		'<a href="/a"><i></i>^^media^^</a>',
		'<a href="/a"></a>',
	) as $layout) {
		pg_assert_same(str_replace('^^media^^', '', $layout), form_list_empty_link_output($layout, ''), $layout);
	}
}

// A value with a link of its own ends the outer link early in a browser; the
// markup is left as it is instead of being cut in the middle.
function test_form_list_empty_link_leaves_a_link_inside_the_value()
{
	pg_assert_same('<a href="/a"><p><a rel="ugc"></a></p></a>', form_list_empty_link_output('<a href="/a">^^media^^</a>', '<p><a rel="ugc"></a></p>'));
}

function test_form_list_empty_link_view_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	$mark = strpos($source, "pg_form_list_mark_field_links(\$form['content'])");
	$values = strpos($source, '// get all variables so they can be replaced with data');
	$drop = strpos($source, "pg_form_list_drop_blank_links(\$form['content'])");
	pg_assert_true($mark !== false && $values !== false && $drop !== false && $mark < $values && $values < $drop, 'marked before the values are written, dropped after');
}
