<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form's rich text answer in a text without tags
 * (includes/fn/form_rich_answer.php): the subject and the plain text body of
 * a form's e-mails and the values of a flow's box printed
 * <p>See <a href="{path}contact-us">our page</a></p>. The answer reads as
 * text with the link's whole address, in a subfolder too; what a person typed
 * into a plain field stays as typed, and an HTML e-mail keeps the markup. The
 * same for {{form_fields}} and the card of a submission in the Workspace
 * (ws_events_form_values()), the orders CSV, the notes of the ShipWorks feed,
 * a form's WhatsApp message and Workspace request, and the one line of a
 * subject (pg_mail_subject_line()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/php_run.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_export.php';

const FORM_RICH_ANSWER_TEST_HTML = '<p>See <a href="{path}contact-us">our page</a></p>';

// The values of the expressions $calls, for a site at $path. form_mail() fills
// $content from one text area: its answer, stored type and editor switch.
function form_rich_answer_test_run($calls, $path = '/')
{
	return pg_test_php_run(
		"define('PATH', " . var_export($path, true) . ");\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. "require_once \$pg_dir . '/includes/workspace/flow_record_get.php';\n"
		. "define('PG_TEST_RUNNER', 1);\n"
		. "function pg_assert_same(\$expected, \$got) { if (\$expected !== \$got) { exit('the function was not found'); } }\n"
		. 'require ' . var_export(__DIR__ . '/form_mail_own_fields_test.php', true) . ";\n"
		. "function form_mail(\$answer, \$type, \$editor, \$content = 'Answer: ^^summary^^', \$html = false) {\n"
		. "	\$record = _test_fmof_record(array(11 => array('summary', 'text area')), array(11 => \$answer));\n"
		. "	\$record['fields'][0]['wysiwyg'] = \$editor;\n"
		. "	\$record['data_types'] = array(11 => \$type);\n"
		. "	return _test_fmof_fill(\$record, \$content, \$html);\n"
		. "}\n"
		. "function flow(\$answer, \$html) { return ws_flow_form_answer_text(array('type' => 'text area', 'html' => \$html), array(\$answer)); }\n"
		. "\$rich = " . var_export(FORM_RICH_ANSWER_TEST_HTML, true) . ";\n"
		. 'echo json_encode(array(' . implode(', ', $calls) . '));'
	);
}

function test_form_rich_answer_is_text_with_whole_addresses()
{
	foreach (array('/' => 'https://example.com/contact-us', '/shop/' => 'https://example.com/shop/contact-us') as $path => $address) {
		$got = form_rich_answer_test_run(array(
			"form_mail(\$rich, 'html', 1)",
			"form_mail(\$rich, 'html', 1, '[[About ^^summary^^||nothing]]')",
			"flow(\$rich, true)",
			"flow('<p>Hello&nbsp;<span>you</span></p>', true)",
		), $path);

		if ($got === null) {
			return;
		}

		$text = 'See our page (' . $address . ')';
		pg_assert_same(array('Answer: ' . $text, 'About ' . $text, $text, 'Hello you'), $got, $path);
	}
}

// The stored type decides: an answer kept as markup after the editor was
// switched off, and one kept as plain text before it was switched on.
function test_form_rich_answer_stored_before_the_editor_was_switched()
{
	$got = form_rich_answer_test_run(array(
		"form_mail(\$rich, 'html', 0)",
		"form_mail(\$rich, 'standard', 1)",
		"form_mail('2 <3 and 5> 4', 'standard', 1)",
	));

	if ($got === null) {
		return;
	}

	$text = 'Answer: See our page (https://example.com/contact-us)';
	pg_assert_same(array($text, $text, 'Answer: 2 <3 and 5> 4'), $got);
}

function test_form_plain_answer_stays_as_typed()
{
	$typed = 'if a <b> then {path} & "x" </b>';
	$got = form_rich_answer_test_run(array(
		'form_mail(' . var_export($typed, true) . ", 'standard', 0)",
		'flow(' . var_export($typed, true) . ', false)',
		"form_mail(\$rich, 'html', 1, '^^summary^^', true)",
	));

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Answer: ' . $typed, $typed, FORM_RICH_ANSWER_TEST_HTML), $got, 'an HTML e-mail keeps the markup');
}

// ws_events_form_values() as it stands, its one query answered with $rows.
function form_rich_answer_test_values($rows)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');

	if (!preg_match('/^function ws_events_form_values\(.*?\n\}/ms', $source, $match) || !preg_match('/^function ws_events_form_moment\(.*?\n\}/ms', $source, $moment)) {
		return array('error' => 'the function was not found');
	}

	return pg_test_php_run(
		"define('PATH', '/shop/');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. 'function form_rich_answer_rows($sql) { return ' . var_export($rows, true) . "; }\n"
		. str_replace(array('function ws_events_form_values(', 'db_items('), array('function form_values(', 'form_rich_answer_rows('), $match[0]) . "\n" . $moment[0] . "\n"
		. 'echo json_encode(form_values(array(7)));'
	);
}

function test_form_rich_answer_in_the_workspace_is_text()
{
	$row = function ($id, $label, $data, $type, $editor) {
		return array('form_id' => 7, 'form_field_id' => $id, 'name' => 'f' . $id, 'data' => $data, 'file_id' => 0, 'data_type' => $type,
			'label' => $label, 'type' => 'text area', 'wysiwyg' => $editor, 'office_use_only' => 0);
	};
	$got = form_rich_answer_test_values(array($row(1, 'Summary', FORM_RICH_ANSWER_TEST_HTML, 'html', 1), $row(2, 'Note:', "a <b>\nc", 'standard', 0)));

	if ($got === null) {
		return;
	}

	pg_assert_same(array(7 => array(array('Summary', 'See our page (https://example.com/shop/contact-us)'), array('Note', 'a <b> c'))), $got);
}

