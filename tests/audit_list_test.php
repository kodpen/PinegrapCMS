<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the audit trail list (includes/fn/audit_list.php): links that
 * narrow the list, the sort with its tie level, the search box's condition,
 * a line's row and its changes table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $audit_list_test_name => $audit_list_test_value) {
	if (!defined($audit_list_test_name)) {
		define($audit_list_test_name, $audit_list_test_value);
	}
}

// A link keeps the other filters, changes one and drops an emptied one.
function test_audit_list_link()
{
	pg_assert_same('view_audit_log.php', pg_audit_list_link(array()));
	pg_assert_same('view_audit_log.php?type=page&id=5&action=update', pg_audit_list_link(array('type' => 'page', 'id' => 5), array('action' => 'update')));
	pg_assert_same('view_audit_log.php?type=page', pg_audit_list_link(array('type' => 'page', 'id' => 5, 'request' => 'r1'), array('id' => 0, 'request' => '')));
}

function test_audit_list_sort()
{
	// No kept sort; $_SESSION may not exist yet when this test runs first.
	$_SESSION['software']['list_state']['view_audit_log'] = array();
	pg_assert_same('created_at desc, id desc', pg_audit_list_sort()['order_by'], 'newest first by default');

	$_SESSION['software']['list_state']['view_audit_log'] = array('sort' => 'who', 'order' => 'asc');
	pg_assert_same('username asc, id asc', pg_audit_list_sort()['order_by'], 'ties keep the written order in the first level\'s direction');

	$_SESSION['software']['list_state']['view_audit_log'] = array('sort' => 'before_json', 'order' => 'asc');
	pg_assert_same('created_at desc, id desc', pg_audit_list_sort()['order_by'], 'a column the list does not sort by falls back to the default');

	unset($_SESSION['software']['list_state']['view_audit_log']);
}

// Each word is found in a text column, a shown label or the record's number.
function test_audit_list_search()
{
	pg_assert_same(array('sql' => '', 'params' => array()), pg_audit_list_search(array()), 'no word');

	$search = pg_audit_list_search(array('50%'), array());
	pg_assert_same('(username LIKE ? OR label LIKE ? OR ip LIKE ? OR request_id LIKE ? OR action LIKE ? OR entity_type LIKE ?)', $search['sql'], 'a word that is not a number, nor in a label');
	pg_assert_same('%50\\%%', $search['params'][0], 'wildcards are literal');

	$search = pg_audit_list_search(array('#12'), array());
	pg_assert_contains('CAST(entity_id AS CHAR) LIKE ?', $search['sql'], 'the record number');
	pg_assert_same('%12%', end($search['params']), 'without its #');

	$search = pg_audit_list_search(array(lang('Deleted')), array());
	pg_assert_contains('action IN (?)', $search['sql'], 'an action by its shown name');
	pg_assert_same('delete', end($search['params']));
}

// A settings line shows its category's name and stores its key: the
// search box finds it by either.
function test_audit_list_search_settings_by_shown_name()
{
	$names = array('general' => 'Genel', 'commerce' => 'E-Ticaret', 'maintenance' => 'Güncellemeler ve Bakım');

	$search = pg_audit_list_search(array('genel'), $names);
	pg_assert_contains("(CASE WHEN entity_type = 'settings' THEN label END) IN (?)", $search['sql'], 'a category by its shown name');
	pg_assert_same('general', end($search['params']));

	$search = pg_audit_list_search(array('E-TICARET'), $names);
	pg_assert_same('commerce', end($search['params']), 'in any case');

	$search = pg_audit_list_search(array('general'), $names);
	pg_assert_contains('label LIKE ?', $search['sql'], 'the stored key is still searched');
	pg_assert_true(strpos($search['sql'], 'CASE WHEN') === false, 'no category is named general');
}

