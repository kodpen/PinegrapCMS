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
