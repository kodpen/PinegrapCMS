<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list table driver's server core (includes/fn/list_table.php):
 * the column model, the source, keyset paging and its cursor, the rows
 * answer and the printed first rows, and the selection resolver's condition.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

function pg_test_list_table_source($levels = array(), $extra = array())
{
	return pg_list_table_source(array_merge(array(
		'list' => 'test_list',
		'columns' => array(
			'name' => array('heading' => 'Name', 'sort' => 'item.name', 'width' => '20rem'),
			'price' => array('heading' => 'Price', 'kind' => 'money', 'sort' => 'item.price', 'editable' => 'money'),
			'notes' => array('heading' => 'Notes', 'hidden' => true),
		),
		'from' => 'item',
		'where' => 'item.site = ?',
		'params' => array(3),
		'id' => 'item.id',
		'id_order' => 'desc',
		'search' => array('columns' => array('item.name'), 'labels' => array()),
		'levels' => $levels,
		'created' => 'item.created',
		'params_out' => array('filter' => 'all'),
	), $extra));
}

function test_list_table_column_model()
{
	$column = pg_list_table_column('price', array('heading' => 'Price', 'kind' => 'money', 'sort' => 'item.price', 'width' => '8rem', 'editable' => 'money'));

	pg_assert_same('end', $column['align'], 'money leans to the end');
	pg_assert_true($column['sortable']);
	pg_assert_same('item.price', $column['sort']);
	pg_assert_same('8rem', $column['width']);
	pg_assert_same('money', $column['editable']);
	pg_assert_true($column['hideable']);

	$plain = pg_list_table_column('notes', array('heading' => 'Notes', 'kind' => 'nonsense', 'width' => '1rem; color: red', 'editable' => 'script', 'sortable' => true));

	pg_assert_same('text', $plain['kind'], 'unknown kind');
	pg_assert_same('', $plain['width'], 'width that is not a length');
	pg_assert_same('', $plain['editable'], 'unknown edit kind');
	pg_assert_false($plain['sortable'], 'no sort expression, not sortable');

	pg_assert_false(pg_list_table_column('price', array('sort' => 'x', 'sortable' => false))['sortable'], 'sorting turned off');
	pg_assert_same(null, pg_list_table_column('Bad-Key', array()), 'invalid key');
	pg_assert_same(null, pg_list_table_column('1st', array()), 'key starting with a digit');
}

function test_list_table_columns_first_is_never_hidden()
{
	$columns = pg_list_table_columns(array(
		'name' => array('heading' => 'Name', 'hidden' => true, 'hideable' => true),
		'name ' => array('heading' => 'Bad'),
		'notes' => array('heading' => 'Notes', 'hidden' => true),
	));

	pg_assert_same(array('name', 'notes'), array_keys($columns));
	pg_assert_false($columns['name']['hideable']);
	pg_assert_false($columns['name']['hidden']);
	pg_assert_true($columns['notes']['hidden']);
}

function test_list_table_client_columns_leave_out_sql()
{
	$source = pg_test_list_table_source();
	$client = pg_list_table_client_columns($source['columns']);

	pg_assert_same(3, count($client));

	foreach ($client as $column) {
		pg_assert_false(array_key_exists('sort', $column), $column['key']);
	}

	pg_assert_same(array('name' => 'Name', 'price' => 'Price'), pg_list_table_sort_columns($source['columns']));
}

function test_list_table_levels_keep_sortable_columns()
{
	$source = pg_test_list_table_source(array(
		array('sort' => 'price', 'order' => 'DESC'),
		array('sort' => 'notes', 'order' => 'asc'),
		array('sort' => 'price', 'order' => 'asc'),
		array('sort' => 'item.name; DROP', 'order' => 'asc'),
		array('sort' => 'name', 'order' => 'desc'),
	));

	pg_assert_same(array(array('sort' => 'price', 'order' => 'asc'), array('sort' => 'name', 'order' => 'desc')), $source['levels']);
	pg_assert_same('item.price asc, item.name desc, item.id desc', pg_list_table_order_sql($source));
	pg_assert_same('item.id desc', pg_list_table_order_sql(pg_test_list_table_source()), 'id alone');
}

function test_list_table_apply_sort()
{
	$source = pg_test_list_table_source(array(array('sort' => 'name', 'order' => 'asc')));

	pg_assert_same(array(array('sort' => 'price', 'order' => 'desc')), pg_list_table_apply_sort($source, 'price:desc')['levels']);
	pg_assert_same($source['levels'], pg_list_table_apply_sort($source, 'notes:asc')['levels'], 'not sortable: kept');
	pg_assert_same($source['levels'], pg_list_table_apply_sort($source, '')['levels'], 'no value: kept');
	pg_assert_same($source['levels'], pg_list_table_apply_sort($source, array('price'))['levels'], 'not a string');
}

