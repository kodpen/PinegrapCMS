<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the comments, campaigns, returns and subscriptions Pinegrap AI
 * reads as record kinds (includes/workspace/record_ai_site.php): each under
 * its API scope and the asker's panel right, never in a job or an alias,
 * the API's row rules and narrowed scopes, a visitor's words as data, the
 * comment change kind named and its id taken by propose_change, nothing
 * written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

function workspace_ai_site_records_source($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

function workspace_ai_site_records_all_ready()
{
	return array('comment' => true, 'campaign' => true, 'return' => true, 'subscription' => true, 'subscription_address' => true);
}

// Each kind under the scope of its API routes.
function test_workspace_ai_site_records_scopes()
{
	$info = ws_record_site_kind_info();

	// Menu items, short links and folders come from ai_content_kinds.php,
	// calendars and bookings from ai_agenda_kinds.php, contact groups and
	// event locations from ai_campaign_kinds.php, ads, auto dialogs, regions and
	// designs from ai_design_kinds.php, gift cards, commissions
	// and cart quotes from ai_store_kinds.php.
	pg_assert_same(array('comment', 'campaign', 'return', 'subscription', 'subscription_address', 'menu_item', 'short_link', 'folder', 'calendar', 'booking', 'booking_room', 'booking_needs', 'contact_group', 'event_location',
		'ad', 'ad_region', 'auto_dialog', 'common_region', 'design', 'gift_card', 'commission', 'cart_quote', 'product_attribute',
		'shipping_method', 'shipping_zone', 'tax_zone', 'country', 'state', 'arrival_date', 'ship_date_adjustment', 'verified_address', 'referral_source', 'currency'), array_keys($info));
	pg_assert_same('contact_groups:read', $info['contact_group']['scope']);
	pg_assert_same('design:read', $info['design']['scope']);
	pg_assert_same('gift_cards:write', $info['gift_card']['scope']);
	pg_assert_same('bookings:read', $info['booking']['scope']);
	pg_assert_same('pages:read', $info['short_link']['scope']);
	pg_assert_same('comments:read', $info['comment']['scope']);
	pg_assert_same('campaigns:read', $info['campaign']['scope']);
	pg_assert_same('orders:read', $info['return']['scope']);
	pg_assert_same('customers:read', $info['subscription']['scope']);
	pg_assert_same('customers:addresses', $info['subscription_address']['scope'], 'a customer\'s address book has a permission of its own');

	$staff = array('role' => 2, 'emails' => true, 'ecommerce' => true, 'contacts' => true);
	$all = array('comments:read', 'campaigns:read', 'orders:read', 'customers:read');
	$row = array('channel_id' => 4);

	pg_assert_same(array('comment', 'campaign', 'return', 'subscription'), array_keys(ws_record_site_kinds_of($row, $all, $staff, workspace_ai_site_records_all_ready())));
	pg_assert_same(array('campaign', 'return', 'subscription'), array_keys(ws_record_site_kinds_of($row, array('campaigns:read', 'orders:read', 'customers:read'), $staff, workspace_ai_site_records_all_ready())), 'the key lacks comments:read');
	pg_assert_same(array(), ws_record_site_kinds_of($row, array('workspace:read'), $staff, workspace_ai_site_records_all_ready()));

	pg_assert_same(array('subscription_address'), array_keys(ws_record_site_kinds_of($row, array('customers:addresses'), $staff, workspace_ai_site_records_all_ready())), 'offered only with it');
	pg_assert_same(array(), ws_record_site_kinds_of($row, array('customers:addresses'), array('ecommerce' => false) + $staff, workspace_ai_site_records_all_ready()), 'and to who opens the Subscriptions screen');

	$ready = workspace_ai_site_records_all_ready();
	$ready['return'] = false;
	$ready['subscription'] = false;
	pg_assert_same(array('comment', 'campaign'), array_keys(ws_record_site_kinds_of($row, $all, $staff, $ready)), 'tables not there yet');
}

// The panel right of each kind, as api_owner_scopes() gives its scope.
function test_workspace_ai_site_records_panel_right()
{
	$all = array('comments:read', 'campaigns:read', 'orders:read', 'customers:read');
	$row = array('channel_id' => 4);
	$user = array('role' => 3, 'emails' => false, 'ecommerce' => false, 'contacts' => false);

	pg_assert_same(array(), ws_record_site_kinds_of($row, $all, $user, workspace_ai_site_records_all_ready()), 'a user role with no right');
	pg_assert_same(array('campaign'), array_keys(ws_record_site_kinds_of($row, $all, array('emails' => true) + $user, workspace_ai_site_records_all_ready())));
	pg_assert_same(array('return'), array_keys(ws_record_site_kinds_of($row, $all, array('ecommerce' => true) + $user, workspace_ai_site_records_all_ready())));
	pg_assert_same(array(), ws_record_site_kinds_of($row, $all, array('contacts' => true) + $user, workspace_ai_site_records_all_ready()), 'the Subscriptions screen is the store\'s');
	pg_assert_same(array('return', 'subscription'), array_keys(ws_record_site_kinds_of($row, $all, array('contacts' => true, 'ecommerce' => true) + $user, workspace_ai_site_records_all_ready())));

	pg_assert_true(ws_record_site_right(array('role' => 2), 'comment'), 'a manager reads comments');
	pg_assert_true(!ws_record_site_right(array('role' => 3), 'comment'), 'the user role does not');
	pg_assert_true(!ws_record_site_right(array('role' => 0), 'order'), 'no other kind');

	// At run time the key's scopes are narrowed to the asker as the API
	// narrows a key to its owner, and the right is asked again.
	$reader = workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_reader');
	pg_assert_contains('$owner = ws_ai_asker_owner($asker);', $reader, 'the asker\'s own account (site_keeper_actor.php)');
	pg_assert_contains('ws_report_ai_scopes($owner)', $reader);
	pg_assert_contains('api_has_scope($scopes, $info[$kind][\'scope\'])', $reader);
	pg_assert_contains('ws_record_site_right($asker, $kind)', $reader);
	pg_assert_contains('ws_report_ai_channel_passes(ws_report_ai_request_channel($row))', $reader, 'a channel closed to the assistant reads none');
}

// A subscription is searched and read for who holds the contacts and the store
// right; for anybody else no row is asked for.
function test_workspace_ai_site_records_subscription_asks_both_rights()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/workspace_subscription_read_run.php') . ' 2>&1');
	$refused = array('search' => 'refused', 'read' => 'refused');

	pg_assert_same(array(
		'both'     => array('search' => 'read', 'read' => 'read'),
		'contacts' => $refused,
		'store'    => $refused,
		'neither'  => $refused,
	), json_decode($output, true), substr($output, 0, 600));
}

