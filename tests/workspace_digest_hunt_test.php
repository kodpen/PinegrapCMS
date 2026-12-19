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