function test_list_table_keyset_ascending_and_descending()
{
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'asc'), array('sort' => 'name', 'order' => 'desc')));
	$keyset = pg_list_table_keyset_where($source, array('values' => array('150', 'Bag'), 'id' => '42'));

	pg_assert_same(
		'((item.price > ?) OR (item.price = ? AND (item.name < ? OR item.name <=> NULL)) OR (item.price = ? AND item.name = ? AND item.id < ?))',
		$keyset['sql']);
	pg_assert_same(array('150', '150', 'Bag', '150', 'Bag', '42'), $keyset['params']);
}

function test_list_table_keyset_null_values()
{
	// Ascending: NULL is the lowest value, so every non-NULL value is after it.
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'asc')));
	$keyset = pg_list_table_keyset_where($source, array('values' => array(null), 'id' => '7'));

	pg_assert_same('((item.price IS NOT NULL) OR (item.price <=> NULL AND item.id < ?))', $keyset['sql']);
	pg_assert_same(array('7'), $keyset['params']);

	// Descending: NULL is the highest value, nothing is after it but the id.
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'desc')));
	$keyset = pg_list_table_keyset_where($source, array('values' => array(null), 'id' => '7'));

	pg_assert_same('((item.price <=> NULL AND item.id < ?))', $keyset['sql']);
	pg_assert_same(array('7'), $keyset['params']);
}

function test_list_table_keyset_id_only_ascending()
{
	$source = pg_test_list_table_source(array(), array('id_order' => 'asc'));
	$keyset = pg_list_table_keyset_where($source, array('values' => array(), 'id' => '10'));

	pg_assert_same('((item.id > ?))', $keyset['sql']);
	pg_assert_same(array('10'), $keyset['params']);
}

function test_list_table_cursor_round_trip()
{
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'asc'), array('sort' => 'name', 'order' => 'desc')));
	$cursor = pg_list_table_cursor_encode($source, array(150, null), 42);

	pg_assert_true((bool) preg_match('/^[A-Za-z0-9_-]+$/', $cursor), 'url-safe');
	pg_assert_same(array('values' => array('150', null), 'id' => '42'), pg_list_table_cursor_decode($source, $cursor));
}

function test_list_table_cursor_refuses_other_sorts_and_junk()
{
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'asc')));
	$cursor = pg_list_table_cursor_encode($source, array('150'), 42);

	$resorted = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'desc')));
	pg_assert_same(null, pg_list_table_cursor_decode($resorted, $cursor), 'another direction');

	$encode = function ($data) {
		return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
	};

	pg_assert_same(null, pg_list_table_cursor_decode($source, $encode(array('s' => 'price:asc,#desc', 'v' => array(), 'i' => '1'))), 'too few values');
	pg_assert_same(null, pg_list_table_cursor_decode($source, $encode(array('s' => 'price:asc,#desc', 'v' => array(array('x')), 'i' => '1'))), 'value not text');
	pg_assert_same(null, pg_list_table_cursor_decode($source, $encode(array('s' => 'price:asc,#desc', 'v' => array('1'), 'i' => ''))), 'no id');
	pg_assert_same(null, pg_list_table_cursor_decode($source, 'not+base64/'), 'characters outside base64url');
	pg_assert_same(null, pg_list_table_cursor_decode($source, ''), 'empty');
	pg_assert_same(null, pg_list_table_cursor_decode($source, array()), 'not a string');
	pg_assert_same(null, pg_list_table_cursor_decode($source, 'abc'), 'not JSON');
}

function test_list_table_cursor_carries_a_long_sort_value()
{
	// The Site Log sorts by its description (LONGTEXT): a row past the
	// first batch whose description is long must still give a cursor the
	// next batch reads, or the list starts over at its first row.
	$source = pg_test_list_table_source(array(array('sort' => 'name', 'order' => 'asc')));
	$long = str_repeat('Sayfa güncellendi: çöğüşı ', 400);
	$cursor = pg_list_table_cursor_encode($source, array($long), 7);

	pg_assert_same(array('values' => array($long), 'id' => '7'), pg_list_table_cursor_decode($source, $cursor), 'long Turkish value');

	$ascii = str_repeat('x', 20000);
	pg_assert_same(array('values' => array($ascii), 'id' => '7'), pg_list_table_cursor_decode($source, pg_list_table_cursor_encode($source, array($ascii), 7)), 'long plain value');
}

