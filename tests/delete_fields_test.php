<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Delete Selected on a form's field list (delete_fields.php): only fields of
 * the form named are deleted, a variant set's form template is logged as its
 * own form, and the way back to the list is built from numbers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function delete_fields_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_fields.php');
}

// Each posted field id was checked for access alone, never against the form
// the request named: a field of another page or product the user may edit
// was deleted, and a custom form field posted under a product or billing form
// lost its row while its submitted values stayed behind as orphan rows.
function test_delete_fields_takes_only_fields_of_the_form_named()
{
	$source = delete_fields_source();

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');", $source, 'the shared field form filter is loaded');
	pg_assert_contains('$form_field_filter = pg_field_form_filter($form_type_identifier_id, $_POST[$form_type_identifier_id], $page_type, $form_type);', $source, 'the filter is the one View Fields lists the form with');
	pg_assert_contains('AND (" . $form_field_filter . ")', $source, 'each field is looked up on the form named only');
	pg_assert_contains("mark_error('not_on_form_error'", $source, 'a field of another form is reported, not deleted');
}

// With no page, product or variant set posted, $form_type and the redirect's
// id were undefined: fields were deleted by their own access and the user was
// sent to a broken address.
function test_delete_fields_refuses_a_request_naming_no_form()
{
	$source = delete_fields_source();

	$refusal = strpos($source, "if (!isset(\$form_type_identifier_id)) {");
	$loop = strpos($source, 'foreach ($selected_fields as $field_id)');

	pg_assert_true(($refusal !== false) && ($loop !== false) && ($refusal < $loop), 'a request naming no form is refused before any field is deleted');
}

// A variant set's form template fell into the page branch: the log said the
// fields were deleted "from page ()" and an UPDATE ran on page_id ''.
function test_delete_fields_logs_a_variant_set_template_as_a_product_form()
{
	$source = delete_fields_source();

	pg_assert_contains("if ((\$form_type == 'product') || (\$form_type == 'product_group')) {", $source, 'a product form and a variant set template share the product log');
	pg_assert_contains('pg_field_form_touch_owner($form_type, $user[\'id\'], $_POST[\'product_id\'] ?? \'\', $_POST[\'page_id\'] ?? \'\');', $source, 'the owner is touched by the shared helper, which leaves a variant set alone');
}

// The way back put the posted id into the address as it came and read
// send_to without a default (a deprecation on PHP 8.1 when it was missing);
// the Express Order form type was read from $_REQUEST.
function test_delete_fields_way_back_reads_no_raw_value()
{
	$source = delete_fields_source();

	pg_assert_false(strpos($source, '$_REQUEST') !== false, 'no value is read from $_REQUEST');
	pg_assert_contains("'=' . urlencode((string) \$_POST[\$form_type_identifier_id])", $source, 'the id is encoded in the address');
	pg_assert_contains("urlencode((string) (\$_POST['send_to'] ?? ''))", $source, 'a missing send_to is read as empty');
	pg_assert_contains('pg_field_form_express_query($page_type, $form_type)', $source, 'the Express Order form type comes from the shared helper');
}
