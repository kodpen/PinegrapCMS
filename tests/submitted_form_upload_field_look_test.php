<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upload and signature fields of Add and Edit Submitted Form
 * (includes/forms/submitted_form_form.php). The upload field's parts were one
 * wrapping input group: at 390 px it broke into loose boxes with mismatched
 * corners, "Replace File:" alone on a line and "or" stuck to the file box.
 * The frame of both fields was drawn on the grid column, gutters included, so
 * it stood out past every other field's edge.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_submitted_form_upload_field_parts_stack()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_false(strpos($source, '<div class="input-group d-flex flex-row flex-wrap">') !== false, 'no wrapping input group for the upload field');
	pg_assert_false(strpos($source, '<div class="input-group-text">\' . lang(\'Replace File\')') !== false, 'Replace File is no input group label');
	pg_assert_false(strpos($source, '<div class="input-group-text">\' . lang(\'or\')') !== false, 'no "or" box between the file and its delete switch');
}

function test_submitted_form_field_frames_sit_inside_the_column()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_false(strpos($source, 'col-12 border py-3') !== false, 'no frame drawn on a grid column');
	pg_assert_same(3, substr_count($source, '<div class="border rounded p-3">'), 'the two signature boxes and the upload field are framed inside their column');
}
