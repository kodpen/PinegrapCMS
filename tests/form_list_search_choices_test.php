<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the names the designer's "Searchable fields" offers for a form
 * data list beside the form's fields, of what one switch writes, and of the
 * record columns a visitor's search reads. The script's part is cut out of
 * assets/js/style_designer.src.js and run under Node; on a machine without
 * Node that test is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/designer_blocks_test.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php';

// The choices are what the search reads, each with a label; a field of the
// form with the name of a column stands for it, so the name is there once.
function test_form_list_search_choices_offer_what_is_searched()
{
	$names = function ($fields, $payment) {
		return array_column(pg_sw_list_search_choices($fields, $payment), 'name');
	};

	$all = $names(array('first_name', 'status'), true);
	pg_assert_same(array('reference_code', 'submitted_form_id', 'submitter_name', 'submitter', 'order_number'), $all);
	pg_assert_same($all, pg_sw_list_search_columns($all, array(), true), 'every choice is searched');
	pg_assert_same(false, in_array('order_number', $names(array(), false), true), 'no order number without the fee columns');
	pg_assert_same(false, in_array('order_number', $names(array(' Order_Number '), true), true), 'the form\'s own field stands for it');

	foreach (pg_sw_list_search_choices(array(), true) as $choice) {
		pg_assert_true($choice['label'] !== '' && $choice['label'] !== $choice['name'], $choice['name'] . ' has a label');
	}
}

// A visitor's search reads a column only where the list itself shows it,
// whoever may edit the records reads all of them.
function test_form_list_search_reads_what_the_list_shows()
{
	$all = array('reference_code', 'submitted_form_id', 'submitter_name', 'submitter', 'order_number');
	$reads = function ($shown, $code_linked = false, $edits = false) use ($all) {
		return pg_sw_list_search_reads($all, array(), array_fill_keys($shown, true), $code_linked, $edits)['columns'];
	};

	pg_assert_same(array(), $reads(array('title')));
	foreach ($all as $column) {
		pg_assert_same(array($column), $reads(array('title', $column)), 'shown: ' . $column);
	}
	pg_assert_same(array('reference_code'), $reads(array('form_item_view'), true), 'a link that carries the code shows it');
	pg_assert_same(array('reference_code'), $reads(array('__detail_url'), true));
	pg_assert_same(array(), $reads(array('form_item_view'), false), 'a readable address does not');
	pg_assert_same(array(), $reads(array('title'), true), 'no link, no code');
	pg_assert_same($all, $reads(array(), false, true), 'whoever may edit the records');
}

// A field for office use only is searched for those who may edit the
// records; any other field stays searched, shown or not.
function test_form_list_search_reads_office_fields_for_editors()
{
	$fields = array(array('id' => '7', 'office_use_only' => '0'), array('id' => '8', 'office_use_only' => '1'));
	pg_assert_same(array(7), pg_sw_list_search_reads(array(), $fields, array(), false, false)['field_ids']);
	pg_assert_same(array(7), pg_sw_list_search_reads(array(), $fields, array('internal_note' => true), false, false)['field_ids'], 'shown or not');
	pg_assert_same(array(7, 8), pg_sw_list_search_reads(array(), $fields, array(), false, true)['field_ids']);
}

// What the rows show: not a part a condition may leave out, nor the values
// of a link that opens no page.
function test_form_list_search_row_tokens()
{
	$tokens = function ($template, $links = array()) {
		return array_keys(pg_sw_list_search_row_tokens($template, $links));
	};
	pg_assert_same(array('title', 'submitter'), $tokens('<p>^^title^^</p>^^submitter^^'));
	pg_assert_same(array('title'), $tokens('^^title^^<!--pg-if:ab:3:is:eA-->^^submitter^^<!--pg-if:ab:4:is:eA-->^^x^^<!--/pg-if:ab:4--> ^^y^^<!--/pg-if:ab:3-->'));
	pg_assert_same(array('title'), $tokens('^^title^^<!--pg-vis:has_filter_value:5-->^^submitter^^<!--/pg-vis:5-->'));
	pg_assert_same(array('submitter'), $tokens('<!--pg-vis:has_records:5-->^^submitter^^<!--/pg-vis:5-->'), 'a row stands only where there are records');

	$link = array('base' => '/members', 'params' => array(array('name' => 'who', 'token' => 'submitter')));
	pg_assert_same(array('__page_link_0', 'submitter'), $tokens('^^__page_link_0^^', array('__page_link_0' => $link)));
	pg_assert_same(array('__page_link_0'), $tokens('^^__page_link_0^^', array('__page_link_0' => array('base' => '') + $link)));
	pg_assert_same(array('title'), $tokens('^^title^^', array('__page_link_0' => $link)), 'a link that is not drawn');
}

