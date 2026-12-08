<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page text and review date areas of the assistant box
 * (includes/workspace/assist_page_text.php, assist_review.php): the words a
 * page shows, the find list's refusals, the texts a change keeps, the rule
 * that only words change, the review date kinds, the date's change and its
 * undo, and the drawer's line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A heading, a paragraph with a link, a paragraph said twice, a kept menu
// region holding words and a paragraph whose words come from the data.
function workspace_flow_assist_page_text_test_tree()
{
	return pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'h2', 'text' => 'Serving businesses since 2017'), 'children' => array()),
			array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'paragraph', 'text' => 'Our team has <a href="/team">six people</a>.'), 'children' => array()),
			array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'Call us today.'), 'children' => array()),
			array('type' => 'content', '_id' => 'sd_5', 'props' => array('contentType' => 'paragraph', 'text' => 'Call us today.'), 'children' => array()),
			array('type' => 'region', '_id' => 'sd_6', 'props' => array('regionType' => 'menu', 'regionName' => 'main'), 'children' => array()),
			array('type' => 'content', '_id' => 'sd_7', 'props' => array('contentType' => 'paragraph', 'text' => 'Bound words', '_bindings' => array('text' => 'page.title')), 'children' => array()),
		),
	));
}

function test_workspace_flow_assist_page_text_kind()
{
	$types = ws_assist_pt_types();

	pg_assert_same(array('page_text'), array_keys($types));
	pg_assert_same('page', $types['page_text']['tag']);
	pg_assert_same(array('update'), $types['page_text']['actions']);
	pg_assert_same('words', $types['page_text']['fields']['words'][0]);
	pg_assert_same('page', ws_assist_item_type('page_text'), 'an item of its page');
	pg_assert_same('page', ws_assist_item_type('review_date'));
	pg_assert_same('form', ws_assist_item_type('record_review_date'));
}

function test_workspace_flow_assist_page_text_words()
{
	$words = ws_assist_pt_words(workspace_flow_assist_page_text_test_tree());

	pg_assert_same('Serving businesses since 2017', $words['sd_2:text'] ?? null, 'a semantic text');
	pg_assert_same('Our team has <a href="/team">six people</a>.', $words['sd_3:text'] ?? null, 'a content text with its markup');
	pg_assert_false(isset($words['sd_7:text']), 'a bound text is not words of the page');
}

function test_workspace_flow_assist_page_text_replace()
{
	$tree = workspace_flow_assist_page_text_test_tree();
	$out = ws_assist_pt_replace($tree, array(array('find' => 'six', 'replace' => 'eight'), array('find' => '2017', 'replace' => '2016')));

	pg_assert_same('', $out['error']);
	pg_assert_same(array('sd_2:text' => 'Serving businesses since 2017', 'sd_3:text' => 'Our team has <a href="/team">six people</a>.'), $out['from']);
	pg_assert_same(array('sd_2:text' => 'Serving businesses since 2016', 'sd_3:text' => 'Our team has <a href="/team">eight people</a>.'), $out['to'], 'only the words change, the link stays');
}

function test_workspace_flow_assist_page_text_find_refusals()
{
	$tree = workspace_flow_assist_page_text_test_tree();

	$twice = ws_assist_pt_replace($tree, array(array('find' => 'Call us today', 'replace' => 'Call us now')));
	pg_assert_contains('2 times', $twice['error'], 'a text found more than once is refused');

	$none = ws_assist_pt_replace($tree, array(array('find' => 'seven people', 'replace' => 'eight people')));
	pg_assert_contains('not found', $none['error'], 'a text not found is refused');

	$bound = ws_assist_pt_replace($tree, array(array('find' => 'Bound words', 'replace' => 'Other words')));
	pg_assert_contains('not found', $bound['error'], 'a bound text is not searched');

	$same = ws_assist_pt_replace($tree, array(array('find' => 'six', 'replace' => 'six')));
	pg_assert_true($same['error'] !== '', 'nothing would change');

	pg_assert_true(ws_assist_pt_replace($tree, array())['error'] !== '', 'an empty list');
	pg_assert_true(ws_assist_pt_replace($tree, array(array('find' => '', 'replace' => 'x')))['error'] !== '', 'an empty find');
	pg_assert_true(ws_assist_pt_replace($tree, array(array('find' => 'six')))['error'] !== '', 'no replace');
	pg_assert_true(ws_assist_pt_replace($tree, array_fill(0, WS_ASSIST_PT_PAIRS_MAX + 1, array('find' => 'six', 'replace' => 'x')))['error'] !== '', 'too many pairs');

	$second = ws_assist_pt_replace($tree, array(array('find' => 'six', 'replace' => 'eight'), array('find' => 'nine', 'replace' => 'ten')));
	pg_assert_contains('words[1]', $second['error'], 'the refused pair is named');
}

