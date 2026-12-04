<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Pages window's "Content" tab read
 * (includes/fn/record_content.php): the groups and their order, the record
 * page of each form, the rights of the record's own screen, the search,
 * "N more" and the rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Readers without a database: three collections, two shown by a page of the design.
function pg_test_rec_content_io($records = null)
{
	$records = ($records !== null) ? $records : array(
		11 => array(
			array('id' => 5, 'title' => 'Spring <b>sale</b>', 'reference_code' => 'R5', 'address_name' => 'spring-sale', 'live' => true, 'stamp' => 300),
			array('id' => 4, 'title' => '', 'reference_code' => 'R4', 'address_name' => '', 'live' => false, 'stamp' => 200),
		),
		12 => array(),
	);
	$asked = array();

	return array(
		'forms' => function () {
			return array(
				array('form_page_id' => 11, 'form_name' => 'Blog', 'folder_id' => 1),
				array('form_page_id' => 12, 'form_name' => 'Ürünler', 'folder_id' => 2),
				array('form_page_id' => 13, 'form_name' => 'Events', 'folder_id' => 1),
				array('form_page_id' => 14, 'form_name' => 'Archive', 'folder_id' => 2),
			);
		},
		'pages' => function () {
			return array(
				array('page_id' => 7, 'widgets' => array(
					array('id' => 70, 'cfg' => array('regionType' => 'form_list_view', 'custom_form_page_id' => 13)),
					array('id' => 71, 'cfg' => array('regionType' => 'form_item_view', 'custom_form_page_id' => 11)),
				)),
				array('page_id' => 8, 'widgets' => array(
					array('id' => 80, 'cfg' => array('regionType' => 'form_item_view', 'form_page_id' => 12)),
					array('id' => 81, 'cfg' => array('regionType' => 'form_item_view', 'custom_form_page_id' => 11)),
				)),
			);
		},
		'folder_edit' => function ($folder) {
			return $folder === 1;
		},
		'blog' => function () {
			return 11;
		},
		'rows' => function ($group, $q, $offset, $limit) use ($records) {
			$all = isset($records[$group['form_page_id']]) ? $records[$group['form_page_id']] : array();
			if ($q !== '') {
				$all = array_values(array_filter($all, function ($r) use ($q) {
					return stripos($r['title'], $q) !== false || stripos($r['address_name'], $q) !== false;
				}));
			}
			return array('count' => count($all), 'rows' => array_slice($all, $offset, $limit), 'limit' => $limit);
		},
	);
}

// One group per collection with a record page in the design, in the forms' name order; the others are counted.
function test_record_content_groups_and_order()
{
	$read = pg_rec_content_read(array('role' => '1'), array(), pg_test_rec_content_io());

	pg_assert_same('ok', $read['status']);
	pg_assert_same(array('Blog', 'Ürünler'), array_column($read['groups'], 'name'), 'Ü sorts as U, after B');
	pg_assert_same(2, $read['without'], 'Events (a list only) and Archive have no record page');
	pg_assert_same(7, $read['groups'][0]['page_id'], 'the first page that shows one record');
	pg_assert_same(71, $read['groups'][0]['sid']);
	pg_assert_same(80, $read['groups'][1]['sid'], 'a widget naming its form by form_page_id');
	pg_assert_true($read['groups'][0]['blog'], 'the blog form');
	pg_assert_false($read['groups'][1]['blog']);
	pg_assert_same(2, $read['groups'][0]['count']);
	pg_assert_same(0, $read['groups'][1]['count'], 'an empty collection is still a group');
}

// Rows: the title without tags, the reference code where the title or address is empty, live and the change time.
function test_record_content_rows()
{
	$read = pg_rec_content_read(array('role' => '2'), array(), pg_test_rec_content_io());
	$rows = $read['groups'][0]['rows'];

	pg_assert_same(array('id' => 5, 'title' => 'Spring sale', 'address' => 'spring-sale', 'live' => true, 'changed' => 300), $rows[0]);
	pg_assert_same(array('id' => 4, 'title' => 'R4', 'address' => 'R4', 'live' => false, 'changed' => 200), $rows[1]);
}

