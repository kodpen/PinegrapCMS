<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a poll's message reaches an open screen with its poll: the
 * message is written before the poll's rows, so ws_poll_create() stamps it
 * once they are kept, and the next look (ws_sync) sends it again with them.
 * A shared channel's message carries its poll as any other channel's does.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');

function ws_poll_arrival_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The question's message is stamped after the poll and its options are kept,
// so a look that read the message before them is sent it again.
function test_ws_poll_create_touches_its_message_after_the_poll_rows()
{
	$source = ws_poll_arrival_test_source('ws_poll_create');
	$sent = strpos($source, 'ws_poll_picture_send(');
	$poll = strpos($source, 'INSERT INTO ws_polls ');
	$options = strpos($source, 'INSERT INTO ws_poll_options');
	$touch = strpos($source, "ws_message_touch((int) \$sent['message_id'])");
	$back = strrpos($source, "return array('ok' => true");

	pg_assert_true($sent !== false && $poll !== false && $options !== false, 'the message, then the poll and its options');
	pg_assert_true($touch !== false, 'the message is stamped');
	pg_assert_true(($sent < $poll) && ($poll < $options) && ($options < $touch) && ($touch < $back), 'stamped once the poll rows are kept');
}

// A message stamped in the second of the previous look, or later, is in the
// next look's changed list.
function test_ws_messages_touched_where_reads_the_stamp_from_the_look()
{
	$where = ws_messages_touched_where(7, 1800000000, 120);

	pg_assert_contains("channel_id = '7'", $where);
	pg_assert_contains("touched_at >= '1800000000'", $where, 'the same second counts');
	pg_assert_contains("id <= '120'", $where, 'only messages the screen holds');
}

// The look's moment is taken before the messages are read: a stamp made
// after that read is never older than the moment the next look asks from.
function test_ws_sync_takes_its_moment_before_reading()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = strpos($source, "case 'ws_sync':");

	pg_assert_true($case !== false, 'the look');

	$body = substr($source, $case, 4000);
	$now = strpos($body, "'now' => time()");
	$news = strpos($body, 'ws_channel_news(');

	pg_assert_true(($now !== false) && ($news !== false) && ($now < $news), 'now before the read');
}

// The payload takes a message's poll from ws_polls_map() for every reader,
// whatever the channel's share: no guest or share test stands in the way.
function test_ws_message_payload_poll_ignores_the_share()
{
	$source = ws_poll_arrival_test_source('ws_message_payload');
	$line = '';

	foreach (explode("\n", $source) as $row) {
		if (strpos($row, "'poll'") !== false) {
			$line = $row;
			break;
		}
	}

	pg_assert_contains("\$extra['polls'][\$id]", $line, 'the poll comes from the map');
	pg_assert_false((bool) preg_match('/share|guest/i', $line), 'no share test on the poll');

	$map = ws_poll_arrival_test_source('ws_polls_map');

	pg_assert_false((bool) preg_match('/ws_channel_share|ws_channel_shares_state|ws_guest_link/', $map), 'the map reads no share');
}
