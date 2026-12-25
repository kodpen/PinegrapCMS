<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product group form shared by the create and the edit
 * screens (includes/forms/product_group_form.php): the text the catalog
 * address is made from, the cover image split, and that both screens use
 * the shared form and the token.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

function test_product_group_form_address_source()
{
	$post = array('address_name' => 'yaz-indirimi', 'short_description' => 'Yaz', 'name' => 'Yaz Ürünleri');

	pg_assert_same('yaz-indirimi', pg_product_group_form_address_source($post), 'the address name typed');
	pg_assert_same('Yaz', pg_product_group_form_address_source(array('address_name' => '') + $post), 'else the short description');
	pg_assert_same('Yaz Ürünleri', pg_product_group_form_address_source(array('name' => 'Yaz Ürünleri')), 'else the name');
	pg_assert_same('0', pg_product_group_form_address_source(array('address_name' => '0', 'name' => 'x')), 'a 0 is a value');
	pg_assert_same('x', pg_product_group_form_address_source(array('address_name' => array('a'), 'name' => 'x')), 'a list counts as not given');
	pg_assert_same('', pg_product_group_form_address_source(array()), 'nothing posted');
}

function test_product_group_form_images()
{
	pg_assert_same(array('', array()), pg_product_group_form_images(array()), 'none picked');
	pg_assert_same(array('a.jpg', array()), pg_product_group_form_images(array('a.jpg')), 'the cover only');
	pg_assert_same(array('a.jpg', array('b.jpg', 'c.jpg')), pg_product_group_form_images(array(3 => 'a.jpg', 7 => 'b.jpg', 9 => 'c.jpg')), 'the rest in the order picked');
}

function test_product_group_form_screens_use_the_shared_form()
{
	foreach (array('add_product_group.php', 'edit_product_group.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');", $source, $file . ': the form');
		pg_assert_contains('pg_product_group_form_cards($liveform, ', $source, $file . ': the cards');
		pg_assert_contains('pg_product_group_form_products_card(array(', $source, $file . ': the products card');
		pg_assert_contains('pg_product_group_form_unselected_rows(', $source, $file . ': the products offered');
		pg_assert_contains('pg_product_group_form_link_products(', $source, $file . ': the product links');
		pg_assert_contains('get_token_field()', $source, $file . ': the token field');
		pg_assert_contains('validate_token_field();', $source, $file . ': the token check');
	}

	// The image code is printed escaped on both screens.
	pg_assert_contains("<textarea id=\"code\" name=\"code\">' . h(\$v['code']) . '</textarea>", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php'), 'code escaped');
}

function test_product_group_form_member_rows()
{
	// The form listed 1, 2 and 3; meanwhile 9 joined the group elsewhere.
	pg_assert_same(array('delete' => array(1, 2, 3), 'keep' => array(9)), pg_product_group_form_member_rows('1,2,3', array(1, 2, 3, 9)), 'a product that joined later is kept');
	pg_assert_same(array('delete' => array(2), 'keep' => array(7)), pg_product_group_form_member_rows('1,2', array('2', '7')), 'a listed member already gone is not deleted again');
	pg_assert_same(array('delete' => array(), 'keep' => array(4, 5)), pg_product_group_form_member_rows('', array(4, 5)), 'an empty list deletes nothing');
	pg_assert_same(array('delete' => array(4, 5), 'keep' => array()), pg_product_group_form_member_rows(null, array(4, 5, 5)), 'a form without the field deletes every row, as before');
	pg_assert_same(array('delete' => array(3), 'keep' => array(8)), pg_product_group_form_member_rows('3,x,-1,0,3', array(3, 8)), 'only positive ids count');
	pg_assert_same(array('delete' => array(), 'keep' => array(3)), pg_product_group_form_member_rows(array('3'), array(3)), 'a list posted as an array counts as not listed');
}

function test_product_group_form_edit_save_scoped_to_listed_members()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');

	pg_assert_contains('<input type="hidden" name="listed_product_ids" value="\' . h(implode(\',\', array_map(\'intval\', $selected_products))) . \'" />', $source, 'the listed members are posted back');
	pg_assert_contains("pg_product_group_form_member_rows(isset(\$_POST['listed_product_ids']) ? \$_POST['listed_product_ids'] : null, ", $source, 'the save splits the rows by the list');
	pg_assert_true(strpos($source, '"DELETE FROM products_groups_xref WHERE product_group = ?"' . "\n") === false, 'no group-wide delete');
}

