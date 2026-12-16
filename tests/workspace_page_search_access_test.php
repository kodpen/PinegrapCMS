<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page's search engine fields in the Workspace's change catalogue
 * (includes/workspace/changes.php) and the assistant's reading of a page
 * (includes/workspace/ai.php): a page that is not open to everyone is told
 * as such to the assistant, a proposal of its noindex or sitemap is refused
 * before it becomes a card, and the noindex row reads as a state
 * ("Search engines: Open → Closed"), never a negative label over No → Yes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A page in a folder for signed-in people: a proposed noindex or sitemap is
// refused with the sentence the assistant passes on; the same proposal on a
// public page, or another field on the closed one, goes on to a card.
function test_workspace_page_search_access_refuses_a_closed_page()
{
	$sentence = lang('This page is not open to visitors, so search engines cannot read it.');

	foreach (array('registration', 'membership', 'private', 'guest') as $access) {
		pg_assert_same($sentence, ws_change_page_search_refusal(array('noindex' => true), $access), 'noindex, ' . $access);
		pg_assert_same($sentence, ws_change_page_search_refusal(array('sitemap' => false), $access), 'sitemap, ' . $access);
		pg_assert_same($sentence, ws_change_page_search_refusal(array('title' => 'Hesabım', 'noindex' => false), $access), 'with another field, ' . $access);
		pg_assert_same('', ws_change_page_search_refusal(array('title' => 'Hesabım'), $access), 'a title alone, ' . $access);
	}

	pg_assert_same('', ws_change_page_search_refusal(array('noindex' => true), 'public'), 'a public page: noindex');
	pg_assert_same('', ws_change_page_search_refusal(array('sitemap' => true, 'noindex' => false), 'public'), 'a public page: both');
}

// The page check ends on that refusal, read from the folder the page is in
// (or moved to by the same proposal).
function test_workspace_page_search_access_is_the_page_check()
{
	$check = pg_test_function_source('ws_change_check');
	$start = strpos($check, "case 'page':");
	$page = substr($check, $start, strpos($check, "case 'file':", $start) - $start);

	pg_assert_contains('ws_change_page_search_refusal($values, ws_change_page_access($record, $values))', $page, 'the page check refuses a closed page');

	$access = pg_test_function_source('ws_change_page_access');

	pg_assert_contains("get_access_control_type(", $access, 'the folder\'s access type');
	pg_assert_contains("\$values['folder_id']", $access, 'a move in the same proposal');
}

// What read_record gives for a page: open to everyone, or its access type
// with the sentence that keeps its search fields out of an SEO answer.
function test_workspace_page_search_access_reaches_the_assistant()
{
	pg_assert_same(array('open_to' => 'everyone'), ws_ai_page_open_to('public'), 'a public page');

	$closed = ws_ai_page_open_to('registration');

	pg_assert_same('registration', $closed['open_to'], 'a page for signed-in people');
	pg_assert_contains('This page is not open to visitors, so search engines cannot read it.', $closed['search_engines'], 'told so');

	pg_assert_contains("ws_ai_page_open_to(ws_change_page_access(\$record))", pg_test_function_source('ws_ai_record_present'), 'read_record adds it to a page');
}

// The noindex row reads as a state in both directions, in the card, the
// decision's sentence and the Compare dialog (all ws_change_show()); any
// other switch keeps Yes / No, and the catalogue has no other negative label.
function test_workspace_page_search_access_row_reads_as_a_state()
{
	pg_assert_same(array(lang('Closed'), lang('Open')), ws_change_bool_words('page', 'noindex'), 'noindex: Closed when on');
	pg_assert_same(array(lang('Yes'), lang('No')), ws_change_bool_words('page', 'sitemap'), 'the site map switch');
	pg_assert_same(array(lang('Yes'), lang('No')), ws_change_bool_words('product', 'enabled'), 'a product switch');

	$types = pg_test_ws_change_types();
	$label = function ($field) {
		return is_object($field[2]) ? (string) $field[2]->code : (string) $field[2];
	};

	pg_assert_same("lang('Search engines')", $label($types['page']['fields']['noindex']), 'the label is a state');
	pg_assert_contains('ws_change_bool_words($type, $name)', pg_test_function_source('ws_change_show'), 'the card shows the switch\'s words');
	pg_assert_contains('ws_change_bool_words($type, $name)', pg_test_function_source('ws_quick_edit_field_meta'), 'and the record drawer');

	foreach ($types as $kind => $info) {
		foreach ((array) ($info['fields'] ?? array()) as $name => $field) {
			if (($field[0] ?? '') === 'bool') {
				pg_assert_false((bool) preg_match("/^lang\\('(Closed|Not |No |Hidden|Off)/i", $label($field)), 'no negative switch label: ' . $kind . '.' . $name);
			}
		}
	}
}
