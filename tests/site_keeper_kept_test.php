<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Permission" and "Report" of the Site keeper's screen (includes/workspace/
 * site_keeper_kept.php): that every act a duty does by itself is named, that
 * each change of the permission is told as what came or what went, and that
 * an address outside the permission is not shown as one that gets mails.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_kept.php');
require_once(__DIR__ . '/helpers/function_text.php');

function site_keeper_kept_test_duty($more = array())
{
	return ws_keeper_duty($more + array('key' => 'a1', 'text' => 'Look', 'name' => '<i>Watch</i>', 'can' => true, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00'))));
}

function test_site_keeper_kept_names_every_act_of_its_own()
{
	$duty = site_keeper_kept_test_duty(array('areas' => array('products' => 'apply', 'comments' => 'propose', 'files' => 'read'), 'publish' => true, 'tier3' => array('product.delete'), 'outside_texts' => true));
	$acts = ws_keeper_kept_acts($duty);

	pg_assert_same(array('products', 'publish', 'product.delete', 'outside_texts'), $acts);
	pg_assert_same(array(), ws_keeper_kept_acts(site_keeper_kept_test_duty(array('areas' => array('comments' => 'propose')))));

	$html = ws_keeper_allow_facts_html(array('id' => 1), $duty, $acts);

	foreach ($acts as $act) {
		pg_assert_contains(h(ws_keeper_named($act)), $html);
	}
}

function test_site_keeper_kept_shows_the_single_changes_after_words_from_outside()
{
	$entry = array('name' => 'stock.update.quantity', 'from' => 0, 'to' => 500, 'words' => 'between 0 and 500');
	$duty = site_keeper_kept_test_duty(array('areas' => array('products' => 'apply'), 'tier3' => array('stock.update.quantity'), 'alone' => array($entry)));

	pg_assert_contains(h(ws_keeper_alone_text($entry)), ws_keeper_allow_facts_html(array('id' => 1), $duty, ws_keeper_kept_acts($duty)));
	pg_assert_same(false, strpos(ws_keeper_allow_facts_html(array('id' => 1), $duty, null), h(ws_keeper_alone_text($entry))), 'its switches say it on the step "Permission"');
}

function test_site_keeper_kept_history_tells_what_came_and_what_went()
{
	$viewer = array('id' => 1);
	$say = function ($code, $about = '', $to = '', $went = true) use ($viewer) {
		return ws_keeper_history_text($viewer, array('code' => $code, 'about' => $about, 'to' => $to), $went);
	};
	$gone = function ($what) {
		return lang(array('string' => 'Taken away: {var:1}', 'vars' => $what));
	};

	pg_assert_same(lang('A duty was taken away'), $say('duty'));
	pg_assert_same($gone(ws_keeper_named('publish')), $say('publish'));
	pg_assert_same($gone(ws_keeper_named('outside_texts')), $say('outside_texts'));
	pg_assert_same($gone('a@example.test'), $say('address', 'a@example.test'));
	pg_assert_same($gone(ws_keeper_named('products') . ': ' . lang('Applies')), $say('level', 'products', 'apply'));
	pg_assert_same($gone(ws_keeper_named('product.delete')), $say('tier3', 'product.delete'));
	pg_assert_same('', $say('assistant', 'ai'), 'the one that came says it');
	pg_assert_same('', $say('text'), 'nothing to name');
	// A single change made after words from outside too is an entry, not a name.
	$entry = array('name' => 'stock.update.quantity', 'from' => 0, 'to' => 500, 'words' => 'between 0 and 500');
	pg_assert_same($gone($say('alone', $entry, '', false)), $say('alone', $entry), 'only its use after such words went');
	pg_assert_contains(ws_keeper_alone_text($entry), $say('alone', $entry, '', false));
	pg_assert_same(lang('A new duty'), $say('duty', '', '', false));
	pg_assert_same('', $say('of another version', '', '', false));

	// Every code the difference can hold has its words on both sides.
	$wake = array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00');
	$old = array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(site_keeper_kept_test_duty()));
	$new = array('duties' => array(site_keeper_kept_test_duty(array('areas' => array('products' => 'apply'), 'publish' => true, 'tier3' => array('product.delete', 'product.update.enabled'), 'alone' => array(array('name' => 'product.update.enabled', 'values' => array(false), 'words' => 'x')), 'reads' => array('order'), 'web' => array('https://example.com/a'),
		'web_search' => true, 'wakes' => array($wake, array('time' => '11:00') + $wake)))), 'report_to' => array('a@example.test')) + $old;
	$items = ws_keeper_plan_difference(ws_keeper_plan($old), ws_keeper_plan($new));
	pg_assert_true(count($items) > 6);

	foreach ($items as $item) {
		pg_assert_true((ws_keeper_history_text($viewer, $item, true) !== '') && (ws_keeper_history_text($viewer, $item, false) !== ''), $item['code']);
	}
}

function test_site_keeper_kept_history_is_drawn_as_text()
{
	$html = ws_keeper_history_html(array('id' => 1), array(
		array('at' => 9000, 'by' => 4, 'code' => 'narrowed', 'lines' => array(array('side' => 'went', 'code' => 'duty', 'duty' => '<i>Watch</i>'), 'broken')),
		array('at' => 8000, 'by' => 9, 'code' => 'allowed', 'lines' => array()),
	), array(4 => '<b>Ann</b>'), 30);

	pg_assert_contains('&lt;b&gt;Ann&lt;/b&gt;', $html);
	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $html);
	pg_assert_contains(h(lang('Former member')), $html);
	pg_assert_contains(h(lang('Allowed again as it stood.')), $html);
	pg_assert_contains(h(lang(array('string' => 'The newest {var:1} of {var:2} changes.', 'vars' => array(2, 30)))), $html);
	pg_assert_same(1, substr_count($html, 'pg-effect-go'));
}

