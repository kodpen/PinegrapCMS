<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a page keeps outside its own row and its copy takes along
 * (includes/fn/page_copy_parts.php): the name of a copied form, the lists of
 * each page type, that both Duplicate Page and the copy of a design with its
 * pages use it, and the files and the form a live page gets from the draft
 * whose layout visitors see under its address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');

function page_copy_parts_test_taken($names)
{
	return function ($name) use ($names) {
		return in_array($name, $names, true);
	};
}

function test_page_copy_form_name_goes_on_with_the_number()
{
	pg_assert_same('İletişim[1]', pg_page_copy_form_name('İletişim', page_copy_parts_test_taken(array('İletişim'))), 'first copy');
	pg_assert_same('İletişim[3]', pg_page_copy_form_name('İletişim', page_copy_parts_test_taken(array('İletişim[1]', 'İletişim[2]'))), 'taken numbers are passed');
	pg_assert_same('İletişim[2]', pg_page_copy_form_name('İletişim[1]', page_copy_parts_test_taken(array('İletişim[1]'))), 'the copy of a copy');
}

// A stylesheet limited to the home page loads on its copy too; one of every
// page, or limited to another page, is left alone.
function test_page_copy_file_pages_names_the_copy_beside_the_original()
{
	$json = json_encode(array(
		array('name' => 'site.css', 'content' => 'ş/x'),
		array('name' => 'home.css', 'pages' => array('12')),
		array('name' => 'shop.css', 'pages' => array('13')),
		array('name' => 'all.css', 'pages' => array()),
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$after = json_decode(pg_page_copy_file_pages($json, 12, 31), true);

	pg_assert_same(array('12', '31'), $after[1]['pages'], 'the copy is named');
	pg_assert_same(array('13'), $after[2]['pages'], 'another page\'s file');
	pg_assert_false(isset($after[0]['pages']), 'a file of every page');
	pg_assert_same(array(), $after[3]['pages'], 'an empty list means every page');
	pg_assert_same('ş/x', $after[0]['content'], 'the content is kept');
	pg_assert_same($json, pg_page_copy_file_pages($json, 99, 31), 'nothing to change gives the same text');
	pg_assert_same('body{}', pg_page_copy_file_pages('body{}', 12, 31), 'plain CSS is no list');

	$once = pg_page_copy_file_pages($json, 12, 31);
	pg_assert_same($once, pg_page_copy_file_pages($once, 12, 31), 'a second run changes nothing');
}

function _test_page_copy_field($name, $over = array())
{
	return $over + array('id' => 0, 'name' => $name, 'required' => 1, 'rules' => array());
}

// A form added in the draft: the live page has no field, so it gets them all.
function test_page_copy_form_fields_of_a_page_without_a_form()
{
	$drawn = array(_test_page_copy_field('email', array('id' => 900)), _test_page_copy_field('message'));

	foreach (array(false, true) as $beside) {
		$out = pg_page_copy_form_fields($drawn, array(), $beside);
		pg_assert_same(array('email', 'message'), array_column($out, 'name'));
		pg_assert_same(array(0, 0), array_column($out, 'id'), 'the draft\'s row ids are not the page\'s');
		pg_assert_same(array(1, 1), array_column($out, 'required'), 'required as drawn');
	}

	pg_assert_same(array(), pg_page_copy_form_fields(array(), array(_test_page_copy_field('email', array('id' => 5))), false), 'a design without a form writes nothing');
}

// A page the draft was written onto: a field it draws no more keeps its
// answers and stops refusing the new form's messages.
function test_page_copy_form_fields_of_a_replaced_form()
{
	$own = array(
		_test_page_copy_field('E-mail', array('id' => 5)),
		_test_page_copy_field('company', array('id' => 6, 'rules' => array('required_when' => 1))),
	);
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('e-mail', array('required' => 0)), _test_page_copy_field('topic')), $own, false);

	pg_assert_same(array(5, 0, 6), array_column($out, 'id'), 'the same name keeps its row, no row is left out');
	pg_assert_same(array(0, 1, 0), array_column($out, 'required'), 'as drawn; the undrawn one is not required');
	pg_assert_same(array(), $out[2]['rules'], 'nor by a rule');

	pg_assert_same(array(), pg_page_copy_form_fields(array(_test_page_copy_field('e-mail')), array($own[0]), false), 'the same form is not written again');

	// Taken back: the own form draws its field again, and asks for it again.
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('company')), array(_test_page_copy_field('company', array('id' => 6, 'required' => 0))), false);
	pg_assert_same(array(1), array_column($out, 'required'), 'required again');
}

