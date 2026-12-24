<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upload folders of a template's forms on a site installed
 * with a design template (includes/install_upload_folders.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INSTALL_DESIGN_TEMPLATE')) {
	define('PG_INSTALL_DESIGN_TEMPLATE', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/install_upload_folders.php');

function test_install_tree_upload_folders()
{
	$file = function ($folder, $ids) {
		return array('type' => 'element', 'props' => array('_cf' => array('upload_folder_id' => $folder, 'ids' => $ids)));
	};
	$tree = array('type' => 'root', 'children' => array(
		array('type' => 'element', 'children' => array($file(300, array('1097' => 338, '55' => 12)))),
		$file(302, array('1103' => 353)),
		$file(0, array('1097' => 339)),
		$file(300, array()),
		array('type' => 'element', 'props' => array('_cf' => array('ids' => array('1097' => 340)))),
		'not a node',
	));

	pg_assert_same(array(338 => 300, 353 => 302), pg_idt_tree_upload_folders($tree, array(1097, 1103)), 'only the pages the template wrote, only fields with a folder');
	pg_assert_same(array(), pg_idt_tree_upload_folders(null, array(1097)), 'a tree that cannot be read');
}

function test_install_sets_the_upload_folders_after_the_template_is_written()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');
	$write = strpos($src, "\$idt_state['done'] = true;");
	$set = strpos($src, "pg_idt_set_upload_folders(array_values(\$idt_result['pages']));");

	pg_assert_true(($write !== false) && ($set > $write));
}