// The top group's display type is not saved, so its choice is disabled.
function test_product_group_form_root_display_type_disabled()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

	pg_assert_contains("<fieldset' . (\$form['is_root'] ? ' disabled aria-describedby=\"display_type_root_note\"' : '') . '>", $source, 'the fieldset is disabled for the top group');
	pg_assert_contains("'is_root' => false", $source, 'other groups keep the choice');
	pg_assert_contains("'is_root' => (\$parent_id == 0),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php'), 'the edit screen passes the flag');
}

// Create, Save and Delete say so on the screen they return to: the notice
// goes to view_product_groups, which the Catalog Manager shows as a toast.
function test_product_group_form_saves_leave_a_notice()
{
	pg_assert_contains("new liveform('view_product_groups')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php'), 'the Catalog Manager reads the notice');
	pg_assert_contains("\$notice_liveform = new liveform('view_product_groups');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_product_group.php'), 'create');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_contains('$notice_form = pg_redirect_notice_form($location);', $edit, 'edit: to the screen it returns to');
	pg_assert_contains("lang('The product group has been saved.')", $edit, 'edit: saved');
	pg_assert_contains("lang('The product group has been deleted.')", $edit, 'edit: deleted');
	pg_assert_same('view_product_groups', pg_redirect_notice_form('/pinegrap/view_product_groups.php'), 'the form name of the Catalog Manager address');
}

function test_product_group_form_sort_order()
{
	pg_assert_same(0, pg_product_group_form_sort_order(''), 'an empty box is 0');
	pg_assert_same(0, pg_product_group_form_sort_order(null), 'no box is 0');
	pg_assert_same(7, pg_product_group_form_sort_order('7'), 'a whole number');
	pg_assert_same(65535, pg_product_group_form_sort_order(' 65535 '), 'the column maximum');
	pg_assert_same(false, pg_product_group_form_sort_order('-12'), 'a negative number');
	pg_assert_same(false, pg_product_group_form_sort_order('12,5'), 'a decimal');
	pg_assert_same(false, pg_product_group_form_sort_order('65536'), 'past the column');
	pg_assert_same(false, pg_product_group_form_sort_order(array('1')), 'a list');
}

function test_product_group_form_post_problems()
{
	pg_assert_same(array(), pg_product_group_form_post_problems(array('name' => 'Yaz', 'short_description' => 'Kısa')), 'a valid form');
	pg_assert_same(array('name' => 'required'), pg_product_group_form_post_problems(array('name' => '   ')), 'a name of spaces');
	pg_assert_same(array('name' => 'required'), pg_product_group_form_post_problems(array()), 'no name');
	pg_assert_same(array('name' => 'too_long'), pg_product_group_form_post_problems(array('name' => str_repeat('ş', 101))), 'a name past 100 characters');
	pg_assert_same(array(), pg_product_group_form_post_problems(array('name' => str_repeat('ş', 100))), '100 characters fit');
	pg_assert_same(array('short_description' => 'too_long'), pg_product_group_form_post_problems(array('name' => 'Yaz', 'short_description' => str_repeat('a', 108))), 'a short description past 100 characters');

	$post = array(
		'name' => 'Yaz',
		'products' => array('250', '251'),
		'sort_order_product_250' => '7',
		'sort_order_product_251' => '-12',
		'sort_order_product_252' => 'x',
		'sort_order_product_group_9' => '1.5',
		'sort_order_product_group_10' => '',
	);
	pg_assert_same(array('sort_order_product_251' => 'sort_order', 'sort_order_product_group_9' => 'sort_order'), pg_product_group_form_post_problems($post), 'ticked products and child groups only');
}

function test_product_group_form_status_change()
{
	// The Enabled switch posts '1' when on and nothing when off; the column
	// reads back '0' or '1'.
	pg_assert_same('', pg_product_group_form_status_change(null, '0'), 'off and saved off: no change');
	pg_assert_same('', pg_product_group_form_status_change('', '0'), 'an empty value is off');
	pg_assert_same('', pg_product_group_form_status_change('1', '1'), 'on and saved on: no change');
	pg_assert_same('enabled', pg_product_group_form_status_change('1', '0'), 'switched on');
	pg_assert_same('disabled', pg_product_group_form_status_change(null, '1'), 'switched off');
	pg_assert_same('disabled', pg_product_group_form_status_change(array('1'), 1), 'a list is no switch value');
}

function test_product_group_form_edit_save_cascades_only_a_real_change()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');

	// A disabled group saved with its switch off posted '' against the
	// stored '0', which compare as different strings, and every save ran the
	// disable cascade over its sub-groups and products again.
	pg_assert_contains('$status_change = pg_product_group_form_status_change($_POST[\'enabled\'] ?? null, $old_enabled);', $source);
	pg_assert_contains('if ($status_change !== \'\') {', $source);
	pg_assert_true(strpos($source, "if ((\$_POST['enabled'] ?? '') != \$old_enabled)") === false, 'no loose string comparison');
	pg_assert_contains("enabled = '\" . ((\$status_change !== '') ? (int) (\$status_change === 'enabled') : (int) \$old_enabled) . \"',", $source);
}

function test_product_group_form_edit_switch_marks_group_seo_stale()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');

	// The save writes the group's enabled before update_product_group_status()
	// reads it, so the cascade sees no change on the group itself and its
	// SEO score, which reads enabled, stayed marked current.
	$change = strpos($source, '$status_change = pg_product_group_form_status_change(');
	$mark = strpos($source, "if (\$status_change !== '') {\n            \$sql_seo_analysis_current = \"seo_analysis_current = '0',\";");
	$update = strpos($source, 'UPDATE product_groups SET');

	pg_assert_true($change !== false && $mark !== false && $change < $mark, 'a status change marks the score stale');
	pg_assert_true($update !== false && $mark < $update, 'before the UPDATE');
}

