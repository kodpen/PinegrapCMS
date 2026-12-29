<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the link between an order line and the form record it made
 * (includes/fn/order_made_forms.php, forms.made_by_order_item_id): what the
 * completion writes, who is shown the other side on the screens and in the
 * API, that nothing is read a second time for a line, and that a deletion
 * takes the link along.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $script over the file with stubs that count the queries.
// $GLOBALS['rows'] is what the database answers, $GLOBALS['has'] whether the
// column is there.
function _order_made_forms_run($script)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS['has'] = true;
$GLOBALS['asked'] = array();
$GLOBALS['folders'] = 0;
$GLOBALS['scopes'] = array();
$GLOBALS['rows'] = array(
	array('id' => '7', 'page_id' => '4', 'reference_code' => 'AAA', 'line' => '91', 'page_folder' => '2'),
	array('id' => '8', 'page_id' => '4', 'reference_code' => 'B<B', 'line' => '91', 'page_folder' => '2'),
	array('id' => '9', 'page_id' => '5', 'reference_code' => 'CCC', 'line' => '92', 'page_folder' => '3'),
);
function pg_schema_has($table, $column = '') { return $GLOBALS['has']; }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['rows']; }
function db_item($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['order'] ?? null; }
function db($sql) { $GLOBALS['asked'][] = $sql; return true; }
function pg_page_judged_folder($page_id, $folder_id) { return (int) $folder_id; }
function get_folders_that_user_has_access_to($id) { $GLOBALS['folders']++; return array('2'); }
function api_has_scope($granted, $needed) { return in_array($needed, $granted, true); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text); }
function pg_order_view_line_meta_part($label, $value) { return ($value === '') ? '' : $label . ': ' . $value; }
require $pg_dir . '/includes/fn/order_made_forms.php';
$out = array();
$manager = array('id' => 1, 'role' => 2, 'manage_forms' => false, 'manage_ecommerce' => false);
$shop = array('id' => 5, 'role' => 3, 'manage_forms' => false, 'manage_ecommerce' => true);
$forms = array('id' => 6, 'role' => 3, 'manage_forms' => true, 'manage_ecommerce' => false);
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_order_made_forms_line_shows_only_the_records_the_viewer_may_open()
{
	$run = _order_made_forms_run(<<<'PHP'
$out['manager'] = pg_order_made_forms_line(40, 91, $manager);
$out['other line'] = pg_order_made_forms_line(40, 92, $manager);
$out['no record'] = pg_order_made_forms_line(40, 93, $manager);
$out['asked'] = count($GLOBALS['asked']);
$out['no forms right'] = pg_order_made_forms_line(40, 91, $shop);
$out['folder'] = pg_order_made_forms_line(40, 91, $forms) !== '';
$out['other folder'] = pg_order_made_forms_line(40, 92, $forms);
$out['folders'] = $GLOBALS['folders'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'manager' => 'Submitted forms: <a class="pg-link-secondary" href="edit_submitted_form.php?id=7">AAA</a>, <a class="pg-link-secondary" href="edit_submitted_form.php?id=8">B&lt;B</a>',
		'other line' => 'Submitted form: <a class="pg-link-secondary" href="edit_submitted_form.php?id=9">CCC</a>',
		'no record' => '',
		'asked' => 1,
		'no forms right' => '',
		'folder' => true,
		'other folder' => '',
		'folders' => 1,
	), $run, 'one read of the order, whatever the number of lines');
}

function test_order_made_forms_line_names_the_first_ten()
{
	$run = _order_made_forms_run(<<<'PHP'
$GLOBALS['rows'] = array();
for ($i = 1; $i <= 12; $i++) {
	$GLOBALS['rows'][] = array('id' => (string) $i, 'page_id' => '4', 'reference_code' => 'R' . $i, 'line' => '91', 'page_folder' => '2');
}
$html = pg_order_made_forms_line(40, 91, $manager);
$out = array(substr_count($html, '<a '), substr($html, -10));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(10, 'and 2 more'), $run);
	}
}

function test_order_made_forms_record_names_its_order_to_who_may_open_orders()
{
	$run = _order_made_forms_run(<<<'PHP'
$out['none'] = pg_order_made_forms_order(7, $manager);
$GLOBALS['order'] = array('id' => '40', 'order_number' => '1009');
$out['manager'] = pg_order_made_forms_order(7, $manager);
$out['shop'] = pg_order_made_forms_order(7, $shop) !== '';
$GLOBALS['order']['answered'] = '9';
$out['answered'] = substr(pg_order_made_forms_order(7, $manager), strlen($out['manager']));
$before = count($GLOBALS['asked']);
$out['no shop right'] = pg_order_made_forms_order(7, $forms);
$out['not asked'] = count($GLOBALS['asked']) - $before;
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(
			'none' => '',
			'manager' => '<a class="pg-link-secondary" href="view_order.php?id=40">Order #1009</a>',
			'shop' => true,
			'answered' => '<div class="small fg-secondary">The order keeps its own copy of these answers: correct it there as well.</div>',
			'no shop right' => '',
			'not asked' => 0,
		), $run);
	}
}