function test_list_table_row_data_by_column_key()
{
	$source = pg_test_list_table_source();
	$row = array(
		'id' => 5,
		'class' => 'tone-muted',
		'cells' => array(
			'price' => pg_list_cell('1,50', 'align-middle', array('data-pg-edit' => 'price')),
			'name' => pg_list_cell('<a href="x">Bag</a>'),
			'stray' => pg_list_cell('dropped'),
		),
	);
	$data = pg_list_table_row_data($row, $source['columns']);

	pg_assert_same('5', $data['id']);
	pg_assert_same(array('name', 'price', 'notes'), array_keys($data['cells']), 'columns order, missing cell filled, stray dropped');
	pg_assert_same('', $data['cells']['notes']['html']);
	pg_assert_same(array('data-pg-edit' => 'price'), $data['cells']['price']['attrs']);
	pg_assert_false(isset($data['cells']['name']['attrs']));
}

function test_list_table_answer_counts_only_first_batch()
{
	$source = pg_test_list_table_source();
	$first = pg_list_table_answer(array('rows' => array(), 'next' => 'abc', 'total' => 250, 'restarted' => false), $source['columns']);

	pg_assert_same(array('status' => 'success', 'rows' => array(), 'next' => 'abc', 'total' => 250), $first);

	$later = pg_list_table_answer(array('rows' => array(), 'next' => null, 'total' => null, 'restarted' => false), $source['columns']);
	pg_assert_false(array_key_exists('total', $later));
	pg_assert_same(null, $later['next']);

	$restarted = pg_list_table_answer(array('rows' => array(), 'next' => null, 'total' => 3, 'restarted' => true), $source['columns']);
	pg_assert_true($restarted['restarted']);
}

function test_list_table_row_html()
{
	$source = pg_test_list_table_source();
	$html = pg_list_table_row_html(array(
		'id' => '9"',
		'cells' => array(
			'name' => pg_list_cell('Bag'),
			'price' => pg_list_cell('5', 'align-middle', array('data-pg-edit' => 'a"b', 'on click' => 'x')),
		),
	), $source['columns']);

	pg_assert_contains('<tr role="row" data-pg-id="9&quot;">', $html);
	pg_assert_contains('<td role="cell" data-pg-col="name" class="align-middle">Bag</td>', $html);
	pg_assert_contains('class="align-middle text-end" data-pg-edit="a&quot;b">5</td>', $html);
	pg_assert_false(strpos($html, 'on click') !== false, 'attribute name that is not one');
}

function test_list_table_html_first_batch()
{
	$source = pg_test_list_table_source(array(array('sort' => 'price', 'order' => 'desc')));
	$html = pg_list_table_html($source, array('rows' => array(array('id' => 1, 'cells' => array('name' => pg_list_cell('Bag')))), 'next' => 'CUR', 'total' => 120), 'Items');

	pg_assert_contains('data-pg-list-table="test_list"', $html);
	pg_assert_contains('data-pg-list-mode="server"', $html);
	pg_assert_contains('data-pg-list-next="CUR"', $html);
	pg_assert_contains('data-pg-list-total="120"', $html);
	pg_assert_contains('data-pg-list-sort="price:desc"', $html);
	pg_assert_contains('data-pg-list-params="{&quot;filter&quot;:&quot;all&quot;}"', $html);
	pg_assert_contains('role="table" aria-label="Items"', $html);
	pg_assert_contains('data-pg-col="price" class="pg-list-col-money text-end" data-pg-sortable="1" aria-sort="descending"', $html);
	pg_assert_contains('data-pg-col="name" class="pg-list-col-text" data-pg-sortable="1" style="width: 20rem"', $html);
	pg_assert_contains('data-pg-col="notes" class="pg-list-col-text" hidden>', $html);
	pg_assert_contains('<p class="pg-list-table-empty fg-secondary" hidden>', $html);
	pg_assert_contains('aria-live="polite"', $html);
	pg_assert_false(strpos($html, 'item.price') !== false, 'no SQL in the markup');
	pg_assert_false(strpos($html, 'item.site') !== false, 'no SQL condition in the markup');

	$browser = pg_list_table_html(pg_test_list_table_source(array(), array('all' => true)), array('rows' => array(), 'next' => null, 'total' => 0), 'Items');

	pg_assert_contains('data-pg-list-mode="browser"', $browser);
	pg_assert_contains('<p class="pg-list-table-empty fg-secondary">', $browser, 'empty line shown');
}

