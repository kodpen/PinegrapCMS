<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text of a blog post is rich text in every shipped template with a blog
 * form: the form's text area carries the rich text setting and no other
 * field of the form does, the post page shows it in a div, no list card
 * prints it, and the sample posts keep their paragraphs. The templates are
 * read from their folder, so a new one is held to it too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The shipped templates with a blog form, read from their folder once:
// array(id => array('controls', 'text', 'post', 'posts', 'others')): the
// form's fields, the name of the post's own text (News and Magazine call it
// "body"), the tree of the post page, the sample posts and the other
// widgets that show posts: array(kind, tree).
function _blog_rich_templates()
{
	static $found = null;

	if ($found !== null) {
		return $found;
	}

	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);

		foreach ((array) ($tpl['pages'] ?? array()) as $page) {
			if (($page['key'] ?? '') !== 'blog_new') {
				continue;
			}

			$controls = array();
			$others = array();

			foreach ($tpl['widgets'] as $key => $widget) {
				if (!is_array($widget['tree'] ?? null)) {
					continue;
				}

				if ((($widget['page'] ?? '') === 'blog_new') && (($widget['config']['regionType'] ?? '') === 'custom_form')) {
					$controls = array_merge($controls, _pg_cf_controls($widget['tree']));
				}

				if (($key !== 'blog_post') && (($widget['config']['custom_form_page_id'] ?? '') === '{{tab:blog_new}}')) {
					$others[$key] = array((string) ($widget['config']['regionType'] ?? ''), $widget['tree']);
				}
			}

			$found[basename($file, '.php')] = array(
				'controls' => $controls,
				'text' => in_array('body', array_column($controls, 'name'), true) ? 'body' : 'content',
				'post' => $tpl['widgets']['blog_post']['tree'] ?? array(),
				'posts' => (array) ($page['form']['sample_records'] ?? array()),
				'others' => $others,
			);
		}
	}

	return $found;
}

// Every node of a tree, in document order.
function _blog_rich_nodes($node)
{
	$out = array($node);

	foreach ((array) ($node['children'] ?? array()) as $child) {
		if (is_array($child)) {
			$out = array_merge($out, _blog_rich_nodes($child));
		}
	}

	return $out;
}

// The nodes of a tree bound to the post's text, whichever prop is bound.
function _blog_rich_bound($tree, $text)
{
	return array_values(array_filter(_blog_rich_nodes($tree), function ($node) use ($text) {
		return in_array($text, array_map('strval', array_filter((array) ($node['props']['_bindings'] ?? array()), 'is_scalar')), true);
	}));
}

function test_blog_templates_are_read_from_their_folder()
{
	$found = _blog_rich_templates();

	foreach (array('pinegrap-store', 'pinegrap-law', 'pinegrap-bikeshop', 'pinegrap-news') as $id) {
		pg_assert_true(isset($found[$id]), $id . ': its blog form is found');
	}
}

function test_blog_post_text_is_a_rich_text_field()
{
	foreach (_blog_rich_templates() as $id => $blog) {
		$rich = array();

		foreach ($blog['controls'] as $control) {
			if (!empty($control['wysiwyg'])) {
				$rich[] = (string) $control['name'];
			}
		}

		pg_assert_same(array($blog['text']), $rich, $id . ': the post\'s text alone is rich');
	}
}

function test_blog_post_page_shows_the_rich_text_in_a_div()
{
	foreach (_blog_rich_templates() as $id => $blog) {
		$bound = _blog_rich_bound($blog['post'], $blog['text']);

		pg_assert_same(1, count($bound), $id . ': the text stands on the post page once');
		pg_assert_same('div', (string) ($bound[0]['props']['tag'] ?? ''), $id . ': a p would be closed by the first paragraph');
		pg_assert_same($blog['text'], (string) ($bound[0]['props']['_bindings']['text'] ?? ''), $id);
		pg_assert_false(strpos((string) ($bound[0]['props']['text'] ?? ''), 'line breaks') !== false, $id . ': the canvas sentence is not the plain field\'s');
	}
}

// A card, an e-mail or a list never prints the text: its tags or a whole
// article would stand there. A writer's own page of a post (News, Magazine)
// does, in a <div> as the post page.
function test_blog_post_text_is_printed_nowhere_else()
{
	foreach (_blog_rich_templates() as $id => $blog) {
		foreach ($blog['others'] as $key => $other) {
			$tags = array();

			foreach (_blog_rich_bound($other[1], $blog['text']) as $node) {
				$tags[] = (string) ($node['props']['tag'] ?? '');
			}

			pg_assert_same(($other[0] === 'form_item_view') && $tags ? array('div') : array(), $tags, $id . ': ' . $key);
		}
	}
}

function test_blog_sample_posts_keep_their_paragraphs()
{
	foreach (_blog_rich_templates() as $id => $blog) {
		pg_assert_true(count($blog['posts']) > 0, $id . ': the sample posts');

		foreach ($blog['posts'] as $post) {
			$text = trim($post[$blog['text']]);
			$html = pg_cf_seed_rich_value($text);
			$breaks = preg_match_all('~<(p|li|h[1-6]|br)\b~i', $html);

			pg_assert_true($breaks > 1, $id . ': ' . $post['title']);

			if (strpos($text, '<') === false) {
				pg_assert_same(count(preg_split('/\n+/', $text)), $breaks, $id . ': ' . $post['title']);
			}
		}
	}
}
