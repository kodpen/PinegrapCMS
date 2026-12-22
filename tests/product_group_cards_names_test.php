<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins the names the product group form column posts
 * (pg_product_group_form_cards() in includes/forms/product_group_form.php):
 * a layout change of the information, catalog display, image and SEO cards
 * keeps the same set. The cards need a database to draw (the image picker),
 * so the set is read from the function's source: every name="…" literal and
 * the liveform field's 'name' => '…'.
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

/**
 * The source of pg_product_group_form_cards(), up to the next function.
 *
 * @return string
 */
function pg_test_product_group_cards_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
	$start = strpos($source, 'function pg_product_group_form_cards(');
	pg_assert_true($start !== false, 'pg_product_group_form_cards() not found');
	$end = strpos($source, "\nfunction ", $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_product_group_cards_post_the_same_names()
{
	$cards = pg_test_product_group_cards_source();

	preg_match_all('/\sname="([^"]+)"/', $cards, $literal);
	preg_match_all("/'name'\s*=>\s*'([^']+)'/", $cards, $liveform);
	$names = array_values(array_unique(array_merge($literal[1], $liveform[1])));
	sort($names);

	pg_assert_same(array(
		'address_name', 'code', 'details', 'display_type', 'full_description', 'keywords',
		'meta_description', 'meta_keywords', 'name', 'short_description', 'title',
	), $names, 'the form column posts the names it did');

	pg_assert_same(2, substr_count($cards, 'name="display_type"'), 'Browse and Select, one radio each');
	pg_assert_contains('value="browse"', $cards, 'Browse posts browse');
	pg_assert_contains('value="select"', $cards, 'Select posts select');
	pg_assert_contains("\$form['attributes']", $cards, 'the attributes of Edit stay in the form');
	pg_assert_contains('pg_pb_render_image_picker(', $cards, 'the pictures come from the shared picker');
}

function test_product_group_cards_named_by_what_they_hold()
{
	$cards = pg_test_product_group_cards_source();

	foreach (array('Name and description', 'How the group shows in the catalog', 'Address and search engines') as $title) {
		pg_assert_contains("lang('" . $title . "')", $cards, 'card: ' . $title);
	}
	foreach (array('New Product Group Information', 'Product Group Information', 'Catalog Page Display Options', "lang('SEO')") as $old) {
		pg_assert_false(strpos($cards, $old) !== false, 'old card name gone: ' . $old);
	}
	pg_assert_false(strpos($cards, 'popover') !== false, 'Select opens a plain part of the card, not a popover');
	pg_assert_false(strpos($cards, 'visually-hidden" id="display_type_') !== false, 'what Browse and Select do is a visible line');
	pg_assert_contains('<div class="form-text" id="display_type_browse_help">', $cards, 'Browse line');
	pg_assert_contains('<div class="form-text" id="display_type_select_help">', $cards, 'Select line');
}

function test_product_group_cards_folds_open_on_a_stored_value()
{
	$cards = pg_test_product_group_cards_source();

	pg_assert_contains("'display_type_details_fold', \$details_filled)", $cards, 'Details folds, open when filled');
	pg_assert_contains("'meta_keywords_fold', \$meta_keywords_filled)", $cards, 'web browser keywords fold, open when filled');
	pg_assert_contains("strip_tags((string) \$v['details'], '<img><iframe><video><embed><object>')", $cards, 'an editor holding only a picture counts as filled');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_contains('<div class="collapse mt-3" id="enable_attributes_row">', $edit, 'attributes open in the card, not a popover');
	pg_assert_false(strpos($edit, 'bs-popover-bottom') !== false, 'no popover left on Edit Product Group');
}