function test_product_group_form_members_after_save()
{
	// Stored 1, 2, 3, 9; the form listed 1, 2, 3; 2 is ticked again, 3 is in
	// the bin, 9 was linked after the form opened, 5 is newly ticked.
	pg_assert_same(array(2, 3, 5, 9), pg_product_group_form_members_after(array(1, 2, 3, 9), '1,2,3', array('2', '5', 'x'), array(3)), 'kept, binned, ticked');
	pg_assert_same(array(4), pg_product_group_form_members_after(array(1, 2), null, array('4'), array()), 'no listed field rewrites every row');
	pg_assert_same(array(), pg_product_group_form_members_after(array(), '', null, array()), 'nothing at all');
}

function test_product_group_form_posted_attribute_ids()
{
	pg_assert_same(array(2, 1), pg_product_group_form_posted_attribute_ids('[{"id":"2","default_option_id":"0"},{"id":1},{"id":2},{"x":3}]'), 'ids in posted order, once');
	pg_assert_same(array(), pg_product_group_form_posted_attribute_ids(''), 'not posted');
	pg_assert_same(array(), pg_product_group_form_posted_attribute_ids(array('a')), 'not a string');
	pg_assert_same(array(), pg_product_group_form_posted_attribute_ids('not json'), 'not JSON');
}

// A member that stays keeps its row, and with it the featured mark, the
// featured order and the New on Date the row holds; only its place is written.
function test_product_group_form_member_stays_keeps_its_row()
{
	pg_assert_same(array('remove' => array(2), 'stay' => array(1, 3)), pg_product_group_form_member_changes(array(1, 2, 3), array('3', '1', '8')), 'unticked goes, ticked stays');
	pg_assert_same(array('remove' => array(1, 2), 'stay' => array()), pg_product_group_form_member_changes(array(1, 2), null), 'nothing ticked');
	pg_assert_same(array('remove' => array(), 'stay' => array()), pg_product_group_form_member_changes(array(), array('4')), 'a new member is neither');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');

	pg_assert_contains("implode(',', \$member_changes['remove'])", $source, 'only the unticked rows are deleted');
	pg_assert_contains("UPDATE products_groups_xref SET sort_order = ? WHERE product_group = ? AND product = ?", $source, 'a member that stays gets its place');
}

// A refused save opens the form again with the address it goes back to, so
// Save and Cancel still lead to the list the group was opened from.
function test_product_group_form_refusal_keeps_the_way_back()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');

	pg_assert_contains("\$form_url = PATH . SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . \$id", $source, 'the form address carries send_to');
	pg_assert_same(6, substr_count($source, "header('Location: ' . URL_SCHEME . HOSTNAME . \$form_url);"), 'every refusal uses it');
	pg_assert_same(0, substr_count($source, "HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . \$id);"), 'none leaves it out');
}
