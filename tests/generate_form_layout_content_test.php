<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the form part of a generated custom layout
 * (generate_form_layout_content() in generate_layout_content.php): every
 * field of the page's own form is written, once and in its place, and the
 * rows a page type change left behind are not. The stock custom layout
 * evaluates this text on every request, so what it writes is what the
 * visitor's form holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs generate_form_layout_content() in a fresh PHP for a page of $page_type
// whose form_fields rows are $rows (each with a form_type). The stubbed
// database answers a field query with the rows its form_type condition
// allows, as MySQL would. Returns array('content' => ..., 'queries' => ...),
// array('error' => ...) or null when PHP cannot be started again.
function generate_form_layout_test_run($page_type, array $rows, array $properties)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$GLOBALS['queries'] = array();

function e($s) { return addslashes((string) $s); }
function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function lang($s) { return is_array($s) ? $s['string'] : $s; }
function pg_time_format_code() { return 'H:i'; }
function pg_cf_contact_column($c) { return $c; }
function pg_cf_contact_sms($c) { return $c === 'opt_in_sms'; }
function db_value($sql) { return $GLOBALS['page_type']; }
function db_items($sql, $key_column = '')
{
	$GLOBALS['queries'][] = $sql;

	if (strpos($sql, 'FROM form_field_options') !== false) {
		return array();
	}

	$items = array();

	foreach ($GLOBALS['rows'] as $row) {
		if (preg_match("/form_type = '([a-z_]+)'/", $sql, $m) && ($row['form_type'] !== $m[1])) {
			continue;
		}

		if (($key_column !== '') && isset($row[$key_column])) {
			$items[$row[$key_column]] = $row;
		} else {
			$items[] = $row;
		}
	}

	return $items;
}

require $pg_dir . '/generate_layout_content.php';

$content = generate_form_layout_content($properties);

echo json_encode(array('content' => $content, 'queries' => $GLOBALS['queries']));
PHP;

	$file = sys_get_temp_dir() . '/pgformlayout' . getmypid() . mt_rand() . '.php';
	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'page_type\'] = ' . var_export($page_type, true) . ";\n"
		. '$GLOBALS[\'rows\'] = ' . var_export($rows, true) . ";\n"
		. '$properties = ' . var_export($properties, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['content'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

function generate_form_layout_test_row($id, $name, $form_type, $type = 'text box')
{
	return array(
		'id' => (string) $id,
		'name' => $name,
		'type' => $type,
		'contact_field' => '',
		'default_value' => '',
		'use_folder_name_for_default_value' => '0',
		'multiple' => '0',
		'office_use_only' => '0',
		'form_type' => $form_type,
	);
}

// An older form can hold two fields with the same name (the field screens
// refuse a new one, a form that has them keeps saving). Both are on the
// visitor's form and both are validated, so the layout writes both, in
// their own order.
function test_generate_form_layout_keeps_fields_with_the_same_name()
{
	$run = generate_form_layout_test_run('custom form', array(
		generate_form_layout_test_row(5, 'Email', 'custom'),
		generate_form_layout_test_row(9, 'Phone', 'custom'),
		generate_form_layout_test_row(6, 'Email', 'custom'),
	), array('page_id' => 3));

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['error'] ?? '', 'generated without an error');

	$content = $run['content'] ?? '';
	$first = strpos($content, "\$field['5']['label']");
	$phone = strpos($content, "\$field['9']['label']");
	$second = strpos($content, "\$field['6']['label']");

	pg_assert_true($first !== false, 'the first Email field is written');
	pg_assert_true($second !== false, 'the second Email field is written');
	pg_assert_true(($first !== false) && ($phone !== false) && ($second !== false) && ($first < $phone) && ($phone < $second), 'in their sort order');
}

// A page type change keeps the page's earlier form rows. A Billing
// Information page (once a custom form) writes only its billing rows: a
// custom row would be an input the checkout neither shows a label for nor
// saves.
function test_generate_form_layout_takes_only_the_page_forms_rows()
{
	$rows = array(
		generate_form_layout_test_row(7, 'Old question', 'custom'),
		generate_form_layout_test_row(8, 'Tax number', 'billing'),
	);

	$run = generate_form_layout_test_run('billing information', $rows, array('page_id' => 3, 'indent' => '        '));

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['error'] ?? '', 'generated without an error');
	pg_assert_contains("\$field['8']['label']", $run['content'] ?? '', 'the billing row is written');
	pg_assert_false(strpos($run['content'] ?? '', "field_7") !== false, 'the custom form row left by the type change is not');

	$run = generate_form_layout_test_run('shipping address and arrival', array(
		generate_form_layout_test_row(7, 'Old question', 'custom'),
		generate_form_layout_test_row(10, 'Gate code', 'shipping'),
	), array('page_id' => 3));

	pg_assert_contains("\$field['10']['label']", $run['content'] ?? '', 'the shipping row is written');
	pg_assert_false(strpos($run['content'] ?? '', "field_7") !== false, 'on a shipping page too');

	// An express order page holds both forms and writes each from its own rows.
	$rows = array(
		generate_form_layout_test_row(11, 'Gate code', 'shipping'),
		generate_form_layout_test_row(12, 'Tax number', 'billing'),
	);

	$run = generate_form_layout_test_run('express order', $rows, array('page_id' => 3, 'form_type' => 'shipping'));
	pg_assert_contains("\$shipping_field['11']['label']", $run['content'] ?? '', 'the shipping form of an express order');
	pg_assert_false(strpos($run['content'] ?? '', "'12'") !== false, 'without the billing rows');

	$run = generate_form_layout_test_run('express order', $rows, array('page_id' => 3, 'form_type' => 'billing'));
	pg_assert_contains("\$field['12']['label']", $run['content'] ?? '', 'the billing form of an express order');
	pg_assert_false(strpos($run['content'] ?? '', "'11'") !== false, 'without the shipping rows');

	// A custom form page reads every row of its page.
	$run = generate_form_layout_test_run('custom form', array(
		generate_form_layout_test_row(13, 'Question', 'custom'),
	), array('page_id' => 3));
	pg_assert_contains("\$field['13']['label']", $run['content'] ?? '', 'a custom form keeps its rows');
}
