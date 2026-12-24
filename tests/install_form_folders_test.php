<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upload folders of a new site's forms
 * (includes/fn/install_form_folders.php): read from the saved form trees and
 * stored by the installer's design step, which has no sign-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_install_form_folders_read_from_the_tree()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_form_folders.php');

	$tree = array('tag' => 'form', 'children' => array(
		array('tag' => 'div', 'children' => array(
			array('tag' => 'input', 'props' => array('_cf' => array('upload_folder_id' => 290, 'ids' => array('9' => 1)))),
			array('tag' => 'input', 'props' => array('_cf' => array('ids' => array('9' => 2)))),
		)),
		array('tag' => 'input', 'props' => array('_cf' => array('upload_folder_id' => '289', 'ids' => array('19' => '19', '20' => 23)))),
		array('tag' => 'input', 'props' => array('_cf' => array('upload_folder_id' => 0, 'ids' => array('9' => 4)))),
		array('tag' => 'input', 'props' => array('_cf' => array('upload_folder_id' => 290))),
	));

	pg_assert_same(array(1 => 290, 19 => 289, 23 => 289), pg_install_form_folders($tree), 'each saved file field with its folder');
	pg_assert_same(array(), pg_install_form_folders(null), 'a tree that could not be read');
	pg_assert_same(array(), pg_install_form_folders(array('children' => 'x')), 'no children');
}

function test_install_design_step_stores_the_form_folders()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');
	$installed = strpos($source, '$idt_result = pg_design_template_install(');
	$stored = strpos($source, 'pg_install_form_folders_write();');

	pg_assert_true(($installed !== false) && ($stored !== false) && ($stored > $installed), 'the folders are stored once the design is written');
}