function test_audit_list_row()
{
	$line = array(
		'id' => '9', 'created_at' => (string) mktime(10, 0, 0, 10, 1, 2026), 'request_id' => 'req1', 'source' => 'panel',
		'user_id' => '3', 'username' => 'ann<b>', 'ip' => '10.0.0.1', 'action' => 'update', 'entity_type' => 'page',
		'entity_id' => '5', 'label' => 'Home', 'before_json' => '{"page_name":"a","x":"1"}', 'after_json' => '{"page_name":"b"}',
	);

	$row = pg_audit_list_row($line, array('page' => array(5 => true)), array('source' => 'panel'));
	$html = pg_list_row_html($row);

	pg_assert_same(6, count($row['cells']), 'one cell per heading');
	pg_assert_contains('ann&lt;b&gt;', $html, 'the name is escaped');
	pg_assert_contains('href="view_audit_log.php?source=panel&amp;user=ann%3Cb%3E"', $html, 'the user narrows the list kept so far');
	pg_assert_contains('href="view_audit_log.php?source=panel&amp;type=page&amp;id=5"', $html, 'the record history');
	pg_assert_contains('href="view_audit_log.php?source=panel&amp;request=req1"', $html, 'every line of the request');
	pg_assert_contains('edit_page.php?id=5', $html, 'a live record opens');
	pg_assert_contains('data-pg-audit-line="9"', $html, 'the changes are read when opened');
	pg_assert_contains('2 fields', $html);
	pg_assert_false(strpos($html, 'page_name') !== false, 'the changed values are not in the row');

	$html = pg_list_row_html(pg_audit_list_row($line, array(), array()));
	pg_assert_false(strpos($html, 'edit_page.php') !== false, 'a deleted record has no Open link');

	$one = array('before_json' => '{"page_name":"a"}') + $line;
	pg_assert_contains('>1 field<', pg_list_row_html(pg_audit_list_row($one, array(), array())), 'one changed field is one field');

	$line['before_json'] = null;
	$line['after_json'] = null;
	pg_assert_false(strpos(pg_list_row_html(pg_audit_list_row($line, array(), array())), 'data-pg-audit-line') !== false, 'no fold without a change');
}

// "Export this view to Excel" writes the changed fields' names in the
// Changes column, not the count the fold shows.
function test_audit_list_row_changes_export_names_the_fields()
{
	$line = array(
		'id' => '9', 'created_at' => (string) mktime(10, 0, 0, 10, 1, 2026), 'request_id' => '', 'source' => 'panel',
		'user_id' => '3', 'username' => 'ann', 'ip' => '10.0.0.1', 'action' => 'update', 'entity_type' => 'page',
		'entity_id' => '5', 'label' => 'Home', 'before_json' => '{"page_name":"a","x":"1"}', 'after_json' => '{"page_name":"b"}',
	);

	$cell = pg_audit_list_row($line, array(), array())['cells']['changes'];
	pg_assert_same(array('type' => 'text', 'value' => 'page_name, x'), $cell['export'] ?? null, 'the file names the fields');

	$line['before_json'] = null;
	$line['after_json'] = null;
	pg_assert_same(array('type' => 'text', 'value' => ''), pg_audit_list_row($line, array(), array())['cells']['changes']['export'] ?? null, 'no change, an empty cell');
}

// The trail's own line for a view export: the format, the rows written,
// the filters and the search it was made with.
function test_audit_list_export_after()
{
	pg_assert_same(
		array('format' => 'xlsx', 'rows' => 12, 'source' => 'panel', 'user' => 'ann', 'search' => 'home'),
		pg_audit_list_export_after(array('source' => 'panel', 'user' => 'ann'), ' home ', '12')
	);
	pg_assert_same(array('format' => 'xlsx', 'rows' => 0), pg_audit_list_export_after(array(), '', 0), 'no filter, no search');
	pg_assert_same(250, mb_strlen(pg_audit_list_export_after(array(), str_repeat('a', 400), 1)['search']), 'a long search is cut');
}

