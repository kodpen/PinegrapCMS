<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for HTML in the plain text fields of an assistant's proposals
 * (includes/workspace/change_plain_fields.php): what counts as a tag, the
 * refusal by field, and what a record that is read says of its fields.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function change_plain_fields_test_record()
{
	return array(
		'__answers'      => array('body' => 'Old', 'story' => ''),
		'__answer_kinds' => array('body' => array('rich' => false), 'story' => array('rich' => true)),
	);
}

function change_plain_fields_test_answers($from, $to)
{
	return array(array('name' => 'answers', 'from' => $from, 'to' => $to));
}

function test_change_plain_fields_tags()
{
	foreach (array('<a href="/x">First</a>', '<b>x</b>', 'one<br>two', 'one<br />two', '<img src=/a.jpg>', '<P class="x">open') as $text) {
		pg_assert_same(1, count(ws_plain_field_tags($text)), 'code: ' . $text);
	}

	foreach (array('a < b', '&lt;b&gt;x&lt;/b&gt;', 'Size <M>', 'Size <S> or <b>', '<Şişli>', 'a <b and c> d', '1 < 2 > 0', '', null, array('<br>')) as $text) {
		pg_assert_same(array(), ws_plain_field_tags($text), 'text: ' . var_export($text, true));
	}
}

function test_change_plain_fields_answers()
{
	$record = change_plain_fields_test_record();
	$from = array('body' => 'Old', 'story' => '');
	$link = 'Old <a href="/no-such-page-here">İlk bağlantı</a>';

	$refusal = ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('body' => $link) + $from));
	pg_assert_contains('body', $refusal, 'the field is named');
	pg_assert_contains('<a href="/no-such-page-here">', $refusal, 'with the tag');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('story' => $link) + $from)), 'a rich text takes it');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('body' => 'a < b, &lt;') + $from)), 'a lone sign is text');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('else' => $link))), 'a field that is not known is another check\'s');

	$held = array('body' => $link, 'story' => '');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => $link . ' more') + $held)), 'a tag that was there does not stop another change');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => 'clean') + $held)), 'and may be taken out');
	pg_assert_true(ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => $link . $link) + $held)) !== '', 'one more is refused');
}

function test_change_plain_fields_kinds()
{
	$one = function ($name, $to) {
		return array(array('name' => $name, 'from' => '', 'to' => $to));
	};

	foreach (array('product' => 'short_description', 'product_new' => 'title', 'product_group' => 'short_description', 'variant_set' => 'name', 'calendar_event' => 'location', 'page' => 'meta_description') as $type => $name) {
		pg_assert_true(ws_plain_fields_refusal($type, null, $one($name, '<b>x</b>')) !== '', $type . ' ' . $name);
	}

	foreach (array('product', 'product_new', 'product_group', 'variant_set') as $type) {
		pg_assert_same('', ws_plain_fields_refusal($type, null, $one('full_description', '<b>x</b>')), $type . ' takes HTML in its description');
	}

	pg_assert_same('', ws_plain_fields_refusal('note', null, $one('title', '<b>x</b>')), 'a kind not listed is left alone');

	// Every field named is one the kind has.
	$types = ws_change_types();

	foreach (ws_plain_fields_of() as $type => $kinds) {
		if (!isset($types[$type]) || in_array($type, array('product_group', 'variant_set'), true)) {
			continue;
		}

		foreach (array_merge($kinds['plain'], $kinds['rich']) as $name) {
			pg_assert_true(ws_change_field($types[$type], $name) !== null, $type . ' has ' . $name);
		}
	}
}

function test_change_plain_fields_told()
{
	$told = ws_plain_fields_told('form', change_plain_fields_test_record());
	pg_assert_same(array('body' => 'plain text, no HTML tags', 'story' => 'simple HTML'), $told['text_fields'], 'each answer says what it takes');
	pg_assert_same('simple HTML', ws_plain_fields_told('product', array())['text_fields']['details'] ?? '', 'a product too');
	pg_assert_same(array(), ws_plain_fields_told('note', array()), 'nothing where there is one sort');
	pg_assert_true(ws_plain_field_answer_rich(array('type' => 'text box', 'wysiwyg' => 1)) === false, 'an editor switch left on a text box');
	pg_assert_true(ws_plain_field_answer_rich(array('type' => 'text area', 'wysiwyg' => 0), 'html'), 'an answer stored as HTML');
}

function test_change_plain_fields_rich_kept()
{
	pg_assert_same('a < b', ws_plain_field_rich_kept('a < b'), 'a text stays as written');

	$kept = ws_plain_field_rich_kept('<p onclick="x()">Hi <a href="/a">b</a></p><script>x()</script>');
	pg_assert_contains('{path}a.jpg', ws_plain_field_rich_kept('<p><img src="{path}a.jpg"></p>'), 'the site\'s own address stays');
	pg_assert_contains('<a href="/a"', $kept, 'the link stays');
	pg_assert_true((strpos($kept, 'script') === false) && (strpos($kept, 'onclick') === false), 'nothing that runs does');
}

function test_change_plain_fields_wired()
{
	$input = pg_test_function_source('ws_changes_input');
	pg_assert_contains('ws_plain_fields_refusal($type, $record, $list)', $input, 'asked for each change proposed');
	pg_assert_contains("? 'html' : 'standard'", pg_test_function_source('ws_change_write_form'), 'HTML of a rich text is stored as HTML');
	pg_assert_contains('ws_plain_fields_told(', pg_test_function_source('ws_ai_record_present'), 'and told where a record is read');
}
