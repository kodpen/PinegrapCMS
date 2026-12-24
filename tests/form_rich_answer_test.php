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
 * (ws_events_form_values()), and the one line of a subject
 * (pg_mail_subject_line()).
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

	if (!preg_match('/^function ws_events_form_values\(.*?\n\}/ms', $source, $match)) {
		return array('error' => 'the function was not found');
	}

	return pg_test_php_run(
		"define('PATH', '/shop/');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. 'function form_rich_answer_rows($sql) { return ' . var_export($rows, true) . "; }\n"
		. str_replace(array('function ws_events_form_values(', 'db_items('), array('function form_values(', 'form_rich_answer_rows('), $match[0]) . "\n"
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

function test_mail_subject_is_one_line()
{
	pg_assert_same('First line Second à Ş', pg_mail_subject_line("First line \r\n\r\n\tSecond à\nŞ\r"));
	pg_assert_same('Hello Bcc: a@example.com', pg_mail_subject_line("Hello\r\nBcc: a@example.com"), 'no new header');
	pg_assert_same('Two  spaces', pg_mail_subject_line('Two  spaces'), 'a line without a break stays');
	pg_assert_same('', pg_mail_subject_line(null));
	pg_assert_contains("\$subject = pg_mail_subject_line(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'), 'email() uses it');
}