// A form the person may not edit on its own screen is neither listed nor counted.
function test_record_content_rights()
{
	$user = pg_rec_content_read(array('role' => '3', 'manage_forms' => '1'), array(), pg_test_rec_content_io());
	pg_assert_same(array('Blog'), array_column($user['groups'], 'name'), 'only the forms in a folder the user may edit');
	pg_assert_same(1, $user['without'], 'Events, in that folder; not Archive');

	$no_right = pg_rec_content_read(array('role' => '3', 'manage_forms' => '0'), array(), pg_test_rec_content_io());
	pg_assert_same(array(), $no_right['groups'], 'a user without Manage Forms');
	pg_assert_same(0, $no_right['without']);

	$manager = pg_rec_content_read(array('role' => '2'), array(), pg_test_rec_content_io());
	pg_assert_same(2, count($manager['groups']), 'a manager edits every folder');
}

// The first 8 rows, then "N more"; one group read from an offset takes a page of rows.
function test_record_content_more()
{
	$many = array();
	for ($i = 20; $i >= 1; $i--) {
		$many[] = array('id' => $i, 'title' => 'Post ' . $i, 'reference_code' => 'R' . $i, 'address_name' => 'post-' . $i, 'live' => true, 'stamp' => $i);
	}
	$io = pg_test_rec_content_io(array(11 => $many, 12 => array()));

	$first = pg_rec_content_read(array('role' => '0'), array(), $io);
	pg_assert_same(PG_REC_CONTENT_FIRST, count($first['groups'][0]['rows']));
	pg_assert_same(12, $first['groups'][0]['more']);
	pg_assert_same(20, $first['groups'][0]['rows'][0]['id'], 'latest change first, as the reader orders');

	$rest = pg_rec_content_read(array('role' => '0'), array('form' => '11', 'offset' => '8'), $io);
	pg_assert_same(array(11), array_column($rest['groups'], 'form_page_id'), 'only the group asked for');
	pg_assert_same(12, count($rest['groups'][0]['rows']));
	pg_assert_same(12, $rest['groups'][0]['rows'][0]['id']);
	pg_assert_same(0, $rest['groups'][0]['more']);

	$other = pg_rec_content_read(array('role' => '3', 'manage_forms' => '1'), array('form' => 12), $io);
	pg_assert_same(array(), $other['groups'], 'a group the person may not edit is not read');
}

// A search keeps the groups with a match, each listing up to a page of rows.
function test_record_content_search()
{
	$read = pg_rec_content_read(array('role' => '1'), array('q' => "  spring \n "), pg_test_rec_content_io());
	pg_assert_same('spring', $read['q']);
	pg_assert_same(array('Blog'), array_column($read['groups'], 'name'), 'a group without a match is left out');
	pg_assert_same(1, $read['groups'][0]['count']);
	pg_assert_same(0, $read['groups'][0]['more']);

	$none = pg_rec_content_read(array('role' => '1'), array('q' => 'nothing'), pg_test_rec_content_io());
	pg_assert_same(array(), $none['groups']);
	pg_assert_same(2, $none['without'], 'the line under the groups stays');

	pg_assert_same('', pg_rec_content_query(array('x')));
	pg_assert_same(PG_REC_CONTENT_QUERY_MAX, mb_strlen(pg_rec_content_query(str_repeat('ş', 300)), 'UTF-8'));
	pg_assert_same('', pg_rec_content_like(''));
	pg_assert_same('%50\\% off\\_now\\\\%', pg_rec_content_like('50% off_now\\'), 'LIKE wildcards are taken as themselves');
	pg_assert_same('urunler istanbul', pg_rec_content_fold('Ürünler İSTANBUL'));
}

// The endpoint is open to the content roles, the module is loaded, and the read is in includes/fn.
function test_record_content_endpoint()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "\$content_ok[] = 'content_records';") !== false, 'content roles reach the read');
	pg_assert_true(strpos($panel, "case 'content_records':") !== false);
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), "/includes/fn/record_content.php'") !== false);
}
