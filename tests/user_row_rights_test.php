<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rights of an account read outside its own sign-in
 * (pg_load_user_row() in includes/authentication.php): the row names every
 * right ws_viewer_rights() reads, so an assistant or a notice reads for a basic
 * user what the panel opens for them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_user_row_rights_names_every_right_the_workspace_reads()
{
	preg_match_all('/\$user\[\'([a-z_]+)\'\]/', pg_test_function_source('ws_viewer_rights'), $read);
	$source = pg_test_function_source('pg_load_user_rows');
	$rights = array_values(array_unique($read[1]));

	pg_assert_true(in_array('manage_calendars', $rights, true) && in_array('manage_emails', $rights, true), 'the rights ws_viewer_rights() reads were found');

	foreach ($rights as $right) {
		pg_assert_true((bool) preg_match('/(\.|\sAS )' . $right . '\s*,/', $source), 'the row carries ' . $right);
	}
}
