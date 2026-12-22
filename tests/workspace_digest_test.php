<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest's setting (includes/workspace/digest.php) that
 * need no database: the stored row with its defaults, the copy of Claude's
 * daily summary, the topics offered by the tools that have landed, the
 * checks of a Save, the row's line of state and the card as drawn.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_digest_normalize_and_seed()
{
	$all = array('mail', 'orders', 'approvals', 'flows', 'tasks', 'stock', 'figures');

	pg_assert_same(array('on' => false, 'writer' => '', 'hour' => 8, 'channel_id' => 0, 'topics' => $all, 'known' => $all, 'by' => 0, 'quiet' => ''), ws_digest_normalize(null), 'nothing stored: off at 08:00, every topic, the writer open');
	pg_assert_same(array('on' => true, 'writer' => 'ai', 'hour' => 0, 'channel_id' => 3, 'topics' => array('orders', 'figures'), 'known' => $all, 'by' => 0, 'quiet' => ''),
		ws_digest_normalize(array('on' => 1, 'writer' => 'ai', 'hour' => '0', 'channel_id' => '3', 'topics' => array('figures', 'orders', 'gossip'), 'known' => $all)), 'midnight, the topics in their order, an unknown one left out');

	// A row stored before Tasks and deadlines and Stock and campaigns: both
	// ticked; one stored since keeps them as saved.
	pg_assert_same(array('orders', 'tasks', 'stock', 'figures'), ws_digest_normalize(array('topics' => array('figures', 'orders')))['topics'], 'a row before the new topics: they are ticked');
	pg_assert_same(array('orders', 'stock'), ws_digest_normalize(array('topics' => array('orders', 'stock'), 'known' => $all))['topics'], 'a row saved with them: an unticked one stays so');
	pg_assert_same(array(), ws_digest_normalize(array('topics' => array(), 'known' => $all))['topics'], 'none ticked stays none');
	pg_assert_same(ws_digest_normalize(array('topics' => array('mail'))), ws_digest_normalize(ws_digest_normalize(array('topics' => array('mail')))), 'read twice, the same');
	pg_assert_same(8, ws_digest_normalize(array('hour' => 24))['hour'], 'no such hour');
	pg_assert_same('', ws_digest_normalize(array('writer' => 'bard'))['writer'], 'no such writer: open');
	pg_assert_same('claude', ws_digest_normalize(array('writer' => 'claude'))['writer'], 'Claude kept');

	// Claude's daily summary as config held it.
	pg_assert_same(array('on' => true, 'writer' => 'claude', 'hour' => 9, 'channel_id' => 4, 'topics' => $all, 'known' => $all, 'by' => 0, 'quiet' => ''), ws_digest_seed(9, 4), 'an hour and a channel: on');
	pg_assert_same(array('on' => false, 'writer' => '', 'hour' => 8, 'channel_id' => 4, 'topics' => $all, 'known' => $all, 'by' => 0, 'quiet' => ''), ws_digest_seed(WS_CLAUDE_SUMMARY_OFF, 4), 'off keeps the channel and leaves the writer open');
	pg_assert_false(ws_digest_seed(9, 0)['on'], 'no channel: off');
}

function test_workspace_digest_writer_nobody_chose()
{
	// No row: Pinegrap AI when ready, else Claude when ready, else Pinegrap AI.
	pg_assert_same('ai', ws_digest_writer(ws_digest_normalize(null), true, true), 'no row, both ready: Pinegrap AI');
	pg_assert_same('ai', ws_digest_writer(ws_digest_normalize(null), true, false), 'no row, Pinegrap AI ready');
	pg_assert_same('claude', ws_digest_writer(ws_digest_normalize(null), false, true), 'no row, only Claude ready');
	pg_assert_same('ai', ws_digest_writer(ws_digest_normalize(null), false, false), 'no row, neither ready');
	pg_assert_same('ai', ws_digest_writer(ws_digest_seed(WS_CLAUDE_SUMMARY_OFF, 0), true, true), 'the first read with no Claude summary');

	// Off, by 0, naming Claude: what the first read wrote before, nobody's choice.
	$seeded = ws_digest_normalize(array('on' => false, 'writer' => 'claude', 'by' => 0));
	pg_assert_same('ai', ws_digest_writer($seeded, true, true), 'off row by 0 naming Claude: Pinegrap AI');
	pg_assert_same('claude', ws_digest_writer($seeded, false, true), 'off row by 0 naming Claude, only Claude ready');

	// A choice stays.
	pg_assert_same('claude', ws_digest_writer(ws_digest_normalize(array('on' => true, 'writer' => 'claude')), true, true), 'on row naming Claude stays');
	pg_assert_same('claude', ws_digest_writer(ws_digest_seed(9, 4), true, true), 'a digest copied from Claude\'s summary stays Claude\'s');
	pg_assert_same('claude', ws_digest_writer(ws_digest_normalize(array('on' => false, 'writer' => 'claude', 'by' => 5)), true, true), 'off row saved by an administrator naming Claude stays');
	pg_assert_same('ai', ws_digest_writer(ws_digest_normalize(array('on' => false, 'writer' => 'ai')), false, true), 'off row naming Pinegrap AI stays');
}