function test_list_table_selection_parse_ids()
{
	pg_assert_same(array('mode' => 'ids', 'ids' => array(3, 5)), pg_list_table_selection_parse(array('ids' => array(3, '5', 3, '0', -2, '1.5', '07', 'x', array(1))), 1000));
	pg_assert_same(array('mode' => 'ids', 'ids' => array()), pg_list_table_selection_parse(array('ids' => 'all'), 1000));
	pg_assert_same(null, pg_list_table_selection_parse(array('ids' => array(1, 2, 3)), 1000, 2), 'more ids than allowed');
	pg_assert_same(null, pg_list_table_selection_parse('ids', 1000));
	pg_assert_same(null, pg_list_table_selection_parse(array(), 1000));
}

function test_list_table_selection_parse_condition()
{
	$selection = pg_list_table_selection_parse(array(
		'condition' => array('search' => 'bag', 'params' => array('filter' => 'all')),
		'except' => array('4', 9),
		'as_of' => '1700000000',
	), 1800000000);

	pg_assert_same(array('mode' => 'condition', 'search' => 'bag', 'params' => array('filter' => 'all'), 'except' => array(4, 9), 'as_of' => 1700000000), $selection);

	$future = pg_list_table_selection_parse(array('condition' => array(), 'as_of' => 1900000000), 1800000000);
	pg_assert_same(1800000000, $future['as_of'], 'a moment in the future is now');
	pg_assert_same('', $future['search']);
	pg_assert_same(array(), $future['except']);

	pg_assert_same(null, pg_list_table_selection_parse(array('condition' => array()), 1800000000), 'no moment');
	pg_assert_same(null, pg_list_table_selection_parse(array('condition' => array(), 'as_of' => 0), 1800000000), 'zero moment');
	pg_assert_same(null, pg_list_table_selection_parse(array('condition' => 'all', 'as_of' => 5), 1800000000), 'condition not an object');
	pg_assert_same(null, pg_list_table_selection_parse(array('condition' => array(), 'except' => array(1, 2, 3), 'as_of' => 5), 1800000000, 2), 'too many exceptions');
}

function test_list_table_selection_where()
{
	$source = pg_test_list_table_source();

	$ids = pg_list_table_selection_where($source, array('mode' => 'ids', 'ids' => array(3, 5)));
	pg_assert_same(array('sql' => 'item.id IN (?, ?)', 'params' => array(3, 5)), $ids);

	pg_assert_same(array('sql' => '(1 = 0)', 'params' => array()), pg_list_table_selection_where($source, array('mode' => 'ids', 'ids' => array())), 'nothing picked');

	$all = pg_list_table_selection_where($source, array('mode' => 'condition', 'search' => '', 'params' => array(), 'except' => array(4), 'as_of' => 1700000000));
	pg_assert_same('item.id NOT IN (?) AND (item.created <= ?)', $all['sql']);
	pg_assert_same(array(4, 1700000000), $all['params']);

	$no_created = pg_test_list_table_source(array(), array('created' => ''));
	pg_assert_same(array('sql' => '(1 = 1)', 'params' => array()), pg_list_table_selection_where($no_created, array('mode' => 'condition', 'search' => '', 'params' => array(), 'except' => array(), 'as_of' => 1)));
}

function test_list_table_selection_where_search_in_english_panel()
{
	// The Turkish matching (pg_list_search_where()) needs a connection; an
	// explicit search column keeps the plain LIKE.
	$source = pg_test_list_table_source(array(), array('search' => array('columns' => array(array('expr' => 'item.name', 'term' => 'strval')), 'labels' => array())));
	$where = pg_list_table_selection_where($source, array('mode' => 'condition', 'search' => 'bag', 'params' => array(), 'except' => array(), 'as_of' => 9));

	pg_assert_same('(item.name LIKE ?) AND (item.created <= ?)', $where['sql']);
	pg_assert_same(array('%bag%', 9), $where['params']);
}

function test_list_table_search_where_leaves_out_bang_words()
{
	// A !word leaves out the rows holding it, as the browser search does
	// (pgListTurkishMatch()); a NULL column keeps the row (COALESCE).
	$source = pg_test_list_table_source(array(), array('search' => array('columns' => array(array('expr' => 'item.name', 'term' => 'strval')), 'labels' => array())));

	$only = pg_list_table_search_where($source, array('!draft'));
	pg_assert_same('NOT COALESCE((item.name LIKE ?), 0)', $only['sql']);
	pg_assert_same(array('%draft%'), $only['params']);

	$mixed = pg_list_table_search_where($source, array('bag', '!"red'));
	pg_assert_same('(item.name LIKE ?) AND NOT COALESCE((item.name LIKE ?), 0)', $mixed['sql'], 'a stray quote is dropped');
	pg_assert_same(array('%bag%', '%red%'), $mixed['params']);

	// A lone ! or a one-letter !word is skipped, as in the browser.
	pg_assert_same(array('sql' => '', 'params' => array()), pg_list_table_search_where($source, array('!', '!a')));

	$where = pg_list_table_selection_where($source, array('mode' => 'condition', 'search' => '!home', 'params' => array(), 'except' => array(), 'as_of' => 9));
	pg_assert_same('NOT COALESCE((item.name LIKE ?), 0) AND (item.created <= ?)', $where['sql'], 'Select all takes the same rows');
}

