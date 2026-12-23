<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of the link that takes a row out of the cart
 * (pg_sw_remove_label(), includes/fn/widgets_attrs.php) on the express order
 * page: the row's product is in it, and the icon drawn in the link is not
 * read. The icon font's glyph was the link's whole name before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _crl_link($children, $attrs = array(), $tag = 'a')
{
	$node = array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => 'text-danger', '_attrs' => $attrs,
		'_bindings' => array('action' => 'remove_from_cart')), 'children' => is_array($children) ? $children : array());
	if (!is_array($children)) $node['props']['text'] = $children;
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($node));
	_eo_apply_action_bindings($tree);
	return _render_tree_node($tree['children'][0], 0, 0);
}

function _crl_icon()
{
	return array('type' => 'content', 'props' => array('contentType' => 'icon', 'iconName' => 'bi-x-lg'), 'children' => array());
}

function test_cart_remove_label_words()
{
	pg_assert_same('Remove Tea from the cart', pg_sw_remove_label(' Tea '));
	pg_assert_same('Remove', pg_sw_remove_label(' '));
}

function test_cart_remove_link_of_a_design()
{
	$html = _crl_link(array(_crl_icon()), array(array('name' => 'title', 'value' => 'Remove')));
	pg_assert_contains('aria-label="^^__item_remove_label^^"', $html, 'an icon alone');
	pg_assert_same(1, preg_match('/<i class="bi bi-x-lg"[^>]* aria-hidden="true"/', $html), 'the glyph is not read');
	pg_assert_contains('href="^^__item_remove_url^^"', $html);

	pg_assert_contains('aria-label="^^__item_remove_label^^"', _crl_link('Remove'), 'the word alone');
	pg_assert_contains('aria-label="Take it out: ^^__item_name^^"', _crl_link('Take it out'), 'other words stay in the name');
	pg_assert_contains('aria-label="^^__item_remove_label^^"', _crl_link(array(_crl_icon()), array(), 'button'), 'a button');

	$own = _crl_link(array(_crl_icon()), array(array('name' => 'aria-label', 'value' => 'Bin')));
	pg_assert_contains('aria-label="Bin"', $own, 'the design\'s own name is kept');
	pg_assert_same(1, substr_count($own, 'aria-label'));
	pg_assert_contains('aria-hidden="true"', $own);
}

function test_cart_remove_link_content_element()
{
	$tree = array('type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Remove', '_bindings' => array('action' => 'remove_from_cart')), 'children' => array());
	_eo_apply_action_bindings($tree);
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_contains('aria-label="^^__item_remove_label^^"', $html);
	pg_assert_contains('>Remove</a>', $html, 'the words shown stay');
}

function test_cart_remove_link_built_in_rows()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_contains("aria-label=\"' . h(pg_sw_remove_label(\$title)) . '\">'\n          .       '<i class=\"bi bi-x-lg\" aria-hidden=\"true\"></i>'", $source, 'the rows without a design');
	pg_assert_contains("'^^__item_remove_label^^'         => h(pg_sw_remove_label(\$title))", $source, 'the token of a design\'s row');
}
