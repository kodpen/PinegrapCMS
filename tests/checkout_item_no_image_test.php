<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a bound <img> written as a semantic node (the Express Order
 * widget's cart line picture): it carries the no-image fallback pair like
 * the designer image, and an address that comes out empty is answered with
 * the placeholder in the widget's output (pg_img_empty_src_fallback()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function checkout_item_no_image_test_img($props)
{
	$node = array('type' => 'semantic', 'props' => array_merge(array('tag' => 'img'), $props), 'children' => array());
	preg_match('/<img\b[^>]*>/', _render_tree_node($node, 0), $m);

	return isset($m[0]) ? $m[0] : '';
}

function test_bound_semantic_img_carries_the_fallback_pair()
{
	$tag = checkout_item_no_image_test_img(array(
		'cssClass'  => 'rounded border',
		'_attrs'    => array(array('name' => 'alt', 'value' => '')),
		'_bindings' => array('src' => '__item_image'),
	));
	pg_assert_true(strpos($tag, 'src="^^__item_image^^"') !== false, 'the bound address is a token');
	pg_assert_same(pg_img_no_image_url(), pg_img_tag_attr($tag, 'data-pg-fallback'), 'the placeholder is in data-pg-fallback');
	pg_assert_same(pg_img_fallback_handler(true), pg_img_tag_attr($tag, 'onerror'), 'a bound picture drops srcset before the swap');
	pg_assert_same(1, substr_count($tag, 'onerror='), 'one handler');
}

function test_unbound_semantic_img_is_written_as_before()
{
	$tag = checkout_item_no_image_test_img(array('src' => 'https://example.com/a.jpg'));
	pg_assert_false(strpos($tag, 'data-pg-fallback') !== false, 'no fallback on a picture without a binding');
	pg_assert_false(strpos($tag, 'onerror') !== false, 'no handler on a picture without a binding');

	$own = checkout_item_no_image_test_img(array(
		'_attrs'    => array(array('name' => 'onerror', 'value' => 'pgOwn(this)')),
		'_bindings' => array('src' => '__item_image'),
	));
	pg_assert_same('pgOwn(this)', pg_img_tag_attr($own, 'onerror'), 'an onerror written in the Attributes panel stays');
	pg_assert_same(1, substr_count($own, 'onerror='), 'and is not doubled');
	pg_assert_false(strpos($own, 'data-pg-fallback') !== false, 'nor given an address it does not read');
}

function test_empty_src_is_answered_with_the_placeholder()
{
	$no = pg_img_no_image_url();
	$tag = checkout_item_no_image_test_img(array('_bindings' => array('src' => '__item_image')));

	// The cart line of a product with no image: the token filled in empty.
	$empty = pg_img_empty_src_fallback(str_replace('^^__item_image^^', '', $tag));
	pg_assert_same($no, pg_img_tag_attr($empty, 'src'), 'the placeholder is the address');
	pg_assert_false((bool) preg_match('~\sdata-pg-fallback\s*=~', $empty), 'the used fallback is removed');

	$with = str_replace('^^__item_image^^', '/files/a.jpg', $tag);
	pg_assert_same($with, pg_img_empty_src_fallback($with), 'a picture with an address is left alone');

	$plain = '<img src="" alt="x">';
	pg_assert_same($plain, pg_img_empty_src_fallback($plain), 'an empty picture without a fallback is left alone');

	pg_assert_same(
		'<img src="' . h($no) . '" alt="">',
		pg_img_empty_src_fallback('<img src="" data-pg-fallback="' . h($no) . '" alt="">'),
		'the designer image filled in empty gets the placeholder too'
	);
}
