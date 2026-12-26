<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Product Group and Edit Product saved from a tab opened
 * before the group or the product was changed elsewhere
 * (includes/forms/product_group_form.php, product_builder.php): what nobody
 * changed on the screen is saved as it is stored now.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

function pg_group_opened_stored($changes = array())
{
	return array_merge(array(
		'name' => 'Lamps', 'short_description' => 'Desk lamps', 'full_description' => "<p>One</p>\n<ul>\n<li>a</li>\n</ul>",
		'details' => '', 'code' => "a\nb", 'keywords' => 'desk, lamp', 'display_type' => 'browse', 'address_name' => 'lamps',
		'title' => 'Lamps', 'meta_description' => '', 'meta_keywords' => '', 'enabled' => '1', 'parent_id' => '3',
		'enable_attributes' => '0', 'selected_images' => array('a.jpg', 'b.jpg'),
		'attributes' => array(array('id' => '5', 'default_option_id' => '0')),
		'members' => array(41, 42, 43),
		'orders' => array('product_41' => 1, 'product_42' => 2, 'product_43' => 3, 'product_group_9' => 4),
	), $changes);
}

// The form as a browser posts it back untouched.
function pg_group_opened_post($changes = array())
{
	$stored = pg_group_opened_stored();
	$drawn = array(array('id' => 5, 'default_option_id' => 0), array('id' => 6, 'default_option_id' => 0));

	return array_merge(array(
		'id' => '27', 'name' => 'Lamps', 'short_description' => 'Desk lamps', 'full_description' => "<p>One</p><ul><li>a</li></ul>\r\n",
		'details' => '', 'code' => "a\r\nb", 'keywords' => 'desk,lamp', 'display_type' => 'browse', 'address_name' => 'lamps',
		'title' => 'Lamps', 'meta_description' => '', 'meta_keywords' => '', 'enabled' => '1', 'parent_id' => '3',
		'enable_attributes_exists' => 'true', 'selected_images' => array('a.jpg', 'b.jpg'),
		'attributes' => '[{"id":5,"default_option_id":""},{"id":6,"default_option_id":""}]',
		'listed_product_ids' => '41,42,43', 'products' => array('41', '42', '43'),
		'sort_order_product_41' => '1', 'sort_order_product_42' => '2', 'sort_order_product_43' => '3', 'sort_order_product_group_9' => '4',
		'opened_values' => pg_product_group_form_opened_values($stored, $drawn),
	), $changes);
}

function test_group_opened_earlier_nothing_moved_is_posted_as_it_was()
{
	$post = pg_group_opened_post(array('short_description' => 'New'));
	$kept = pg_product_group_form_keep_unmoved($post, pg_group_opened_stored());

	pg_assert_false($kept['parent_moved'], 'no question');
	unset($post['opened_values'], $kept['post']['opened_values']);
	pg_assert_same($post, $kept['post'], 'the post is not touched');
}

function test_group_opened_earlier_untouched_fields_take_what_is_stored_now()
{
	$now = pg_group_opened_stored(array(
		'parent_id' => '8', 'enabled' => '0', 'enable_attributes' => '1', 'full_description' => '<p>Two</p>', 'title' => 'T2', 'keywords' => 'x',
		'code' => 'c', 'selected_images' => array('c.jpg'), 'display_type' => 'select', 'attributes' => array(array('id' => '6', 'default_option_id' => '2')),
		'orders' => array('product_41' => 7, 'product_42' => 2, 'product_43' => 3, 'product_group_9' => 1)));
	$kept = pg_product_group_form_keep_unmoved(pg_group_opened_post(array('short_description' => 'New', 'sort_order_product_42' => '5')), $now);
	$post = $kept['post'];

	pg_assert_false($kept['parent_moved'], 'a parent nobody changed here is no question');
	foreach (array('parent_id', 'enabled', 'enable_attributes', 'full_description', 'title', 'keywords', 'code', 'selected_images', 'display_type') as $field) {
		pg_assert_same($now[$field], $post[$field], $field . ' is the stored one');
	}
	pg_assert_same('New', $post['short_description'], 'what was typed is saved');
	pg_assert_same('[{"id":"6","default_option_id":"2"}]', $post['attributes'], 'attributes changed meanwhile');
	pg_assert_same('7', $post['sort_order_product_41'], 'a product moved meanwhile keeps its new place');
	pg_assert_same('5', $post['sort_order_product_42'], 'one moved here takes the place given here');
	pg_assert_same('1', $post['sort_order_product_group_9'], 'a child group too');
}

