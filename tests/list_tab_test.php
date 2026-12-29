<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filters a list screen was drawn with
 * (includes/fn/list_tab.php): one browser with the same list open in two
 * tabs keeps one session, so each tab names its own filters by a key.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

function test_list_tab_each_tab_finds_its_own_filters()
{
	unset($_SESSION['software']['list_tabs']);

	$first = pg_list_tab_keep('some_list', array('custom_form' => '7'));
	$second = pg_list_tab_keep('some_list', array('custom_form' => '9'));

	pg_assert_true($first !== $second, 'other filters, another key');
	pg_assert_same(array('custom_form' => '7'), pg_list_tab_state('some_list', $first));
	pg_assert_same(array('custom_form' => '9'), pg_list_tab_state('some_list', $second));
	pg_assert_same($first, pg_list_tab_keep('some_list', array('custom_form' => '7')), 'the same filters keep their key');
	pg_assert_same(null, pg_list_tab_state('other_list', $first), 'a key belongs to its list');
	pg_assert_same(null, pg_list_tab_state('some_list', 'nothing'));
	pg_assert_same(null, pg_list_tab_state('some_list', array($first)), 'a key sent as an array');
}

function test_list_tab_keeps_the_latest_and_no_request_leftovers()
{
	unset($_SESSION['software']['list_tabs']);

	$first = pg_list_tab_keep('some_list', array('n' => 0, 'token' => 'secret', 'submit_data' => 'Delete Forms', 'list_tab' => 'x'));
	pg_assert_same(array('n' => 0), pg_list_tab_state('some_list', $first), 'only the filters');

	for ($i = 1; $i < 20; $i++) {
		pg_list_tab_keep('some_list', array('n' => $i));
	}

	pg_assert_same($first, pg_list_tab_keep('some_list', array('n' => 0)), 'used again: the newest');
	pg_list_tab_keep('some_list', array('n' => 20));
	pg_assert_same(array('n' => 0), pg_list_tab_state('some_list', $first));
	pg_assert_same(20, count($_SESSION['software']['list_tabs']['some_list']));
}

function test_list_tab_posted_reads_the_selection_then_the_list()
{
	pg_assert_same('abc', pg_list_tab_posted('{"condition":{"search":"","params":{"list_tab":"abc"}},"except":[],"as_of":5}', ''));
	pg_assert_same('def', pg_list_tab_posted('{"ids":[1,2]}', '{"list_tab":"def"}'));
	pg_assert_same('', pg_list_tab_posted('{"ids":[1,2]}', null));
	pg_assert_same('', pg_list_tab_posted('x', '{"list_tab":["def"]}'));
}

function list_tab_test_range($month)
{
	return array(
		'range_picked' => true,
		'start_month' => $month, 'start_day' => '1', 'start_year' => '2026',
		'stop_month' => $month, 'stop_day' => '20', 'stop_year' => '2026');
}

// The next rows and the Excel file of the first tab come from the range that
// tab shows, and the range the second tab picked last stays the kept one.
function test_list_tab_commissions_of_the_first_tab_keep_their_range()
{
	unset($_SESSION['software']['list_tabs']);
	$user = array('id' => 1, 'role' => 0);

	$_SESSION['software']['ecommerce']['view_commissions'] = list_tab_test_range('3');
	$first = pg_commission_list_source($user, array());

	$_SESSION['software']['ecommerce']['view_commissions'] = list_tab_test_range('6');
	$second = pg_commission_list_source($user, array());
	pg_assert_true($first['params'] !== $second['params']);

	$rows = pg_commission_list_source($user, $first['params_out']);
	pg_assert_same($first['params'], $rows['params'], 'the first tab\'s range');
	pg_assert_same('6', $_SESSION['software']['ecommerce']['view_commissions']['start_month'], 'the kept range is not touched');

	unset($_SESSION['software']['ecommerce']['view_commissions']);
}

// Every action of the Forms list names the filters of the page it is on.
function test_list_tab_forms_list_sends_its_key()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	$delete = file_get_contents(PG_FUNCTIONS_DIR . '/delete_submitted_forms.php');

	pg_assert_same(3, substr_count($screen, 'pg_list_tab_field($list_tab)'), 'Export and Delete All, the chooser, the advanced filters');
	pg_assert_contains("pg_list_tab_state('view_submitted_forms', \$_REQUEST['list_tab'] ?? '')", $screen);
	pg_assert_contains('name="list_params"', $screen);
	pg_assert_contains('pg_list_tab_posted(', $delete);
	pg_assert_true(strpos($delete, 'pg_list_tab_posted(') < strpos($delete, 'pg_submitted_form_list_selected_ids($user'), 'before the selection is read');
}