function test_workspace_digest_topics_offered()
{
	pg_assert_same(array('mail', 'orders', 'stock', 'figures'), ws_digest_topics_offered(array('answer', 'read_record', 'list_mail', 'read_report')), 'a topic whose tool has not landed is not offered');
	pg_assert_same(array('mail', 'orders', 'approvals', 'flows', 'tasks', 'stock', 'figures'), ws_digest_topics_offered(array('read_record', 'list_mail', 'read_report', 'list_waiting', 'read_flow_runs', 'read_task')), 'every one');
	pg_assert_same(array(), ws_digest_topics_offered(array()), 'none');
}

function test_workspace_digest_input_and_check()
{
	$known = array_keys(ws_digest_topics());
	$stored = ws_digest_normalize(array('on' => false, 'writer' => 'claude', 'hour' => 8, 'channel_id' => 4, 'topics' => array('mail', 'approvals'), 'known' => $known));
	$writers = array('claude' => 'Claude', 'ai' => 'Pinegrap AI');
	$channels = array('claude' => array(4 => 'general'), 'ai' => array(4 => 'general', 7 => 'shop'));
	$offered = array('mail', 'orders', 'figures');

	$input = ws_digest_input(array('ws_digest_on' => '1', 'ws_digest_writer' => 'ai', 'ws_digest_hour' => '7', 'ws_digest_channel' => '7', 'ws_digest_topic' => array('orders', array('x'), 'figures')));
	pg_assert_same(array('on' => true, 'writer' => 'ai', 'hour' => '7', 'channel_id' => 7, 'topics' => array('orders', 'figures')), $input, 'as posted, a list left out');

	$checked = ws_digest_check($input, $stored, $writers, $channels, $offered);
	pg_assert_same(array(), $checked['refused'], 'all fine');
	pg_assert_same(array('on' => true, 'writer' => 'ai', 'hour' => 7, 'channel_id' => 7, 'topics' => array('orders', 'approvals', 'figures'), 'known' => $known, 'by' => 0, 'quiet' => ''), $checked['digest'], 'a topic not offered keeps what is stored, in the topics\' order');
	pg_assert_true(ws_digest_changed($checked['digest'], $stored), 'it differs');

	$refused = ws_digest_check(array('writer' => 'claude') + $input, $stored, $writers, $channels, $offered)['refused'];
	pg_assert_same(array('channel'), array_keys($refused), 'Claude may not be asked in #shop');

	$refused = ws_digest_check(array('writer' => 'claude') + $input, $stored, array('ai' => 'Pinegrap AI'), $channels, $offered)['refused'];
	pg_assert_same(array('writer'), array_keys($refused), 'a writer that is not ready');

	$refused = ws_digest_check(array('hour' => '25', 'topics' => array()) + $input, $stored, $writers, $channels, $offered)['refused'];
	pg_assert_same(array('hour', 'topic'), array_keys($refused), 'no hour, no topic');

	// Off, nothing is refused and what is valid is kept.
	$off = ws_digest_check(array('on' => false, 'writer' => '', 'hour' => '', 'channel_id' => 0, 'topics' => array()) + $input, $stored, array(), array(), $offered);
	pg_assert_same(array(), $off['refused'], 'off is never refused');
	pg_assert_same(array('on' => false, 'writer' => 'claude', 'hour' => 8, 'channel_id' => 4, 'topics' => array('approvals'), 'known' => $known, 'by' => 0, 'quiet' => ''), $off['digest'], 'the stored writer, hour and channel stay');

	pg_assert_false(ws_digest_changed(array('topics' => array('approvals', 'mail')) + $stored, $stored), 'the same topics in another order');

	// A row stored before the new topics reads them ticked; a Save that
	// unticks one stores it so, and one that keeps them changes nothing.
	$before = ws_digest_normalize(array('on' => false, 'writer' => 'claude', 'hour' => 8, 'channel_id' => 4, 'topics' => array('mail', 'approvals')));
	$posted = array('on' => false, 'writer' => 'claude', 'hour' => '8', 'channel_id' => 4, 'topics' => array('mail', 'approvals', 'tasks', 'stock'));
	$every = array_keys(ws_digest_topics());
	pg_assert_false(ws_digest_changed(ws_digest_check($posted, $before, $writers, $channels, $every)['digest'], $before), 'the new boxes left ticked: no change');
	$unticked = ws_digest_check(array('topics' => array('mail', 'approvals', 'stock')) + $posted, $before, $writers, $channels, $every)['digest'];
	pg_assert_true(ws_digest_changed($unticked, $before), 'Tasks and deadlines unticked: a change');
	pg_assert_same(array('mail', 'approvals', 'stock'), ws_digest_normalize(json_decode(json_encode($unticked), true))['topics'], 'stored and read again, it stays unticked');

	// On with a writer that is no longer ready (Pinegrap AI switched off, a
	// licence lapsed) or a channel it may no longer be asked in: posted as
	// stored, the card does not refuse the pane's Save, or nothing else on
	// it (Pinegrap AI's own switch among them) could be saved.
	$on = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 7, 'topics' => array('mail')));
	$same = array('on' => true, 'writer' => 'ai', 'hour' => '8', 'channel_id' => 7, 'topics' => array('mail'));
	pg_assert_same(array(), ws_digest_check($same, $on, array(), array(), $offered)['refused'], 'a stored writer not ready, posted unchanged');
	pg_assert_same(array(), ws_digest_check($same, $on, $writers, array('ai' => array(4 => 'general')), $offered)['refused'], 'a stored channel not allowed now, posted unchanged');
	pg_assert_same(array('writer'), array_keys(ws_digest_check(array('writer' => 'claude') + $same, $on, array('ai' => 'Pinegrap AI'), $channels, $offered)['refused']), 'a writer changed to one not ready');
	pg_assert_same(array('channel'), array_keys(ws_digest_check(array('channel_id' => 4) + $same, $on, array('ai' => 'Pinegrap AI'), array('ai' => array(7 => 'shop')), $offered)['refused']), 'a channel changed to one not allowed');
	pg_assert_same(array('writer'), array_keys(ws_digest_check($same, array('on' => false) + $on, array(), array(), $offered)['refused']), 'switched on with a writer not ready');
}