function test_form_list_search_choices_wiring()
{
	$widgets = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$read = strpos($widgets, '$search_columns = pg_sw_list_search_columns(');
	$kept = strpos($widgets, 'pg_sw_list_search_visitor_reads(');
	$used = strpos($widgets, 'pg_sw_list_search_record_sql($search_columns');
	pg_assert_true($read !== false && $kept > $read && $used > $kept, 'the renderer asks what this visitor may search before it searches');
	$search = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');
	pg_assert_contains('return $viewer[\'signed_in\'] && !$viewer[\'preview\'] && pg_sw_can_edit_submitted_forms($custom_form_page_id);', $search, 'the search asks who may edit the records, as the classic list does');
	pg_assert_same(0, substr_count($search, 'pg_sw_list_viewer_edits('));

	$answer = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_contains("'search_columns' => pg_sw_list_search_choices(", $answer);

	// The script holds no list of its own and rebuilds nothing from the screen.
	$row = _test_blocks_slice('// Searchable-fields list', 'var _searchFieldsHtml');
	pg_assert_true($row !== '', 'the searchable fields are found');
	foreach (array('reference_code', 'submitted_form_id', 'submitter', 'order_number') as $name) {
		pg_assert_same(false, strpos($row, "'" . $name . "'"), 'not typed in the script: ' . $name);
	}
	$change = _test_blocks_slice('// ── search_fields (one pill', '// ── empty_message');
	pg_assert_contains('cfg.search_fields = _swSearchNamesSwitched(cfg.search_fields, token, on)', $change);

	$toggle = _test_blocks_slice('// ── search_enabled (toggle)', '// ── detail_page_id');
	pg_assert_same(false, strpos($toggle, 'cfg.search_fields'), 'turning the search off keeps the names');
}

// One switch changes one name; the rest stays, known to the screen or not.
function test_form_list_search_switch_changes_one_name()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$source = _test_blocks_slice('    // ── Searchable names of a list', '    // ── end of searchable names');
	pg_assert_true($source !== '', 'the designer has the searchable names');
	if ($code !== 0 || $source === '') {
		return;
	}

	$js = $source
		. 'var had = ["first_name", "reference_code", "not_on_screen"];'
		. 'console.log(JSON.stringify({'
		. ' on: _swSearchNamesSwitched(had, "status", true),'
		. ' off: _swSearchNamesSwitched(had, "first_name", false),'
		. ' again: _swSearchNamesSwitched(had, "first_name", true),'
		. ' written: _swSearchNamesSwitched([" Reference_Code ", "x"], "reference_code", false),'
		. ' none: _swSearchNamesSwitched(undefined, "status", true),'
		. ' untouched: had,'
		. ' has: [_swSearchNameOn(had, "reference_code"), _swSearchNameOn([" reference_code"], "reference_code"), _swSearchNameOn(had, "status"), _swSearchNameOn(null, "status")]'
		. '}));';
	$file = tempnam(sys_get_temp_dir(), 'pgsrchnm');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_same(array('first_name', 'reference_code', 'not_on_screen', 'status'), $answer['on']);
	pg_assert_same(array('reference_code', 'not_on_screen'), $answer['off']);
	pg_assert_same(array('first_name', 'reference_code', 'not_on_screen'), $answer['again'], 'a name stands once');
	pg_assert_same(array('x'), $answer['written']);
	pg_assert_same(array('status'), $answer['none']);
	pg_assert_same(array('first_name', 'reference_code', 'not_on_screen'), $answer['untouched']);
	pg_assert_same(array(true, true, false, false), $answer['has']);
}