// The Contacts list deletes, merges, exports and selects by its page's filters.
function test_list_tab_contacts_list_sends_its_key()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_contacts.php');

	pg_assert_same(3, substr_count($screen, 'pg_list_tab_field($list_tab)'), 'Export with Delete All and Merge, the chooser, the advanced filters');
	pg_assert_contains("pg_list_tab_state('view_contacts', \$_REQUEST['list_tab'] ?? '')", $screen);
	pg_assert_same(2, substr_count($screen, 'if ($list_tab_state === null) {'), 'Delete All and Merge refuse unknown filters');
	pg_assert_contains("array('filter' => $" . "filter, 'list_tab' => $" . "list_tab))) . '\" />", $screen, 'the selection names them');
	pg_assert_true(strpos($edit, 'pg_list_tab_posted(') < strpos($edit, 'pg_contact_list_selected_ids($user'), 'before the selection is read');
}

// The Contacts list's source in a process of its own, with the queries it
// makes answered here: groups 7 and 9, and contacts from 2025 on.
function list_tab_test_contacts_run($body)
{
	if (!function_exists('proc_open')) {
		return null;
	}

	// A module root whose files are the real ones, but the contact form's:
	// that one reads the groups over its own connection.
	$root = tempnam(sys_get_temp_dir(), 'pglisttab');
	unlink($root);
	mkdir($root . '/includes/fn', 0700, true);
	mkdir($root . '/includes/forms');
	$name_files = array();

	foreach (array('name_search', 'name_search_rules') as $module) {
		$name_files[] = $root . '/includes/fn/' . $module . '.php';
		file_put_contents(end($name_files), '<?php require_once(' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php', true) . ');');
	}

	$files = array($root . '/includes/forms/contact_form.php');
	file_put_contents($files[0], '<?php function pg_contact_form_groups($user) { return array(); }');

	foreach (array('list_paging', 'list_period', 'output', 'list_tab', 'list_table', 'erp_settled', 'counter_sale', 'sms', 'contact_list_edit', 'contact_list') as $module) {
		$files[] = $root . '/includes/fn/' . $module . '.php';
		file_put_contents(end($files), '<?php require_once(' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php', true) . ');');
	}

	$file = $files[] = $root . '/run.php';
	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export($root, true) . ');' . "\n"
		. 'define("PG_INIT_LOADED", true); define("PG_FUNCTIONS_LOADED", true); define("AFFILIATE_PROGRAM", false); define("DATE_FORMAT", "month_day");' . "\n"
		. <<<'PHP'
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('UTC');
$_SESSION = array();
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return false; }
function pg_contact_company_length() { return 50; }
function pg_contact_postcode_length() { return 10; }
function pg_tax_number_length() { return 20; }
function validate_contacts_access($user, $only_return = false) { return true; }
function validate_contact_group_access($user, $id) { return true; }
function db_value($sql) { return (strpos($sql, 'MIN(timestamp)') !== false) ? '1735689600' : '1'; }
function db_items($sql) { return (strpos($sql, 'FROM contact_groups') !== false) ? array(array('id' => '7', 'name' => 'A'), array('id' => '9', 'name' => 'B')) : array(); }
foreach (array('list_paging', 'list_period', 'output', 'contact_list') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}
$user = array('id' => 1, 'role' => 0);
$out = array();

PHP
		. $body . "\n" . 'echo "\nOUT" . json_encode($out);';
	file_put_contents($file, $script);

	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	$printed = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($process);
	array_map('unlink', $files);
	array_map('unlink', $name_files);

	foreach (array('/includes/forms', '/includes/fn', '/includes', '') as $folder) {
		rmdir($root . $folder);
	}

	$at = strrpos($printed, 'OUT');
	$out = ($at === false) ? null : json_decode(substr($printed, $at + 3), true);
	pg_assert_true(is_array($out), 'the run answers: ' . $printed);

	return $out;
}

