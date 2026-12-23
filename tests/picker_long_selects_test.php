<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens whose product or account select became a picker
 * field that searches on the server: Create and Edit Short Link, Create and
 * Edit Campaign Profile, Cheques and Notes. The posted names, the required
 * mark and what a gone or binned product posts stay as the select had them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

function picker_long_selects_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_picker_field_required_mark()
{
	$view = pg_picker_field_view(pg_picker_kinds()['product'], '', null);

	pg_assert_true((bool) preg_match('/<input type="text" id="product_id"[^>]* required[ \/>]/', pg_picker_field_markup('product', 'product_id', '', $view, array('required' => true))), 'the box the browser checks is required');
	pg_assert_false(strpos(pg_picker_field_markup('product', 'product_id', '', $view), 'required') !== false, 'not without the option');
	pg_assert_false((bool) preg_match('/<input type="hidden"[^>]* required/', pg_picker_field_markup('product', 'product_id', '', $view, array('required' => true))), 'a browser never checks a hidden input');
}

// The select listed the products outside the Recycle Bin and the one the
// record already has: any other stored value fell back to the first option
// and posted nothing.
function test_picker_product_field_posts_what_the_select_did()
{
	pg_assert_same('7', pg_picker_product_field_value('7', 'ok', 0), 'a product there');
	pg_assert_same('7', pg_picker_product_field_value('7', 'binned', 7), 'the record\'s own product, in the Recycle Bin');
	pg_assert_same('', pg_picker_product_field_value('7', 'binned', 0), 'a new record keeps no binned product');
	pg_assert_same('', pg_picker_product_field_value('7', 'binned', 8), 'nor does one that has another');
	pg_assert_same('', pg_picker_product_field_value('7', 'missing', 7), 'a deleted product');
	pg_assert_same('', pg_picker_product_field_value('', 'missing', 0));
	pg_assert_same('', pg_picker_product_field_value('0', 'missing', 0), 'no product is stored as 0');
	pg_assert_same('', pg_picker_product_field_value(array('7'), 'ok', 7), 'a value posted as a list');
}

function test_picker_product_field_markup()
{
	$html = pg_picker_product_field('product_id', '', 0, array('required' => true, 'invalid' => true));

	pg_assert_contains('<input type="hidden" name="product_id" value="" data-pg-picker-value/>', $html, 'posted under the select\'s name');
	pg_assert_contains('data-pg-picker-kind="product"', $html);
	pg_assert_contains('id="product_id"', $html, 'the box the label and the screen\'s script name');
	pg_assert_contains('data-pg-picker-browse="off"', $html);
	pg_assert_contains('is-error', $html);
}

function test_picker_erp_account_field_required()
{
	pg_assert_true((bool) preg_match('/<input type="text" id="account_id_search"[^>]* required[ \/>]/', pg_picker_erp_account_field('', false, true)));
	pg_assert_false(strpos(pg_picker_erp_account_field(''), 'required') !== false, 'the other screens as before');
}

function test_long_selects_became_picker_fields()
{
	$short_link = picker_long_selects_test_source('includes/forms/short_link_form.php');
	pg_assert_contains("pg_picker_product_field('product_id', \$liveform->get_field_value('product_id'), \$keep['product_id'],", $short_link);
	pg_assert_false(strpos($short_link, 'get_product_options(') !== false, 'short link: no list of every product');

	$profile = picker_long_selects_test_source('includes/forms/email_campaign_profile_form.php');
	pg_assert_contains("pg_picker_product_field('product_id', \$liveform->get_field_value('product_id'), \$product_id,", $profile);
	pg_assert_contains("'required' => (\$rows['product_id'] == 'show')", $profile, 'required while Product Ordered is chosen');
	pg_assert_false(strpos($profile, 'get_product_options(') !== false, 'campaign profile: no list of every product');

	$cheques = picker_long_selects_test_source('erp_cheques.php');
	pg_assert_contains("pg_picker_erp_account_field(\$liveform->get_field_value('account_id'), \$liveform->check_field_error('account_id'), true)", $cheques);
	pg_assert_contains('pg_picker_script()', $cheques);
	pg_assert_false(strpos($cheques, 'erp_accounts(') !== false, 'cheques: no list of every account');
}
