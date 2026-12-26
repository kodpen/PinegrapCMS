<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_region_right_status() (includes/fn/region_right_status.php) over
 * pages, folders, designs, regions and components held in arrays, with the
 * real folder access of includes/authentication.php. Prints the outcome as
 * JSON after @@RESULT@@. The search is the database's: here each layout is
 * handed over, and the reader sorts them itself.
 *
 * Usage: php region_right_run.php all|open|unnamed|mobile
 *
 * Not a test file: tests/region_right_status_test.php runs it as a process of
 * its own, because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$case = (string) ($argv[1] ?? 'all');

// Folder id => parent, access type, archived, design, mobile design.
$GLOBALS['run_folders'] = array(
	1 => array(0, 'public', '0', '7', '8'),
	2 => array(1, '', '0', '0', '0'),
	3 => array(1, 'private', '0', '0', '0'),
	4 => array(1, 'public', '1', '0', '0'),
	5 => array(1, 'registration', '0', '0', '0'),
);

// Id, name, type, folder, design, own layout.
$GLOBALS['run_pages'] = array(
	array(10, 'Staff-List', 'form list view', ($case === 'open') ? 1 : 3, 9, ''),
	array(11, 'join', 'custom form', 5, 9, ''),
	array(12, 'news', 'form list view', 1, 9, ''),
	array(20, 'about', 'standard', 1, 0, ''),
	array(21, 'contact', 'standard', 2, 0, ''),
	array(22, 'old', 'standard', 4, 0, ''),
	array(23, 'inside', 'standard', 3, 0, ''),
	array(24, 'plain', 'standard', 1, 9, ''),
	array(30, 'own', 'standard', 1, 7, '<main><system></system><system>join</system></main>'),
	array(31, 'by-region', 'standard', 1, 7, '<main><cregion>outer</cregion></main>'),
	array(32, 'by-component', 'standard', 1, 7, '<main><!--pg-shared-ref:51--></main>'),
	array(33, 'own-plain', 'standard', 1, 7, '<main><system></system><!--pg-shared-ref:52--></main>'),
);

if ($case === 'mobile') {
	define('MOBILE', true);
}

function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function escape_like($value) { return $value; }
function waf_config_row() { return array('recycle_folder_id' => '0'); }
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array_map(function ($n) { return '{var:' . $n . '}'; }, range(1, count((array) $text['vars']))), (array) $text['vars'])) : $text; }
function pg_format_number($number, $decimals) { return (string) $number; }
function pg_multi_page_design_ready() { return true; }
function pg_page_edit_url_by_id($page_id) { return 'edit_page.php?id=' . $page_id; }

function db_items($sql)
{
	$rows = array();

	if (strpos($sql, 'FROM folder') !== false) {
		foreach ($GLOBALS['run_folders'] as $id => $folder) {
			$rows[] = array('folder_id' => (string) $id, 'folder_parent' => (string) $folder[0], 'folder_access_control_type' => $folder[1], 'folder_archived' => $folder[2], 'folder_style' => $folder[3], 'mobile_style_id' => $folder[4]);
		}

		return $rows;
	}

	if (strpos($sql, 'FROM cregion') !== false) {
		return array(
			array('cregion_name' => 'Outer', 'cregion_content' => '<cregion>inner</cregion>'),
			array('cregion_name' => 'inner', 'cregion_content' => '<p><system>staff-list</system></p>'),
			array('cregion_name' => 'other', 'cregion_content' => '<system></system>'),
		);
	}

	if (strpos($sql, 'FROM shared_components') !== false) {
		$region = array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => 'staff-list'), 'children' => array());

		return array(
			array('id' => '50', 'tree_json' => json_encode(array('type' => 'root', 'children' => array($region)))),
			array('id' => '51', 'tree_json' => json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => 50)))))),
			array('id' => '52', 'tree_json' => json_encode(array('type' => 'root', 'children' => array(array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => '')))))),
		);
	}

	if (strpos($sql, 'FROM style') !== false) {
		return array(
			array('style_id' => '7', 'style_code' => ($GLOBALS['case'] === 'unnamed') ? '<system></system>' : '<system></system><SYSTEM>STAFF-list</SYSTEM><system>news</system><system>gone</system>'),
			array('style_id' => '8', 'style_code' => '<system>join</system>'),
			array('style_id' => '9', 'style_code' => '<system></system>'),
		);
	}

	if (strpos($sql, 'page_type IN') !== false) {
		foreach ($GLOBALS['run_pages'] as $page) {
			if ($page[2] !== 'standard') {
				$rows[] = array('page_id' => (string) $page[0], 'page_name' => $page[1], 'page_folder' => (string) $page[3]);
			}
		}

		return $rows;
	}

	if (strpos($sql, 'page_tree_code FROM page') !== false) {
		foreach ($GLOBALS['run_pages'] as $page) {
			if (($page[5] !== '') && ($GLOBALS['case'] !== 'unnamed')) {
				$rows[] = array('page_id' => (string) $page[0], 'page_tree_code' => $page[5]);
			}
		}

		return $rows;
	}

	if (strpos($sql, 'AS own_code') !== false) {
		foreach ($GLOBALS['run_pages'] as $page) {
			$rows[] = array('page_id' => (string) $page[0], 'page_name' => $page[1], 'page_folder' => (string) $page[3], 'page_style' => (string) $page[4], 'mobile_style_id' => '0', 'own_code' => ($page[5] !== '') ? '1' : '0');
		}

		return $rows;
	}

	throw new Exception('Unexpected query: ' . $sql);
}

define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/region_right_status.php');

echo '@@RESULT@@' . json_encode(pg_region_right_status());
