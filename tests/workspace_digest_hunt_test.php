<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in the Workspace daily digest
 * (includes/workspace/digest.php, includes/workspace/digest_ai.php) that
 * need no database.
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

// ws_message_send() turns a typed @name into <@user:N> (or an agent's
// <@app:N>) after the digest's words were cleaned, so a typed mention has
// to lose its @ here, the way ws_approval_note_unmentioned() does it.
function test_workspace_digest_hunt_typed_mention()
{
	$text = ws_digest_ai_text("@ahmet has 3 orders waiting <#order:12>\nAsk @salesbot about it");

	pg_assert_same(0, preg_match('/(?<![\p{L}\p{N}@.<-])@(?=[\p{L}\p{N}_])/u', $text), 'no typed mention is left for ws_mentions_typed() to turn into a tag');
	pg_assert_contains('ahmet has 3 orders waiting <#order:12>', $text, 'the name still reads');
	pg_assert_contains('salesbot', $text, 'the handle still reads');
	pg_assert_same('Mail from a@example.com', ws_digest_ai_text('Mail from a@example.com'), 'an address stays as it is');
	pg_assert_same(0, preg_match('/<@/', ws_digest_ai_text('Hi <@user:5|Ali> and <@group:2>')), 'no people tag of any kind stays');
	pg_assert_false(ws_message_everyone(ws_digest_ai_text('@Everyone: 4 mails')), '@everyone rings nobody');
}

// On, ready and with a channel, the row read "Every day at …" while the
// writer could no longer be asked in the channel (made private, closed to
// it) or the person it is asked for had left: no digest came, and the row
// said nothing.
function test_workspace_digest_hunt_fold_says_why_none_comes()
{
	$on = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4, 'by' => 5));

	$fold = ws_digest_fold($on, true, 'general', 'channel');
	pg_assert_true($fold['attention'], 'the writer may not be asked in the channel');
	pg_assert_same(lang(array('string' => '{var:1} may not be asked in #{var:2}, so no digest is written.', 'vars' => array(lang('Pinegrap AI'), 'general'))), $fold['line'], 'it says so');

	$fold = ws_digest_fold($on, true, 'general', 'asker');
	pg_assert_true($fold['attention'], 'the person it is asked for left');
	pg_assert_same(lang('The person who switched the digest on is no longer a member: switch it off and on again.'), $fold['line'], 'it says so');

	pg_assert_false(ws_digest_fold($on, true, 'general', '')['attention'], 'nothing missing');
	pg_assert_same(lang('Off'), ws_digest_fold(array('on' => false) + $on, true, 'general', 'channel')['line'], 'off says off');

	// The pure part of ws_digest_settings_values().
	pg_assert_same('channel', ws_digest_problem($on, array('id' => 4, 'kind' => 'private', 'ai_access' => 0), true), 'a private channel nobody opened to Pinegrap AI');
	pg_assert_same('', ws_digest_problem($on, array('id' => 4, 'kind' => 'public', 'ai_access' => 0), true), 'a public channel');
	pg_assert_same('asker', ws_digest_problem($on, array('id' => 4, 'kind' => 'public', 'ai_access' => 0), false), 'the person asked for is gone');
	pg_assert_same('', ws_digest_problem(array('writer' => 'claude') + $on, array('id' => 4, 'kind' => 'public', 'ai_access' => 0), false), 'Claude is asked as its own application\'s owner');
	pg_assert_same('', ws_digest_problem($on, null, false), 'no channel: the row already says so');
}

// A digest request waits while the licence's daily tokens are held, and was
// run whatever happened to the setting meanwhile: switched off, moved to
// Claude or to another channel, it still posted in the old channel; with
// the channel archived, the run spent its tokens before the answer was
// refused.
function test_workspace_digest_hunt_start_refusal()
{
	$digest = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4, 'by' => 5));
	$row = array('channel_id' => 4);
	$channel = array('id' => 4, 'kind' => 'public', 'archived_at' => 0);

	pg_assert_same('', ws_digest_ai_start_refusal($row, $digest, $channel, true), 'as it was asked');
	pg_assert_same(lang('The daily digest was switched off or given to another writer after it was asked for.'), ws_digest_ai_start_refusal($row, array('on' => false) + $digest, $channel, true), 'switched off');
	pg_assert_same(lang('The daily digest was switched off or given to another writer after it was asked for.'), ws_digest_ai_start_refusal($row, array('writer' => 'claude') + $digest, $channel, true), 'given to Claude');
	pg_assert_same(lang('The daily digest was moved to another channel after it was asked for.'), ws_digest_ai_start_refusal($row, array('channel_id' => 7) + $digest, $channel, true), 'moved');
	pg_assert_same(lang('The digest cannot be posted in its channel: Pinegrap AI may not write there any more.'), ws_digest_ai_start_refusal($row, $digest, array('archived_at' => 1700000000) + $channel, false), 'nobody may write there: archived');
}

// The digest on in a channel since archived or deleted: the card cannot
// list it, so its select posts "Choose a channel" (0), and the pane's one
// Save was refused for every card on it, Pinegrap AI's own switch among
// them. Posted with no channel while on, the stored one is kept as when it
// is posted unchanged; the row's line says it is missing.
function test_workspace_digest_hunt_channel_gone_keeps_save()
{
	$stored = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4, 'topics' => array('mail'), 'by' => 5));
	$input = array('on' => true, 'writer' => 'ai', 'hour' => '8', 'channel_id' => 0, 'topics' => array('mail'));
	$writers = array('ai' => 'Pinegrap AI');
	$channels = array('ai' => array(7 => 'shop'));

	$checked = ws_digest_check($input, $stored, $writers, $channels, array('mail'));
	pg_assert_same(array(), $checked['refused'], 'the pane\'s Save is not refused');
	pg_assert_same(4, $checked['digest']['channel_id'], 'the stored channel stays');
	pg_assert_false(ws_digest_changed(array('by' => 5) + $checked['digest'], $stored), 'nothing is written');

	pg_assert_same(array('channel'), array_keys(ws_digest_check($input, array('on' => false) + $stored, $writers, $channels, array('mail'))['refused']), 'switched on with no channel is refused');
}
