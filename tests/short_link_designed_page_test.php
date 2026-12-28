<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages a short link to a product or a product group may open
 * on a designed site: a page of the type standard with the Catalog or the
 * Catalog Detail widget is offered by the pickers and the quick edit lists
 * and taken by the server's check, as a page of the old types is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * A site in a process of its own: 1 is a standard page, 2 a classic catalog,
 * 3 a classic catalog detail page, 4 a designed catalog, 5 a designed product
 * page, 6 a designed page with both widgets.
 */
function short_link_designed_page_test_run($script)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
$GLOBALS['reads'] = array();
function pg_sw_widget_pages($type)
{
	$GLOBALS['reads'][] = $type;
	$pages = array('catalog_listing' => array(4, 6), 'catalog_item_view' => array(5, 6));
	return array_map(function ($id) { return array('page_id' => (string) $id, 'page_name' => 'p' . $id); }, $pages[$type] ?? array());
}
function pg_recycle_bin_folder_ids() { return array(90); }
function get_folders_that_user_has_access_to($user_id) { return array(7); }
function pg_page_judged_folder_sql($folders) { return '(page.page_folder IN (' . implode(', ', $folders) . '))'; }
function pg_public_image_file_types() { return array('png'); }
$GLOBALS['has_page'] = true;
function db_value($sql)
{
	$GLOBALS['last_sql'] = $sql;
	if (strpos($sql, 'display_type') !== false) return (strpos($sql, "id = '8'") !== false) ? 'select' : 'browse';
	if (strpos($sql, 'LIMIT 1') !== false) return $GLOBALS['has_page'] ? '5' : null;
	$types = array(1 => 'standard', 2 => 'catalog', 3 => 'catalog detail', 4 => 'standard', 5 => 'standard', 6 => 'standard');
	return preg_match("/page_id = '(\d+)'/", $sql, $m) ? ($types[(int) $m[1]] ?? null) : null;
}
require $pg_dir . '/includes/fn/picture_load.php';
require $pg_dir . '/includes/fn/picker.php';
require $pg_dir . '/includes/forms/short_link_form.php';
PHP
	. "\n" . $script);
}