function test_workspace_flow_assist_page_text_value()
{
	$field = ws_assist_pt_types()['page_text']['fields']['words'];

	pg_assert_same(array('sd_2:text' => 'A', 'sd_3:_attrs:title' => 'B'), ws_assist_pt_value($field, array('sd_3:_attrs:title' => 'B', 'sd_2:text' => 'A')));
	pg_assert_same(array('sd_2:text' => 'A'), ws_assist_pt_value($field, '{"sd_2:text":"A"}'), 'as JSON');
	pg_assert_same(null, ws_assist_pt_value($field, array('no key' => 'A')), 'a key is node:field');
	pg_assert_same(null, ws_assist_pt_value($field, array()), 'at least one text');
	pg_assert_same(null, ws_assist_pt_value($field, 'text'));
}

function test_workspace_flow_assist_page_text_pair_and_stale()
{
	$page = array('sd_2:text' => 'Old', 'sd_3:text' => 'Same');
	$pair = ws_assist_pt_pair($page, array('sd_2:text' => 'New', 'sd_3:text' => 'Same', 'sd_9:text' => 'X'));

	pg_assert_same(array('sd_9:text'), $pair['unknown']);
	pg_assert_same(array('sd_2:text' => 'Old'), $pair['from'], 'only the texts that change are kept');
	pg_assert_same(array('sd_2:text' => 'New'), $pair['to']);

	pg_assert_same(array('sd_2:text' => 'Old'), ws_assist_pt_now($page, array('sd_2:text' => 'Old')), 'the page now, read at the change\'s texts');
	pg_assert_same(array('sd_2:text' => null), ws_assist_pt_now(array(), array('sd_2:text' => 'Old')), 'a text gone reads as moved');
}

function test_workspace_flow_assist_page_text_only_words()
{
	pg_assert_true(ws_assist_pt_keeps(array('a:text' => 'Our <a href="/t">six</a>.'), array('a:text' => 'Our <a href="/t">eight</a>.')));
	pg_assert_false(ws_assist_pt_keeps(array('a:text' => 'Our <a href="/t">six</a>.'), array('a:text' => 'Our <a href="/x">six</a>.')), 'a link changed');
	pg_assert_false(ws_assist_pt_keeps(array('a:text' => 'Six'), array('a:text' => '<b>Six</b>')), 'a tag added');
	pg_assert_false(ws_assist_pt_keeps(array('a:text' => 'Hi {var:1}'), array('a:text' => 'Hi')), 'a value of a sentence dropped');
	pg_assert_false(ws_assist_pt_keeps(array('a:text' => 'Hi'), array('b:text' => 'Hi')), 'another text');
}

function test_workspace_flow_assist_page_text_undo()
{
	$types = ws_assist_pt_types();
	$row = array('record_type' => 'page_text', 'action' => 'update', 'record_id' => 4, 'fields' => json_encode(array(array('name' => 'words', 'from' => array('sd_2:text' => 'Old'), 'to' => array('sd_2:text' => 'New')))));

	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'words', 'from' => array('sd_2:text' => 'New'), 'to' => array('sd_2:text' => 'Old')))), ws_agent_undo_reverse($row, $types), 'undo puts the words back');
}

function test_workspace_flow_assist_page_text_diff_tab()
{
	$tabs = ws_assist_pt_diff_tabs(array(array('name' => 'words', 'from' => array('sd_2:text' => 'Since 2017', 'sd_3:text' => 'Our <a href="/t">six</a> people.'), 'to' => array('sd_2:text' => 'Since 2016', 'sd_3:text' => 'Our <a href="/t">eight</a> people.'))));

	pg_assert_same(1, count($tabs));
	pg_assert_same(2, $tabs[0]['count'], 'a change a text');
	pg_assert_same(false, $tabs[0]['editable']);
	pg_assert_contains('2017', implode('', array_column($tabs[0]['diff']['from'], 'text')));
	pg_assert_false(strpos(implode('', array_column($tabs[0]['diff']['to'], 'text')), '<a') !== false, 'the words, not the markup');
}

function test_workspace_flow_assist_review_kinds()
{
	$types = ws_assist_rd_types();

	pg_assert_same(array('review_date', 'record_review_date'), array_keys($types));
	pg_assert_same('page', $types['review_date']['tag']);
	pg_assert_same('form', $types['record_review_date']['tag']);
	pg_assert_same('forms', $types['record_review_date']['right']);
	pg_assert_same('date', $types['review_date']['fields']['review_on'][0]);
	pg_assert_same('page', ws_assist_rd_kind_of('review_date'));
	pg_assert_same('record', ws_assist_rd_kind_of('record_review_date'));
	pg_assert_same('', ws_assist_rd_kind_of('page'));
}

