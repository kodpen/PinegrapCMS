<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submitted forms list (includes/fn/submitted_form_list.php):
 * the session defaults, the filter's SQL and bound values for a manager
 * (no folder rule, so no database), the search columns and a row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

function submitted_form_list_test_state($state)
{
	$_SESSION['software']['forms']['view_submitted_forms'] = $state;
	unset($_SESSION['software']['list_state']['view_submitted_forms']);
}

function test_submitted_form_list_defaults_fill_what_is_missing()
{
	submitted_form_list_test_state(array('range_picked' => true, 'start_year' => 'x', 'stop_day' => '7'));
	pg_submitted_form_list_defaults(array(array('id' => '5', 'name' => 'A')));
	$state = $_SESSION['software']['forms']['view_submitted_forms'];

	pg_assert_same('[All]', $state['custom_form']);
	pg_assert_false($state['advanced_filters']);
	pg_assert_same('', $state['query']);
	pg_assert_same('last modified', $state['date_type']);
	pg_assert_same(date('Y', time() - 2678400), $state['start_year'], 'a date part that is not a number');
	pg_assert_same('7', $state['stop_day'], 'a good date part stays');
	pg_assert_false(isset($state['custom_forms']), 'no checked forms while the advanced filters are off');
}

function test_submitted_form_list_defaults_check_forms_for_the_advanced_filters()
{
	$forms = array(array('id' => '5', 'name' => 'A'), array('id' => '9', 'name' => 'B'));

	submitted_form_list_test_state(array('advanced_filters' => true, 'custom_form' => '[All]'));
	pg_submitted_form_list_defaults($forms);
	pg_assert_same(array('5', '9'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'every form');

	submitted_form_list_test_state(array('advanced_filters' => true, 'custom_form' => '9'));
	pg_submitted_form_list_defaults($forms);
	pg_assert_same(array('9'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'the picked form');
}

function test_submitted_form_list_filter_binds_every_value()
{
	submitted_form_list_test_state(array());
	pg_submitted_form_list_defaults(array());
	$_SESSION['software']['forms']['view_submitted_forms'] = array_merge($_SESSION['software']['forms']['view_submitted_forms'], array(
		'start_month' => '1', 'start_day' => '2', 'start_year' => '2026',
		'stop_month' => '3', 'stop_day' => '4', 'stop_year' => '2026',
		'custom_form' => "7' OR '1",
		'query' => 'ABC%',
	));

	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));

	pg_assert_contains('(forms.last_modified_timestamp >= ?) AND (forms.last_modified_timestamp <= ?)', $filter['where']);
	pg_assert_contains('(forms.page_id = ?)', $filter['where']);
	pg_assert_contains('LIKE ?)', $filter['where']);
	pg_assert_same(array(mktime(0, 0, 0, 1, 2, 2026), mktime(23, 59, 59, 3, 4, 2026), "7' OR '1", '%abc\\%%'), $filter['params']);
	pg_assert_same(substr_count($filter['from'] . $filter['where'], '?'), count($filter['params']), 'one value per placeholder');
	pg_assert_false(strpos($filter['where'], "7'") !== false, 'no value in the SQL text');
	pg_assert_false(strpos($filter['where'], 'page.page_folder') !== false, 'a manager sees every folder');
	pg_assert_same('forms.last_modified_timestamp desc, forms.id asc', $filter['order_by']);
	pg_assert_same('last_modified_timestamp', $filter['date_type_column']);
}

function test_submitted_form_list_filter_all_forms_and_submitted_date()
{
	submitted_form_list_test_state(array('date_type' => 'submitted'));
	pg_submitted_form_list_defaults(array());

	$filter = pg_submitted_form_list_filter(array('role' => 2, 'id' => 1));

	pg_assert_same('submitted_timestamp', $filter['date_type_column']);
	pg_assert_same('WHERE (forms.submitted_timestamp >= ?) AND (forms.submitted_timestamp <= ?)', $filter['where'], '[All] adds no form condition');
	pg_assert_same(2, count($filter['params']));
}

function test_submitted_form_list_filter_advanced_without_forms_finds_nothing()
{
	submitted_form_list_test_state(array('advanced_filters' => true, 'custom_forms' => array(), 'status' => 'complete', 'reference_code' => 'R1'));
	pg_submitted_form_list_defaults(array());

	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));

	pg_assert_contains('(0 = 1)', $filter['where']);
	pg_assert_contains("(forms.complete = '1')", $filter['where']);
	pg_assert_contains('(forms.reference_code LIKE ?)', $filter['where']);
	pg_assert_same('%R1%', end($filter['params']));
	pg_assert_same(substr_count($filter['from'] . $filter['where'], '?'), count($filter['params']));
}

function test_submitted_form_list_contact_sort_is_two_levels()
{
	submitted_form_list_test_state(array());
	pg_submitted_form_list_defaults(array());
	$_SESSION['software']['list_state']['view_submitted_forms'] = array('sort' => 'contact', 'order' => 'asc');

	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));

	pg_assert_same('contacts.last_name asc, contacts.first_name asc, forms.id asc', $filter['order_by']);
}

function test_submitted_form_list_search_columns()
{
	$search = pg_submitted_form_list_search();
	$where = pg_list_search_where(array(lang('Complete')), $search['columns'], $search['labels']);

	pg_assert_contains('forms.reference_code LIKE ?', $where['sql']);
	pg_assert_contains('forms.complete IN (', $where['sql'], 'the status through its label');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
}