function test_order_made_forms_api_needs_the_right_of_the_other_side()
{
	$run = _order_made_forms_run(<<<'PHP'
$out['both'] = pg_order_made_forms_api(40, $manager, array('orders:read', 'forms:read'));
$out['orders only'] = pg_order_made_forms_api(40, $manager, array('orders:read'));
$out['folder'] = array_keys(pg_order_made_forms_api(40, $forms, array('forms:read')));
$row = array('made_by_order_item_id' => '91', 'made_by_order_id' => '40', 'made_by_order_number' => '1009');
$out['record'] = pg_order_made_forms_api_record($row, array('orders:read'));
$out['record, no orders'] = pg_order_made_forms_api_record($row, array('forms:read'));
$out['line gone'] = pg_order_made_forms_api_record(array('made_by_order_id' => null) + $row, array('orders:read'));
$out['before the upgrade'] = pg_order_made_forms_api_record(array(), array('orders:read'));
PHP
	);

	if ($run === null) {
		return;
	}

	$none = array('made_by_order_id' => null, 'made_by_order_number' => null, 'made_by_order_item_id' => null);

	pg_assert_same(array(
		'both' => array('91' => array(array('id' => 7, 'form_id' => 4), array('id' => 8, 'form_id' => 4)), '92' => array(array('id' => 9, 'form_id' => 5))),
		'orders only' => array(),
		'folder' => array(91),
		'record' => array('made_by_order_id' => 40, 'made_by_order_number' => '1009', 'made_by_order_item_id' => 91),
		'record, no orders' => $none,
		'line gone' => $none,
		'before the upgrade' => $none,
	), $run);
}

function test_order_made_forms_a_viewer_without_a_role_is_shown_nothing()
{
	$run = _order_made_forms_run(<<<'PHP'
set_error_handler(function ($level, $text) { $GLOBALS['said'][] = $text; return true; });
$GLOBALS['said'] = array();
$GLOBALS['order'] = array('id' => '40', 'order_number' => '1009');
foreach (array('nobody' => array(), 'no role' => array('id' => 5), 'forms right alone' => array('manage_forms' => true)) as $name => $viewer) {
	$out[$name] = array(pg_order_made_forms_api(40, $viewer, array('orders:read', 'forms:read')), pg_order_made_forms_order(7, $viewer));
}
$out['said'] = $GLOBALS['said'];
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(
			'nobody' => array(array(), ''),
			'no role' => array(array(), ''),
			'forms right alone' => array(array(), ''),
			'said' => array(),
		), $run);
	}
}

function test_order_made_forms_without_the_column_reads_and_writes_nothing()
{
	$run = _order_made_forms_run(<<<'PHP'
$GLOBALS['has'] = false;
$GLOBALS['order'] = array('id' => '40', 'order_number' => '1009');
$out = array(pg_order_made_forms_line(40, 91, $manager), pg_order_made_forms_order(7, $manager), pg_order_made_forms_api(40, $manager, array('forms:read')), pg_order_made_forms_api_select());
pg_order_made_forms_forget('order_id', 40);
$out[] = $GLOBALS['asked'];
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('', '', array(), '', array()), $run);
	}
}

// The ids of deleted lines can come back on another line, so the link goes
// with the line, before its rows are gone.
function test_order_made_forms_deleted_lines_take_the_link_along()
{
	$run = _order_made_forms_run(<<<'PHP'
pg_order_made_forms_forget('order_id', 40);
pg_order_made_forms_forget('id', 91);
$out = $GLOBALS['asked'];
PHP
	);

	if ($run !== null) {
		$sql = "UPDATE forms INNER JOIN order_items ON order_items.id = forms.made_by_order_item_id SET forms.made_by_order_item_id = 0 WHERE order_items.";
		pg_assert_same(array($sql . "order_id = '40'", $sql . "id = '91'"), $run);
	}

	foreach (array('delete_order.php' => "DELETE FROM order_items WHERE order_id = '\" . e(\$order['id'])", 'includes/api/outbound/orders.php' => 'DELETE FROM order_items WHERE id =') as $file => $delete) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$forget = strpos($source, 'pg_order_made_forms_forget(');
		pg_assert_true(($forget !== false) && ($forget < strpos($source, $delete)), $file . ' forgets first');
	}
}

function test_order_made_forms_completion_writes_the_line_once_a_record()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	$query = pg_order_form_insert_query(12, '7', '31', 'ABC123', array(), 91);
	pg_assert_contains('made_by_order_item_id', $query['sql']);
	pg_assert_same('91', end($query['params']));
	pg_assert_same(count($query['params']), substr_count($query['sql'], '?'), 'a value for each mark');

	$without = pg_order_form_insert_query(12, '7', '31', 'ABC123', array());
	pg_assert_same(false, strpos($without['sql'], 'made_by_order_item_id'), 'no line, or a schema without the column');

	// Completion is the only place that writes it: a copied order gets lines
	// of its own and names no record. The other files read it, or take it off.
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/fn', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), 'made_by_order_item_id') !== false)) {
			$writers[] = $file->getFilename();
		}
	}

	sort($writers);
	pg_assert_same(array('order_completion.php', 'order_made_forms.php', 'order_made_state.php', 'privacy_order_places.php'), $writers);
}

function test_order_made_forms_screens_and_answers_use_it()
{
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php'), 'pg_order_made_forms_line($id, $order_item_id, $user)'), 'a line that ships and one that does not');
	pg_assert_contains('pg_order_made_forms_order($id, $user)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php'));

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	pg_assert_same(array(array('id' => 'integer', 'form_id' => 'integer')), api_order_schema()['items'][0]['made_submissions']);
	pg_assert_same('integer?', api_form_submission_schema()['made_by_order_id']);
	pg_assert_same('integer?', api_form_submission_schema()['made_by_order_item_id']);
}
