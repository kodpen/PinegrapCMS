<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file of no bytes sent in a form
 * (includes/fn/form_upload_empty.php) and for the doors that refuse it.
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

function test_form_upload_empty_is_refused_at_every_door()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');

	$empty = array('name' => 'passport.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/x', 'error' => UPLOAD_ERR_OK, 'size' => 0);
	$doors = array(
		'the record page, Add and Edit Submitted Form' => function ($upload) { return pg_submitted_form_upload_refusal($upload, 2097152); },
		'a product form' => function ($upload) { return pg_pfu_file_refusal($upload, pg_pfu_rule_clean(array()), 2097152); },
		'the correction page of an application' => function ($upload) { return pg_application_fix_upload_refusal($upload, 2097152); },
	);

	foreach ($doors as $door => $refusal) {
		pg_assert_contains('passport.pdf', $refusal($empty), $door);
		pg_assert_same('', $refusal(array('size' => 1) + $empty), $door . ': a file with something in it');
		pg_assert_same('', $refusal(array('name' => '', 'error' => UPLOAD_ERR_NO_FILE) + $empty), $door . ': an empty box');
	}

	// The site form is a script of its own.
	pg_assert_contains('pg_form_upload_empty_refusal($_FILES[$field[\'id\']])', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
}

// An upload that failed has size 0 too, and its own reason.
function test_form_upload_empty_leaves_a_failed_upload_its_reason()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_empty.php');

	pg_assert_same('', pg_form_upload_empty_refusal(array('name' => 'a.pdf', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0)));
	pg_assert_same('', pg_form_upload_empty_refusal(array('name' => 'a.pdf', 'error' => UPLOAD_ERR_OK)), 'a size nobody told');
	pg_assert_same('', pg_form_upload_empty_refusal(null));
	pg_assert_same('', pg_form_upload_empty_refusal(array('name' => array('a.pdf'), 'error' => array(0), 'size' => array(0))), 'sent as a list');
}