// Never in a flow's assistant job or to an MCP server's alias.
function test_workspace_ai_site_records_not_in_a_job_or_alias()
{
	$all = array('comments:read', 'campaigns:read', 'orders:read', 'customers:read');
	$staff = array('role' => 0, 'emails' => true, 'ecommerce' => true, 'contacts' => true);

	pg_assert_same(array(), ws_record_site_kinds_of(array('assist_job_id' => 3), $all, $staff, workspace_ai_site_records_all_ready()), 'a job');
	pg_assert_same(array(), ws_record_site_kinds_of(array('mcp_server_id' => 2), $all, $staff, workspace_ai_site_records_all_ready()), 'an alias');
	pg_assert_same(4, count(ws_record_site_kinds_of(array('task_id' => 9), $all, $staff, workspace_ai_site_records_all_ready())), 'a task\'s request');

	pg_assert_contains('ws_record_site_kinds_of(', workspace_ai_site_records_source('includes/workspace/record_ai.php', 'ws_record_ai_kinds'), 'offered with notes and rows');
	pg_assert_contains('ws_record_site_search(', workspace_ai_site_records_source('includes/workspace/record_ai.php', 'ws_record_ai_search'));
	pg_assert_contains('ws_record_site_read(', workspace_ai_site_records_source('includes/workspace/record_ai.php', 'ws_record_ai_read'));
}