function test_list_table_definitions_lookup()
{
	pg_assert_same(null, pg_list_table_definition('no_such_list'));
	pg_assert_same(null, pg_list_table_definition(array('x')));

	foreach (pg_list_table_definitions() as $name => $definition) {
		pg_assert_true((bool) preg_match('/^[a-z][a-z0-9_]*$/', $name), $name);
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $definition['file']), $name . ' file');
		pg_assert_true(is_string($definition['source']) && ($definition['source'] !== ''), $name . ' source');
	}
}

function test_list_table_html_hidden_cells_texts_and_scroll_box()
{
	$source = pg_test_list_table_source();
	$html = pg_list_table_html($source, array('rows' => array(array('id' => 1, 'cells' => array('name' => pg_list_cell('Bag'), 'notes' => pg_list_cell('x')))), 'next' => null, 'total' => 1), 'Items');

	pg_assert_contains('<td role="cell" data-pg-col="notes" class="align-middle" hidden>x</td>', $html, 'a hidden column hides its cells');
	pg_assert_contains('<div class="pg-list-table-bar is-empty">', $html, 'the bar always shows its tools');
	pg_assert_contains('class="pg-icon-button pg-icon-button-sm pg-list-table-columns" data-bs-toggle="menu"', $html);
	pg_assert_contains('<div class="menu pg-menu-end pg-list-table-columns-menu"></div>', $html);
	pg_assert_contains('pg-list-table-details-switch" aria-pressed="false">', $html);
	pg_assert_contains('<aside class="pg-list-table-details" aria-label="', $html);
	pg_assert_contains('<div class="pg-list-table-body"><div class="pg-list-table-scroll"', $html, 'the rows and the details panel side by side');
	pg_assert_contains(' data-pg-list-user="', $html);
	pg_assert_contains('<div class="pg-list-table-scroll" tabindex="-1"><table', $html);
	pg_assert_contains('<div class="pg-list-table-foot"></div></div>', $html);
	pg_assert_contains('data-pg-list-texts="', $html);

	$texts = pg_list_table_texts();

	foreach (array('more', 'loading', 'failed', 'retry', 'loaded', 'selected', 'all', 'clear', 'undo', 'sort') as $key) {
		pg_assert_true(isset($texts[$key]) && ($texts[$key] !== ''), $key);
	}

	pg_assert_contains('%n', $texts['selected']);
	pg_assert_contains('%n', $texts['loaded']);
}

function test_list_table_html_puts_the_screens_actions_in_the_bar()
{
	$html = pg_list_table_html(pg_test_list_table_source(), array('rows' => array(), 'next' => null, 'total' => 0), 'Items', '<button type="button">Delete</button>');

	pg_assert_contains('<span class="pg-list-table-actions"><button type="button">Delete</button></span>', $html);
	pg_assert_contains('<span class="pg-list-table-actions"></span>', pg_list_table_html(pg_test_list_table_source(), array('rows' => array(), 'next' => null, 'total' => 0), 'Items'));
}

function test_list_table_edit_spec_needs_an_editable_column()
{
	$edit = array('url' => 'view_items.php', 'columns' => array('price' => array('type' => 'money', 'label' => 'Price')));

	pg_assert_same($edit, pg_test_list_table_source(array(), array('edit' => $edit))['edit']);
	pg_assert_same(null, pg_test_list_table_source()['edit'], 'no quick edit named');
	pg_assert_same(null, pg_test_list_table_source(array(), array('edit' => array('url' => '', 'columns' => $edit['columns'])))['edit'], 'no address');
	pg_assert_same(null, pg_test_list_table_source(array(), array('edit' => array('url' => 'view_items.php', 'columns' => array())))['edit'], 'no field');
	pg_assert_same(null, pg_test_list_table_source(array(), array(
		'columns' => array('name' => array('heading' => 'Name')),
		'edit' => $edit,
	))['edit'], 'no column of the list is editable');
}

