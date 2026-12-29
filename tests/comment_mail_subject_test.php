<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of a record in a comment e-mail
 * (includes/fn/comment_mail_subject.php): what a member's title may hold, where
 * a long one is cut, which field of a subject names the record, and that every
 * shipped design template's subject and e-mail name what the comment is about,
 * by a field its form has, in all five languages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

function test_comment_mail_line_is_one_line()
{
	pg_assert_same('A title Bcc: x@example.test', pg_comment_mail_line("  A title\r\n\tBcc: x@example.test \n"), 'line breaks and tabs are one space');
	pg_assert_same('a b', pg_comment_mail_line("a\0\u{2028}\u{A0}b"), 'control characters, a line separator, a no-break space');
	pg_assert_same('He said "<b>" & \'no\' ^^email^^ [[x]]', pg_comment_mail_line('He said "<b>" & \'no\' ^^email^^ [[x]]'), 'signs stay as typed');
	pg_assert_same('New reply: abc', pg_comment_mail_line("New reply: \u{202E}abc\u{2066}"), 'marks that turn the direction go');
	pg_assert_same("\u{645}\u{631}\u{62D}\u{628}\u{627}\u{200F}!", pg_comment_mail_line("\u{645}\u{631}\u{62D}\u{628}\u{627}\u{200F}!"), 'Arabic letters and their own mark stay');
	pg_assert_same('', pg_comment_mail_line(null), 'nothing');
	pg_assert_same("bad \xFF byte", pg_comment_mail_line("bad \xFF\r\nbyte"), 'not UTF-8: still one line');
}

function test_comment_mail_line_is_cut_at_a_word()
{
	pg_assert_same('one two', pg_comment_mail_line('one two', 7), 'what fits stays whole');
	pg_assert_same("one two\u{2026}", pg_comment_mail_line('one two, three', 10), 'after the last whole word, without its comma');

	$line = pg_comment_mail_line(str_repeat('word ', 400));
	pg_assert_true(mb_strlen($line) <= PG_COMMENT_MAIL_LINE_MAX, 'never longer than the limit');
	pg_assert_same("word\u{2026}", mb_substr($line, -5), 'a whole word at the end');

	pg_assert_same("abcdefghi\u{2026}", pg_comment_mail_line(str_repeat('abcdefghijklm', 3), 10), 'one word too long for the line');

	// A family is seven code points and one picture.
	$family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{200D}\u{1F466}";
	pg_assert_same($family . "\u{2026}", pg_comment_mail_line(str_repeat($family, 5), 10), 'an emoji is never cut in two');
	pg_assert_same("\u{1F1F9}\u{1F1F7}\u{1F1F9}\u{1F1F7}\u{2026}", pg_comment_mail_line(str_repeat("\u{1F1F9}\u{1F1F7}", 5), 6), 'nor a flag');
}

function test_comment_mail_subject_names_the_field()
{
	pg_assert_same('New reply[[: ^^title^^]]', pg_comment_mail_subject('New reply', 'title'), 'the field after the sentence');
	pg_assert_same('New reply[[: ^^company^^||: ^^plan^^]]', pg_comment_mail_subject('New reply', 'company', 'plan'), 'a second field for an empty first');
	pg_assert_same("Nouvelle réponse[[\u{A0}: ^^title^^]]", pg_tr_hold_language('fr', function () {
		return pg_comment_mail_subject('Nouvelle réponse', 'title');
	}), 'French writes a space before the colon');
}

function test_comment_mail_name_fields()
{
	foreach (array(
		'New reply[[: ^^title^^]]' => '[[^^title^^]]',
		'New reply[[: ^^company^^||: ^^plan^^]]' => '[[^^company^^||^^plan^^]]',
		'^^title^^ has a reply from ^^submitter^^' => '^^title^^',
		'New reply' => '',
		'' => '',
	) as $subject => $fields) {
		pg_assert_same($fields, pg_comment_mail_name_fields($subject), $subject);
	}

	pg_assert_same('', pg_comment_mail_name_fields(null), 'no subject');
}

// The fields of a form widget's tree: name => required.
function _test_comment_mail_fields($node, &$fields)
{
	if (!is_array($node)) return;

	if (in_array($node['props']['tag'] ?? '', array('input', 'select', 'textarea'), true)) {
		$attrs = array_column($node['props']['_attrs'] ?? array(), 'value', 'name');
		if (isset($attrs['name'])) $fields[$attrs['name']] = array_key_exists('required', $attrs);
	}

	foreach (($node['children'] ?? array()) as $child) _test_comment_mail_fields($child, $fields);
}

function _test_comment_mail_widgets($node, &$keys)
{
	if (!is_array($node)) return;
	if (isset($node['props']['templateWidget'])) $keys[] = $node['props']['templateWidget'];
	foreach (($node['children'] ?? array()) as $child) _test_comment_mail_widgets($child, $keys);
}

