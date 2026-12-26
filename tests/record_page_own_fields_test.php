<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a record page prints of its form's own fields
 * (includes/fn/widgets.php): the form's order_number or paid field over the
 * payment column of that name, on the classic views too
 * (get_form_item_view.php, get_form_list_view.php), an uploaded file's name
 * beside its address,
 * and the pages a widget links to, passed over in the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A stored value of a form's field, as the record queries read it.
function _test_rpof_row($field, $data, $type = 'text box', $file_name = null, $label = '')
{
	return array(
		'form_id'       => 7,
		'data'          => $data,
		'data_name'     => $field,
		'data_file_id'  => ($file_name === null) ? 0 : 5,
		'field_name'    => $field,
		'field_label'   => $label,
		'field_type'    => $type,
		'field_wysiwyg' => 0,
		'file_name'     => $file_name,
	);
}

// The values of a record made of those rows.
function _test_rpof_values($rows)
{
	$index = pg_sw_index_form_data($rows);
	return $index[7];
}

// A link as the page builder draws it from its bindings.
function _test_rpof_link($bindings, $props = array())
{
	return _render_content_html(array_merge(array(
		'contentType' => 'link',
		'text'        => 'sample.pdf',
		'href'        => '#',
		'_bindings'   => $bindings,
	), $props), '', '');
}

function test_record_page_own_order_number_wins_over_the_payment()
{
	$row = array('order_number' => '1042', 'paid' => 'Paid');
	$custom = _test_rpof_values(array(_test_rpof_row('order_number', 'A-77'), _test_rpof_row('paid', 'By bank')));

	pg_assert_same('[A-77][By bank]', pg_sw_apply_tokens('[^^order_number^^][^^paid^^]', $row, $custom), 'the visitor\'s answers');
	pg_assert_same('A-77', pg_sw_raw_token_value('order_number', $row, $custom, array()), 'and in a link\'s parameter');
}

// The form decides: its own field keeps the payment column out of the query,
// so a record without an answer prints nothing, as before the column existed.
function test_record_page_own_order_number_is_decided_per_form()
{
	$tokens = array('order_number' => true, 'paid' => true, 'reference_code' => true);
	$own = pg_sw_form_field_identifiers(array(array('name' => 'order_number', 'label' => 'Your order')));
	pg_assert_same(array('order_number'), pg_sw_yielded_standard_names($tokens, $own), 'only the name the form has');
	pg_assert_same(array(), pg_sw_yielded_standard_names($tokens, array('title' => true)), 'a form without them yields nothing');
	pg_assert_false(pg_sw_form_field_wins('reference_code'), 'the other record fields still win');
}

function test_record_page_file_field_has_a_name_token()
{
	$custom = _test_rpof_values(array(_test_rpof_row('cv', '', 'file upload', 'my <cv>.pdf', 'Your CV')));

	pg_assert_same(_test_rpof_path() . 'my <cv>.pdf', $custom['cv']['data'], 'the field stays the address');
	pg_assert_same('my <cv>.pdf', $custom['cv__file_name']['data'] ?? null, 'the name beside it');
	pg_assert_same('my <cv>.pdf', $custom['your_cv__file_name']['data'] ?? null, 'under the label\'s slug too');
	pg_assert_same('[my &lt;cv&gt;.pdf]', pg_sw_apply_tokens('[^^cv__file_name^^]', array(), $custom), 'escaped once');

	$text = _test_rpof_values(array(_test_rpof_row('city', 'Izmir')));
	pg_assert_false(isset($text['city__file_name']), 'no such token for another field');
}

function _test_rpof_path()
{
	return defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
}

// Several files are joined as the field's other values are, and a form's own
// field of the token's name keeps its answer, whichever row is read first.
function test_record_page_file_name_token_joins_and_yields()
{
	$files = array(_test_rpof_row('cv', '', 'file upload', 'a.pdf'), _test_rpof_row('cv', '', 'file upload', 'b.pdf'));
	$custom = _test_rpof_values($files);
	pg_assert_same('a.pdf, b.pdf', $custom['cv__file_name']['data'] ?? null, 'both names');

	$own = _test_rpof_row('cv__file_name', 'typed');
	foreach (array(array($files[0], $own), array($own, $files[0])) as $rows) {
		$custom = _test_rpof_values($rows);
		pg_assert_same('typed', $custom['cv__file_name']['data'] ?? null, 'the form\'s own field');
	}
}

