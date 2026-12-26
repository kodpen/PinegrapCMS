<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Create and Edit Product Group coming back with what was typed
 * when a save is refused (includes/forms/product_group_form.php): the
 * typed values over the stored ones, the ticks and places of the products,
 * and both screens storing the post before every refusal's redirect.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

function test_product_group_redraw_values_takes_the_typed_fields()
{
	$stored = array('name' => 'Chairs', 'short_description' => 'Old', 'display_type' => 'browse', 'enabled' => '1', 'parent_id' => '3', 'title' => 'T');
	$posted = array('id' => '8', 'name' => '', 'short_description' => 'New', 'display_type' => 'select', 'parent_id' => '5', 'products' => array('4'));

	$drawn = pg_product_group_form_redraw_values($stored, $posted);

	pg_assert_same('', $drawn['name'], 'the blank name that was refused is drawn, not the stored one');
	pg_assert_same('New', $drawn['short_description'], 'short description');
	pg_assert_same('select', $drawn['display_type'], 'display type');
	pg_assert_same('5', $drawn['parent_id'], 'parent group');
	pg_assert_same('0', $drawn['enabled'], 'the switch posted off is missing from the post');
	pg_assert_same('', $drawn['title'], 'a field missing from the post is drawn empty');
	pg_assert_true(!isset($drawn['products']), 'only the card fields are taken');
	pg_assert_same($stored, pg_product_group_form_redraw_values($stored, array()), 'no stored post: the stored values');
}

function test_product_group_redraw_members_keeps_ticks_and_places()
{
	$posted = array(
		'products' => array('7', '12', 'x'),
		'sort_order_product_7' => '2',
		'sort_order_product_9' => '1',
		'sort_order_product_group_4' => '0',
	);

	$members = pg_product_group_form_redraw_members($posted);

	pg_assert_same(array(7, 12), $members['ticked'], 'the ticked products, ids only');
	pg_assert_same('2', pg_product_group_form_redraw_item(array('id' => 7, 'type' => 'product', 'sort_order' => '5'), $members)['sort_order'], 'a moved product keeps its new place');
	pg_assert_same('0', pg_product_group_form_redraw_item(array('id' => 4, 'type' => 'product_group', 'sort_order' => '3'), $members)['sort_order'], 'a moved child group keeps its new place');
	pg_assert_same('6', pg_product_group_form_redraw_item(array('id' => 30, 'type' => 'product', 'sort_order' => '6'), $members)['sort_order'], 'a row the post did not hold keeps its order');
	pg_assert_same(null, pg_product_group_form_redraw_members(array()), 'no stored post: nothing to redraw');
	pg_assert_same(array(), pg_product_group_form_redraw_members(array('id' => '8'))['ticked'], 'every product unticked');
}

function test_product_group_screens_store_the_post_before_each_refusal()
{
	foreach (array('add_product_group.php', 'edit_product_group.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		preg_match_all('/mark_(?:error|problems)\((?:(?!header\().)*header\(/s', $source, $refusals);
		pg_assert_true(count($refusals[0]) >= 3, $file . ': the refusals are found');
		foreach ($refusals[0] as $refusal) {
			if (strpos($refusal, 'root product group') !== false) {
				continue;
			}
			pg_assert_true(strpos($refusal, 'add_fields_to_session()') !== false, $file . ': a refusal stores the post first: ' . substr($refusal, 0, 120));
		}
		pg_assert_true(strpos($source, 'pg_product_group_form_redraw_values(') !== false, $file . ': draws the typed values');
		pg_assert_true(strpos($source, 'pg_product_group_form_redraw_members(') !== false, $file . ': draws the ticks and places');
	}
}

function test_product_group_chosen_count_counts_the_rows_chosen_shows()
{
	$html = pg_product_group_form_products_card(array('table_id' => 't', 'title' => 'x', 'card_class' => '', 'image_header' => '', 'rows' => '', 'total_unselected' => 0, 'loaded' => 0, 'product_group_id' => 0));

	// A child group row is chosen (applyFilter() shows it in Chosen), so the
	// count beside Chosen counts it too.
	pg_assert_false(strpos($html, '$count.text($ticked.length)') !== false, 'the count is not the ticked products alone');
	pg_assert_contains('$count.text($tbody.children("tr").filter(function() { return isChosen(this); }).length + unseen)', $html, 'the count is the chosen rows, and the members without one');
}

// Edit Product Group drew its name as a plain input: a refused save (blank
// or too long) showed "Name is required." at the top while the field kept
// no red frame and no message under it, as Create's liveform field has.
function test_product_group_refused_name_is_marked_on_both_screens()
{
	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

	pg_assert_false(strpos($form, '<input type="text" name="name" id="name"') !== false, 'the name is never a plain input');
	pg_assert_same(1, substr_count($form, "'id'=>'name','name'=>'name'"), 'one liveform name field for both screens');

	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_contains("lang(array('string'=>'{var:1} is required','vars'=>array(lang('Product Group Name')))) . '.'", $edit, 'Edit names the field as its label does');
}
