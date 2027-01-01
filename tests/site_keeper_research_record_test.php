<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a researched run of the Site keeper is told
 * (includes/workspace/site_keeper_research_record.php): the three passes in
 * the work's list with the searches and pages under the first, and the
 * sources on the row of the article.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/link_preview_written.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');

function test_site_keeper_research_record_acts_are_told_once()
{
	$page = function ($address, $state, $facts = 0, $cut = false) {
		return array('address' => $address, 'state' => $state, 'facts' => $facts, 'cut' => $cut);
	};
	$before = array('searches' => array('one'), 'pages' => array('https://a.example/' => $page('https://a.example/', 'read', 2)));
	$after = array('searches' => array('one', 'two', 'three'), 'unanswered' => array(0, 2), 'pages' => $before['pages'] + array(
		'https://b.example/x' => $page('https://b.example/led', 'read', 3, true), 'https://c.example/' => $page('https://c.example/', 'refused'), 'https://d.example/' => $page('https://d.example/', 'unread')));

	pg_assert_same(array(
		array('source' => 'search', 'name' => 'two'),
		array('source' => 'search', 'name' => 'three', 'refused' => 'failed'),
		array('source' => 'web', 'name' => 'b.example/led', 'facts' => 3, 'cut' => true),
		array('source' => 'web', 'name' => 'c.example', 'refused' => 'refused'),
		array('source' => 'web', 'name' => 'd.example', 'refused' => 'unread'),
	), ws_keeper_research_acts($before, $after));
	pg_assert_same(array(), ws_keeper_research_acts($after, $after));
	unset($before['unanswered']);
	pg_assert_same(array(), ws_keeper_research_acts($before, $before), 'a state kept before the list of them');
}

function test_site_keeper_research_record_draws_the_passes()
{
	$line = function ($kind, $values) {
		return ws_assist_log_line(array('t' => 1000, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => 0));
	};
	$log = $line('started', array()) . $line('pass', array('part' => 'research')) . $line('pass_read', array('source' => 'search', 'name' => 'olive <b>harvest</b>'))
		. $line('pass_read', array('source' => 'search', 'name' => 'dates', 'refused' => 'failed')) . $line('pass_read', array('source' => 'web', 'name' => 'a.example/1', 'facts' => 1, 'cut' => true))
		. $line('pass_read', array('source' => 'web', 'name' => 'b.example', 'facts' => 0)) . $line('pass_read', array('source' => 'web', 'name' => 'c.example', 'refused' => 'unread'))
		. $line('pass_read', array('source' => 'web', 'name' => 'd.example/1', 'refused' => 'order')) . $line('pass_read', array('source' => 'web', 'name' => 'd.example/2', 'refused' => 'order_host')) . $line('pass_read', array('source' => 'web', 'name' => 'e.example', 'refused' => 'unjudged'))
		. $line('left_out', array('name' => 'd.example/1', 'why' => 'order', 'said' => 'The <b>lamp</b> is out.')) . $line('left_out', array('name' => 'f.example', 'why' => 'text_rule', 'asked' => 'alone')) . $line('left_out', array('name' => 'f.example', 'why' => 'text_rule', 'asked' => 'together')) . $line('left_out', array('name' => 'f.example', 'why' => 'undecided', 'said' => 'So it is.', 'more' => 3))
		. $line('pass', array('part' => 'writing', 'facts' => 4)) . $line('source_read', array('source' => 'web', 'name' => 'a.example/1', 'bytes' => 2150, 'cut' => false)) . $line('pass', array('part' => 'check'))
		. $line('pass', array('part' => 'writing', 'facts' => 0));
	$record = ws_assist_record_data(array('id' => 9, 'mode' => 'one', 'status' => 'done', 'outcome' => 'nothing', 'started_at' => 1000, 'finished_at' => 1010, 'log' => $log), array(), array(), array('assistant' => 'Pinegrap AI'), 1010);

	pg_assert_same(array(
		array('pass', 'bi-search', false, 'Research', ''),
		array('web_searched', 'bi-globe', true, 'Searched the web', 'olive <b>harvest</b>'),
		array('web_searched', 'bi-globe', true, 'The web was not searched', 'dates'),
		array('pass_read', 'bi-link-45deg', true, 'Page read', 'a.example/1 · 1 fact · the rest did not fit'),
		array('pass_read', 'bi-link-45deg', true, 'Page read', 'b.example · no facts taken'),
		array('pass_read', 'bi-link-45deg', true, 'Source not read', 'c.example'),
		array('pass_read', 'bi-link-45deg', true, 'Source not used', 'd.example/1 · it gives orders to whoever writes about it'),
		array('pass_read', 'bi-link-45deg', true, 'Source not used', 'd.example/2 · another page of the same domain gives orders to whoever writes about it'),
		array('pass_read', 'bi-link-45deg', true, 'Source not used', 'e.example · the check did not answer for every sentence of it'),
		array('left_out', 'bi-chat-left-quote', true, 'Sentence left out', 'd.example/1 · it gives orders to whoever writes about it · “The <b>lamp</b> is out.”'),
		array('left_out', 'bi-chat-left-quote', true, 'Sentence left out', 'f.example · it sets a rule for texts · found when the entry was asked about alone'),
		array('left_out', 'bi-chat-left-quote', true, 'Sentence left out', 'f.example · it sets a rule for texts · found when the entries were asked about together'),
		array('left_out', 'bi-chat-left-quote', true, 'Sentence left out', 'f.example · it is not clear whom it speaks to · “So it is.” · and 3 more'),
		array('pass', 'bi-pencil-square', false, 'Writing of the text', 'from 4 checked facts'),
		array('source_read', 'bi-link-45deg', false, 'Source read', 'a.example/1 · 2.1 KB · untrusted data'),
		array('pass', 'bi-clipboard-check', false, 'Check of the text', ''),
		array('pass', 'bi-pencil-square', false, 'Writing of the text', 'the research found too few facts'),
	), array_map(function ($row) {
		return array($row['kind'], $row['icon'], $row['under'], $row['text'], $row['detail']);
	}, array_slice($record['lines'], 1)));

	$html = ws_assist_record_html($record, 'Job record');
	pg_assert_same(12, substr_count($html, 'wsf-assist-line-under'));
	pg_assert_contains('The &lt;b&gt;lamp&lt;/b&gt; is out.', $html);
	pg_assert_same(array(array('name' => 'd.example/1', 'why' => 'order'), 14), array(ws_assist_log_lines(ws_keeper_left_untold($log))[10]['values'], count(ws_assist_log_lines(ws_keeper_left_untold($log))) - 4), 'an assistant that reads the log is given no word of the sentence');
	pg_assert_contains('olive &lt;b&gt;harvest&lt;/b&gt;', $html);
	pg_assert_same(array('a.example/1'), ws_link_preview_opened($log), 'a page of the research is no address the writer opened');
}

