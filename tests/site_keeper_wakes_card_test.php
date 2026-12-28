<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Waiting wakes" on the Site keeper's screen (includes/workspace/
 * site_keeper_wakes_card.php): that a note is drawn as text, that one which
 * is due says why it still stands there, and that the sooner of a duty's
 * two next times is named.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes_card.php');

function site_keeper_wakes_card_test_wake($more = array())
{
	return $more + array('id' => 5, 'duty' => 'a1', 'name' => '<i>Watch</i>', 'due_at' => 20000, 'note' => 'Look at <b>order 41</b>', 'outside' => false, 'chain' => 0, 'set_at' => 9000);
}

function test_site_keeper_wakes_card_draws_the_note_as_text()
{
	$html = ws_keeper_wakes_html(array(site_keeper_wakes_card_test_wake(), site_keeper_wakes_card_test_wake(array('id' => 6, 'name' => '', 'due_at' => 9500, 'note' => '', 'outside' => true))), 10000);

	pg_assert_contains('Look at &lt;b&gt;order 41&lt;/b&gt;', $html);
	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $html);
	pg_assert_contains(h(pg_short_time_text(20000)), $html);
	pg_assert_contains(h(lang('A duty that is no longer there')), $html);
	pg_assert_same(array(1, 1, 2), array(substr_count($html, h(lang('due, runs as soon as it can'))), substr_count($html, 'bi-chat-left-quote'), substr_count($html, 'ws_site_keeper_wake_remove')));
	pg_assert_contains(h(lang('None waits now.')), ws_keeper_wakes_html(array(), 10000));
}

function test_site_keeper_wakes_card_the_sooner_time_is_next()
{
	$next = array('a1' => 30000, 'b2' => 12000);
	$waiting = array(site_keeper_wakes_card_test_wake(), site_keeper_wakes_card_test_wake(array('duty' => 'b2')), site_keeper_wakes_card_test_wake(array('duty' => 'c3', 'due_at' => 15000)), site_keeper_wakes_card_test_wake(array('due_at' => 9000)));

	pg_assert_same(array('a1' => 20000, 'b2' => 12000, 'c3' => 15000), ws_keeper_wakes_with_single($next, $waiting, 10000), 'one whose time has passed is no next one');
	pg_assert_same($next, ws_keeper_wakes_with_single($next, array(), 10000));
}
