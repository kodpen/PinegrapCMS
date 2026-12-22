<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a customer's WhatsApp message or SMS joins or opens its
 * conversation (includes/workspace/mail_phone.php, ws_mail_phone_ingest()):
 * the time the answer window counts from, and what the ingest writes. No
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of ws_mail_phone_ingest(), for the checks of what it writes.
function workspace_mail_phone_ingest_test_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_phone.php');
	preg_match('/\nfunction ws_mail_phone_ingest\(.*?\n\}\n/s', $source, $found);

	return isset($found[0]) ? $found[0] : '';
}

function test_workspace_mail_phone_received_at()
{
	$now = 1800000000;

	pg_assert_same($now - 7200, ws_mail_phone_received_at($now - 7200, $now), 'a message read late counts from when it was sent');
	pg_assert_same($now, ws_mail_phone_received_at(0, $now), 'no time given: now');
	pg_assert_same($now, ws_mail_phone_received_at(-5, $now), 'a broken time: now');
	pg_assert_same($now, ws_mail_phone_received_at($now + 600, $now), 'a time ahead of the clock: now');
}

function test_workspace_mail_phone_ingest_window_counts_from_the_message()
{
	$ingest = workspace_mail_phone_ingest_test_source();

	pg_assert_contains('$at = ws_mail_phone_received_at((int) $message[\'at\'], (int) $now);', $ingest, 'the message\'s own time');
	pg_assert_contains("last_in_at = GREATEST(last_in_at, '\" . \$at . \"')", $ingest, 'a message read late moves the window on, never back');
	pg_assert_false(strpos($ingest, "SET last_in_at = '\" . (int) \$now . \"'") !== false, 'not the time it was read');
	pg_assert_contains("\$box_id, (int) \$channel['id'], \$name, \$digits, \$contact_id, \$at, \$at, (int) \$now, (int) \$now,", $ingest, 'a new conversation counts from the message');
}

function test_workspace_mail_phone_ingest_twin_delivery_is_a_duplicate()
{
	$ingest = workspace_mail_phone_ingest_test_source();
	$failed = strpos($ingest, 'if ($item_id <= 0) {');
	$tail = ($failed !== false) ? substr($ingest, $failed, 600) : '';

	pg_assert_contains("rfc_message_hash = '\" . e(\$hash) . \"'", $tail, 'a refused row asks again whether the same message is kept');
	pg_assert_contains("array('status' => 'duplicate', 'item_id' => \$existing)", $tail, 'and answers duplicate, so no second stop refusal is written');
}

function test_workspace_mail_phone_ingest_place()
{
	$live = array('id' => 7, 'archived_at' => 0);
	$old = array('id' => 3, 'archived_at' => 1700000000);
	$box_channel = array('id' => 9, 'archived_at' => 0);
	$conversation = array('id' => 40, 'channel_id' => 7);

	$place = ws_mail_phone_ingest_place($conversation, $live, $box_channel);
	pg_assert_same(40, (int) $place['conversation']['id'], 'an open conversation in a live channel is joined');
	pg_assert_same(7, (int) $place['channel']['id'], 'in its own channel, wherever the box points now');

	$place = ws_mail_phone_ingest_place(array('id' => 41, 'channel_id' => 3), $old, $box_channel);
	pg_assert_same(null, $place['conversation'], 'a conversation left in an archived channel is not joined');
	pg_assert_same(9, (int) $place['channel']['id'], 'a new one opens in the box\'s channel');

	$place = ws_mail_phone_ingest_place(array('id' => 42, 'channel_id' => 5), null, $box_channel);
	pg_assert_same(null, $place['conversation'], 'nor one whose channel is gone');
	pg_assert_same(9, (int) $place['channel']['id'], 'the box\'s channel again');

	$place = ws_mail_phone_ingest_place(null, null, $box_channel);
	pg_assert_same(9, (int) $place['channel']['id'], 'no conversation: the box\'s channel');

	$place = ws_mail_phone_ingest_place(array('id' => 41, 'channel_id' => 3), $old, array('id' => 9, 'archived_at' => 5));
	pg_assert_same(null, $place['channel'], 'both archived: nowhere, refused as no_channel');

	$place = ws_mail_phone_ingest_place(null, null, null);
	pg_assert_same(null, $place['channel'], 'no channel at all');
}
