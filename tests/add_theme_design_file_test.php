<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source scans of Create Theme (add_theme_file.php) and Upload Design Files
 * (add_design_file.php): what a refused upload brings back to the form, how
 * a file that cannot be written is answered, and what each screen writes to
 * the File Manager.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The folder select is plain markup, not a liveform field, and the redirect
// after a refused upload carries no id: the form came back with the first
// folder chosen while the description was kept.
function test_add_theme_file_refused_upload_keeps_the_folder()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_theme_file.php');
	$form = substr($source, 0, strpos($source, 'pg_page_shell('));

	pg_assert_contains("\$liveform->get_field_value('folder')", $form, 'the folder chosen before the refusal is read back');
	pg_assert_contains('pg_design_file_form_access_card(select_folder($folder_id, 0))', $source, 'and preselected in the folder card');
}