function test_site_keeper_kept_report_shows_who_really_gets_it()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'report_to' => array('a@example.test'), 'duties' => array(site_keeper_kept_test_duty())));

	// Whose account an address is stands in tests/site_keeper_readers_test.php.
	if (!function_exists('PgKeeperKeptTest\ws_keeper_report_card_html')) {
		eval('namespace PgKeeperKeptTest; ' . pg_test_function_text('includes/workspace/site_keeper_kept.php', 'ws_keeper_report_card_html') . '
			function ws_keeper_report_to($keeper) { return ws_keeper_report_named($keeper); }
			function ws_keeper_readers($to, $whose) { return array_fill_keys($to, "outside"); }');
	}

	$card = function ($report) use ($plan) {
		$keeper = array('id' => 3, 'living' => true, 'permission' => array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1, 'allowed' => $plan), 'report' => $report);

		return \PgKeeperKeptTest\ws_keeper_report_card_html(array('id' => 1), $keeper, $plan, true);
	};
	$weekly = $card(array('to' => array('a@example.test', 'b@example.test'), 'every' => 'weekly', 'day' => 3, 'hour' => 17));

	pg_assert_contains('a@example.test', $weekly);
	pg_assert_same(false, strpos($weekly, 'b@example.test'), 'one nobody allowed gets nothing');
	pg_assert_contains('<option value="3" selected>', $weekly);
	pg_assert_contains('<option value="17" selected>', $weekly);
	pg_assert_same(array(false, false), array(strpos($weekly, 'theme-warning'), strpos($weekly, ' hidden')));

	$none = $card(array('every' => 'daily'));
	pg_assert_contains('theme-warning', $none);
	pg_assert_contains('data-ws-keeper-of="day" hidden', $none);
}

// "Applies" on the keeper's page and at the set-up: what it means follows the
// switch, in every stage of the opening.
function test_site_keeper_kept_says_while_every_change_waits()
{
	pg_assert_same('', ws_keeper_allow_waits_html(true));
	pg_assert_contains(h(lang('For now it changes nothing by itself: whatever it would change waits for you on a card.')), ws_keeper_allow_waits_html(false));
	pg_assert_contains(h(lang('That holds where a duty says “without asking you” too.')), ws_keeper_allow_waits_html(false), 'the lines below it speak of no asking');

	pg_assert_contains('$alone = ws_keeper_acts_alone($keeper);', pg_test_function_source('ws_keeper_kept_html'), 'by the yes that was given');
	pg_assert_contains('ws_keeper_allow_waits_html($alone)', pg_test_function_source('ws_keeper_kept_html'));
	pg_assert_contains('$alone ? $duty : ws_keeper_duty_proposing($duty)', pg_test_function_source('ws_keeper_kept_html'), 'and its duties are said as they stand then');
	pg_assert_contains('ws_keeper_allow_waits_html(WS_SITE_KEEPER_ALONE)', pg_test_function_source('ws_keeper_allow_html'), 'by the yes about to be given');
}

function test_site_keeper_kept_asks_once_for_an_older_permission()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(site_keeper_kept_test_duty(),
		site_keeper_kept_test_duty(array('key' => 'b1', 'name' => 'Goods', 'areas' => array('products' => 'apply'), 'publish' => true)), array('key' => 'c1', 'text' => 'x', 'can' => false))));
	$lines = array(array('name' => '<i>Watch</i>', 'line' => lang('Changes nothing by itself.')), array('name' => 'Goods', 'line' => lang(array('string' => 'By itself: {var:1}', 'vars' => ws_keeper_named('products') . ', ' . ws_keeper_named('publish')))));
	pg_assert_same($lines, ws_keeper_older_duties($plan), 'each duty that runs, with what it then does');

	$html = ws_keeper_older_html(array('allowed' => $plan, 'alone' => false), true);
	pg_assert_same(WS_SITE_KEEPER_ALONE, $html !== '', 'asked only where the site has the switch');
	pg_assert_same('', ws_keeper_older_html(array('allowed' => $plan, 'alone' => true), true), 'a later yes asks for nothing');
	pg_assert_same('', ws_keeper_older_html(array('allowed' => $plan, 'alone' => false), false), 'no right is given where none can be');

	if (WS_SITE_KEEPER_ALONE) {
		pg_assert_contains('&lt;i&gt;Watch', $html);
		pg_assert_contains('data-key="' . ws_keeper_alone_mark($plan) . '"', $html);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
	pg_assert_same(array(), ws_keeper_older_part(array('allowed' => $plan, 'alone' => true)));
	pg_assert_same(array(), ws_keeper_older_part(array('allowed' => null, 'alone' => false)));
}