function test_group_opened_earlier_changed_fields_are_written_as_posted()
{
	$now = pg_group_opened_stored(array('title' => 'T2', 'enabled' => '1', 'selected_images' => array('c.jpg')));
	$post = pg_group_opened_post(array('title' => 'Mine', 'selected_images' => array('b.jpg', 'a.jpg'), 'attributes' => '[{"id":6,"default_option_id":""}]'));
	unset($post['enabled']);
	$kept = pg_product_group_form_keep_unmoved($post, $now);

	pg_assert_same('Mine', $kept['post']['title'], 'typed in both places: the last save wins');
	pg_assert_same(array('b.jpg', 'a.jpg'), $kept['post']['selected_images'], 'a new cover');
	pg_assert_false(isset($kept['post']['enabled']), 'switched off here stays off');
	pg_assert_same('[{"id":6,"default_option_id":""}]', $kept['post']['attributes'], 'attributes changed here');
}

function test_group_opened_earlier_parent_changed_in_both_places_asks_once()
{
	$now = pg_group_opened_stored(array('parent_id' => '8'));
	$first = pg_product_group_form_keep_unmoved(pg_group_opened_post(array('parent_id' => '12', 'title' => 'Mine')), $now);

	pg_assert_true($first['parent_moved'], 'the first save asks');
	pg_assert_same('12', $first['post']['parent_id'], 'with the choice kept');
	pg_assert_same('Mine', $first['post']['title'], 'and what was typed');

	$second = pg_product_group_form_keep_unmoved($first['post'], $now);
	pg_assert_false($second['parent_moved'], 'the second save goes through');
	pg_assert_same('12', $second['post']['parent_id'], 'to the chosen parent');
	pg_assert_same('Mine', $second['post']['title'], 'the typed text is still a change');

	$again = pg_product_group_form_keep_unmoved($first['post'], pg_group_opened_stored(array('parent_id' => '15')));
	pg_assert_true($again['parent_moved'], 'moved once more: asked once more');

	pg_assert_false(pg_product_group_form_keep_unmoved(pg_group_opened_post(array('parent_id' => '8')), $now)['parent_moved'], 'both chose the same parent');
	pg_assert_false(pg_product_group_form_keep_unmoved(pg_group_opened_post(array('parent_id' => '12')), pg_group_opened_stored())['parent_moved'], 'moved only here');
}

function test_group_opened_earlier_members_changed_meanwhile()
{
	$now = pg_group_opened_stored(array('members' => array(41, 43, 45), 'orders' => array('product_41' => 1, 'product_43' => 3, 'product_45' => 4)));
	$kept = pg_product_group_form_keep_unmoved(pg_group_opened_post(array('products' => array('41', '42', '50'))), $now);

	pg_assert_same(array('41', '50', '45'), $kept['post']['products'], '42 taken out meanwhile stays out, 45 linked meanwhile stays, 43 unticked here goes, 50 ticked here is added');
}

function test_group_opened_earlier_top_group_keeps_its_display_type()
{
	$post = pg_group_opened_post();
	unset($post['display_type']);

	pg_assert_same('browse', pg_product_group_form_keep_unmoved($post, pg_group_opened_stored())['post']['display_type'], 'a disabled fieldset posts none');
}