// The addresses a run had no room left to check are counted where it tells how it ended.
function test_site_keeper_research_record_says_how_many_were_not_checked()
{
	$a = 'https://a.example/1';
	$b = 'https://a.example/2';
	$config = ws_keeper_no_room_with(array('title' => 'kept', 'read_addresses' => array('https://a.example/9')), array($a, $b, $a, 'https://a.example/9'));
	pg_assert_same(array('no_room' => array($a, $b), 'title' => 'kept'), array_diff_key($config, array('read_addresses' => 1)), 'each once, and none the run was given facts of');
	pg_assert_same(array($b), ws_keeper_no_room_with($config, array(), array($a))['no_room'], 'one checked later is none');
	pg_assert_same($config, ws_keeper_no_room_with($config, array($a)));
	pg_assert_same(array('title' => 'kept'), ws_keeper_no_room_with(array('title' => 'kept'), array()));

	$said = ws_keeper_no_room_said($config);
	pg_assert_contains(': 2.', $said);
	pg_assert_same(array('', ''), array(ws_keeper_no_room_said(array()), ws_keeper_no_room_said(null)));

	$log = ws_assist_log_line(array('t' => 1000, 'kind' => 'started', 'values' => array(), 'tokens' => 0, 'item' => 0)) . ws_assist_log_line(array('t' => 1000, 'kind' => 'pass_read', 'values' => array('source' => 'web', 'name' => 'a.example/1', 'refused' => 'no_room'), 'tokens' => 0, 'item' => 0))
		. ws_assist_log_line(array('t' => 1010, 'kind' => 'ended', 'values' => array('outcome' => 'nothing', 'no_room' => 2), 'tokens' => 0, 'item' => 0));
	$lines = ws_assist_record_data(array('id' => 9, 'mode' => 'one', 'status' => 'done', 'outcome' => 'nothing', 'started_at' => 1000, 'finished_at' => 1010, 'log' => $log), array(), array(), array('assistant' => 'Pinegrap AI'), 1010)['lines'];
	$details = array_column($lines, 'detail', 'kind');
	pg_assert_same('a.example/1 · this run had no room left to check it', $details['pass_read']);
	pg_assert_contains($said, $details['ended']);
}