// While an experiment shows both designs the page's own form stays as it is.
function test_page_copy_form_fields_beside_the_page_own_form()
{
	$own = array(_test_page_copy_field('email', array('id' => 5, 'rules' => array('x' => 1))), _test_page_copy_field('company', array('id' => 6)));
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('email', array('required' => 0)), _test_page_copy_field('topic')), $own, true);

	pg_assert_same(array(5, 0, 6), array_column($out, 'id'));
	pg_assert_same(array(1, 0, 1), array_column($out, 'required'), 'own fields as stored, the new one not required');
	pg_assert_same(array('x' => 1), $out[0]['rules'], 'own rules kept');
}

// "Include in translation" of a field new on the live page: the draft's row
// has the person's last word, the control only the first one.
function test_page_copy_form_new_field_takes_the_switch_of_the_draft_row()
{
	$fields = array(
		_test_page_copy_field('Icon ', array('translate' => true)),
		_test_page_copy_field('note', array('translate' => false)),
		_test_page_copy_field('unsaved', array('translate' => false)),
		_test_page_copy_field('email', array('id' => 5, 'translate' => true)),
	);
	$rows = array(
		_test_page_copy_field('icon', array('id' => 900, 'translate' => false)),
		_test_page_copy_field('note', array('id' => 901, 'translate' => true)),
		_test_page_copy_field('email', array('id' => 902, 'translate' => false)),
	);
	$out = pg_page_copy_form_switches($fields, $rows);

	pg_assert_same(array(false, true, false, true), array_column($out, 'translate'), 'the row\'s, the row\'s, the control\'s, the live field\'s own');
	pg_assert_same(array(0, 0, 0, 5), array_column($out, 'id'), 'nothing else is taken');
	pg_assert_same($fields, pg_page_copy_form_switches($fields, array()), 'a draft with no rows');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');
	$taken = strpos($source, '$fields = pg_page_copy_form_switches($fields, pg_cf_load_page_fields($draft));');
	pg_assert_true(($taken !== false) && ($taken < strpos($source, 'pg_cf_sync_page_form($live, $fields')), 'taken before the live form is written');
}

// A draft goes live over a page that has the field: closing the switch is
// carried, opening it is not and is said, whoever publishes.
function test_page_copy_form_carries_a_closed_switch_and_never_an_opened_one()
{
	$raw = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_draft_switch_run.php') . ' 2>&1');
	$out = json_decode($raw, true);
	pg_assert_true(is_array($out), 'the helper answers: ' . $raw);
	if (!is_array($out)) {
		return;
	}

	foreach (array('bundle' => 3, 'nobody' => 0, 'experiment' => 0, 'known' => 3) as $road => $user) {
		$rows = $out[$road]['rows'];
		pg_assert_same(array(0, $user), $rows['closed'], $road . ': closed in the draft');
		pg_assert_same(array(0, 0), $rows['opened'], $road . ': an opened one stays closed');
		pg_assert_same(array(1, 0), $rows['same'], $road . ': untouched');
		pg_assert_same(1, count($out[$road]['log']), $road . ': one line, for the field not opened');
		pg_assert_contains('Opened', $out[$road]['log'][0] ?? '', $road . ': by its name');
		pg_assert_contains('contact', $out[$road]['log'][0] ?? '', $road . ': and its page');
		pg_assert_same(1, $out[$road]['asked'], $road . ': the texts of the closed field are looked for');

		if ($road !== 'known') {
			pg_assert_same(0, $rows['fresh'][0], $road . ': a new field starts as the draft\'s row, closed');
			pg_assert_same(1, $rows['late'][0], $road . ': or open');
			pg_assert_same(array(0, 1, 1, 0, 1), $out[$road]['draft'], $road . ': the draft is left as it is');
		}
	}

	foreach (array('nothing', 'type', 'taken_back') as $road) {
		pg_assert_same(array(), $out[$road]['log'], $road . ': nothing to say');
		pg_assert_same(0, $out[$road]['asked'], $road . ': nothing closed');
	}

	// Staff-only fields: one closed by hand is carried, the default closes
	// nothing opened by hand on the live page, and nothing is opened.
	foreach (array('staff', 'staff_draft_collection') as $road) {
		pg_assert_same(array('shut' => 0, 'opened' => 1, 'plain' => 1, 'own' => 2, 'new' => 1, 'new_open' => 2),
			array_combine(array_keys($out[$road]['rows']), array_column($out[$road]['rows'], 0)), $road);
		pg_assert_same(1, count($out[$road]['log']), $road . ': the field opened in the draft is named');
		pg_assert_contains('Opened', $out[$road]['log'][0] ?? '', $road);
	}

	pg_assert_same(0, $out['staff_live_collection']['rows']['shut'][0], 'a collection: closed by hand is carried');
	pg_assert_same(array(), $out['staff_live_collection']['log'], 'a collection: every other one is on there');

	pg_assert_same(array(0, 0), $out['type']['rows']['opened']);
	pg_assert_same(array(1, 0), $out['taken_back']['rows']['closed']);
}