function test_workspace_digest_by()
{
	$off = ws_digest_normalize(array('on' => false, 'by' => 5));
	$on = ws_digest_normalize(array('on' => true, 'by' => 5));

	pg_assert_same(5, ws_digest_normalize(array('by' => '5'))['by'], 'kept in the row');
	pg_assert_same(9, ws_digest_by($on, $off, 9), 'switched on: the administrator saving');
	pg_assert_same(5, ws_digest_by($on, $on, 9), 'saved again while on: whoever switched it on stays');
	pg_assert_same(9, ws_digest_by($on, ws_digest_normalize(array('on' => true)), 9), 'on before it was kept: the administrator saving');

	// Off, nobody's choice yet: a writer other than the one shown is a choice.
	$shown = ws_digest_normalize(array('on' => false, 'writer' => 'ai'));
	pg_assert_same(9, ws_digest_by(ws_digest_normalize(array('on' => false, 'writer' => 'claude')), $shown, 9), 'off, Claude picked over the writer shown: a choice');
	pg_assert_same(0, ws_digest_by(ws_digest_normalize(array('on' => false, 'writer' => 'ai')), $shown, 9), 'off, the writer shown kept: still nobody\'s');
	pg_assert_same(5, ws_digest_by($off, $on, 9), 'switched off: kept as it was');
}