function test_list_table_html_quick_edit_button_and_fields()
{
	$edit = array('url' => 'view_items.php', 'columns' => array('price' => array('type' => 'money', 'label' => 'Price')));
	$page = array('rows' => array(), 'next' => null, 'total' => 0);
	$html = pg_list_table_html(pg_test_list_table_source(array(), array('edit' => $edit)), $page, 'Items');

	pg_assert_contains(' data-pg-edit-url="view_items.php"', $html);
	pg_assert_contains(' data-pg-edit-columns="{&quot;price&quot;:{&quot;type&quot;:&quot;money&quot;,&quot;label&quot;:&quot;Price&quot;}}"', $html);
	pg_assert_contains('class="pg-icon-button pg-icon-button-sm pg-list-table-quick" aria-pressed="false" aria-keyshortcuts="F2"', $html);

	$plain = pg_list_table_html(pg_test_list_table_source(), $page, 'Items');

	pg_assert_same(false, strpos($plain, 'data-pg-edit-url') !== false, 'no fields without quick edit');
	pg_assert_same(false, strpos($plain, 'pg-list-table-quick') !== false, 'no button without quick edit');
}

function test_list_table_html_quick_edit_asked_on()
{
	$edit = array('url' => 'view_items.php', 'columns' => array('price' => array('type' => 'money', 'label' => 'Price')));
	$page = array('rows' => array(), 'next' => null, 'total' => 0);

	pg_assert_contains(' data-pg-edit-on="1"', pg_list_table_html(pg_test_list_table_source(array(), array('edit' => $edit, 'edit_on' => true)), $page, 'Items'), 'asked on');
	pg_assert_same(false, strpos(pg_list_table_html(pg_test_list_table_source(array(), array('edit' => $edit)), $page, 'Items'), 'data-pg-edit-on') !== false, 'off unless asked');
	pg_assert_same(false, strpos(pg_list_table_html(pg_test_list_table_source(array(), array('edit_on' => true)), $page, 'Items'), 'data-pg-edit-on') !== false, 'nothing to turn on without quick edit');
}