function test_submitted_form_list_row()
{
	// get_relative_time() reads the site's date order.
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	if (!defined('TIME_FORMAT')) {
		define('TIME_FORMAT', 'twenty_four_hours');
	}

	$row = pg_submitted_form_list_row(array(
		'id' => '12', 'complete' => '1', 'form_name' => '<b>Form</b>', 'reference_code' => 'R&1',
		'contact_id' => '4', 'contact_name' => ' ', 'submitted_username' => null,
		'submitted_timestamp' => time(), 'last_modified_username' => 'ed', 'last_modified_timestamp' => time(),
	), true);

	pg_assert_same(12, $row['id']);
	pg_assert_same(array_keys(pg_submitted_form_list_columns()), array_keys($row['cells']), 'a cell for every column');
	pg_assert_contains('data-pg-open href="edit_submitted_form.php?id=12"', $row['cells']['custom_form']['html'], 'the name opens the form');
	pg_assert_contains('&lt;b&gt;Form&lt;/b&gt;</a>', $row['cells']['custom_form']['html']);
	pg_assert_same('chart_label', $row['cells']['custom_form']['class']);
	pg_assert_contains('edit_submitted_form.php?id=12', $row['cells']['actions']['html']);
	pg_assert_same('R&amp;1', $row['cells']['reference_code']['html']);
	pg_assert_contains('[' . lang('No Name') . ']', $row['cells']['contact']['html'], 'a contact without a name');
	pg_assert_contains('edit_contact.php?id=4', $row['cells']['contact']['html']);
	pg_assert_same('', $row['cells']['user']['html'], 'no user');
	pg_assert_false(strpos($row['cells']['submitted']['html'], lang('Unknown')), 'a visitor without an account sent it');
	pg_assert_contains(lang(array('string' => 'by {var:1}', 'vars' => array('ed'))), $row['cells']['last_modified']['html']);

	$row = pg_submitted_form_list_row(array(
		'id' => '3', 'complete' => '0', 'form_name' => 'F', 'reference_code' => '',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => 'sam',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	), false);

	pg_assert_same('', $row['cells']['contact']['html'], 'no contact, no contacts access');
	pg_assert_contains(lang('Incomplete'), $row['cells']['status']['html']);
	pg_assert_same('sam', $row['cells']['user']['html']);

	// A submission whose contact is missing or deleted reads contacts.id as
	// NULL: no empty, nameless link even with contacts access.
	$row = pg_submitted_form_list_row(array(
		'id' => '5', 'complete' => '1', 'form_name' => 'F', 'reference_code' => '',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => 'sam',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	), true);

	pg_assert_same('', $row['cells']['contact']['html'], 'no contact, contacts access');
}

function test_submitted_form_person_names_an_account_only()
{
	pg_assert_same('ed', pg_submitted_form_person('4', 'ed'));
	pg_assert_same('', pg_submitted_form_person('0', null), 'a visitor without an account sent or paid it');
	pg_assert_same('', pg_submitted_form_person(null, ''), 'a row read without the id');
	pg_assert_same(lang(array('string' => 'Deleted user #{var:1}', 'vars' => 7)), pg_submitted_form_person('7', null), 'the account was deleted since');
	pg_assert_same(lang(array('string' => 'Deleted user #{var:1}', 'vars' => 7)), pg_submitted_form_person('7', ''));
}

function test_submitted_form_list_row_names_no_unknown_editor()
{
	$record = array(
		'id' => '8', 'complete' => '1', 'form_name' => 'F', 'reference_code' => '', 'contact_id' => null, 'contact_name' => null,
		'submitted_user_id' => '0', 'submitted_username' => null, 'submitted_timestamp' => time(),
		'last_modified_user_id' => '0', 'last_modified_username' => null, 'last_modified_timestamp' => time(),
	);
	$time = get_relative_time(array('timestamp' => time()));
	$cells = pg_submitted_form_list_row($record, false)['cells'];

	pg_assert_same($time, $cells['submitted']['html'], 'the time alone');
	pg_assert_same($time, $cells['last_modified']['html'], 'the time alone');

	$cells = pg_submitted_form_list_row(array('last_modified_user_id' => '7') + $record, false)['cells'];
	pg_assert_contains(h(pg_submitted_form_person('7', null)), $cells['last_modified']['html']);
}

function test_submitted_form_list_labels_tell_forms_apart()
{
	$labels = pg_submitted_form_list_labels(array(
		array('id' => '1152', 'form_name' => 'Blog', 'page_name' => 'blog-old', 'binned' => true),
		array('id' => '1609', 'form_name' => 'Blog', 'page_name' => 'blog', 'binned' => false),
		array('id' => '1584', 'form_name' => 'Contact', 'page_name' => 'contact', 'binned' => false),
		array('id' => '1580', 'form_name' => '', 'page_name' => 'catering', 'binned' => false),
		array('id' => '1123', 'form_name' => 'Old', 'page_name' => 'old', 'binned' => true),
	));

	pg_assert_same(array('1609', '1584', '1580', '1152', '1123'), array_column($labels, 'id'), 'binned forms go last, the rest keep their order');
	pg_assert_same('Blog — blog', $labels[0]['name'], 'a repeated form name gets its page name');
	pg_assert_same('Contact', $labels[1]['name'], 'a single form name stays as it is');
	pg_assert_same('catering', $labels[2]['name'], 'a form without a name shows its page name');
	pg_assert_same('Blog — blog-old [' . lang('IN RECYCLE BIN') . ']', $labels[3]['name'], 'a binned form is marked');
	pg_assert_same('Old [' . lang('IN RECYCLE BIN') . ']', $labels[4]['name'], 'a binned form with a single name');
	pg_assert_same(true, $labels[3]['binned'], 'the binned flag is kept');
}