// The functions named, as they stand in includes/fn/$file, with db_items()
// answered with $rows; prints the value of $call.
function form_rich_answer_test_read($file, $names, $rows, $call)
{
	$functions = '';

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?\n\}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $match)) {
			return array('error' => $name . '() was not found');
		}

		$functions .= $match[0] . "\n";
	}

	return pg_test_php_run(
		"define('PATH', '/shop/');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. "require_once \$pg_dir . '/includes/fn/recipient_answers.php';\n"
		. "require_once \$pg_dir . '/includes/fn/product_form_pieces.php';\n"
		. "require_once \$pg_dir . '/includes/fn/form_rich_answer.php';\n"
		. 'eval(' . var_export('namespace PgFormRichAnswerTest; function db_items($sql) { return ' . var_export($rows, true) . "; }\n"
			. $functions . 'echo json_encode(' . $call . ');', true) . ');'
	);
}

// A row of an order's form: a rich text, a "<" typed into a plain field, a
// rich text stored before the type was, one that begins as a formula.
function form_rich_answer_test_order_rows()
{
	$rows = array();

	foreach (array(array('page', FORM_RICH_ANSWER_TEST_HTML, 'html', 0), array('typed', "a <b>x</b>\nc", 'standard', 0), array('older', '<p>Hello&nbsp;<b>you</b></p>', 'standard', 1),
		array('sum', '<p>=1+1</p>', 'html', 1), array('sum', '<p>Two</p>', 'html', 1)) as $index => $row) {
		$rows[] = array('id' => $index + 1, 'order_id' => 5, 'ship_to_id' => 0, 'form_field_id' => ($row[0] === 'sum') ? 9 : $index + 1, 'name' => $row[0], 'label' => ucfirst($row[0]) . ':',
			'data' => $row[1], 'data_type' => $row[2], 'type' => $row[2], 'editor' => $row[3], 'quantity_number' => 1, 'order_item_id' => 3, 'product_name' => 'MUG', 'file_name' => null);
	}

	return $rows;
}

function test_form_rich_answer_in_the_orders_csv_is_text()
{
	$page = 'See our page (https://example.com/shop/contact-us)';
	$rows = form_rich_answer_test_order_rows();
	$got = form_rich_answer_test_read('order_export.php', array('pg_order_export_answers'), $rows, "pg_order_export_answers(array(5), 'billing')");

	if ($got === null) {
		return;
	}

	pg_assert_same(array(5 => array('page' => $page, 'typed' => "a <b>x</b>\nc", 'older' => 'Hello you', 'sum' => '=1+1, Two')), $got, 'the custom fields');
	pg_assert_same(array("'=1+1, Two"), pg_order_export_custom_cells(array('sum'), $got[5] ?? array()), 'a formula under the tags is no formula in the file');

	$csv = form_rich_answer_test_read('order_export.php', array(), $rows, 'pg_product_form_pieces_csv(db_items(\'\'), \'"",\')');
	pg_assert_same('"","page","typed","older","sum"' . "\n" . '"","' . $page . '","a <b>x</b>' . "\n" . 'c","Hello you","\'=1+1, Two"' . "\n", $csv, 'a product form');
}

function test_form_rich_answer_in_the_shipworks_notes_is_text()
{
	$got = form_rich_answer_test_read('recipient_answers.php', array(), form_rich_answer_test_order_rows(), "pg_recipient_line_notes(db_items(''))");

	if ($got !== null) {
		pg_assert_same(array('MUG: Page: See our page (https://example.com/shop/contact-us)', "MUG: Typed: a <b>x</b>\nc", 'MUG: Older: Hello you', 'MUG: Sum: =1+1, Two'), $got);
	}

	$feed = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipworks.php');
	pg_assert_contains('" . pg_form_answer_text_sql() . ",', $feed, 'the shipping form reads what tells a rich text');
	pg_assert_true(strpos($feed, "\$form_data_item['data'] = pg_form_answer_text(\$form_data_item);") < strpos($feed, "\$output_label . pg_product_feed_xml_text(\$form_field['data'])"), 'and is text before it is a note');
}

// A form's WhatsApp message and the request it opens in the Workspace.
function test_form_rich_answers_of_a_submission_as_text()
{
	$got = form_rich_answer_test_read('form_rich_answer.php', array('pg_form_answers_as_text'), form_rich_answer_test_order_rows(), 'array_column(pg_form_answers_as_text(7), \'data\')');

	if ($got !== null) {
		pg_assert_same(array('See our page (https://example.com/shop/contact-us)', "a <b>x</b>\nc", 'Hello you', '=1+1', 'Two'), $got);
	}

	foreach (array('whatsapp_forms.php', 'support_forms.php') as $file) {
		pg_assert_contains('pg_form_answers_as_text($form_id)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

function test_mail_subject_is_one_line()
{
	pg_assert_same('First line Second à Ş', pg_mail_subject_line("First line \r\n\r\n\tSecond à\nŞ\r"));
	pg_assert_same('Hello Bcc: a@example.com', pg_mail_subject_line("Hello\r\nBcc: a@example.com"), 'no new header');
	pg_assert_same('Two  spaces', pg_mail_subject_line('Two  spaces'), 'a line without a break stays');
	pg_assert_same('', pg_mail_subject_line(null));
	pg_assert_contains("\$subject = pg_mail_subject_line(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'), 'email() uses it');
}