function test_group_opened_earlier_form_without_opened_values_saves_as_posted()
{
	$post = pg_group_opened_post(array('parent_id' => '12'));

	foreach (array(null, '', 'x', array('a'), '{"fields":1}') as $broken) {
		$post['opened_values'] = $broken;
		$kept = pg_product_group_form_keep_unmoved($post, pg_group_opened_stored(array('parent_id' => '8')));
		pg_assert_same($post, $kept['post'], 'left alone');
		pg_assert_false($kept['parent_moved'], 'no question');
	}
}

function test_group_opened_earlier_attributes_are_drawn_as_posted_after_a_refusal()
{
	$drawn = array(
		array('id' => '5', 'name' => 'Size', 'options' => array(array('id' => '1')), 'default_option_id' => '99'),
		array('id' => '6', 'name' => 'Colour', 'options' => array(array('id' => '2')), 'default_option_id' => '2'),
	);

	pg_assert_same(array(array('id' => 5, 'default_option_id' => 0), array('id' => 6, 'default_option_id' => 2)), pg_product_group_form_drawn_attributes($drawn), 'a default no member has falls to None');
	pg_assert_same($drawn, pg_product_group_form_redraw_attributes($drawn, array()), 'no refused save');

	$again = pg_product_group_form_redraw_attributes($drawn, array('attributes' => '[{"id":6,"default_option_id":""},{"id":5,"default_option_id":"1"},{"id":70}]'));
	pg_assert_same(array('6', '5'), array_column($again, 'id'), 'the posted order');
	pg_assert_same(array(0, 1), array_column($again, 'default_option_id'), 'the posted defaults');
}

function test_product_opened_earlier_groups_and_pictures()
{
	$post = array(
		'catalog_group_ids' => array('27', '30'), 'catalog_group_ids_was' => '27,29',
		'selected_images' => array('a.jpg'), 'selected_images_was' => pg_pb_images_digest(array('a.jpg')),
	);
	$kept = pg_pb_keep_unmoved_links($post, array(28, 29), array('b.jpg', 'a.jpg'));

	pg_assert_same(array('28', '30'), $kept['catalog_group_ids'], '27 left meanwhile, 28 joined meanwhile, 29 unticked here, 30 ticked here');
	pg_assert_same(array('b.jpg', 'a.jpg'), $kept['selected_images'], 'untouched pictures stay as stored');

	$post['selected_images'] = array('c.jpg');
	pg_assert_same(array('c.jpg'), pg_pb_keep_unmoved_links($post, array(), array('b.jpg'))['selected_images'], 'pictures changed here');

	unset($post['selected_images'], $post['catalog_group_ids']);
	$kept = pg_pb_keep_unmoved_links($post, array(27, 29), array('b.jpg'));
	pg_assert_same(array(), $kept['catalog_group_ids'], 'every group unticked');
	pg_assert_false(isset($kept['selected_images']), 'every picture removed');

	$old = array('catalog_group_ids' => array('27'), 'selected_images' => array('a.jpg'));
	pg_assert_same($old, pg_pb_keep_unmoved_links($old, array(28), array('b.jpg')), 'a form without the opened values');

	$zones = array('allowed_zones' => array('1', '2'), 'allowed_zones_was' => '1');
	pg_assert_same(array('3', '2'), pg_pb_keep_unmoved_links($zones, array(), array(), array(3))['allowed_zones'], 'a zone added here beside the ones stored now');
	pg_assert_same(array('3'), pg_pb_keep_unmoved_links(array('allowed_zones_was' => '1', 'allowed_zones' => array('1')), array(), array(), array(3))['allowed_zones'], 'zones nobody changed');

	$bins = array('product_bin' => array(4 => 'A-1', 5 => 'B-9'), 'product_bin_was' => array(4 => 'A-1', 5 => 'B-2'));
	pg_assert_same(array(5 => 'B-9'), pg_pb_keep_unmoved_links($bins, array(), array())['product_bin'], 'only the shelf changed here is written');

	$pairs = array(array('attribute_id' => 4, 'option_id' => 12), array('attribute_id' => 2, 'option_id' => 3));
	pg_assert_same(array(true, false, false, true), array(pg_pb_options_unmoved($pairs, array('options_was' => '3,12')), pg_pb_options_unmoved($pairs, array('options_was' => '3')),
		pg_pb_options_unmoved($pairs, array()), pg_pb_options_unmoved(array(), array('options_was' => ''))), 'options as the screen opened with them');
}