function test_submitted_form_list_options_keep_every_form()
{
	$options = pg_submitted_form_list_options(array(
		array('id' => '1609', 'name' => 'Blog — blog', 'binned' => false),
		array('id' => '1654', 'name' => 'Blog — blog', 'binned' => false),
		array('id' => '1584', 'name' => 'Contact & Co', 'binned' => false),
	));

	pg_assert_same(array('1609', '1654', '1584'), array_values($options), 'each form is its own option');
	pg_assert_same(array('Blog — blog', 'Blog — blog (#1654)', 'Contact &amp; Co'), array_keys($options), 'a label still equal gets the form id; labels are escaped');
}

// A field filter is a condition on the form, not a join: a check box group
// stores one row per ticked box, and a join on a filter two of them match
// listed the form twice and counted it twice.
function test_submitted_form_list_field_condition_is_one_per_form()
{
	$condition = pg_submitted_form_list_field_condition(12, 'e');

	pg_assert_same(0, preg_match('/\bJOIN\b/i', $condition['sql']), 'no join');
	pg_assert_contains('EXISTS (SELECT 1 FROM form_data', $condition['sql']);
	pg_assert_contains('(form_data.form_id = forms.id)', $condition['sql']);
	pg_assert_same(array('12', pg_list_like_pattern('e')), $condition['params']);
	pg_assert_contains(pg_submitted_form_answer_text_sql() . ' LIKE ?', $condition['sql'], 'a signature or an upload is found by its file\'s name');
}

function test_submitted_form_list_labels_number_forms_still_equal()
{
	$labels = pg_submitted_form_list_labels(array(
		array('id' => '1745', 'form_name' => 'Blog', 'page_name' => 'post-4', 'binned' => true),
		array('id' => '1778', 'form_name' => 'Blog', 'page_name' => 'post-4', 'binned' => true),
		array('id' => '1609', 'form_name' => 'Blog', 'page_name' => 'blog', 'binned' => false),
	));

	pg_assert_same('Blog — blog', $labels[0]['name'], 'a label of its own gets no id');
	pg_assert_same('Blog — post-4 [' . lang('IN RECYCLE BIN') . '] (#1745)', $labels[1]['name'], 'every form of a shared label gets its id');
	pg_assert_same('Blog — post-4 [' . lang('IN RECYCLE BIN') . '] (#1778)', $labels[2]['name'], 'the second one too');
}

function test_submitted_form_list_field_label_reads_the_label()
{
	pg_assert_same(array('text' => 'Department', 'title' => 'Department (department)'), pg_submitted_form_list_field_label('Department', 'department'), 'the label is shown, the title names the field');
	pg_assert_same(array('text' => 'doctor', 'title' => 'doctor'), pg_submitted_form_list_field_label('', 'doctor'), 'a field without a label shows its name');
	pg_assert_same('A & B', pg_submitted_form_list_field_label('<b>A &amp; B</b>', 'ab')['text'], 'markup is taken off, not escaped twice');

	$long = pg_submitted_form_list_field_label(str_repeat('consent ', 20), 'consent', 30);
	pg_assert_same(30, mb_strlen($long['text'], 'UTF-8'), 'a long label is cut');
	pg_assert_same('…', mb_substr($long['text'], -1, 1, 'UTF-8'), 'and ends with an ellipsis');
	pg_assert_true(strpos($long['title'], '(consent)') !== false, 'the title keeps the whole label and the name');
}

function test_submitted_form_import_fixed_columns()
{
	$export = pg_submitted_form_export_columns();

	pg_assert_same(12, pg_submitted_form_import_fixed_columns(array_merge($export, array('status', 'first_name'))), 'an exported file starts with the record columns');
	pg_assert_same(13, pg_submitted_form_import_fixed_columns(array_merge($export, array('quiz_score', 'status'))), 'a quiz adds its score column');
	pg_assert_same(0, pg_submitted_form_import_fixed_columns(array('status', 'first_name')), 'a hand-made file maps every column to fields');
	pg_assert_same(0, pg_submitted_form_import_fixed_columns(array('form_name', 'reference_code')), 'a part of the record columns is not the export');
}

function test_submitted_form_import_complete()
{
	pg_assert_same('0', pg_submitted_form_import_complete(lang('Incomplete')), 'the incomplete status in the panel language');
	pg_assert_same('0', pg_submitted_form_import_complete(' incomplete '), 'in English, any case');
	pg_assert_same('1', pg_submitted_form_import_complete(lang('Complete')), 'complete');
	pg_assert_same('1', pg_submitted_form_import_complete(''), 'an empty cell is complete');
}

// A file exported from a panel in any offered language comes back in every
// other one. A new language fails here until its two words are added to
// pg_submitted_form_import_status_words().
function test_submitted_form_import_complete_reads_every_panel_language()
{
	foreach (array_keys(pg_software_languages()) as $code) {
		foreach (array('Complete' => '1', 'Incomplete' => '0') as $status => $complete) {
			$word = ($code === 'en') ? $status : lang(array('string' => $status, 'language' => (string) $code, 'if_known' => true));

			pg_assert_true(is_string($word) && ($word !== ''), $code . ' has a word for ' . $status);
			pg_assert_same($complete, pg_submitted_form_import_complete($word), $code . ': ' . $word);
			pg_assert_same($complete, pg_submitted_form_import_complete(' ' . mb_strtoupper((string) $word, 'UTF-8') . ' '), $code . ': ' . $word . ' in capitals');
			pg_assert_same($complete, pg_submitted_form_import_complete(pg_transliterate_to_ascii($word)), $code . ': ' . $word . ' without its accents');
		}
	}
}