// The next rows and the Excel file of the first tab come from the group that
// tab shows, and the group the second tab picked last stays the kept one.
function test_list_tab_contacts_of_the_first_tab_keep_their_filters()
{
	$out = list_tab_test_contacts_run(<<<'PHP'
$_SESSION['software']['view_contacts'] = array('contact_group' => '7', 'show_contact_groups' => true);
$first = pg_contact_list_source($user, array('filter' => 'default'));
$_SESSION['software']['view_contacts'] = array('contact_group' => '9');
$second = pg_contact_list_source($user, array('filter' => 'default'));
$kept = $_SESSION['software']['view_contacts'];
$rows = pg_contact_list_source($user, $first['params_out']);

foreach (array('first' => $first, 'second' => $second, 'rows' => $rows) as $name => $source) {
	$out[$name] = array($source['where'], $source['params'], isset($source['columns']['groups']));
}

$out['key'] = array($first['params_out'], $rows['params_out']);
$out['untouched'] = ($_SESSION['software']['view_contacts'] === $kept);
$unknown = pg_contact_list_source($user, array('filter' => 'default', 'list_tab' => 'unknown'));
$out['unknown'] = array($unknown['where'], $unknown['params'], isset($unknown['columns']['groups']));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_true($out['first'] !== $out['second'], 'two groups, two lists');
	pg_assert_same($out['first'], $out['rows'], 'the first tab\'s group and its groups column');
	pg_assert_same($out['key'][0], $out['key'][1], 'the rows keep the key of their page');
	pg_assert_true($out['untouched'], 'the kept filters are not touched');
	pg_assert_same($out['second'], $out['unknown'], 'an unknown key lists by the kept filters');
}

// A cell changed in place in the first tab answers with the row drawn from the
// group that tab shows: the edit address names the tab's filters.
function test_list_tab_contacts_quick_edit_draws_from_its_own_tab()
{
	$out = list_tab_test_contacts_run(<<<'PHP'
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list_edit.php');
function pg_list_table_record_row(array $source, $id) { $GLOBALS['drawn'] = $source; return null; }
function pg_list_table_edit_answer($row, $key, array $also = array()) { return array(); }
$_SESSION['software']['view_contacts'] = array('contact_group' => '7');
$first = pg_contact_list_source($user, array('filter' => 'default'));
$_SESSION['software']['view_contacts'] = array('contact_group' => '9');
$second = pg_contact_list_source($user, array('filter' => 'default'));
$kept = $_SESSION['software']['view_contacts'];
parse_str((string) parse_url($first['edit']['url'], PHP_URL_QUERY), $query);
$out['query'] = $query;
$out['key'] = $first['params_out'];
$answer = pg_contact_quick_answer($user, 15, 'email', 'a@x.com', $query['filter'], $query['list_tab'] ?? '');
$out['answer'] = $answer;
$out['drawn'] = array($drawn['where'], $drawn['params']);
$out['first'] = array($first['where'], $first['params']);
$out['second'] = array($second['where'], $second['params']);
$out['untouched'] = ($_SESSION['software']['view_contacts'] === $kept);
pg_contact_quick_answer($user, 15, 'email', 'a@x.com', 'default');
$out['without'] = array($drawn['where'], $drawn['params']);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same($out['key'], $out['query'], 'the edit address names the view and the filters');
	pg_assert_true($out['first'] !== $out['second'], 'two groups, two lists');
	pg_assert_same($out['first'], $out['drawn'], 'the row is looked for in the first tab\'s group');
	pg_assert_true($out['untouched'], 'the kept filters are not touched');
	pg_assert_same($out['second'], $out['without'], 'an address without a key draws by the kept filters');
	pg_assert_same('a@x.com', $out['answer']['value']);
}

// The screens hand on what their edit address names.
function test_list_tab_quick_edits_hand_their_tab_on()
{
	$contacts = file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');
	$forms = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	$products = file_get_contents(PG_FUNCTIONS_DIR . '/view_products.php');

	pg_assert_contains("$" . "edit['was'], $" . "_GET['list_tab'] ?? '')", $contacts);
	pg_assert_contains("$" . "edit['value'], $" . "_GET['list_tab'] ?? '')", $forms);
	pg_assert_contains("$" . "edit['was'], $" . "_GET['filter'] ?? null)", $products);

	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
	pg_assert_contains("'url' => 'view_submitted_forms.php?list_tab=' . rawurlencode($" . "list_tab)", $list);
	pg_assert_contains("pg_submitted_form_list_source($" . "user, array('list_tab' => $" . "list_tab))", $edit);

	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
	$builder = file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_contains("'url' => 'view_products.php?filter=' . rawurlencode($" . "view['filter'])", $list);
	pg_assert_contains("array('filter' => $" . "filter ?? ($" . "_SESSION['software']['view_products']['filter'] ?? ''))", $builder);
}

// Export takes the view its page shows, not the one opened last.
function test_list_tab_products_export_names_its_view()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_products.php');
	$form = substr($screen, strpos($screen, '<form id="export_form"'), 260);

	pg_assert_contains('name="filter" value="\' . h($filter) . \'"', $form);
}

// Orders: an export and the summary take the filters of the page they were
// asked from, whatever another tab opened since, and nothing without them.
function test_list_tab_orders_exports_read_their_own_tab()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	unset($_SESSION['software']['list_tabs']);

	$first = array('status' => 'complete', 'type' => 'any', 'start_month' => '01', 'start_day' => '01', 'start_year' => '2026');
	$second = array('status' => 'any') + $first;
	$key = pg_list_tab_keep('view_orders', $first);
	pg_list_tab_keep('view_orders', $second);

	$reads = array(
		'single file' => array('submit_data' => 'Export Orders (single file)'),
		'multiple files' => array('submit_data' => 'Export Orders (multiple files)'),
		'Excel' => array('excel' => '1'),
		'summary' => array('summary' => '1'),
	);

	foreach ($reads as $name => $request) {
		pg_assert_true(pg_order_page_list_reads_tab($request), $name);
		pg_assert_same($first, pg_order_page_list_opening_state($second, $request + array('list_tab' => $key, 'token' => 'x', 'status' => 'any')), $name . ': the first tab\'s filters, as they were');
		pg_assert_same(null, pg_order_page_list_opening_state($second, $request + array('list_tab' => 'unknown')), $name . ': unknown filters');
		pg_assert_same(null, pg_order_page_list_opening_state($second, $request), $name . ': a page without a key');
	}
}