// A design saved before the name token binds both to the field.
function test_record_page_saved_file_link_reads_the_name()
{
	$custom = _test_rpof_values(array(
		_test_rpof_row('cv', '', 'file upload', 'cv.pdf'),
		_test_rpof_row('site', 'https://example.com/a'),
	));
	$both = array('href' => 'cv', 'text' => 'cv');
	$path = _test_rpof_path() . 'cv.pdf';

	$html = pg_sw_apply_tokens(_test_rpof_link($both), array(), $custom);
	pg_assert_contains('href="' . $path . '"', $html, 'the address stays');
	pg_assert_contains('>cv.pdf</a>', $html, 'the text is the name');

	$html = pg_sw_apply_tokens(_test_rpof_link($both, array('text' => '<strong>x</strong>')), array(), $custom);
	pg_assert_contains('<strong>cv.pdf</strong>', $html, 'inside its markup');

	$html = pg_sw_apply_tokens(_test_rpof_link($both) . _test_rpof_link($both), array(), $custom);
	pg_assert_same(2, substr_count($html, '>cv.pdf</a>'), 'every such link');
}

// Nothing but such a link changes.
function test_record_page_saved_file_link_leaves_the_rest()
{
	$custom = _test_rpof_values(array(
		_test_rpof_row('cv', '', 'file upload', 'cv.pdf'),
		_test_rpof_row('site', 'https://example.com/a'),
	));
	$path = _test_rpof_path() . 'cv.pdf';

	$html = pg_sw_apply_tokens(_test_rpof_link(array('href' => 'site', 'text' => 'site')), array(), $custom);
	pg_assert_contains('>https://example.com/a</a>', $html, 'a link field keeps its address as text');

	pg_assert_same('<p>' . $path . '</p>', pg_sw_apply_tokens('<p>^^cv^^</p>', array(), $custom), 'the field alone is the address');

	$typed = '<a href="^^cv^^">^^cv^^</a>';
	pg_assert_same('<a href="' . $path . '">' . $path . '</a>', pg_sw_apply_tokens($typed, array(), $custom), 'typed markup is as written');

	$html = pg_sw_apply_tokens('<a href="^^cv^^" data-pg-bind="href:cv;text:cv"><img src="^^cv^^">^^cv^^</a>', array(), $custom);
	pg_assert_contains('<img src="' . $path . '">cv.pdf</a>', $html, 'a picture inside the link keeps its address');

	$html = pg_sw_sweep_tokens(pg_sw_apply_tokens(_test_rpof_link(array('href' => 'cv', 'text' => 'cv')), array(), array()));
	pg_assert_contains('></a>', $html, 'a record without a file prints no words');
}

// The page a widget links to, as the function stands: a page in the Recycle
// Bin keeps its row under a parked name and answers 410.
function test_record_page_widget_link_skips_the_bin()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$found = preg_match('/^function _pg_member_page_url\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m);
	pg_assert_same(1, $found, 'the function is found');
	pg_assert_contains('pg_designer_not_binned_sql(', $m[1], 'the bin is looked at');
	if (strpos($m[1], 'pg_designer_not_binned_sql(') === false) {
		return;
	}

	$body = str_replace(array('db_value(', 'pg_designer_not_binned_sql('), array('$db_value(', '$not_binned('), $m[1]);
	$url = eval('return function ($page_id, $db_value, $not_binned) {' . $body . '};');
	$asked = array();
	$run = function ($page_id, $name) use ($url, &$asked) {
		return $url($page_id, function ($sql) use ($name, &$asked) {
			$asked[] = $sql;
			return $name;
		}, function ($column) {
			return ' AND ' . $column . ' NOT IN (9)';
		});
	};
	pg_assert_same(_test_rpof_path() . 'sign-in', $run(3, 'sign-in'), 'a live page');
	pg_assert_contains("page_id = '3' AND page_folder NOT IN (9)", $asked[0], 'outside the bin only');
	pg_assert_same('', $run(4, ''), 'gone or in the bin: no address');
	pg_assert_same('', $run(0, 'x'), 'no page chosen');
}