function test_submitted_form_import_complete_does_not_guess_another_word()
{
	foreach (array('Pending', 'Beklemede', 'Not complete', '0', '1') as $word) {
		pg_assert_same(null, pg_submitted_form_import_complete($word), $word . ' is no status');
	}

	$import = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_submitted_forms.php');
	pg_assert_true(strpos($import, 'is not Complete or Incomplete') !== false, 'the import names the cell');
}

function test_submitted_form_import_value_converts_dates()
{
	pg_assert_same('2026-12-20', pg_submitted_form_import_value('2026-12-20', 'date'), 'the export ISO date stays');
	pg_assert_same('1990-12-15', pg_submitted_form_import_value('15/12/1990', 'date'), 'the site order is read');
	pg_assert_same('1990-12-15', pg_submitted_form_import_value('15.12.1990', 'date'), 'the dotted date is read');
	pg_assert_same(null, pg_submitted_form_import_value('31.02.2026', 'date'), 'no real date is refused');
	pg_assert_same(null, pg_submitted_form_import_value('soon', 'date'), 'text is refused');
	pg_assert_same('', pg_submitted_form_import_value('  ', 'date'), 'an empty cell stays empty');

	pg_assert_same('2026-12-20 17:05', pg_submitted_form_import_value('2026-12-20 17:05', 'date and time'), 'the export date and time stays');
	pg_assert_same('2026-12-20 17:05', pg_submitted_form_import_value('2026-12-20T17:05', 'date and time'), 'the ISO T form');
	pg_assert_same('1990-12-15 17:05', pg_submitted_form_import_value('15.12.1990 5:05 PM', 'date and time'), 'a site date with a 12-hour time');
	pg_assert_same(null, pg_submitted_form_import_value('15.12.1990', 'date and time'), 'a date without a time is refused');
	pg_assert_same(null, pg_submitted_form_import_value('15.12.1990 25:00', 'date and time'), 'an impossible time is refused');

	pg_assert_same('17:05', pg_submitted_form_import_value('17:05:00', 'time'), 'the export time');
	pg_assert_same('17:05', pg_submitted_form_import_value('5:05 PM', 'time'), 'a 12-hour time');
	pg_assert_same(null, pg_submitted_form_import_value('noon', 'time'), 'text is no time');

	pg_assert_same(' as is ', pg_submitted_form_import_value(' as is ', 'text box'), 'other types are left as they are');
}

function test_submitted_form_list_columns_keep_the_sort_codes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$columns = pg_list_table_columns(pg_submitted_form_list_columns());

	pg_assert_same(array('custom_form', 'reference_code', 'status', 'contact', 'user', 'form_editor', 'submitted', 'last_modified'), array_keys(pg_list_table_sort_columns($columns)), 'a kept sort still names its column');
	pg_assert_same(false, $columns['custom_form']['hideable'], 'the form name is never hidden');
	pg_assert_same("TRIM(CONCAT_WS(' ', contacts.last_name, contacts.first_name))", $columns['contact']['sort'], 'the contact sorts by last name, then first name');
	pg_assert_false($columns['actions']['sortable']);
}

function test_submitted_form_list_is_a_driver_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$definition = pg_list_table_definition('view_submitted_forms');

	pg_assert_same('includes/fn/submitted_form_list.php', $definition['file']);
	pg_assert_same('pg_submitted_form_list_source', $definition['source']);
	pg_assert_true(function_exists($definition['source']), 'the source function is in its file');
	pg_assert_same(null, pg_submitted_form_list_source(array('id' => 4, 'role' => 3, 'manage_forms' => false), array()), 'a user who does not manage forms may not open the list');
}

// A designed form's fee: the Payment column only once the fee columns exist,
// after Status and never sorted, so the kept sort codes stay as they were.
function test_submitted_form_list_payment_column()
{
	pg_assert_false(array_key_exists('payment', pg_submitted_form_list_columns()), 'no fee columns: no Payment column');

	$columns = pg_submitted_form_list_columns(true);
	$keys = array_keys($columns);
	pg_assert_same(array_search('status', $keys) + 1, array_search('payment', $keys), 'right after Status');
	pg_assert_same('badge', $columns['payment']['kind']);
	pg_assert_false(isset($columns['payment']['sort']), 'not sorted');
}

