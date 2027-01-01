<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text of a blog post in the Store, Hello, Cafe, Clinic, Boutique,
 * Bookshop and Playground templates is rich text: the blog form's text area
 * carries the rich text setting and no other field of the form does, the
 * post page shows it in a div, no list card prints it, and the sample posts
 * keep their paragraphs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _blog_rich_templates()
{
	return array('pinegrap-store', 'hello-pinegrap', 'pinegrap-cafe', 'pinegrap-clinic', 'pinegrap-boutique', 'pinegrap-bookshop', 'pinegrap-playground');
}

function _blog_rich_tpl($id)
{
	return _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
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
function _blog_rich_bound($tree)
{
	return array_values(array_filter(_blog_rich_nodes($tree), function ($node) {
		return in_array('content', array_map('strval', array_filter((array) ($node['props']['_bindings'] ?? array()), 'is_scalar')), true);
	}));
}

function test_blog_post_text_is_a_rich_text_field()
{
	foreach (_blog_rich_templates() as $id) {
		$tpl = _blog_rich_tpl($id);
		$rich = array();

		foreach (_pg_cf_controls($tpl['widgets']['blog_form']['tree']) as $control) {
			if (!empty($control['wysiwyg'])) {
				$rich[] = (string) $control['name'];
			}
		}

		pg_assert_same(array('content'), $rich, $id . ': the post\'s text alone is rich');
	}
}

function test_blog_post_page_shows_the_rich_text_in_a_div()
{
	foreach (_blog_rich_templates() as $id) {
		$tpl = _blog_rich_tpl($id);
		$bound = _blog_rich_bound($tpl['widgets']['blog_post']['tree']);

		pg_assert_same(1, count($bound), $id . ': the text stands on the post page once');
		pg_assert_same('div', (string) ($bound[0]['props']['tag'] ?? ''), $id . ': a p would be closed by the first paragraph');
		pg_assert_same('content', (string) ($bound[0]['props']['_bindings']['text'] ?? ''), $id);
		pg_assert_false(strpos((string) ($bound[0]['props']['text'] ?? ''), 'line breaks') !== false, $id . ': the canvas sentence is not the plain field\'s');
	}
}

// A card, an e-mail or another widget never prints the text: its tags or a
// whole article would stand there.
function test_blog_post_text_is_printed_nowhere_else()
{
	foreach (_blog_rich_templates() as $id) {
		$tpl = _blog_rich_tpl($id);

		foreach ($tpl['widgets'] as $key => $widget) {
			$of_blog = (($widget['config']['custom_form_page_id'] ?? '') === '{{tab:blog_new}}');

			if ($of_blog && ($key !== 'blog_post') && is_array($widget['tree'] ?? null)) {
				pg_assert_same(array(), _blog_rich_bound($widget['tree']), $id . ': ' . $key);
			}
		}
	}
}

function test_blog_sample_posts_keep_their_paragraphs()
{
	foreach (_blog_rich_templates() as $id) {
		$tpl = _blog_rich_tpl($id);
		$posts = array();

		foreach ($tpl['pages'] as $page) {
			if (($page['key'] ?? '') === 'blog_new') {
				$posts = (array) ($page['form']['sample_records'] ?? array());
			}
		}

		pg_assert_same(4, count($posts), $id . ': the sample posts');

		foreach ($posts as $post) {
			$paragraphs = explode("\n\n", $post['content']);
			$html = pg_cf_seed_rich_value($post['content']);
			pg_assert_true(count($paragraphs) > 1, $id . ': ' . $post['title']);
			pg_assert_same(count($paragraphs), substr_count($html, '<p>'), $id . ': ' . $post['title']);
		}
	}
}
