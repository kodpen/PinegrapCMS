<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filter a record's rich text is printed through on the site
 * (includes/fn/rich_text_record.php): the team's when its sender and its last
 * writer are of the team, the visitor's otherwise; and the links a visitor's
 * text is marked at.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

// What tests/helpers/rich_text_record_run.php saw, null where it cannot run.
function _rich_text_record_run()
{
	static $seen = null;

	if ($seen === null) {
		$text = function_exists('exec') ? (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/rich_text_record_run.php') . ' 2>&1') : '{"skipped":true}';
		$seen = json_decode($text, true);

		if (!is_array($seen)) {
			throw new RuntimeException($text);
		}
	}

	return empty($seen['skipped']) ? $seen : null;
}

function test_rich_text_record_who_wrote_it()
{
	$seen = _rich_text_record_run();
	if ($seen === null) return;

	$is = function ($id) use ($seen) { return $seen['profiles'][$id]; };
	pg_assert_same('staff', $is(1), 'a manager sent and wrote it');
	pg_assert_same('visitor', $is(2), 'sent without signing in');
	pg_assert_same('visitor', $is(3), 'a member');
	pg_assert_same('visitor', $is(4), 'the team changed the status of a visitor\'s');
	pg_assert_same('visitor', $is(5), 'the team changed the status of a member\'s');
	pg_assert_same('visitor', $is(6), 'a member wrote the team\'s since');
	pg_assert_same('staff', $is(7), 'the forms right and the folder');
	pg_assert_same('visitor', $is(8), 'the forms right, another folder');
	pg_assert_same('visitor', $is(9), 'the forms right without the folder');
	pg_assert_same('visitor', $is(10), 'the sender\'s account is deleted');
	pg_assert_same('visitor', $is(11), 'the writer\'s account is deleted');
	pg_assert_same('visitor', $is(12), 'no last writer');
	pg_assert_same('visitor', $is(777), 'no such record');
}

function test_rich_text_record_imported()
{
	$seen = _rich_text_record_run();
	if ($seen === null) return;

	pg_assert_same('staff', $seen['profiles'][20], 'without a sender');
	pg_assert_same('staff', $seen['profiles'][21], 'its author\'s account is no member of the team');
	pg_assert_same('visitor', $seen['profiles'][22], 'a member wrote it since');
	pg_assert_same('visitor', $seen['profiles'][23], 'the import row names something else');
	pg_assert_same('visitor', $seen['profiles'][24], 'sent after the import ended');
	pg_assert_same('visitor', $seen['profiles'][25], 'no last writer');
}

function test_rich_text_record_questions_of_a_list()
{
	$seen = _rich_text_record_run();
	if ($seen === null) return;

	pg_assert_same(1, $seen['asked'], 'a hundred records of people met before: one query');
	pg_assert_same(0, $seen['plain'], 'no rich text, nothing asked');
	pg_assert_same(array('staff', 'visitor'), $seen['rows']);
}

function test_rich_text_record_given_to_an_account()
{
	$seen = _rich_text_record_run();
	if ($seen === null) return;

	$filtered = '<p>T <a href="/a">in</a> <a href="https://out.example/" rel="nofollow ugc noopener">out</a></p>';
	pg_assert_same(array(false, 0, true), $seen['lost'], 'another request gave it: nothing is written');
	pg_assert_same(array(false, 0, true), $seen['broken'], 'an answer that cannot be written gives nothing');
	pg_assert_same(array(true, 1, array($filtered, $seen['body'], $seen['body'])), $seen['given'], 'the rich text alone, not a plain answer nor the office\'s');
	pg_assert_same('visitor', $seen['given_profile']);
	pg_assert_same($filtered, $seen['printed'], 'the team changed its status since');
}

// A text that is filtered already stays byte for byte.
function test_rich_text_record_stored_text_left()
{
	$mark = ' rel="nofollow ugc noopener"';
	pg_assert_same(null, pg_rich_text_visitor_stored('<p>a <a href="https://out.example/"' . $mark . '>b</a></p>'));
	pg_assert_same(null, pg_rich_text_visitor_stored('<p>a <a href="{path}x"' . $mark . '>b</a></p>'), 'marked by an older filter');
	pg_assert_same('<p><a href="https://out.example/"' . $mark . '>b</a></p>', pg_rich_text_visitor_stored('<p><a href="https://out.example/">b</a></p>'));
	pg_assert_same('<p>a</p>', pg_rich_text_visitor_stored('<p class="x">a</p>'));
}

// Every place that puts an account on a record filters its text.
function test_rich_text_record_every_giving_filters()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php') as $file) {
		$source = (string) file_get_contents($file);

		if (preg_match('/UPDATE forms SET user_id = \?/', $source)) {
			pg_assert_true((strpos($source, 'pg_record_rich_text_given(') !== false) || (strpos($source, 'pg_record_give_claimed(') !== false), basename($file));
		}
	}
}