function test_workspace_flow_assist_review_date_change_and_undo()
{
	$types = ws_assist_rd_types();
	$field = $types['review_date']['fields']['review_on'];

	pg_assert_same('2027-06-04', ws_change_value($field, '2027-06-04'));
	pg_assert_same(null, ws_change_value($field, '2027-02-30'), 'an impossible date');
	pg_assert_same('2026-12-04', ws_change_current_value($field, array('__review_on' => '2026-12-04')));
	pg_assert_same('', ws_change_current_value($field, array('__review_on' => '')), 'no date');

	$row = array('record_type' => 'review_date', 'action' => 'update', 'record_id' => 4, 'fields' => json_encode(array(array('name' => 'review_on', 'from' => '2026-12-04', 'to' => '2027-06-04'))));
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'review_on', 'from' => '2027-06-04', 'to' => '2026-12-04'))), ws_agent_undo_reverse($row, $types), 'undo puts the old date back');

	$none = array('record_type' => 'record_review_date', 'action' => 'update', 'record_id' => 9, 'fields' => json_encode(array(array('name' => 'review_on', 'from' => '', 'to' => '2027-01-10'))));
	pg_assert_same('', ws_agent_undo_reverse($none, $types)['fields'][0]['to'], 'a record that had no date loses it again');
}

function test_workspace_flow_assist_review_refusals()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_review.php');

	pg_assert_same('', ws_assist_rd_problem(true, 0, true, '2027-01-10'), 'nobody\'s item, a real date');
	pg_assert_same('', ws_assist_rd_problem(true, 5, true, ''), 'its person may edit it; the date cleared');
	pg_assert_contains('Recycle Bin', ws_assist_rd_problem(false, 0, true, '2027-01-10'), 'an item Content review does not count');
	pg_assert_same(lang('That is not a date.'), ws_assist_rd_problem(true, 0, true, '2027-02-30'));

	// The person Content review keeps would make pg_content_review_save()
	// refuse the write: the check names it, so no proposal waits for an
	// approval that can only fail.
	$person = ws_assist_rd_problem(true, 5, false, '2027-01-10');
	pg_assert_contains('Content review', $person, 'a person who may no longer edit the item is named');
	pg_assert_true($person !== ws_assist_rd_problem(false, 0, true, '2027-01-10'), 'not the sentence of an item that does not count');
}

function test_workspace_flow_assist_review_line()
{
	$line = ws_assist_rd_line(array(array('name' => 'review_on', 'from' => '2026-12-04', 'to' => '2027-06-04')));

	pg_assert_same(2, count($line));
	pg_assert_true(($line[0] !== '') && ($line[1] !== '') && ($line[0] !== $line[1]), 'the old date and the new one');
	pg_assert_same(array(), ws_assist_rd_line(array(array('name' => 'title', 'from' => 'a', 'to' => 'b'))), 'no date, no line');
}

function test_workspace_flow_assist_page_text_show()
{
	pg_assert_same('Since 2017 · Our six & more', ws_assist_pt_show(array('b:text' => 'Our <a href="/t">six</a> &amp; more', 'a:text' => 'Since  2017')), 'the words as read, markup dropped');
	pg_assert_same('Since…', ws_assist_pt_show(array('a:text' => 'Since 2017'), 6), 'cut at the limit');
}

function test_workspace_flow_assist_page_text_whole_text_emptied()
{
	// A pair that takes away a text whole is named, never lost beside the
	// other pairs.
	$tree = workspace_flow_assist_page_text_test_tree();

	$alone = ws_assist_pt_replace($tree, array(array('find' => 'Serving businesses since 2017', 'replace' => '')));
	pg_assert_contains('words[0]', $alone['error']);
	pg_assert_contains('whole text', $alone['error']);

	$beside = ws_assist_pt_replace($tree, array(array('find' => 'six', 'replace' => 'eight'), array('find' => 'Serving businesses since 2017', 'replace' => ' ')));
	pg_assert_contains('words[1]', $beside['error'], 'a text left blank is refused too');

	$part = ws_assist_pt_replace($tree, array(array('find' => ' since 2017', 'replace' => '')));
	pg_assert_same('', $part['error'], 'words taken out of a text still change it');
	pg_assert_same(array('sd_2:text' => 'Serving businesses'), $part['to']);
}