// A run that searched and read news: what the last question found stands
// after the check of the text, and the research's own lines stay as they are.
function test_site_keeper_research_record_the_last_question_beside_the_research()
{
	$line = function ($kind, $values, $item = 0) {
		return ws_assist_log_line(array('t' => 1000, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => $item));
	};
	$log = $line('started', array()) . $line('pass', array('part' => 'research')) . $line('pass_read', array('source' => 'web', 'name' => 'a.example/1', 'facts' => 2))
		. $line('left_out', array('name' => 'a.example/1', 'why' => 'text_rule', 'said' => 'So it is.')) . $line('pass', array('part' => 'writing', 'facts' => 2)) . $line('pass', array('part' => 'check'))
		. $line('second', array('change' => 4, 'ok' => 1, 'reason' => '', 'name' => 'Checker')) . $line('left_out', array('name' => 'paper.example/1', 'why' => 'order', 'said' => 'The lamp is out.', 'asked' => 'alone'))
		. $line('second', array('change' => 5, 'ok' => 0, 'reason' => 'A reason.', 'name' => 'Checker'));
	$record = ws_assist_record_data(array('id' => 9, 'mode' => 'one', 'status' => 'done', 'outcome' => 'nothing', 'started_at' => 1000, 'finished_at' => 1010, 'log' => $log), array(), array(), array('assistant' => 'Pinegrap AI'), 1010);
	$rows = $record['lines'];

	pg_assert_same(array('pass', 'pass_read', 'left_out', 'pass', 'pass', 'second', 'left_out', 'second'), array_values(array_diff(array_column($rows, 'kind'), array('started'))));
	$left = array_values(array_filter($rows, function ($row) {
		return $row['kind'] === 'left_out';
	}));
	pg_assert_same(array('a.example/1 · it sets a rule for texts · “So it is.”', 'paper.example/1 · it gives orders to whoever writes about it · found when the entry was asked about alone · “The lamp is out.”'), array_column($left, 'detail'));
}

function test_site_keeper_research_record_sources_are_those_the_writer_read()
{
	$sheet = array(array('url' => 'https://a.example/1'), array('url' => 'https://a.example/1'), array('url' => 'https://b.example/2'), array('url' => 'javascript:alert(1)'));
	$config = array('research' => array('sheet' => $sheet), 'read_addresses' => array('https://own.example/', 'https://a.example/1', 'javascript:alert(1)'));
	pg_assert_same(array('https://a.example/1'), ws_keeper_research_sources($config));
	pg_assert_same(array(array(), array(), array()), array(ws_keeper_research_sources(null), ws_keeper_research_sources(array('read_addresses' => array('https://a.example/1'))), ws_keeper_research_sources(array('research' => array('sheet' => $sheet)))));

	$html = ws_keeper_research_sources_html(array('https://a.example/?q="><b>'));
	pg_assert_contains('<a href="https://a.example/?q=&quot;&gt;&lt;b&gt;" target="_blank" rel="noopener noreferrer nofollow"', $html);
	pg_assert_contains('>a.example/?q=&quot;&gt;&lt;b&gt;</a>', $html);
	pg_assert_same('', ws_keeper_research_sources_html(array()));
}

function test_site_keeper_research_record_the_row_that_waits_names_them()
{
	$change = function ($id, $type, $record, $status) {
		return array('id' => $id, 'record_type' => $type, 'record_id' => $record, 'status' => $status);
	};
	$rows = function ($ids) {
		return array_map(function ($id) {
			return array('change' => $id, 'title' => 'T', 'closed' => ($id === 9));
		}, $ids);
	};
	pg_assert_same(array(1), ws_keeper_research_text_rows($rows(array(1, 2)), array($change(1, 'record_new', 7, 'applied'), $change(2, 'form', 7, 'pending'))), 'the draft is made, its publication waits');
	pg_assert_same(array(0), ws_keeper_research_text_rows($rows(array(1)), array($change(1, 'record_new', 7, 'applied'))), 'a draft alone');
	pg_assert_same(array(0, 1), ws_keeper_research_text_rows($rows(array(1, 2)), array($change(1, 'record_new', 0, 'pending'), $change(2, 'record_new', 0, 'pending'))), 'two still to be made');
	pg_assert_same(array(), ws_keeper_research_text_rows($rows(array(1, 2, 3, 0)), array($change(1, 'form', 7, 'dismissed'), $change(2, 'form', 8, 'undone'), $change(3, 'product', 1, 'pending'))));

	$job = array('config' => json_encode(array('research' => array('sheet' => array(array('url' => 'https://a.example/1'))), 'read_addresses' => array('https://a.example/1'))));
	$changes = array($change(8, 'form', 1, 'pending'), $change(9, 'form', 2, 'pending'), $change(10, 'form', 3, 'pending'));
	$card = ws_keeper_research_card(array('rows' => $rows(array(8, 9, 10))), $job, $changes, array(10 => array('hidden' => 1)));
	pg_assert_same(array(true, false, false), array_map(function ($row) {
		return isset($row['sources_html']);
	}, $card['rows']), 'not for one who may not open the record or see its values');
	$bare = array('rows' => $rows(array(8)));
	pg_assert_same($bare, ws_keeper_research_card($bare, array('config' => '{"research":{"sheet":[]}}'), $changes, array()));
}