// The variables a list screen hands pg_list_table_html() (its source and its
// first page) are not the value or key of a foreach that runs between their
// assignment and that call: after such a loop the variable holds the last
// element, and the array-typed parameter throws a TypeError that turns the
// whole screen into HTTP 500 (the audit trail's source filter loop did this
// to $audit_view_source). A loop after the call, or in a branch before the
// assignment, is left alone.
function test_list_table_screens_keep_their_source_out_of_loops()
{
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/templates/*.php'));
	$screens = array();
	$reused = array();

	foreach ($files as $path) {
		$code = (string) file_get_contents($path);

		if (strpos($code, 'pg_list_table_html(') === false) {
			continue;
		}

		$name = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);
		$tokens = array_values(array_filter(token_get_all($code), function ($token) {
			return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
		}));
		$count = count($tokens);
		$calls = array();
		$assigned = array();
		$looped = array();

		for ($i = 0; $i < $count; $i++) {
			$token = $tokens[$i];

			if (!is_array($token)) {
				continue;
			}

			// A call: the first variable of its first and of its second argument.
			if (($token[0] === T_STRING) && ($token[1] === 'pg_list_table_html') && isset($tokens[$i + 1]) && ($tokens[$i + 1] === '(')) {
				$argument = 0;
				$depth = 0;
				$handed = array();

				for ($j = $i + 2; ($j < $count) && ($argument < 2); $j++) {
					if (in_array($tokens[$j], array('(', '[', '{'), true)) {
						$depth++;
					} elseif (in_array($tokens[$j], array(')', ']', '}'), true)) {
						if ($depth-- === 0) {
							break;
						}
					} elseif (($tokens[$j] === ',') && ($depth === 0)) {
						$argument++;
					} elseif (is_array($tokens[$j]) && ($tokens[$j][0] === T_VARIABLE) && !isset($handed[$argument])) {
						$handed[$argument] = $tokens[$j][1];
					}
				}

				foreach ($handed as $variable) {
					$calls[] = array($i, $variable);
				}
			}

			if (($token[0] === T_VARIABLE) && isset($tokens[$i + 1]) && ($tokens[$i + 1] === '=')) {
				$assigned[$token[1]][] = $i;
			}

			// The variables after "as" up to the foreach's closing parenthesis:
			// key, value, a reference or a destructured list.
			if ($token[0] === T_AS) {
				$depth = 0;

				for ($j = $i + 1; $j < $count; $j++) {
					if (($tokens[$j] === '(') || ($tokens[$j] === '[')) {
						$depth++;
					} elseif (($tokens[$j] === ')') || ($tokens[$j] === ']')) {
						if ($depth-- === 0) {
							break;
						}
					} elseif (($tokens[$j] === ';') || ($tokens[$j] === '{')) {
						break;
					} elseif (is_array($tokens[$j]) && ($tokens[$j][0] === T_VARIABLE)) {
						$looped[] = array($j, $tokens[$j][1], $tokens[$j][2]);
					}
				}
			}
		}

		if (!$calls) {
			continue;
		}

		$screens[$name] = array_values(array_unique(array_column($calls, 1)));

		foreach ($calls as $call) {
			foreach ($looped as $loop) {
				if (($loop[1] !== $call[1]) || ($loop[0] > $call[0]) || !isset($assigned[$call[1]])) {
					continue;
				}

				if (min($assigned[$call[1]]) < $loop[0]) {
					$reused[] = $name . ':' . $loop[2] . ' ' . $loop[1];
				}
			}
		}
	}

	pg_assert_true(count($screens) >= 40, 'the list screens are found');
	pg_assert_same(array('$audit_view_source', '$audit_view_page'), isset($screens['view_audit_log.php']) ? $screens['view_audit_log.php'] : array(), 'the audit trail is among them');
	pg_assert_same(array(), array_values(array_unique($reused)), 'a list source or page reused as a loop variable before the call');
}

function test_list_table_source_reads_branches()
{
	$source = pg_list_table_source(array(
		'list' => 'branched',
		'columns' => array('name' => array('heading' => 'Name', 'sort' => 'name')),
		'branches' => array(
			array('sql' => 'SELECT 1 AS rid, 9 AS sid, ? AS name', 'params' => array('a')),
			array('sql' => '   ', 'params' => array('dropped')),
			'not a branch',
			array('sql' => 'SELECT 2 AS rid, 18 AS sid, ? AS name', 'params' => array('b')),
		),
		'branch_id' => 'rid',
		'where' => 'name <> ?',
		'params' => array('c'),
		'id' => 'sid',
		'levels' => array(array('sort' => 'name', 'order' => 'asc')),
	));

	pg_assert_same(2, count($source['branches']), 'empty and malformed branches are dropped');
	pg_assert_same('((SELECT 1 AS rid, 9 AS sid, ? AS name) UNION ALL (SELECT 2 AS rid, 18 AS sid, ? AS name)) AS pg_lt_u', $source['from'], 'read whole, the branches are one union');
	pg_assert_same(array('a', 'b'), $source['from_params'], 'the branches bind their own values first');
	pg_assert_same(array('c'), $source['params'], 'params bind the condition only');
	pg_assert_same('name asc, rid desc', pg_list_table_order_sql($source, $source['branch_id']), 'a branch orders on its own id');
	pg_assert_same('name asc, sid desc', pg_list_table_order_sql($source), 'the union orders on the list id');

	$plain = pg_list_table_source(array('from' => 'page', 'params' => array(1), 'id' => 'page_id'));
	pg_assert_same(array(), $plain['branches'], 'a plain source has no branches');
	pg_assert_same(array(), $plain['from_params'], 'nor values ahead of its own');
}

function test_list_row_menu_is_placed_fixed()
{
	$html = pg_list_row_menu('<li><button type="submit" name="x" value="1" class="menu-item">Go</button></li>');

	pg_assert_contains('data-bs-strategy="fixed"', $html, 'the actions cell, scroll box and card clip it: Floating UI places it against the window');
	pg_assert_contains('data-bs-placement="bottom-end"', $html, 'it opens under the button, its right edge on the button');
	pg_assert_true(strpos($html, 'data-bs-display="static"') === false, 'a static menu gets no placement and is clipped');
	pg_assert_contains('<span class="pg-menu-wrap menu-wrapper">', $html, 'the open cell is lifted over the rows below by the menu-wrapper rule');
	pg_assert_contains('<ul class="menu"><li><button type="submit" name="x"', $html, 'the items stay in the row, inside the list form');

	foreach (array('messages_surveys.php', 'view_supplier_feeds.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("pg_list_row_menu('<li>", $source, $file . ': the row menu is the shared one');
		pg_assert_true(strpos($source, '<ul class="menu pg-menu-end">') === false, $file . ': no copy of the old absolutely placed menu');
	}
}

// Counting a list through the joins that only bring its rows' names took 21
// seconds on MySQL over 394,000 customers, a third of a second without them.
function test_list_table_counts_without_the_joins_of_the_names()
{
	$source = pg_list_table_source(array('from' => 'a LEFT JOIN b ON b.id = a.b_id', 'count_from' => 'a', 'id' => 'a.id'));

	pg_assert_same('a', pg_list_table_count_from($source, false), 'nothing searched: the table alone');
	pg_assert_same('a LEFT JOIN b ON b.id = a.b_id', pg_list_table_count_from($source, true), 'a search reads the names');
	pg_assert_same('a', pg_list_table_count_from(pg_list_table_source(array('from' => 'a', 'id' => 'a.id')), false), 'a list that names none counts what it reads');
	pg_assert_same('a', pg_list_table_count_from(array('from' => 'a'), false), 'as does a source made by hand');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
	pg_assert_contains("pg_list_table_count_from(\$source, \$search['sql'] !== '')", $page, 'the page counts in it');
	$rhythm = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_report.php');
	pg_assert_contains("'count_from' => 'customer_rhythm',", $rhythm, 'the Rhythm list says its table');
}

// A list that does not name count_from sends the count it always sent. Only
// the Rhythm list names it.
function test_list_table_other_lists_count_as_before()
{
	$naming = array();

	foreach (pg_test_php_files_of_lists() as $file) {
		if (strpos((string) file_get_contents($file), "'count_from' =>") !== false) {
			$naming[] = basename($file);
		}
	}

	sort($naming);
	pg_assert_same(array('customer_rhythm_report.php', 'list_table.php'), $naming, 'the driver and the one list');

	$from = 'orders LEFT JOIN contacts ON contacts.id = orders.contact_id';
	$plain = pg_list_table_source(array('from' => $from, 'id' => 'orders.id'));
	$branches = pg_list_table_source(array('branches' => array(array('sql' => 'SELECT id FROM a', 'params' => array()), array('sql' => 'SELECT id FROM b', 'params' => array())), 'id' => 'id', 'count_from' => 'a'));

	foreach (array(false, true) as $searched) {
		pg_assert_same($from, pg_list_table_count_from($plain, $searched), 'its own FROM, searched or not');
		pg_assert_same($branches['from'], pg_list_table_count_from($branches, $searched), 'a list of branches keeps its UNION');
	}
}

/** The files a list source can stand in: the screens and includes/. */
function pg_test_php_files_of_lists()
{
	$files = (array) glob(PG_FUNCTIONS_DIR . '/*.php');

	foreach (array('fn', 'panel', 'erp', 'workspace', 'dashboard', 'settings', 'visitors') as $folder) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}
	}

	return $files;
}

