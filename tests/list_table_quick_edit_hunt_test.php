<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Quick edit of the list table driver's lists: the other cells an answer
 * draws again carry the value their field opens with, a field the person
 * is typing in keeps the typing, and the Pages list draws again every
 * cell an edit can change (includes/fn/list_table_edit.php,
 * assets/js/pg_list_table_edit.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(__DIR__ . '/list_table_js_test.php');

/**
 * A page type change turns the site map off; the Site Map cell was drawn
 * empty but kept data-pg-edit-value "1", so its field opened on "Yes" and
 * a later "Yes" counted as no change and was never saved.
 */
function test_list_table_edit_answer_gives_the_other_cells_their_stored_value()
{
	$row = array('id' => '7', 'class' => '', 'cells' => array(
		'page_type' => array('html' => 'Folder View', 'class' => 'align-middle', 'attrs' => array('data-pg-edit' => 'page_type', 'data-pg-edit-id' => '7', 'data-pg-edit-value' => 'folder view')),
		'sitemap' => array('html' => '', 'class' => 'align-middle', 'attrs' => array('data-pg-edit' => 'sitemap', 'data-pg-edit-id' => '7', 'data-pg-edit-value' => '0')),
		'owner' => array('html' => 'Ann', 'class' => '', 'attrs' => array('data-pg-edit' => 'owner', 'data-pg-edit-id' => '7', 'data-pg-edit-value' => '4', 'data-pg-edit-text' => 'Ann')),
		'last_modified' => array('html' => 'now', 'class' => ''),
	));

	$answer = pg_list_table_edit_answer($row, 'page_type', array('sitemap', 'owner', 'last_modified'));

	pg_assert_same(array('html' => '', 'class' => 'align-middle', 'value' => '0'), $answer['cells']['sitemap'], 'the switch opens on what was stored');
	pg_assert_same('Ann', $answer['cells']['owner']['text'], 'a searching field gets its choice\'s name too');
	pg_assert_same(array('html' => 'now', 'class' => ''), $answer['cells']['last_modified'], 'a cell without a field gets no value');
	pg_assert_true(!isset($answer['value']), 'the edited cell\'s value stays the caller\'s');
}

/**
 * A folder move changes what a page that inherits its style shows in the
 * Style cell ("Default: <the folder's style>"); the answer left the cell
 * as it was until the list was loaded again.
 */
function test_page_quick_answer_draws_every_cell_an_edit_changes()
{
	$columns = pg_page_quick_redrawn_columns();

	foreach (array('name', 'seo', 'style', 'sitemap', 'form_name', 'form_enabled', 'actions', 'last_modified') as $key) {
		pg_assert_true(in_array($key, $columns, true), 'the answer draws ' . $key . ' again');
	}
}

/**
 * Leaving one field of a row for another saves the first; its answer drew
 * the row's other cells again and put their stored value into the field
 * the person had begun typing in.
 */
function test_list_table_quick_edit_answer_keeps_typing_in_another_field()
{
	$result = list_table_js_test_node(<<<'JS'
function fakeCell(key, value, control, type) {
  var attrs = { 'data-pg-col': key, 'data-pg-edit': key, 'data-pg-edit-id': '7', 'data-pg-edit-value': value };
  return {
    attrs: attrs,
    getAttribute: function (n) { return attrs.hasOwnProperty(n) ? attrs[n] : null; },
    setAttribute: function (n, v) { attrs[n] = String(v); },
    hasAttribute: function (n) { return attrs.hasOwnProperty(n); },
    classList: { contains: function () { return false; }, toggle: function () {} },
    pgQuick: { control: control, def: { type: type }, note: {} }
  };
}
var typing = fakeCell('form_name', 'Old', { tagName: 'INPUT', value: 'New na' }, 'text');
var idle = fakeCell('sitemap', '1', { tagName: 'INPUT', value: '1' }, 'select');
var row = { querySelector: function (sel) { return (sel.indexOf('form_name') !== -1) ? typing : ((sel.indexOf('sitemap') !== -1) ? idle : null); } };
var d = Object.create(T.Driver.prototype);
d.model = [];
d.paintRow(row, { form_name: { html: 'Old', value: 'Old' }, sitemap: { html: '', value: '0' } }, null);
console.log(JSON.stringify({
  typed: typing.pgQuick.control.value, typedStored: typing.attrs['data-pg-edit-value'],
  idle: idle.pgQuick.control.value, idleStored: idle.attrs['data-pg-edit-value']
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('New na', $result['typed'], 'the typing stays in its field');
	pg_assert_same('Old', $result['typedStored'], 'and is saved against the stored value when it is left');
	pg_assert_same('0', $result['idle'], 'an untouched field shows the new stored value');
	pg_assert_same('0', $result['idleStored']);
}

/**
 * A page moved out of the view (an archived folder's page moved to a live
 * one) keeps its row with the stored value; the Folder cell printed the
 * picker's label with its indentation, non-breaking spaces trim() keeps.
 */
function test_page_quick_out_of_view_cell_is_the_stored_value()
{
	$columns = array(
		'folder' => array('type' => 'select', 'options' => array(3 => "\u{00A0}\u{00A0}\u{00A0}\u{00A0}Products & more")),
		'sitemap' => array('type' => 'select', 'options' => array('1' => 'Yes', '0' => 'No')),
		'name' => array('type' => 'text'),
	);

	pg_assert_same('Products &amp; more', pg_page_quick_out_of_view_html('folder', '3', $columns), 'the folder\'s name, without the picker\'s indentation');
	pg_assert_same(pg_page_list_check_html(), pg_page_quick_out_of_view_html('sitemap', '1', $columns), 'a switch that is on is its mark');
	pg_assert_same('', pg_page_quick_out_of_view_html('sitemap', '0', $columns));
	pg_assert_same('a&lt;b', pg_page_quick_out_of_view_html('name', 'a<b', $columns));
}

/**
 * A form widget standing on several pages gives them one form name; the
 * list refused that name on one of them as "already in use", where Edit
 * Page takes it (pg_page_type_custom_form_errors(), #15050).
 */
function test_page_quick_form_name_shared_by_the_widget_is_free()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');

	pg_assert_same(false, pg_page_quick_form_name_taken(array(12, 13), array(7, 12, 13)), 'the widget\'s own pages share it');
	pg_assert_same(true, pg_page_quick_form_name_taken(array(12, 40), array(7, 12, 13)), 'another form holding it refuses it');
	pg_assert_same(true, pg_page_quick_form_name_taken(array(40), array()), 'no widget: any other holder refuses it');
	pg_assert_same(false, pg_page_quick_form_name_taken(array(), array()));
}