function test_comment_mails_of_every_template_name_their_record()
{
	$seen = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$template = (static function ($file) {
			return include $file;
		})($file);
		$pages = array_column($template['pages'], null, 'key');

		foreach ($template['pages'] as $page) {
			if (empty($page['comments']['email_page'])) continue;

			$seen++;
			$at = $id . ', ' . $page['key'];
			$subject = $page['comments']['email_subject'];
			pg_assert_true(mb_strlen($subject) <= 200, "$at: fits its column in a longer language too");

			// The e-mail's comment card names it as well.
			$mail = $pages[trim(str_replace(array('{{tab:', '}}'), '', $page['comments']['email_page']))];
			$keys = array();
			_test_comment_mail_widgets($mail['tree'], $keys);
			$cards = '';
			foreach ($keys as $key) $cards .= json_encode($template['widgets'][$key]['tree']);
			pg_assert_same(1, substr_count($cards, '__comments_item_name'), "$at: the e-mail's text names it once");

			$keys = array();
			_test_comment_mail_widgets($page['tree'], $keys);
			$form = '';
			foreach ($keys as $key) {
				$config = $template['widgets'][$key]['config'];
				if ($config['regionType'] === 'form_item_view') $form = trim(str_replace(array('{{tab:', '}}'), '', $config['custom_form_page_id']));
			}

			if ($form === '') {
				pg_assert_contains($page['title'], $subject, "$at: a page's own comments name the page");
				continue;
			}

			$fields = array('reference_code' => true);
			foreach ($template['widgets'] as $widget) {
				if (($widget['page'] ?? '') === $form && ($widget['config']['regionType'] === 'custom_form')) _test_comment_mail_fields($widget['tree'], $fields);
			}

			pg_assert_same(1, preg_match('/^[^\[\]^]+\[\[ ?: \^\^(\w+)\^\^(?:\|\| ?: \^\^(\w+)\^\^)?\]\]$/u', $subject, $m), "$at: a sentence, then the record: $subject");
			$last = $m[2] ?? ($m[1] ?? '');
			pg_assert_true(isset($fields[$m[1] ?? '']), "$at: the form has the field");
			pg_assert_same(true, $fields[$last] ?? null, "$at: $last is always answered");
		}
	}

	pg_assert_true($seen > 200, 'the templates\' comment pages are found');
}

// The sentences the templates put before the name are whole in every language.
function test_comment_mail_sentences_are_translated()
{
	$sentences = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*/*.php')) as $file) {
		preg_match_all("/pg_comment_mail_subject\(lang\('((?:[^'\\\\]|\\\\.)*)'\)/", (string) file_get_contents($file), $m);
		foreach ($m[1] as $sentence) $sentences[stripslashes($sentence)] = true;
	}

	pg_assert_true(count($sentences) > 80, 'the sentences are found');

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$map = pg_test_language_map($code);

		foreach (array_keys($sentences) as $sentence) {
			$text = $map[$sentence] ?? '';
			pg_assert_same(1, preg_match('/[\p{L}\d)]$/u', $text), "$code: a colon can follow \"$sentence\": \"$text\"");
			pg_assert_true(mb_strlen($text) <= 150, "$code: fits: $sentence");
		}
	}
}

// The staff's e-mail: the subject a page does not give names the request by
// its code, the text by its name and its code.
function test_comment_admin_mail_names_the_thread()
{
	$sentence = 'A message has been added and published.';
	$record = array('Door repair', 'WI3VX0BU2Z');

	pg_assert_same('A message has been added and published: WI3VX0BU2Z', pg_comment_admin_mail_subject($sentence, $record), 'the code, never the name');
	pg_assert_same('A message has been added and published: Steel lock', pg_comment_admin_mail_subject($sentence, array("Steel\r\nlock", '')), 'a product or a page by its name, on one line');
	pg_assert_same($sentence, pg_comment_admin_mail_subject($sentence, array('', '')), 'nothing to name');

	pg_assert_same("About: Door repair (WI3VX0BU2Z)\n\n", pg_comment_admin_mail_about($record), 'both in the text');
	pg_assert_same("About: WI3VX0BU2Z\n\n", pg_comment_admin_mail_about(array('', 'WI3VX0BU2Z')), 'a record without a title');
	pg_assert_same("About: WI3VX0BU2Z\n\n", pg_comment_admin_mail_about(array('WI3VX0BU2Z', 'WI3VX0BU2Z')), 'a record named by its code');
	pg_assert_same('', pg_comment_admin_mail_about(array('', '')), 'no line');
}

// Both senders of that e-mail name the thread, in each of their sentences.
function test_comment_admin_mail_senders_name_the_thread()
{
	$add = file_get_contents(dirname(__DIR__) . '/pinegrap/add_comment.php');
	$mail = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/mail.php');

	foreach (array(array($add, 2, 'add_comment.php'), array($mail, 1, 'mail.php')) as list($source, $times, $file)) {
		pg_assert_same($times, substr_count($source, '$subject = pg_comment_admin_mail_subject('), $file . ': the subject');
		pg_assert_same($times, substr_count($source, 'pg_comment_admin_mail_about($thread)'), $file . ': the text');
	}
}

// A date in the subject is written as the e-mail's text writes it: a bare
// token would read 10/1/2027 beside a text that says 10.01.2027.
function test_comment_mail_subject_writes_a_date_as_the_text_does()
{
	$date = '%%' . pg_sw_default_date_format('date') . '%%';
	$clock = '%%' . pg_sw_default_date_format('date and time') . '%%';
	$types = array('arrival' => 'date', 'starts at' => 'date and time', 'subject' => 'text box');

	pg_assert_same(
		'A new message[[: ^^arrival^^' . $date . '||: ^^subject^^]]',
		pg_comment_mail_subject_dated(pg_comment_mail_subject('A new message', 'arrival', 'subject'), $types),
		'a date field of the record'
	);
	pg_assert_same('^^starts at^^' . $clock, pg_comment_mail_subject_dated('^^starts at^^', $types), 'a date with its time');
	pg_assert_same('^^arrival^^%%Y%%', pg_comment_mail_subject_dated('^^arrival^^%%Y%%', $types), 'a format of the site\'s own stays');
	pg_assert_same('^^subject^^ ^^other^^', pg_comment_mail_subject_dated('^^subject^^ ^^other^^', $types), 'no date');
	pg_assert_same('Hello', pg_comment_mail_subject_dated('Hello', array()), 'no field');
}
