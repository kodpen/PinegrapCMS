<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the custom layout templates Generate Layout copies out
 * (includes/templates/<page type>.php): the fields the page's system layout
 * draws and its handler saves are in the generated code too, and the custom
 * form's Save for Later button posts the name custom_form.php reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function generate_layout_hunt_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// The billing step saves the tax number and office (billing_information.php)
// and passes tax_number / tax_office to the layout; the custom layout had no
// boxes for them, so a buyer on it could not give an invoice tax number.
function test_billing_custom_layout_draws_tax_number_and_office()
{
	$template = generate_layout_hunt_source('includes/templates/billing_information.php');

	pg_assert_contains('<?php if ($tax_number): ?>', $template, 'the tax number box follows the page\'s tax_number flag');
	pg_assert_contains('name="tax_number" id="tax_number"', $template, 'the billing layout draws the tax number box');
	pg_assert_contains('<?php if ($tax_office): ?>', $template, 'the tax office box follows the page\'s tax_office flag');
	pg_assert_contains('name="tax_office" id="tax_office"', $template, 'the billing layout draws the tax office box');

	$page = generate_layout_hunt_source('get_billing_information.php');
	pg_assert_contains("'tax_number' => true,", $page, 'the billing page passes the flag');
}

// My Account Profile saves both values (my_account_profile.php) and passes
// the same flags; its custom layout drew neither.
function test_profile_custom_layout_draws_tax_number_and_office()
{
	$template = generate_layout_hunt_source('includes/templates/my_account_profile.php');

	pg_assert_contains('<?php if ($tax_number): ?>', $template, 'the tax number box follows the page\'s flag');
	pg_assert_contains('name="tax_number" id="tax_number"', $template, 'the profile layout draws the tax number box');
	pg_assert_contains('<?php if ($tax_office): ?>', $template, 'the tax office box follows the page\'s flag');
	pg_assert_contains('name="tax_office" id="tax_office"', $template, 'the profile layout draws the tax office box');

	$page = generate_layout_hunt_source('get_my_account_profile.php');
	pg_assert_contains("'tax_office' => true,", $page, 'the profile page passes the flag');
}

// custom_form.php treats a post as Save for Later only when save_button is
// in it. The system layout's button was named save_for_later_button, so it
// submitted the form as complete.
function test_custom_form_save_for_later_posts_the_read_name()
{
	$handler = generate_layout_hunt_source('custom_form.php');
	pg_assert_contains("\$liveform->field_in_session('save_button')", $handler, 'the handler reads save_button');

	$system = generate_layout_hunt_source('get_custom_form_screen_content.php');
	pg_assert_false(strpos($system, 'name="save_for_later_button"') !== false, 'the system layout posts no name the handler ignores');
	pg_assert_contains('<button type="submit" name="save_button"', $system, 'the system layout\'s Save for Later posts save_button');

	$template = generate_layout_hunt_source('includes/templates/custom_form.php');
	pg_assert_contains('name="save_button"', $template, 'the custom layout posts save_button');
	pg_assert_contains("<?=h(lang('Save for Later'))?>", $template, 'the custom layout\'s button label is translated');
}