function test_workspace_digest_fold_line()
{
	$on = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4));

	pg_assert_same(lang('Off'), ws_digest_fold(ws_digest_normalize(null), true, 'general')['line'], 'off');
	pg_assert_same(lang(array('string' => 'Every day at {var:1}', 'vars' => '08:00')) . ' · ' . lang('Pinegrap AI') . ' · #general', ws_digest_fold($on, true, 'general')['line'], 'on, as the plan writes it');
	pg_assert_false(ws_digest_fold($on, true, 'general')['attention'], 'on and ready');
	pg_assert_true(ws_digest_fold($on, false, 'general')['attention'], 'the writer is not ready');
	pg_assert_true(ws_digest_fold($on, true, '')['attention'], 'the channel is gone');
}

function test_workspace_digest_card()
{
	$values = array(
		'digest'   => ws_digest_normalize(array('on' => true, 'writer' => 'claude', 'hour' => 9, 'channel_id' => 4, 'topics' => array('mail'))),
		'writers'  => array('claude' => 'Claude'),
		'channels' => array('claude' => array(4 => 'general')),
		'offered'  => array('mail', 'orders'),
		'fold'     => array('line' => '', 'pill' => null, 'attention' => false),
	);
	$html = ws_digest_settings_card_html($values, true);

	pg_assert_contains('id="pgset-ws-digest"', $html, 'the card\'s anchor');
	pg_assert_contains('<input type="hidden" name="ws_digest_card" value="1">', $html, 'the marker');
	pg_assert_contains('name="ws_digest_on" value="1" id="ws_digest_on" aria-describedby="ws_digest_on-help" checked', $html, 'the switch');
	pg_assert_contains('<option value="claude" selected>Claude</option>', $html, 'the ready writer');
	pg_assert_false(strpos($html, 'value="ai"') !== false, 'Pinegrap AI is not ready');
	pg_assert_contains('<option value="9" selected>09:00</option>', $html, 'the hour');
	pg_assert_contains('<option value="4" selected>#general</option>', $html, 'the channel');
	pg_assert_contains(h(lang('Everybody who reads the channel sees the digest.')), $html, 'the channel\'s help');
	pg_assert_contains('value="mail" id="ws_digest_topic_mail" checked', $html, 'a chosen topic');
	pg_assert_contains('value="orders" id="ws_digest_topic_orders">', $html, 'a topic not chosen');
	pg_assert_false(strpos($html, 'ws_digest_topic_figures') !== false, 'a topic not offered is not drawn');
	pg_assert_false(strpos($html, '<form') !== false, 'no form of its own');

	// What changed (the key figures), with its help line; the two topics a
	// row stored before them reads ticked.
	$values['offered'] = array('mail', 'tasks', 'stock', 'figures');
	$values['digest'] = ws_digest_normalize(array('on' => true, 'writer' => 'claude', 'hour' => 9, 'channel_id' => 4, 'topics' => array('mail')));
	$html = ws_digest_settings_card_html($values, true);
	pg_assert_contains('value="figures" id="ws_digest_topic_figures" aria-describedby="ws_digest_topic_figures-help">', $html, 'What changed, unticked, with its help');
	pg_assert_contains('>' . h(lang('What changed')) . '</label><span class="pg-field-help d-block m-0" id="ws_digest_topic_figures-help">' . h(lang('Only what differs from a usual day.')) . '</span>', $html, 'its label and help line');
	pg_assert_contains('value="tasks" id="ws_digest_topic_tasks" checked', $html, 'Tasks and deadlines ticked on a stored row');
	pg_assert_contains('value="stock" id="ws_digest_topic_stock" checked', $html, 'Stock and campaigns ticked on a stored row');
	pg_assert_contains('>' . h(lang('Tasks and deadlines')) . '</label>', $html, 'the tasks label');
	pg_assert_contains('>' . h(lang('Stock and campaigns')) . '</label>', $html, 'the stock label');

	$other = ws_digest_settings_card_html($values, false);
	pg_assert_false(strpos($other, 'ws_digest_card') !== false, 'nobody else posts it');
	pg_assert_same(substr_count($other, '<select') + substr_count($other, 'type="checkbox"'), substr_count($other, ' disabled'), 'every field disabled');
}