// No ready design shows a file field's address as the link's words.
function test_record_page_ready_designs_print_the_file_name()
{
	$upload = array(
		'florist/enquiries' => 'documents', 'campsite/stays' => 'documents', 'restaurant/private' => 'documents',
		'hotel/events' => 'documents', 'appstudio/projects' => 'documents', 'appstudio/support' => 'attachment',
		'wedding/enquiries' => 'documents', 'construction/quotes' => 'plans', 'construction/careers' => 'cv',
		'recruitment/employers' => 'job_description', 'recruitment/applications' => 'cv',
		'filmstudio/enquiries' => 'brief', 'filmstudio/careers' => 'cv', 'school/admissions' => 'documents',
		'architecture/enquiries' => 'drawings',
	);
	foreach ($upload as $part => $field) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $part . '.php');
		pg_assert_false(strpos($code, "'text' => '" . $field . "'") !== false, $part . ' does not print the address');
		pg_assert_contains("'href' => '" . $field . "', 'text' => '" . $field . "__file_name'", $code, $part . ' prints the name');
	}
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-architecture/careers.php');
	pg_assert_contains("\$file_link('cv.pdf', 'cv', 'cv__file_name')", $code, 'architecture/careers');
	pg_assert_contains("\$file_link('portfolio.pdf', 'portfolio', 'portfolio__file_name')", $code, 'architecture/careers');
}

// The names a classic view's layout reads as standard fields.
function _test_rpof_classic($fields, $any_case = false)
{
	$standard = array();
	foreach (array('reference_code', 'order_number', 'paid') as $name) {
		$standard[] = array('name' => $name, 'value' => $name, 'sql_name' => 'forms.' . $name, 'type' => '');
	}
	$names = array();
	foreach (pg_form_view_standard_fields($standard, $fields, $any_case) as $field) $names[] = $field['value'];
	return implode(',', $names);
}

function test_record_page_classic_views_leave_out_the_payment_names()
{
	$own = array(array('name' => 'order_number', 'type' => 'text box'), array('name' => 'reference_code', 'type' => 'text box'));

	pg_assert_same('reference_code,paid', _test_rpof_classic($own), 'only the payment name the form has');
	pg_assert_same('reference_code,order_number,paid', _test_rpof_classic(array(array('name' => 'title', 'type' => 'text box'))), 'a form without them shows the order');
	pg_assert_same('reference_code,order_number,paid', _test_rpof_classic(array(array('name' => 'paid', 'type' => 'information'))), 'an information field holds no answer');

	$cased = array(array('name' => 'Order_Number', 'type' => 'text box'));
	pg_assert_same('reference_code,order_number,paid', _test_rpof_classic($cased), 'the item view matches the name as written');
	pg_assert_same('reference_code,paid', _test_rpof_classic($cased, true), 'the list view in any case');
}

// The text of a classic view's file.
function _test_rpof_source($file)
{
	return (string)file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
}

function test_record_page_classic_item_view_reads_the_forms_own_field()
{
	$code = _test_rpof_source('get_form_item_view.php');
	$from = strpos($code, '$layout_standard_fields = pg_form_view_standard_fields($standard_fields, $custom_fields);');
	pg_assert_true($from !== false, 'the list is made');
	$code = substr($code, $from);
	pg_assert_same(3, substr_count($code, 'foreach ($layout_standard_fields as $standard_field)'), '{if}, [[...]] and ^^name^^');
	pg_assert_true(strpos($code, 'unset($submitted_form[$standard_field[\'value\']]);') !== false, 'an empty answer is not filled by the order');
}

// The saved filters, the sort orders and the simple search name a standard
// field outright: they keep the full list.
function test_record_page_classic_list_view_reads_the_forms_own_field()
{
	$code = _test_rpof_source('get_form_list_view.php');
	pg_assert_true(strpos($code, '$layout_standard_fields = pg_form_view_standard_fields($standard_fields, $custom_fields, true);') !== false, 'the list is made');
	pg_assert_same(5, substr_count($code, 'foreach ($layout_standard_fields as $standard_field)'), 'search field, columns, {if}, [[...]] and ^^name^^');
	pg_assert_same(5, substr_count($code, 'foreach ($standard_fields as $standard_field)'), 'two filters, three sort orders');
	pg_assert_same(1, substr_count($code, 'foreach ($reader_standard_fields as $standard_field)'), 'the search reads the columns this reader may search');
}