// Every place that prints a stored answer of a record asks who wrote it.
function test_rich_text_record_printing_places()
{
	foreach (array(
		'get_form_item_view.php' => 'pg_sanitize_rich_text($data, $rich_text_profile)',
		'get_form_list_view.php' => 'pg_record_rich_text_profiles(array_column($forms, \'id\'))',
		'get_custom_form_confirmation_screen_content.php' => 'pg_sanitize_rich_text($field[\'data\'], $rich_text_profile)',
		'includes/fn/widgets.php' => 'pg_sw_index_form_data(pg_record_rich_text_rows($data_rows))',
		'includes/fn/collections.php' => 'pg_sw_index_form_data(pg_record_rich_text_rows(',
		'includes/fn/activitypub_outbox.php' => 'pg_record_rich_text_profile($form_id)',
	) as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains('pg_record_rich_text_profile($form_id)', pg_test_function_source('pg_feed_item_content_xml'), 'feed');
	pg_assert_contains('if (!pg_submitted_forms_manager($user, $custom_form_page_id, $folder_id)) {', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php'), 'one definition of the team');
}

// The token of a record's rich text, by what its row says.
function test_rich_text_record_token()
{
	$row = array('form_id' => 7, 'field_name' => 'body', 'field_label' => '', 'field_type' => 'text area', 'field_wysiwyg' => 1, 'data' => '<p class="lead">x</p>');
	$custom = pg_sw_index_form_data(array($row));
	pg_assert_same('<p>x</p>', pg_sw_apply_tokens('^^body^^', array(), $custom[7]), 'a row that does not say');
	$custom = pg_sw_index_form_data(array($row + array('rich_profile' => 'staff')));
	pg_assert_same('<p class="lead">x</p>', pg_sw_apply_tokens('^^body^^', array(), $custom[7]));
}

// Two records' texts in one value: the team's filter only when both are theirs.
function test_rich_text_record_references_joined()
{
	$spec = array('field' => 'ref', 'show' => 'body', 'kind' => '', 'page_id' => 5);
	$value = function ($profile) { return array('body' => array('data' => 'x', 'type' => 'text area', 'wysiwyg' => 1, 'translate' => 1) + ($profile ? array('rich_profile' => $profile) : array())); };
	$shown = function ($one, $two) use ($spec, $value) {
		return pg_coll_ref_value($spec, array('ref' => array('data' => 'a, b')), array('codes' => array('a' => 1, 'b' => 2), 'records' => array(1 => $value($one), 2 => $value($two))))['rich_profile'] ?? 'visitor';
	};
	pg_assert_same('staff', $shown('staff', 'staff'));
	pg_assert_same('visitor', $shown('staff', 'visitor'));
	pg_assert_same('visitor', $shown('visitor', 'staff'));
}

function test_rich_text_record_links()
{
	foreach (array('', '#a', 'page', '/a', '{path}a', 'mailto:a@b.c', 'tel:+1', 'https://www.example.org/x', ' HTTP://WWW.example.org') as $href) {
		pg_assert_false(_pg_rich_text_link_leads_out($href, 'www.example.org'), $href);
	}

	foreach (array('//x.y', '/\\x.y', "/\t/x.y", '{path}/x.y', 'https://example.com', 'https://www.example.org.evil.test/', 'https://www.example.org@evil.test/', 'https:x.y') as $href) {
		pg_assert_true(_pg_rich_text_link_leads_out($href, 'www.example.org'), $href);
	}

	$text = '<a href="{path}a" rel="author" target="_blank">x</a><a href="mailto:a@b.c" rel="me">m</a>';
	pg_assert_same('<a href="{path}a" target="_blank">x</a><a href="mailto:a@b.c">m</a>', pg_sanitize_rich_text($text), 'no rel of a visitor\'s choosing');
}