// The badge: nothing for a record without a fee order, Unpaid or Paid.
function test_submitted_form_list_payment_cell()
{
	pg_assert_same('', pg_submitted_form_list_payment_badge(array('order_id' => 0, 'paid_at' => 0)), 'no fee');
	pg_assert_contains(lang('Unpaid'), pg_submitted_form_list_payment_badge(array('order_id' => '7', 'paid_at' => '0')));
	pg_assert_contains(lang('Paid'), pg_submitted_form_list_payment_badge(array('order_id' => '7', 'paid_at' => '1700000000')));
	pg_assert_contains(lang('Unpaid'), pg_submitted_form_list_payment_badge(array('order_id' => '7', 'paid_at' => '1700000000', 'fee_ended' => 'taken_back')));
	pg_assert_contains(h(lang('Refunded')), pg_submitted_form_list_payment_badge(array('order_id' => '7', 'paid_at' => '1700000000', 'fee_ended' => 'refunded')));
	pg_assert_contains(h(lang('Cancelled')), pg_submitted_form_list_payment_badge(array('order_id' => '7', 'paid_at' => '0', 'fee_ended' => 'cancelled')));
	pg_assert_contains("pg_form_payment_ended_sql('forms') . ' AS fee_ended'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php'), 'the list reads how the order ended');

	$record = array(
		'id' => '3', 'complete' => '1', 'form_name' => 'F', 'reference_code' => 'R',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => '',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	);
	pg_assert_same(array_keys(pg_submitted_form_list_columns()), array_keys(pg_submitted_form_list_row($record, false)['cells']), 'a record read without the fee columns has no Payment cell');

	$row = pg_submitted_form_list_row($record + array('order_id' => '7', 'paid_at' => '0'), false);
	pg_assert_same(array_keys(pg_submitted_form_list_columns(true)), array_keys($row['cells']), 'a cell for every column with the fee columns');
	pg_assert_contains(lang('Unpaid'), $row['cells']['payment']['html']);
}

// The Unpaid filter, in the simple and the advanced view alike, only once
// the fee columns exist.
function test_submitted_form_list_unpaid_filter()
{
	pg_assert_same(pg_form_payment_unpaid_where('forms'), pg_submitted_form_list_payment_condition(array('payment' => 'unpaid'), true));
	pg_assert_same('', pg_submitted_form_list_payment_condition(array('payment' => 'unpaid'), false), 'no fee columns: no filter');
	pg_assert_same('', pg_submitted_form_list_payment_condition(array('payment' => 'any'), true), 'any');
	pg_assert_same('', pg_submitted_form_list_payment_condition(array(), true), 'unset');
	pg_assert_same('', pg_submitted_form_list_payment_condition(array('payment' => array('unpaid')), true), 'not text');
}

// Not answered: a submission sent whole that nobody answered; the last 24
// hours: submitted within a day. Both together are the dashboard's Reply row.
function test_submitted_form_list_not_answered_and_recent_filters()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

	$unanswered = pg_submitted_form_list_unanswered_sql();
	pg_assert_contains("(forms.complete = '1')", $unanswered, 'a saved form waits for nobody');
	pg_assert_contains('(NOT ' . pg_form_answered_sql('forms') . ')', $unanswered, 'the one condition for answered');
	pg_assert_same('(forms.submitted_timestamp >= 1699913600)', pg_submitted_form_list_recent_sql(1700000000));

	submitted_form_list_test_state(array('date_type' => 'submitted', 'answered' => 'no', 'recent' => '1'));
	pg_submitted_form_list_defaults(array());
	$filter = pg_submitted_form_list_filter(array('role' => 2, 'id' => 1));

	pg_assert_contains($unanswered, $filter['where'], 'Not answered on');
	pg_assert_true(preg_match('/\(forms\.submitted_timestamp >= (\d+)\)/', $filter['where'], $match) === 1, 'the last 24 hours on');
	pg_assert_true(abs((int) $match[1] - (time() - 86400)) <= 5, 'a day before now');
	pg_assert_same(substr_count($filter['where'], '?'), count($filter['params']), 'no value added');

	submitted_form_list_test_state(array('date_type' => 'submitted', 'answered' => 'any', 'recent' => '0'));
	pg_submitted_form_list_defaults(array());
	$filter = pg_submitted_form_list_filter(array('role' => 2, 'id' => 1));

	pg_assert_same('WHERE (forms.submitted_timestamp >= ?) AND (forms.submitted_timestamp <= ?)', $filter['where'], 'both off');
}

// The pill Answered beside the row's state.
function test_submitted_form_list_answered_pill()
{
	$record = array(
		'id' => '8', 'complete' => '1', 'form_name' => 'F', 'reference_code' => '',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => 'sam',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	);

	$status = pg_submitted_form_list_row($record + array('answered' => '1'), false)['cells']['status']['html'];
	pg_assert_contains('<span class="pg-pill pg-tone-teal">' . h(lang('Complete')) . '</span>', $status);
	pg_assert_contains('<span class="pg-pill pg-tone-blue">' . h(lang('Answered')) . '</span>', $status);

	pg_assert_false(strpos(pg_submitted_form_list_row($record + array('answered' => '0'), false)['cells']['status']['html'], lang('Answered')) !== false, 'not answered: no pill');
	pg_assert_false(strpos(pg_submitted_form_list_row($record, false)['cells']['status']['html'], lang('Answered')) !== false, 'read without the column: no pill');
}

// Submitted forms whose page is gone or no longer a form page get their
// own picker entry: the form's name (else the page's), the reason, and the
// page id when the name is taken (#9027).
function test_submitted_form_list_gone_labels()
{
	$listed = array(array('id' => '5', 'name' => 'Blog Posts', 'binned' => false));
	$gone = pg_submitted_form_list_gone_labels(array(
		array('id' => '40', 'form_name' => 'Events', 'page_name' => '', 'page_exists' => false),
		array('id' => '41', 'form_name' => '', 'page_name' => 'old-forum', 'page_exists' => true),
		array('id' => '42', 'form_name' => '', 'page_name' => '', 'page_exists' => false),
		array('id' => '43', 'form_name' => 'Topics', 'page_name' => '', 'page_exists' => false),
		array('id' => '44', 'form_name' => 'Topics', 'page_name' => '', 'page_exists' => false),
	), $listed);

	$deleted = ' [' . lang('PAGE DELETED') . ']';

	pg_assert_same(array(
		array('id' => '40', 'name' => 'Events' . $deleted, 'binned' => false, 'gone' => true),
		array('id' => '41', 'name' => 'old-forum [' . lang('NOT A FORM PAGE') . ']', 'binned' => false, 'gone' => true),
		array('id' => '42', 'name' => lang('Custom Form') . $deleted, 'binned' => false, 'gone' => true),
		array('id' => '43', 'name' => 'Topics' . $deleted . ' (#43)', 'binned' => false, 'gone' => true),
		array('id' => '44', 'name' => 'Topics' . $deleted . ' (#44)', 'binned' => false, 'gone' => true),
	), $gone);

	$taken = pg_submitted_form_list_gone_labels(array(array('id' => '7', 'form_name' => 'X', 'page_name' => '', 'page_exists' => false)), array(array('id' => '3', 'name' => 'X' . $deleted)));
	pg_assert_same('X' . $deleted . ' (#7)', $taken[0]['name'], 'a name a listed form already has');
	pg_assert_same(array(), pg_submitted_form_list_gone_labels(array(), $listed), 'none');
}

