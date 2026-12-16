<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a panel Duplicate button: Edit Custom Page Style tells the user
 * when they are on the copy and when Save worked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a panel screen.
function file_style_duplicate_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_duplicate_style_queues_the_duplicate_notice_for_the_custom_style_screen()
{
	$source = file_style_duplicate_source('duplicate_style.php');
	$notice = strpos($source, "->add_notice(lang(array('string' => 'The {var:1} has been duplicated, and you are now editing the duplicate.', 'vars' => lang('page style'))));");
	$redirect = strpos($source, "header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_' . \$style['type'] . '_style.php?id=' . \$new_style_id);");

	pg_assert_contains("new liveform('edit_custom_style')", $source, 'the notice waits for Edit Custom Page Style');
	pg_assert_true(($notice !== false) && ($redirect !== false) && ($notice < $redirect), 'the notice is queued before the redirect');
}

function test_edit_custom_style_prints_its_notices_and_clears_them()
{
	$source = file_style_duplicate_source('edit_custom_style.php');
	$get = (string) substr($source, 0, (int) strpos($source, 'validate_token_field();'));

	pg_assert_contains("\$liveform = new liveform('edit_custom_style');", $get, 'the screen reads its own notices');
	pg_assert_contains("' . \$liveform->output_notices() . '", $get, 'the notices are printed');
	pg_assert_contains('$liveform->remove_form();', $get, 'the notices are cleared once printed');
	pg_assert_true(strpos($get, '$liveform->output_notices()') > strpos($get, 'header-content-for-add-page'), 'the notices sit under the heading');
}

function test_edit_custom_style_save_queues_its_notice()
{
	$source = file_style_duplicate_source('edit_custom_style.php');
	$save = (string) substr($source, (int) strpos($source, "if ((\$_POST['submit_save'] ?? '') == 'Save') {"));
	$save = (string) substr($save, 0, (int) strpos($save, 'exit();'));

	pg_assert_contains("(new liveform('edit_custom_style'))->add_notice(\$notice);", $save, 'Save confirms on the screen it reloads');
}