// Every path that shows a draft's layout under a live page's address.
function test_page_copy_onto_live_is_called_where_a_draft_goes_live()
{
	foreach (array(
		array('/includes/fn/page_bundles.php', 'pg_page_copy_onto_live($draft_id, $live_id, (int) $user[\'id\'])'),
		array('/includes/fn/page_bundles.php', 'pg_page_copy_form_onto($live_id, $live_id, (int) $user[\'id\'])'),
		array('/includes/fn/experiments_sheet.php', 'pg_page_copy_onto_live((int) $variant[\'draft_page_id\'], (int) $live[\'page_id\']'),
		array('/includes/fn/experiments_sheet.php', 'pg_page_copy_form_onto((int) $draft, (int) $experiment[\'page_id\'], (int) $experiment[\'created_user_id\'], true)'),
		array('/duplicate_page_f.php', 'pg_page_copy_design_files($page_id, $new_page[\'id\'])'),
	) as $place) {
		pg_assert_contains($place[1], (string) file_get_contents(PG_FUNCTIONS_DIR . $place[0]), $place[0]);
	}
}

// The column holds 100 characters: a name cut after its number would be the
// original's own name.
function test_page_copy_form_name_fits_the_column()
{
	$long = str_repeat('ş', 100);
	$name = pg_page_copy_form_name($long, page_copy_parts_test_taken(array($long)));

	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'length');
	pg_assert_same(str_repeat('ş', 97) . '[1]', $name, 'the number is kept');
}