// The API's row rules: a user-role account's campaigns and its contact
// groups' subscriptions; the buyer only where the key reads orders.
function test_workspace_ai_site_records_row_rules()
{
	pg_assert_contains('api_campaign_owner_filter($owner)', workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_campaign_search'));
	pg_assert_contains('api_campaign_owner_filter($owner)', workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_campaign_read'));

	$subs = workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_subscription_rows');
	pg_assert_contains('api_subscriptions_where(array(), $reader[\'owner\'])', $subs);
	pg_assert_contains('api_subscription_order_data_shown($reader[\'scopes\'])', $subs, 'the buyer is searched only where shown');

	pg_assert_contains('pg_form_reply_out_sql()', workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_comment_where'), 'a form reply is never a comment');
}

// The newest subscriptions of a manager, who has no row rule, are read
// with no WHERE at all: an empty one is a syntax error that ended the
// whole answer with the API's server error.
function test_workspace_ai_site_records_empty_where()
{
	pg_assert_same('', ws_record_site_where_sql(array()), 'no condition, no WHERE');
	pg_assert_same(' WHERE a = 1 AND b = 2', ws_record_site_where_sql(array('a = 1', 'b = 2')));

	$subs = workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_subscription_rows');
	pg_assert_contains('ws_record_site_where_sql($where)', $subs);
	pg_assert_same(false, strpos($subs, "' WHERE ' . implode"), 'never a bare WHERE');
}

// A status word picks the kind's own statuses only.
function test_workspace_ai_site_records_status_word()
{
	pg_assert_same('pending', ws_record_site_status_word('comment', ' Pending '));
	pg_assert_same('', ws_record_site_status_word('comment', 'active'));
	pg_assert_same('open', ws_record_site_status_word('return', 'open'));
	pg_assert_same('past_due', ws_record_site_status_word('subscription', 'past_due'));
	pg_assert_same('paused', ws_record_site_status_word('campaign', 'paused'));
	pg_assert_same('', ws_record_site_status_word('order', 'paused'));
}

// HTML goes out as text, cut.
function test_workspace_ai_site_records_text()
{
	pg_assert_same("Hello\nworld &", ws_record_site_text('<p>Hello</p><div><b>world</b> &amp;</div>', 100));
	pg_assert_same('abcde…', ws_record_site_text('abcdefgh', 5));
}

// A campaign's own type never hides the record kind.
function test_workspace_ai_site_records_campaign_line()
{
	$line = ws_record_site_campaign_line(array('id' => 5, 'subject' => 'Sale', 'type' => 'manual', 'status' => 'ready', 'bcc' => 'x@example.com', 'from_email' => 'a@example.com'), true);

	pg_assert_same('campaign', $line['type']);
	pg_assert_same('manual', $line['campaign_type']);
	pg_assert_true(!isset($line['bcc']) && !isset($line['from_email']), 'a search line is short');
	pg_assert_same('spring', ws_record_site_campaign_line(array('page_id' => 12, 'page_name' => 'pgbin_12_spring'), false)['page_name'], 'a page in the Recycle Bin, under its own name');
	pg_assert_true(!isset(ws_record_site_campaign_line(array('bcc' => 'x@example.com'), false)['bcc']), 'no bcc address');
}

// A tagless record read is marked by kind and id, and propose_change takes
// that id: a comment is answered through its change kind.
function test_workspace_ai_site_records_comment_answer()
{
	$state = array('seen' => array('order:4'));
	ws_ai_seen_record($state, 'comment', 12);
	ws_ai_seen_record($state, 'comment', 12);
	ws_ai_seen_record($state, 'comment', 0);
	ws_ai_seen_record($state, 'bad kind', 3);

	pg_assert_same(array('order:4', 'comment:12'), $state['seen']);

	$propose = workspace_ai_site_records_source('includes/workspace/ai.php', 'ws_ai_propose_refusal');
	pg_assert_contains('$tag = ($tag === \'\') ? $type : $tag;', $propose);

	$read = workspace_ai_site_records_source('includes/workspace/record_ai_site.php', 'ws_record_site_comment_read');
	pg_assert_contains("ws_record_site_seen(\$state, 'comment', (int) \$id);", $read);
	pg_assert_contains('propose_change with type comment, action update', $read);
	pg_assert_contains('never a request', $read);

	$line = workspace_ai_site_records_source('includes/workspace/ai.php', 'ws_ai_site_kinds_line');
	pg_assert_contains('propose_change with type comment, action update', $line);
	pg_assert_contains('never a request', $line);
	pg_assert_contains('ws_ai_site_kinds_line($readable)', workspace_ai_site_records_source('includes/workspace/ai.php', 'ws_ai_system_prompt'));
	pg_assert_same('', ws_ai_site_kinds_line(array('note' => 'Workspace notes', 'order' => 'Order')));

	// A job's record in hand is marked the same way, so its comment can be
	// proposed.
	pg_assert_contains("ws_ai_seen_record(\$state, (string) \$item['record_type'], (int) \$item['record_id']);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php'));
}

// Reading only.
function test_workspace_ai_site_records_read_only()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');

	pg_assert_same(0, preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\s/', $source), 'no write');
	pg_assert_same(0, preg_match('/\b(api_campaigns_update|api_returns_action|pg_return_staff_move|pg_return_refund|pg_subscription_(pause|resume|cancel)|api_comments_update)\s*\(/', $source), 'no move');
}