// [All] counts the forms of every entry offered, the gone ones too, and a
// remembered gone form stays picked (the rows action settles it the same
// way) (#9027).
function test_submitted_form_list_total_and_gone_pick()
{
	$forms = array(
		array('id' => '5', 'name' => 'A', 'binned' => false),
		array('id' => '9', 'name' => 'B', 'binned' => true),
		array('id' => '40', 'name' => 'C', 'binned' => false, 'gone' => true),
	);
	$counts = array('5' => 8, '9' => 2, '40' => 104, '77' => 1);

	pg_assert_same(114, pg_submitted_form_list_total($forms, $counts), 'a page id no entry offers (out of the user\'s reach) is not counted');
	pg_assert_same(0, pg_submitted_form_list_total(array(array('id' => '6', 'name' => 'D')), $counts), 'a form with no submissions');

	submitted_form_list_test_state(array('custom_form' => '40'));
	pg_submitted_form_list_defaults($forms);
	pg_assert_same('40', $_SESSION['software']['forms']['view_submitted_forms']['custom_form']);
}

// Every record's field cells follow the heading list: a value is never
// printed under another field's heading, a field without a value is an
// empty cell, a check box group's rows are joined, and a value of a field
// that is no column is left out.
// A signature's row holds only its file's id, so the answer is the file's
// name wherever the list or the export reads the answers.
function test_submitted_form_answers_name_a_signatures_file()
{
	$sql = pg_submitted_form_answer_text_sql();
	pg_assert_contains('form_data.file_id > 0', $sql, 'a row that holds a file');
	pg_assert_contains('SELECT files.name FROM files WHERE files.id = form_data.file_id', $sql);
	pg_assert_contains('form_data.data)', $sql, 'any other row keeps its value');

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	$cells = substr($list, strpos($list, 'function pg_submitted_form_answer_cells('), 1200);
	pg_assert_contains("pg_submitted_form_answer_text_sql() . ' AS data", $cells, 'the list\'s answer columns');
	pg_assert_contains('pg_submitted_form_answer_text_sql() . " AS data FROM form_data', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_submitted_forms.php'), 'the export');
}

function test_submitted_form_export_row_follows_headings()
{
	$fields = array(
		array('id' => '30', 'name' => 'email'),
		array('id' => '7', 'name' => 'colours'),
		array('id' => '12', 'name' => 'note'),
	);
	$values = array(
		'12' => array('Hello'),
		'7' => array('red', 'blue'),
		'99' => array('dropped'),
	);

	pg_assert_same(array('', 'red, blue', 'Hello'), pg_submitted_form_export_row($fields, $values));
	pg_assert_same(array(), pg_submitted_form_export_row(array(), $values), 'no field columns');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	pg_assert_true(strpos($source, 'pg_submitted_form_export_row($export_fields') !== false, 'the export prints rows against the heading list');
	pg_assert_true(strpos($source, 'LEFT JOIN form_data') === false, 'no second field query whose order could differ from the headings');

	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	pg_assert_true(strpos($list, 'ORDER BY sort_order, id') !== false, 'equal sort orders settled by id');
}

// The search box finds a submission by what the visitor wrote in it.
function test_submitted_form_list_search_reads_the_answers()
{
	$search = pg_submitted_form_list_search();
	$where = pg_list_search_where(array('ayse@example.com'), $search['columns'], $search['labels'], '');

	pg_assert_contains('FROM form_data', $where['sql']);
	pg_assert_contains('form_data.form_id <=> forms.id', $where['sql'], 'the row\'s own answers');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
}

// An empty list whose dates leave older submissions out says so and offers
// them all.
function test_submitted_form_list_older_empty()
{
	$start = mktime(0, 0, 0, 11, 22, 2026);
	$now = mktime(12, 0, 0, 12, 23, 2026);

	pg_assert_same('', pg_submitted_form_list_older_empty(0, $start, $now, 'T1'), 'no submission at all');
	pg_assert_same('', pg_submitted_form_list_older_empty($start, $start, $now, 'T1'), 'nothing before the dates');

	$html = pg_submitted_form_list_older_empty(mktime(9, 0, 0, 3, 5, 2026), $start, $now, 'T1');
	pg_assert_contains('start_month=3&amp;start_day=5&amp;start_year=2026&amp;stop_month=12&amp;stop_day=23&amp;stop_year=2026', $html);
	pg_assert_contains('list_tab=T1', $html);
}

function submitted_form_list_test_choice($options, $type = 'radio button', $rules = '')
{
	$rows = array();
	foreach ($options as $value => $label) {
		$rows[] = is_array($label) ? $label : array('label' => (string) $label, 'value' => (string) $value);
	}

	return array('type' => $type, 'rules' => $rules, 'options' => $rows);
}

// "Satisfied" listed the "Dissatisfied" answers too, and 1 on a 0 to 10
// scale every 10.
function test_submitted_form_list_filter_names_an_option()
{
	$fields = array(
		array('id' => '5', 'page_id' => '30', 'name' => 'mood', 'label' => 'Mood', 'form_name' => 'Survey')
			+ submitted_form_list_test_choice(array('Satisfied' => 'Satisfied', 'Dissatisfied' => 'Dissatisfied')),
		array('id' => '9', 'page_id' => '31', 'name' => 'mood', 'label' => 'Mood', 'form_name' => 'Survey')
			+ submitted_form_list_test_choice(array('S' => 'Satisfied')),
	);
	$boxes = pg_submitted_form_list_field_boxes(array('30', '31'), $fields);
	$filters = pg_submitted_form_list_field_filters($boxes, array('form_field_5' => ' satisfied'));

	pg_assert_same(array('5', 'Satisfied', 'Dissatisfied'), $filters['30']['params'], 'the option itself, without case, never the other one');
	pg_assert_same(array('9', 'S'), $filters['31']['params'], 'on another page by that page\'s stored value');
	pg_assert_same(false, strpos($filters['30']['sql'][0], 'LIKE'), 'no part match');

	foreach ($filters as $filter) {
		pg_assert_same(substr_count($filter['sql'][0], '?'), count($filter['params']));
	}

	$filters = pg_submitted_form_list_field_filters($boxes, array('form_field_5' => 'satis'));
	pg_assert_same(array('5', pg_list_like_pattern('satis')), $filters['30']['params'], 'any other text is searched inside the answers');
}

function test_submitted_form_list_named_option()
{
	$named = function ($options, $value, $type = 'radio button', $rules = '') {
		$named = pg_submitted_form_list_named_option(submitted_form_list_test_choice($options, $type, $rules), $value);
		return ($named === null) ? null : $named['values'];
	};

	$scale = array_combine(range(0, 10), range(0, 10));
	pg_assert_same(array('1'), $named($scale, '1'), 'an option that is a number');
	pg_assert_same(array('0'), $named($scale, '0'));
	pg_assert_same(null, $named($scale, '01'), 'read as text, not by its value');
	pg_assert_same(array('Red'), $named(array('Red' => 'Red', 'Dark red' => 'Dark red'), 'red', 'check box'));
	pg_assert_same(array('a', 'b'), $named(array('a' => 'Same', 'b' => 'Same', 'c' => 'Else'), 'same'), 'two options of one text');
	pg_assert_same(array('yes'), $named(array('Yes' => 'Yes', 'yes' => 'yes'), 'yes'), 'the same spelling first');
	pg_assert_same(null, $named(array('' => 'Choose…', 'a' => 'A'), 'Choose…'), 'an option without a value is no answer');
	pg_assert_same(null, $named(array('' => ''), ''), 'no text names nothing');
	pg_assert_same(null, $named(array('a' => 'A'), 'a', 'text box'), 'a text box has no options');
	pg_assert_same(null, $named(array('Happy' => 'Happy'), 'Satisfied'), 'the name an option had is searched inside the answers');

	pg_assert_same(array('Iğdır'), $named(array('Iğdır' => 'Iğdır'), 'ığdır'), 'Turkish');
	pg_assert_same(array('Iğdır'), $named(array('Iğdır' => 'Iğdır'), 'IĞDIR'));
	pg_assert_same(array('İstanbul'), $named(array('İstanbul' => 'İstanbul'), 'istanbul'));
	pg_assert_same(array('schon'), $named(array('schon' => 'schon', 'schön' => 'schön'), 'Schon'), 'German: an accent is another word');
	pg_assert_same(array('Straße'), $named(array('Straße' => 'Straße'), 'STRASSE'));
	pg_assert_same(array('Masse'), $named(array('Maße' => 'Maße', 'Masse' => 'Masse'), 'masse'), 'ss before ß');
	pg_assert_same(array('Οδός'), $named(array('Οδός' => 'Οδός'), 'ΟΔΌΣ'), 'Greek: the final sigma');
}

function test_submitted_form_list_named_other_option()
{
	$choice = submitted_form_list_test_choice(array('friend' => 'A friend'), 'check box', '{"other":{"label":"Something else","earlier":["100% other"]}}');
	$named = pg_submitted_form_list_named_option($choice, 'something ELSE');
	pg_assert_same(array('Something else', '100% other'), $named['values']);

	$condition = pg_submitted_form_list_field_condition(12, 'something ELSE', false, $named);
	pg_assert_same(array('12', 'Something else', '100% other', 'Something else: %', '100\\% other: %', 'friend'), $condition['params'], 'with a typed text or none, today\'s text and the one before');
	pg_assert_same(substr_count($condition['sql'], '?'), count($condition['params']));
	pg_assert_same($named, pg_submitted_form_list_named_option($choice, '100% Other'), 'named by the text it had too');
	pg_assert_same(null, pg_submitted_form_list_named_option($choice, 'Radio'), 'a typed text is searched inside the answers');
}

// The Excel export wrote a scale's 7 and a date as text: no average, no sort.
function test_submitted_form_export_types_by_place()
{
	$scale = '{"kind":{"is":"scale","from":0,"to":10}}';
	$fields = pg_submitted_form_export_merge(array('30', '31'), array(
		array('id' => '1', 'page_id' => '30', 'name' => 'score', 'type' => 'radio button', 'rules' => $scale),
		array('id' => '2', 'page_id' => '30', 'name' => 'stars', 'type' => 'radio button', 'rules' => '{"kind":{"is":"rating","count":5}}'),
		array('id' => '3', 'page_id' => '30', 'name' => 'colour', 'type' => 'radio button', 'rules' => ''),
		array('id' => '4', 'page_id' => '30', 'name' => 'day', 'type' => 'date', 'rules' => null),
		array('id' => '5', 'page_id' => '30', 'name' => 'submitted', 'type' => 'text box', 'rules' => ''),
		array('id' => '6', 'page_id' => '30', 'name' => 'contact', 'type' => 'radio button', 'rules' => $scale),
		array('id' => '7', 'page_id' => '31', 'name' => 'score', 'type' => 'radio button', 'rules' => $scale),
		array('id' => '8', 'page_id' => '31', 'name' => 'contact', 'type' => 'text box', 'rules' => ''),
	));
	$types = pg_submitted_form_export_types(true, $fields);
	$fixed = pg_submitted_form_export_columns();

	pg_assert_same('date', $types[array_search('submitted', $fixed, true)], 'the record\'s own dates');
	pg_assert_same(array('number', 'number', 'number', 'text', 'date', 'text', 'text'), array_slice($types, count($fixed)),
		'the quiz score, a scale, a rating, a choice, a date; a text box stays text whatever its name, a column that is a text box on another page too');
	pg_assert_same(count($fixed) + count($fields), count(pg_submitted_form_export_types(false, $fields)), 'a type for every column');

	$cell = function ($field, $data) {
		return pg_submitted_form_answer_cell($field, array($field['id'] => array(array('data' => $data, 'type' => 'standard'))))['export'];
	};
	pg_assert_same(array('type' => 'number', 'value' => 7), $cell($fields[0], '7'), '"Export this view to Excel" too');
	pg_assert_same(array('type' => 'number', 'value' => 0), $cell($fields[0], '0'));
	pg_assert_same(array('type' => 'text', 'value' => 'none'), $cell($fields[0], 'none'), 'an answer that is no number');
	pg_assert_same(array('type' => 'text', 'value' => '0532'), $cell($fields[4], '0532'), 'a phone number keeps its first 0');
	pg_assert_same(array('type' => 'text', 'value' => '=1+1'), $cell($fields[4], '=1+1'));
}

function test_submitted_form_export_number_field_is_a_number()
{
	$fields = pg_submitted_form_export_merge(array('30', '31'), array(
		array('id' => '1', 'page_id' => '30', 'name' => 'meals', 'type' => 'text box', 'rules' => '', 'collection_kind' => 'number'),
		array('id' => '2', 'page_id' => '30', 'name' => 'phone', 'type' => 'text box', 'rules' => '', 'collection_kind' => ''),
		array('id' => '3', 'page_id' => '30', 'name' => 'weight', 'type' => 'text box', 'rules' => '', 'collection_kind' => 'number'),
		array('id' => '4', 'page_id' => '31', 'name' => 'weight', 'type' => 'text box', 'rules' => '', 'collection_kind' => ''),
	));
	pg_assert_same(array('number', 'text', 'text'), array_column($fields, 'excel'), 'a Number field, a text box, a column that is a text box on another page');

	$cell = function ($data) use ($fields) {
		return pg_submitted_form_answer_cell($fields[0], array('1' => array(array('data' => $data, 'type' => 'standard'))))['export'];
	};
	pg_assert_same(array('type' => 'number', 'value' => 120), $cell('120'));
	pg_assert_same(array('type' => 'number', 'value' => 12.5), $cell('12.5'));
	pg_assert_same(array('type' => 'number', 'value' => -3), $cell('-3'));
	pg_assert_same(array('type' => 'text', 'value' => 'about ten'), $cell('about ten'), 'an older answer that is no number');
	pg_assert_same(array('type' => 'text', 'value' => '12345678901234567'), $cell('12345678901234567'), 'more digits than Excel holds');
	pg_assert_contains("collection_kind", _submitted_form_test_function_source('pg_submitted_form_export_fields'), 'the kind is read');
}

function _submitted_form_test_function_source($name)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	$start = strpos($source, 'function ' . $name . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_submitted_form_filter_finds_a_date_as_the_list_shows_it()
{
	$box = function ($type) {
		return array(array('id' => '12', 'page_id' => '30', 'fields' => array('30' => '12'), 'choices' => array('30' => array('type' => $type, 'rules' => '', 'options' => array()))));
	};
	$params = function ($type, $value) use ($box) {
		return pg_submitted_form_list_field_filters($box($type), array('form_field_12' => $value))['30']['params'];
	};
	$shown = prepare_form_data_for_output('2026-12-26', 'date', false);

	pg_assert_same(array('12', '%' . $shown . '%', '%2026-12-26%'), $params('date', $shown));
	pg_assert_same(array('12', '%' . $shown . '%', '%2026-12-26%'), $params('date and time', $shown), 'the whole day');
	pg_assert_same(array('12', '%14:30%'), $params('time', '14:30'), 'a time stored as it is typed');
	pg_assert_same(array('12', '%2026-12%'), $params('date', '2026-12'), 'a part of a date is searched as typed');
	pg_assert_same(array('12', '%' . $shown . '%'), $params('text box', $shown), 'a text box is text');

	$shown = prepare_form_data_for_output('2026-12-26 14:30', 'date and time', false);
	pg_assert_same('%2026-12-26 14:30%', $params('date and time', $shown)[2]);
	pg_assert_same('%14:30%', $params('time', '2:30 PM')[2]);
}