function test_short_link_pickers_list_the_designed_pages()
{
	$got = short_link_designed_page_test_run(<<<'PHP'
$kinds = pg_picker_kinds();
$manager = array('id' => 1, 'role' => 2);
echo json_encode(array(
	'detail' => pg_picker_where_for($kinds['page_catalog_detail'], $manager),
	'catalog' => pg_picker_where_for($kinds['page_catalog'], $manager),
	'user' => pg_picker_where_for($kinds['page_catalog_detail'], array('id' => 2, 'role' => 3)),
	'reads' => count($GLOBALS['reads']),
	'other' => pg_picker_where_for($kinds['page_order_receipt'], $manager),
	'page' => pg_picker_where_for($kinds['page'], $manager),
	'reads_after' => count($GLOBALS['reads']),
));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_contains("((page.page_type IN ('catalog detail')) OR (page.page_id IN (5, 6)))", $got['detail'] ?? json_encode($got), 'the product pages');
	pg_assert_contains("((page.page_type IN ('catalog')) OR (page.page_id IN (4, 6)))", $got['catalog'], 'the catalog pages');
	pg_assert_contains(' AND (page.page_folder NOT IN (90))', $got['detail'], 'none in the Recycle Bin');
	pg_assert_contains(' AND (page.page_folder IN (7))', $got['user'], 'a role 3 user keeps to their folders');
	pg_assert_contains("(page.page_type IN ('order receipt'))", $got['other'], 'the other kinds go by the type');
	pg_assert_same($got['reads'], $got['reads_after'], 'and read no page tree');
}

function test_short_link_page_works_as()
{
	$got = short_link_designed_page_test_run(<<<'PHP'
echo json_encode(array(
	pg_picker_page_works_as('1', 'standard'), pg_picker_page_works_as('2', 'catalog'), pg_picker_page_works_as('3', 'catalog detail'),
	pg_picker_page_works_as('4', 'standard'), pg_picker_page_works_as(5, 'standard'), pg_picker_page_works_as(6, 'standard'),
	pg_picker_page_works_as(0, ''), pg_picker_page_works_as(array(5), null),
));
PHP
	);

	if ($got !== null) {
		pg_assert_same(array('standard', 'catalog', 'catalog detail', 'catalog', 'catalog detail', 'catalog', '', ''), $got);
	}
}

function test_short_link_page_check_agrees_with_the_pickers()
{
	$got = short_link_designed_page_test_run(<<<'PHP'
$out = array();
foreach (array('product', 'product_group', 'page') as $type) {
	foreach (array(1, 2, 3, 4, 5, 6) as $page_id) {
		if (pg_short_link_form_page_problem($type, $page_id, 8) === '') $out[$type][] = $page_id;
	}
}
$out['kept'] = pg_short_link_form_page_problem('product', 1, 0, array('destination_type' => 'product', 'page_id' => '1'));
$out['browse'] = array_map(function ($page_id) { return pg_short_link_form_page_problem('product_group', $page_id, 9); }, array(3, 4, 5, 6));
$link = array('destination_type' => 'product_group', 'page_id' => '5', 'product_group_id' => '9');
$out['browse_kept'] = pg_short_link_form_page_problem('product_group', 5, '9', $link);
$out['browse_changed'] = pg_short_link_form_page_problem('product_group', 5, '9', array('product_group_id' => '8') + $link);
$out['new_type'] = pg_short_link_form_page_problem('product', 1, 0, array('destination_type' => 'page', 'page_id' => '1'));
echo json_encode($out);
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(3, 5, 6), $got['product'] ?? json_encode($got), 'a product opens on a product page');
	pg_assert_same(array(2, 3, 4, 5, 6), $got['product_group'], 'a group with options on a catalog or a product page');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), $got['page'], 'a page link takes any page');
	pg_assert_same('', $got['kept'], 'the page a link already has stays');
	pg_assert_same(array('', '', ''), array($got['browse'][0], $got['browse'][1], $got['browse'][3]), 'a group for browsing opens on a classic page and on a catalog');
	pg_assert_contains('only when its display type is Select', $got['browse'][2], 'a designed product page answers 404 for it');
	pg_assert_same('', $got['browse_kept'], 'a link that has both stays');
	pg_assert_contains('only when its display type is Select', $got['browse_changed'], 'the link\'s page is asked again for another group');
	pg_assert_contains('This page does not show a product.', $got['new_type'], 'but not when the link becomes a product link');
}

function test_short_link_note_when_no_page_fits()
{
	$got = short_link_designed_page_test_run(<<<'PHP'
$user = array('id' => 1, 'role' => 2);
$with = pg_short_link_form_page_note('page_catalog_detail', $user);
$GLOBALS['has_page'] = false;
echo json_encode(array($with, pg_short_link_form_page_note('page_catalog_detail', $user), pg_short_link_form_page_note('page_catalog', $user), $GLOBALS['last_sql']));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same('', $got[0] ?? json_encode($got), 'nothing is said while a page fits');
	pg_assert_contains('Publish a page with the Catalog Detail widget', $got[1]);
	pg_assert_contains('Publish a page with the Catalog widget', $got[2]);
	pg_assert_contains("(folder.folder_archived = '0')", $got[3], 'an archived page cannot be chosen, so it does not count');
}

function test_short_link_quick_edit_lists_hold_the_designed_pages()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list_edit.php');

	$pages = array('3' => 'detail', '1' => 'home', '4' => 'magaza', '2' => 'shop', '5' => 'urun-detay');
	$lists = pg_short_link_quick_page_lists($pages, array('', '2', 4, 6), array('', '3', 5, 6));

	pg_assert_same(array(3 => 'detail', 4 => 'magaza', 2 => 'shop', 5 => 'urun-detay'), $lists['group_pages'], 'in the order of the page list');
	pg_assert_same(array(3 => 'detail', 5 => 'urun-detay'), $lists['product_pages']);
	pg_assert_same(array(2 => 'catalog', 4 => 'catalog', 3 => 'catalog detail', 5 => 'catalog detail'), $lists['page_types'], 'a page the user may not choose (6) is in none');
}