function test_list_tab_orders_screen_goes_on_from_its_own_tab()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	unset($_SESSION['software']['list_tabs']);

	$first = array('status' => 'complete', 'type' => 'online');
	$second = array('status' => 'any', 'type' => 'local');
	$key = pg_list_tab_keep('view_orders', $first);

	pg_assert_same(false, pg_order_page_list_reads_tab(array('submit_data' => 'Update', 'status' => 'any')), 'the advanced filters open the screen');
	pg_assert_same(array('status' => 'complete', 'type' => 'local'), pg_order_page_list_opening_state($second, array('type' => ' local ', 'list_tab' => $key)), 'one filter changed on the first tab');
	pg_assert_same($second, pg_order_page_list_opening_state($second, array()), 'opened from the menu: the filters picked last');
	pg_assert_same($second, pg_order_page_list_opening_state($second, array('list_tab' => 'unknown', 'token' => 'x', 'submit_data' => 'Update', 'other' => array('1'))), 'only filters are kept');
	pg_assert_same(array('type' => 'any'), pg_order_page_list_opening_state($second, array('reset' => 'true', 'type' => 'any', 'list_tab' => $key)), 'a fresh view');
}

// Every form and link of the Orders screen names the page's filters.
function test_list_tab_orders_list_sends_its_key()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_same(3, substr_count($screen, 'pg_list_tab_field($list_tab)'), 'Export, the advanced filters, the bulk actions');
	pg_assert_same(3, substr_count($screen, "'hidden' => \$list_tab_query"), 'Status, Order Type and Profit');
	pg_assert_contains('view_orders.php?summary=1&amp;list_tab=', $screen);
	pg_assert_true(strpos($screen, 'pg_order_page_list_opening_state(') < strpos($screen, 'pg_order_page_list_filter('), 'before the filters are read');

	pg_assert_same(5, substr_count(pg_order_list_quick_html('', array(), 'k1'), '&amp;list_tab=k1"'), 'the quick filters');
	pg_assert_contains('product_id=&amp;list_tab=k1"', pg_order_list_product_note_html(4, 'A', '', 'k1'));
	$note = array('state' => 'note', 'hidden' => 3, 'all_types' => true, 'every_status' => true, 'all' => true);
	pg_assert_same(3, substr_count(pg_order_list_hidden_html($note, true, false, 'k1'), '&amp;list_tab=k1"'), 'the hidden orders\' links');
	pg_assert_contains('<input type="hidden" name="list_tab" value="k1">', pg_filter_select('status', array('' => 'All'), '', array('hidden' => array('list_tab' => 'k1'))));
}