function test_page_copy_lists_of_each_page_type()
{
	pg_assert_same(array('form_list_view_filters', 'form_list_view_browse_fields'), array_keys(pg_page_copy_list_tables('form list view')));
	pg_assert_same(array('form_view_directories_form_list_views_xref' => 'form_view_directory_page_id'), pg_page_copy_list_tables('form view directory'));
	pg_assert_same(array('calendar_views_calendars_xref' => 'page_id'), pg_page_copy_list_tables('calendar view'));
	pg_assert_same(array('calendar_event_views_calendars_xref' => 'page_id'), pg_page_copy_list_tables('calendar event view'));
	pg_assert_same(array(), pg_page_copy_list_tables('standard'));

	// Every table and column exists in a new site.
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (array('form list view', 'form view directory', 'calendar view', 'calendar event view') as $type) {
		foreach (pg_page_copy_list_tables($type) as $table => $column) {
			pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \([^;]*`' . $column . '`/', $baseline), $table . '.' . $column);
		}
	}
}

// A copied design's page had no form row of its own, so what was sent from
// it found no form; its page type settings and region texts were lost too.
function test_page_copy_parts_go_with_a_page_and_with_a_design()
{
	foreach (array('duplicate_page_f.php', 'duplicate_style.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array('pg_page_copy_designed_form(', 'pg_page_copy_region_texts(', 'pg_page_copy_type_settings(', 'update_tag_cloud_keywords_for_page(') as $call) {
			pg_assert_contains($call, $source, $file);
		}

		pg_assert_true(strpos($source, 'pg_page_copy_designed_form(') < strpos($source, 'pg_page_copy_type_settings('), $file . ': a designed form writes its fields first');
	}
}

// Pages copied together (a folder, a paste, a design) lead to one another,
// not to the originals: a copied form's confirmation page and the list of its
// records are the copies.
function test_page_copy_links_follow_the_pages_copied_together()
{
	$map = array(290 => 1084, 289 => 1083);
	$row = array('page_id' => '1083', 'custom_form_page_id' => '290', 'form_item_view_page_id' => '354');

	pg_assert_same(array('custom_form_page_id' => 1084), pg_page_copy_moved_links($row, array('custom_form_page_id', 'form_item_view_page_id', 'no_such_column'), $map), 'a page left behind is still named');
	pg_assert_same(array(), pg_page_copy_moved_links($row, array('custom_form_page_id'), array()), 'nothing copied beside it');
	pg_assert_same(array(), pg_page_copy_moved_links(array('custom_form_page_id' => '0'), array('custom_form_page_id'), array(0 => 5)), 'no page chosen');
}

function test_page_copy_links_know_the_settings_that_name_a_page_or_a_folder()
{
	$pages = pg_page_copy_link_columns('page');

	pg_assert_true(in_array('confirmation_page_id', $pages['custom_form_pages'], true), 'confirmation page');
	pg_assert_true(in_array('custom_form_page_id', $pages['form_list_view_pages'], true), 'a list\'s form');
	pg_assert_true(in_array('calendar_event_view_page_id', $pages['calendar_view_pages'], true), 'a calendar\'s event page');
	pg_assert_false(in_array('page_id', $pages['custom_form_pages'], true), 'the row\'s own page is no link');

	$folders = pg_page_copy_link_columns('folder');

	pg_assert_same(array('private_folder_id'), $folders['custom_form_pages'], 'the folder a form opens');
	pg_assert_same(array('upload_folder_id'), $folders['form_fields'], 'the folder an answer\'s file goes to');

	$fields = pg_page_copy_link_columns('field');

	pg_assert_true(in_array('order_by_1_form_field_id', $fields['form_list_view_pages'], true), 'a list\'s order');
	pg_assert_same(array('form_field_id'), $fields['form_list_view_filters'], 'a list\'s filter');
}

// A visual design page keeps a link by page id in its tree and, drawn, in
// data-pg-page-link. An empty object stays one, or the editor reads a list.
function test_page_copy_links_in_a_designed_page()
{
	$map = array(12 => 40, 1 => 7);
	$tree = '{"props":{"_attrs":[],"empty":{},"text":"page_id 12","_bindParams":{"href":{"page_id":12,"params":[]}}},"children":[{"props":{"_bindParams":{"href":{"page_id":"1"}}}},{"props":{"_bindParams":{"href":{"page_id":13}}}}]}';

	pg_assert_same('{"props":{"_attrs":[],"empty":{},"text":"page_id 12","_bindParams":{"href":{"page_id":40,"params":[]}}},"children":[{"props":{"_bindParams":{"href":{"page_id":7}}}},{"props":{"_bindParams":{"href":{"page_id":13}}}}]}', pg_page_copy_tree_links($tree, $map));
	pg_assert_same('not json', pg_page_copy_tree_links('not json', $map), 'an unreadable tree stays');
	pg_assert_same('{"a": 1}', pg_page_copy_tree_links('{"a": 1}', $map), 'a tree with no such link is not written again');

	pg_assert_same('<a data-pg-page-link="40">12</a><a data-pg-page-link="121">', pg_page_copy_code_links('<a data-pg-page-link="12">12</a><a data-pg-page-link="121">', $map));
}

function test_page_copy_links_are_moved_by_every_copy_of_several_pages()
{
	foreach (array('duplicate_folder_f.php', 'includes/explorer/handle_files.php', 'duplicate_style.php') as $file) {
		pg_assert_contains('pg_page_copy_relink(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