// The Open icon is drawn only when the record's edit screen admits the
// viewer; the history link stays for every viewer.
function test_audit_list_row_open_follows_viewer_role()
{
	$line = array(
		'id' => '10', 'created_at' => (string) mktime(10, 0, 0, 10, 1, 2026), 'request_id' => '', 'source' => 'panel',
		'user_id' => '3', 'username' => 'ann', 'ip' => '10.0.0.1', 'action' => 'update', 'entity_type' => 'user',
		'entity_id' => '4', 'label' => 'boss', 'before_json' => null, 'after_json' => null,
	);
	$admin = array('user' => array(4 => array('user_role' => '0')));

	$html = pg_list_row_html(pg_audit_list_row($line, $admin, array(), 2));
	pg_assert_false(strpos($html, 'edit_user.php') !== false, 'a manager gets no Open icon on an administrator');
	pg_assert_contains('href="view_audit_log.php?type=user&amp;id=4"', $html, 'the history link stays');
	pg_assert_contains('edit_user.php?id=4', pg_list_row_html(pg_audit_list_row($line, $admin, array(), 0)), 'an administrator opens it');
	pg_assert_contains('edit_user.php?id=4', pg_list_row_html(pg_audit_list_row($line, array('user' => array(4 => array('user_role' => '3'))), array(), 2)), 'a manager opens a lower role');

	$line['entity_type'] = 'file';
	$design = array('file' => array(4 => array('design' => '1')));
	pg_assert_false(strpos(pg_list_row_html(pg_audit_list_row($line, $design, array(), 2)), 'view_folders.php?file=4') !== false, 'a manager gets no Open icon on a design file');
	pg_assert_contains('view_folders.php?file=4&amp;window=1', pg_list_row_html(pg_audit_list_row($line, $design, array(), 1)), 'a designer opens it');
	pg_assert_contains('view_folders.php?file=4&amp;window=1', pg_list_row_html(pg_audit_list_row($line, array('file' => array(4 => array('design' => '0'))), array(), 2)), 'a manager opens a plain file');

	$line['entity_type'] = 'api_key';
	pg_assert_contains('api_settings.php', pg_list_row_html(pg_audit_list_row($line, array(), array(), 2)), 'API types keep their link');
}

function test_audit_list_changes_html()
{
	$html = pg_audit_list_changes_html(pg_audit_view_changes('{"title":"<i>old</i>","key":"***"}', '{"title":"new","key":"***"}'));

	pg_assert_contains('<code>title</code>', $html);
	pg_assert_contains('&lt;i&gt;old&lt;/i&gt;', $html, 'values are escaped');
	pg_assert_contains(lang('Hidden'), $html, 'a secret');

	$html = pg_audit_list_changes_html(pg_audit_view_changes('{"truncated":true,"fields":["body"]}', null));
	pg_assert_contains(lang('Too large to keep'), $html);
}

function test_audit_list_is_a_driver_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$definition = pg_list_table_definition('view_audit_log');

	pg_assert_same('includes/fn/audit_list.php', $definition['file']);
	pg_assert_same('pg_audit_list_source', $definition['source']);
	pg_assert_true(function_exists($definition['source']), 'the source function is in its file');
	pg_assert_same(null, pg_audit_list_source(array('id' => 9, 'role' => 3), array()), 'a basic user may not open the list');

	$columns = pg_list_table_columns(pg_audit_list_columns());
	pg_assert_same(array_keys(pg_audit_list_sort()['sort_columns']), array_keys(pg_list_table_sort_columns($columns)), 'the sortable columns are the sort codes');

	$line = array(
		'id' => '9', 'created_at' => '1790000000', 'request_id' => '', 'source' => 'panel', 'user_id' => '3', 'username' => 'ann',
		'ip' => '10.0.0.1', 'action' => 'update', 'entity_type' => 'page', 'entity_id' => '5', 'label' => 'Home',
		'before_json' => null, 'after_json' => null,
	);
	$row = pg_audit_list_row($line, array(), array());
	pg_assert_same('9', $row['id']);
	pg_assert_same(array_keys($columns), array_keys($row['cells']), 'one cell per column');
}

// A side cut to its names hides only its own values: the other side's kept
// values (a large text cleared to '') are still shown.
function test_audit_list_changes_html_one_side_names_only()
{
	$changes = pg_audit_view_changes('{"truncated":true,"fields":["body"]}', '{"body":"","status":"draft"}');

	pg_assert_true($changes[0]['before_names_only'], 'before cut to names');
	pg_assert_true(!$changes[0]['after_names_only'], 'after kept');

	$html = pg_audit_list_changes_html($changes);
	pg_assert_same(2, substr_count($html, lang('Too large to keep')), 'the before column of each field, never the after');
	pg_assert_contains(lang('empty'), $html, 'the cleared value is shown');
	pg_assert_contains('draft', $html, 'the kept value is shown');
}
