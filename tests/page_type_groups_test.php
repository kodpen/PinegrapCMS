<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the groups of the page type picker (select_page_type(), shared by
 * Create Page, Edit Page and the Pages list's quick edit): the same values
 * are offered whatever the grouping, and the chosen type stays selected.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('ECOMMERCE', 'FORMS', 'CALENDARS', 'AFFILIATE_PROGRAM') as $pg_page_type_groups_module) {
	if (!defined($pg_page_type_groups_module)) {
		define($pg_page_type_groups_module, true);
	}
}

/**
 * A staff user (Manager), who is offered every type of the modules on.
 */
function pg_page_type_groups_staff()
{
	return array('role' => 2, 'manage_calendars' => true);
}

/**
 * The option values of the picker, in order.
 */
function pg_page_type_groups_values($html)
{
	preg_match_all('/<option value="([^"]*)"/', $html, $matches);
	return $matches[1];
}

function test_page_type_picker_offers_the_same_values()
{
	$values = pg_page_type_groups_values(select_page_type('', pg_page_type_groups_staff()));
	$expected = array('standard', 'change password', 'set password', 'email a friend', 'error', 'folder view', 'forgot password', 'login', 'logout', 'photo gallery', 'search results', 'registration entrance', 'registration confirmation', 'membership entrance', 'membership confirmation', 'my account', 'my account profile', 'email preferences');
	if (ECOMMERCE === true) {
		$expected = array_merge($expected, array('view order', 'update address book'));
	}
	if (FORMS === true) {
		$expected = array_merge($expected, array('custom form', 'custom form confirmation', 'form list view', 'form item view', 'form view directory'));
	}
	if (CALENDARS === true) {
		$expected = array_merge($expected, array('calendar view', 'calendar event view'));
	}
	if (ECOMMERCE === true) {
		$expected = array_merge($expected, array('catalog', 'catalog detail', 'express order', 'order form', 'shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'order receipt'));
	}
	if (AFFILIATE_PROGRAM === true) {
		$expected = array_merge($expected, array('affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome'));
	}

	$sorted_values = $values;
	sort($sorted_values);
	sort($expected);
	pg_assert_same($expected, $sorted_values, 'the picker offers the same type values');
	pg_assert_same(count($values), count(array_unique($values)), 'no type is offered twice');
}

function test_page_type_picker_keeps_the_chosen_type()
{
	foreach (array('login', 'error', 'search results', 'set password') as $type) {
		$html = select_page_type($type, pg_page_type_groups_staff());
		pg_assert_contains('<option value="' . $type . '" selected="selected">', $html, $type . ' stays selected');
		pg_assert_same(1, substr_count($html, 'selected="selected"'), $type . ': one selected option');
	}
}

function test_page_type_picker_keeps_sign_in_pages_apart()
{
	$html = select_page_type('', pg_page_type_groups_staff());
	pg_assert_true(strpos($html, 'label="' . lang('Miscellaneous') . '"') === false, 'no "Miscellaneous" group');

	pg_assert_true((bool) preg_match('/<optgroup label="' . preg_quote(lang('Sign-In Pages'), '/') . '">(.*?)<\/optgroup>/s', $html, $sign_in), 'a group of sign-in pages');
	pg_assert_same(array('login', 'logout', 'forgot password', 'set password', 'change password'), pg_page_type_groups_values($sign_in[1]), 'the sign-in pages');

	pg_assert_true((bool) preg_match('/<optgroup label="' . preg_quote(lang('Site Pages'), '/') . '">(.*?)<\/optgroup>/s', $html, $site), 'a group of site pages');
	pg_assert_same(array('email a friend', 'error', 'folder view', 'photo gallery', 'search results'), pg_page_type_groups_values($site[1]), 'the site pages');
}

function test_page_type_picker_rights_unchanged_for_a_basic_user()
{
	$user = array('role' => 3, 'manage_calendars' => false, 'set_page_type_email_a_friend' => true, 'set_page_type_folder_view' => false, 'set_page_type_photo_gallery' => true,
		'set_page_type_custom_form' => false, 'set_page_type_custom_form_confirmation' => false, 'set_page_type_form_list_view' => false, 'set_page_type_form_item_view' => false, 'set_page_type_form_view_directory' => false,
		'set_page_type_catalog' => false, 'set_page_type_catalog_detail' => false, 'set_page_type_express_order' => false, 'set_page_type_order_form' => false, 'set_page_type_shopping_cart' => false,
		'set_page_type_shipping_address_and_arrival' => false, 'set_page_type_shipping_method' => false, 'set_page_type_billing_information' => false, 'set_page_type_order_preview' => false, 'set_page_type_order_receipt' => false);
	$html = select_page_type('', $user);
	pg_assert_same(array('standard', 'email a friend', 'photo gallery'), pg_page_type_groups_values($html), 'a basic user is offered only the types they may set');
	pg_assert_true(strpos($html, lang('Sign-In Pages')) === false, 'no empty sign-in group');
}

function test_express_order_and_shopping_cart_settings_in_named_groups()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	$groups = array(
		'express order' => array('Cart and Products', 'Checkout Fields', 'Payment and Account', 'Buttons', 'Hook Code', 'After the Order'),
		'shopping cart' => array('Cart and Products', 'Buttons', 'Hook Code', 'After the Cart'),
	);
	foreach ($groups as $type => $names) {
		$last = 0;
		foreach ($names as $name) {
			$at = strpos($form, "pg_page_form_type_group('" . $type . "', lang('" . $name . "'), \$page_type)", $last);
			pg_assert_true($at !== false, $type . ': the group "' . $name . '", in order');
			$last = (int) $at;
		}
	}

	$html = pg_page_form_type_group('express order', 'Cart', 'standard');
	pg_assert_contains('d-none', $html, 'another type\'s group starts hidden');
	pg_assert_contains('data-pg-type-group="express order"', $html, 'the group names its type');
	pg_assert_true(strpos(pg_page_form_type_group('express order', 'Cart', 'express order'), 'd-none') === false, 'the chosen type\'s group shows');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("group.classList.toggle('d-none', group.getAttribute('data-pg-type-group') !== page_type);", $script, 'a type change shows only its groups');
}

function test_layout_type_folds_under_advanced()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	$row = strpos($form, 'id="layout_type_row"');
	pg_assert_true($row > strpos($form, "' . \$output_affiliate_page_type_properties . '"), 'Layout Type stands after the type\'s own settings');
	pg_assert_contains("pg_sub_fold(lang('Advanced'), lang('Layout Type')", $form, 'Layout Type folds under Advanced');
	pg_assert_contains("'layout_type_fold', \$layout_type === 'custom')", $form, 'a custom layout opens the fold');
}

function test_seo_help_is_one_line_with_the_rest_folded()
{
	$help = pg_page_form_seo_help('canonical_url', 'Short.', 'Long text.');
	pg_assert_contains('<div class="form-text" id="canonical_url_help">Short.</div>', $help, 'the one line');
	pg_assert_contains('<summary class="pg-field-help">' . h(lang('How does this work?')) . '</summary>', $help, 'the rest behind "How does this work?"');
	pg_assert_contains('Long text.', $help, 'the whole text stays');

	foreach (array('add_page.php', 'edit_page.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(4, preg_match_all("/pg_page_form_seo_help\('(nofollow|canonical_url|noarchive|max_snippet)', lang\('((?:[^'\\\\]|\\\\.)+)'\)/", $source, $lines), $file . ': four fields with one line');
		foreach ($lines[2] as $line) {
			pg_assert_true(mb_strlen(stripslashes($line)) <= 130, $file . ': a line of at most 130 characters');
		}
	}
}