// A source may count by another form of its condition; the rows keep theirs.
function test_list_table_count_where_is_for_the_count_alone()
{
	$spec = array(
		'list' => 'things',
		'columns' => array('name' => array('heading' => 'Name', 'sort' => 'thing.name')),
		'from' => 'thing',
		'where' => 'a = 1 OR ONE_BY_ONE',
		'id' => 'thing.id',
		'select' => 'thing.id, thing.name',
	);
	$source = pg_list_table_source($spec);
	pg_assert_same('(a = 1 OR ONE_BY_ONE)', pg_list_table_count_where($source, ''), 'without the hook the condition stands');

	$source = pg_list_table_source($spec + array('count_where' => function ($where) {
		return str_replace('ONE_BY_ONE', 'AS_A_SET', $where);
	}));
	pg_assert_same('(a = 1 OR AS_A_SET)', pg_list_table_count_where($source, ''), 'the count asks the other form');
	pg_assert_same('(a = 1 OR ONE_BY_ONE) AND (name = ?)', pg_list_table_count_where($source, '(name = ?)'), 'a search may keep few rows: the condition stands');
	pg_assert_same('a = 1 OR ONE_BY_ONE', $source['where'], 'the rows keep the condition');
}

// 'next_where' may cost more over a whole list, so a count never gets it; a
// selection narrows the condition it is handed, so an export keeps its rows.
function test_list_table_next_where_is_for_reading_on_alone()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/list_table_next_where_run.php') . ' 2>&1', $lines);
	$asked = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($asked), implode("\n", $lines));
	pg_assert_contains('SLOW', $asked['first'], 'the count keeps the condition as it stands');
	pg_assert_contains('QUICK', $asked['next'], 'the next rows ask the other form');
	pg_assert_same(false, strpos($asked['next'], 'SLOW'), 'and it alone');
	pg_assert_contains('SLOW', $asked['searched'], 'a search keeps it as it stands');
	pg_assert_contains('QUICK', $asked['picked'], 'a selection reads on in the other form');
	pg_assert_contains('thing.id IN (4, 5)', $asked['picked'], 'and keeps its rows');
}
