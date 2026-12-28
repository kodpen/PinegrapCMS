<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - the Site keeper's right "Publishes after reading the web"
 * (site_keeper_after_web.php): how it comes into a permission and which
 * changes it reaches.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_kept.php');

function site_keeper_after_web_test_checked($entry, $text = 'Research the web every morning, write an article and publish it without asking.')
{
	$lists = array('areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3' => array(), 'tier3_site' => true, 'reads' => array(), 'events' => array(), 'forms' => array(12 => 'Blog'),
		'folders' => array(), 'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => true, 'counts' => array(), 'run' => array());

	return ws_keeper_plan_check(array('duties' => array($entry + array('duty' => 1, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily')),
		'areas' => array('records' => array('level' => 'apply', 'words' => 'write an article')), 'scope' => array('records' => array('forms' => array(12))), 'after_web' => array('words' => 'publish it without asking')))), array(array('key' => 'a1', 'text' => $text)), $lists, 'ai')['duties'][0];
}

function test_site_keeper_after_web_is_asked_for_in_the_duties_own_words()
{
	$duty = site_keeper_after_web_test_checked(array());
	pg_assert_true($duty['after_web']);
	pg_assert_same('publish it without asking', $duty['because']['after_web']);
	pg_assert_true(ws_keeper_duty($duty)['after_web'], 'and is read back');

	foreach (array('words that do not stand there' => array('after_web' => array('words' => 'publish all of it')), 'no words' => array('after_web' => true)) as $why => $entry) {
		$duty = site_keeper_after_web_test_checked($entry);
		pg_assert_false($duty['after_web'], $why);
		pg_assert_true(in_array(array('code' => 'words', 'about' => 'after_web'), $duty['notes'], true), 'and the card says so');
	}

	$duty = site_keeper_after_web_test_checked(array('areas' => array('records' => array('level' => 'propose'))));
	pg_assert_false($duty['after_web'], 'nothing it writes by itself');
	pg_assert_true(in_array(array('code' => 'idle', 'about' => 'after_web'), $duty['notes'], true));
	$duty = site_keeper_after_web_test_checked(array('scope' => array()));
	pg_assert_false($duty['after_web'], 'no collection named');
	pg_assert_true(in_array(array('code' => 'place', 'about' => 'after_web'), $duty['notes'], true));
	pg_assert_true(ws_keeper_note_text(array('code' => 'place', 'about' => 'after_web')) !== '');
	pg_assert_false(ws_keeper_duty(array('key' => 'a1', 'after_web' => 1))['after_web'], 'only a plain yes');
	pg_assert_false(ws_keeper_duty(array('key' => 'a1'))['after_web'], 'a permission from before has none');
}

function test_site_keeper_after_web_is_given_shown_and_taken_like_any_right()
{
	$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(site_keeper_after_web_test_checked(array()))));
	$without = ws_keeper_plan_narrow($plan, array('duties' => array('a1' => array('after_web' => true))));
	pg_assert_same(array(true, false), array($plan['duties'][0]['after_web'], $without['duties'][0]['after_web']), 'a switch takes it');
	pg_assert_same(array('after_web'), array_column(ws_keeper_plan_difference($without, $plan), 'code'), 'a new one is asked');
	pg_assert_same(array(), ws_keeper_plan_difference($plan, $without));

	$holder = array('areas' => array('records' => 'apply'), 'scope' => array('forms' => null, 'folder' => null, 'languages' => null));
	pg_assert_false(ws_keeper_plan_cut($plan, $holder)['duties'][0]['after_web'], 'who may not publish gives none');
	pg_assert_true(ws_keeper_plan_cut($plan, array('publish' => true) + $holder)['duties'][0]['after_web']);
	pg_assert_true(ws_keeper_plan_cut_new($plan, $plan, $holder)['duties'][0]['after_web'], 'one that stood stays');
	pg_assert_false(ws_keeper_plan_cut_new($without, $plan, $holder)['duties'][0]['after_web'], 'a new one needs the right');

	$card = ws_keeper_allow_changes_html($plan['duties'][0]);
	pg_assert_contains(' checked data-off="after_web"', $card);
	pg_assert_contains(h(ws_keeper_named('after_web')), $card);
	pg_assert_contains('publish it without asking', $card);
	pg_assert_true(in_array('after_web', ws_keeper_kept_acts($plan['duties'][0]), true), 'and on the keeper\'s page');
	pg_assert_true(ws_keeper_history_text(array('id' => 1), array('code' => 'after_web'), true) !== '');
	pg_assert_contains('after_web', ws_keeper_ask_messages(array(array('key' => 'a1', 'text' => 'x')), array('areas' => array(), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'forms' => array(), 'folders' => array(), 'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => false, 'counts' => array()), 'en')[1]['content']);
}