function test_edit_screens_read_what_is_stored_before_their_checks()
{
	$group = file_get_contents(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_true(strpos($group, 'pg_product_group_form_keep_unmoved(') < strpos($group, 'pg_product_group_form_post_problems('), 'group form');
	pg_assert_contains('name="opened_values"', $group, 'the group form carries what it opened with');

	$product = file_get_contents(PG_FUNCTIONS_DIR . '/edit_product.php');
	pg_assert_true(strpos($product, 'pg_pb_keep_unmoved_links(') < strpos($product, 'pg_pb_validate_product_post('), 'product form');

	$builder = file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_contains('name="catalog_group_ids_was"', $builder, 'the product form carries its groups');
	pg_assert_contains('name="selected_images_was"', $builder, 'and its pictures');
}

// Left: as stored. Right: what the editor posts for it untouched.
function test_group_opened_earlier_editor_layout_is_no_change()
{
	$same = array(
		array("<p>One &amp; two&nbsp;x \"q\" ü – ’ &copy;</p>\n<p style=\"color: red\">a<br>b</p>", "<p>One &amp; two&nbsp;x \"q\" ü – ’ ©</p>\r\n\r\n<p style=\"color:red;\">a<br />\r\nb</p>\r\n"),
		array("<p>One</p>\n<p><img src=\"/ebook.jpg\" alt=\"\" width=\"10\"></p>", "<p>One</p>\r\n\r\n<p><img alt=\"\" src=\"/ebook.jpg\" width=\"10\" /></p>\r\n"),
		array('plain text no tags', "<p>plain text no tags</p>\r\n"),
		array('<table class="t"><tr><td>1</td></tr></table><div>x</div>', "<table class=\"t\">\r\n\t<tbody>\r\n\t\t<tr>\r\n\t\t\t<td>1</td>\r\n\t\t</tr>\r\n\t</tbody>\r\n</table>\r\n\r\n<div>x</div>\r\n"),
		array('', ''),
	);

	foreach ($same as $pair) {
		pg_assert_same(pg_product_group_form_value_digest('details', $pair[0]), pg_product_group_form_value_digest('details', $pair[1]), 'untouched: ' . $pair[0]);
	}

	$changed = array(
		array('<p>a b</p>', '<p>ab</p>'),
		array('<p>a <b>b</b></p>', '<p>a<b>b</b></p>'),
		array('<p>a</p>', '<p><b>a</b></p>'),
		array('<a href="/a">x</a>', '<a href="/b">x</a>'),
		array('<img src="/a.jpg" alt="">', '<img src="/a.jpg" alt="A">'),
		array('<p>1 &lt; 2</p>', '<p>1 &gt; 2</p>'),
		array('<p>a</p>', ''),
	);

	foreach ($changed as $pair) {
		pg_assert_true(pg_product_group_form_value_digest('details', $pair[0]) !== pg_product_group_form_value_digest('details', $pair[1]), 'typed: ' . $pair[1]);
	}
}

// The row of a product offered but not in the group posts an empty place.
function test_group_opened_earlier_product_linked_meanwhile_keeps_its_place()
{
	$now = pg_group_opened_stored(array('members' => array(41, 42, 43, 45), 'orders' => array('product_41' => 1, 'product_42' => 2, 'product_43' => 3, 'product_45' => 4)));
	$kept = pg_product_group_form_keep_unmoved(pg_group_opened_post(array('sort_order_product_45' => '')), $now);

	pg_assert_same('4', $kept['post']['sort_order_product_45'], 'its place is the stored one, on the form drawn again too');
}
