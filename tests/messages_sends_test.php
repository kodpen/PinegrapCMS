<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends (includes/fn/messages_sends.php): the row ids
 * across branches, the filters and their address, the old mail queue door,
 * each branch's SQL with its period, filters and rights, the row buttons
 * under each queue's rules, and the e-mail source kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';

function test_messages_sends_sid_round_trip()
{
	foreach (pg_messages_sends_branches() as $number => $branch) {
		$sid = pg_messages_sends_sid(1044, $number);
		pg_assert_same(array('branch' => $branch, 'id' => 1044), pg_messages_sends_sid_parts($sid), $branch . ' comes back');
		pg_assert_same(array('branch' => $branch, 'id' => 1044), pg_messages_sends_sid_parts((string) $sid), $branch . ' from the address');
	}

	pg_assert_same(array('branch' => 'whatsapp', 'id' => 1044), pg_messages_sends_sid_parts(1044 * 8 + 3), 'branch 3 is the WhatsApp queue');
	pg_assert_same(null, pg_messages_sends_sid_parts(1044 * 8 + 7), 'branch 7 is still free');
	pg_assert_same(null, pg_messages_sends_sid_parts(1044 * 8), 'branch 0 is none');
	pg_assert_same(null, pg_messages_sends_sid_parts(1), 'no row id 0');
	pg_assert_same(null, pg_messages_sends_sid_parts('12abc'), 'not a number');
	pg_assert_same(null, pg_messages_sends_sid_parts(array(9)), 'not a scalar');
}

function test_messages_sends_filters_and_address()
{
	pg_assert_same(array('channel' => '', 'source' => '', 'state' => '', 'period' => '7'), pg_messages_sends_filters(array()), 'defaults: everything, 7 days');
	pg_assert_same(array('channel' => '', 'source' => '', 'state' => '', 'period' => '7'), pg_messages_sends_filters(array('channel' => 'fax', 'source' => array('x'), 'state' => "x' OR 1", 'period' => '0')), 'unknown values read as the defaults');

	$filters = pg_messages_sends_filters(array('channel' => 'sms', 'source' => 'otp', 'state' => 'uncertain', 'period' => '30'));
	pg_assert_same('messages_sends.php?channel=sms&source=otp&state=uncertain&period=30', pg_messages_sends_url($filters), 'every chosen filter in the address');
	pg_assert_same('messages_sends.php', pg_messages_sends_url(pg_messages_sends_filters(array())), 'defaults leave the address bare');
}

function test_messages_sends_mail_queue_door()
{
	pg_assert_same('messages_sends.php?channel=email', pg_messages_sends_queue_door(array()), 'the e-mail queue');
	pg_assert_same('messages_sends.php?channel=sms', pg_messages_sends_queue_door(array('tab' => 'sms', 'x' => 'y')), 'the SMS tab, nothing else carried');
	pg_assert_same('messages_sends.php?channel=email', pg_messages_sends_queue_door(array('tab' => array('sms'))), 'a nested tab is the e-mail queue');
}

/**
 * Whether every placeholder of a branch has its value.
 */
function messages_sends_test_bound(array $sql)
{
	return substr_count($sql['sql'], '?') === count($sql['params']);
}

function test_messages_sends_branches_hold_the_period_and_bind_every_value()
{
	$now = 1700000000;
	$manager = array('id' => 4, 'role' => 2);

	foreach (array(array(), array('state' => 'scheduled'), array('state' => 'failed', 'source' => 'campaign'), array('period' => '1')) as $input) {
		$filters = pg_messages_sends_filters($input);

		foreach (pg_messages_sends_branches() as $branch) {
			$sql = pg_messages_sends_branch_sql($branch, $filters, $manager, $now);
			pg_assert_true(is_array($sql), $branch . ' is read by a manager');
			pg_assert_true(messages_sends_test_bound($sql), $branch . ' binds every value: ' . json_encode($input));
			pg_assert_true(in_array($now - ((int) $filters['period'] * 86400), $sql['params'], true), $branch . ' holds the period');
		}
	}
}

// An e-mail campaign made nine days ago and sent today was missing under
// the default 7 days: its row and the period read the day it was made.
function test_messages_sends_email_campaign_is_listed_by_the_day_it_goes_out()
{
	$now = 1700000000;
	$since = $now - 7 * 86400;
	$sql = pg_messages_sends_branch_sql('email_campaign', pg_messages_sends_filters(array()), array('id' => 4, 'role' => 2), $now);

	pg_assert_contains('((c.created_timestamp >= ?) OR (c.start_time >= ?))', $sql['sql'], 'the period takes one that goes out in it');
	pg_assert_true(in_array(date('Y-m-d H:i:s', $since), $sql['params'], true), 'its bound on the send time is on the site\'s clock');
	pg_assert_contains('c.email_campaign_profile_id = 0', $sql['sql'], 'read on an index, not through every automatic send');
	pg_assert_contains(pg_messages_sends_campaign_at_sql($since, $now) . ' AS at', $sql['sql'], 'the row is dated by its send time');
}

// No send time reads below the day it was made, so that day is the date; a
// campaign sent by hand before its send time has no date to come.
function test_messages_sends_email_campaign_date_without_a_send_time()
{
	$sql = pg_messages_sends_campaign_at_sql(1700000000 - 7 * 86400, 1700000000);

	pg_assert_same(0, strpos($sql, 'GREATEST(c.created_timestamp, '), 'never before the day it was made');
	pg_assert_contains(', 0) END))', $sql, 'NULL reads as no send time');
	pg_assert_contains("WHEN c.status = 'complete' AND c.start_time > '" . date('Y-m-d H:i:s', 1700000000) . "' THEN 0", $sql, 'sent already, planned for later');
}

// A send time past a clock change is read with the offset of its own moment.
function test_messages_sends_email_campaign_follows_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$now = strtotime('2026-03-20 12:00:00');
	$sql = pg_messages_sends_campaign_at_sql($now - 7 * 86400, $now);
	date_default_timezone_set($zone);

	pg_assert_contains('COALESCE(CASE WHEN UNIX_TIMESTAMP(c.start_time) < ', $sql);
}

function test_messages_sends_channel_filter_drops_branches()
{
	$filters = pg_messages_sends_filters(array('channel' => 'sms'));
	$manager = array('id' => 4, 'role' => 1);

	pg_assert_same(null, pg_messages_sends_branch_sql('mail', $filters, $manager, 1700000000), 'no e-mail queue');
	pg_assert_same(null, pg_messages_sends_branch_sql('email_campaign', $filters, $manager, 1700000000), 'no e-mail campaigns');
	pg_assert_same(null, pg_messages_sends_branch_sql('automatic', $filters, $manager, 1700000000), 'no automatic campaigns');
	pg_assert_true(is_array(pg_messages_sends_branch_sql('sms', $filters, $manager, 1700000000)), 'the SMS queue');
	pg_assert_true(is_array(pg_messages_sends_branch_sql('sms_campaign', $filters, $manager, 1700000000)), 'the SMS campaigns');
	pg_assert_same(null, pg_messages_sends_branch_sql('whatsapp', $filters, $manager, 1700000000), 'no WhatsApp queue under SMS');

	$whatsapp = pg_messages_sends_filters(array('channel' => 'whatsapp'));
	pg_assert_true(is_array(pg_messages_sends_branch_sql('whatsapp', $whatsapp, $manager, 1700000000)), 'the WhatsApp queue under WhatsApp');
	pg_assert_same(null, pg_messages_sends_branch_sql('sms', $whatsapp, $manager, 1700000000), 'and no SMS queue there');
	pg_assert_same(null, pg_messages_sends_branch_sql('mail', $whatsapp, $manager, 1700000000), 'nor the e-mail queue');
}

function test_messages_sends_campaign_maker_sees_only_their_campaigns()
{
	$filters = pg_messages_sends_filters(array());
	$maker = array('id' => 77, 'role' => 3, 'manage_emails' => 1);

	pg_assert_same(null, pg_messages_sends_branch_sql('mail', $filters, $maker, 1700000000), 'the e-mail queue holds password resets');
	pg_assert_same(null, pg_messages_sends_branch_sql('sms', $filters, $maker, 1700000000), 'nor the SMS queue');
	pg_assert_same(null, pg_messages_sends_branch_sql('whatsapp', $filters, $maker, 1700000000), 'nor the WhatsApp queue');

	foreach (array('email_campaign', 'sms_campaign', 'automatic') as $branch) {
		$sql = pg_messages_sends_branch_sql($branch, $filters, $maker, 1700000000);
		pg_assert_true(in_array(77, $sql['params'], true), $branch . ' is kept to its maker');
		pg_assert_true((strpos($sql['sql'], 'created_user_id = ?') !== false) || (strpos($sql['sql'], 'created_by = ?') !== false), $branch . ' names the maker column');
	}

	$from = pg_messages_sends_from($filters, $maker, 1700000000, array('mail', 'sms'));
	pg_assert_true(strpos($from['sql'], 'WHERE 1 = 0') !== false, 'no branch left reads an empty table');
	pg_assert_same(null, pg_messages_sends_list_source(array('id' => 77, 'role' => 3), array()), 'no Campaign Manager right, no list');
}

function test_messages_sends_queue_state_filter_reads_the_stored_status()
{
	$manager = array('id' => 4, 'role' => 2);
	$sql = pg_messages_sends_branch_sql('mail', pg_messages_sends_filters(array('state' => 'blocked')), $manager, 1700000000);
	pg_assert_true(in_array('suppressed', $sql['params'], true), 'Blocked is the stored suppressed');
	pg_assert_true(strpos($sql['sql'], 'mail_outbox.status = ?') !== false, 'on the indexed status');

	$sql = pg_messages_sends_branch_sql('whatsapp', pg_messages_sends_filters(array('state' => 'uncertain', 'source' => 'order')), $manager, 1700000000);
	pg_assert_true(strpos($sql['sql'], 'whatsapp_outbox.status = ?') !== false, 'a WhatsApp state on its indexed status');
	pg_assert_true(in_array('uncertain', $sql['params'], true) && in_array('order', $sql['params'], true), 'with the state and the kind bound');
	pg_assert_true(strpos($sql['sql'], 'whatsapp_outbox.kind = ?') !== false, 'the source is the kind it was queued with');

	$from = pg_messages_sends_from(pg_messages_sends_filters(array()), $manager, 1700000000, array('mail', 'sms'));
	pg_assert_same(1, substr_count($from['sql'], 'UNION ALL'), 'two branches, one union');
	pg_assert_true(substr_count($from['sql'], '?') === count($from['params']), 'the union binds every value in order');
}

function test_messages_sends_buttons_follow_each_queue()
{
	$row = function ($branch, $state, $kind = 'message') {
		return array('sid' => pg_messages_sends_sid(5, array_search($branch, pg_messages_sends_branches(), true)), 'state' => $state, 'row_kind' => $kind);
	};

	pg_assert_same(array('retry', 'delete'), pg_messages_sends_buttons($row('mail', 'failed')), 'a failed e-mail is retried');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('mail', 'blocked')), 'a blocked e-mail is never retried');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('mail', 'sent')), 'a sent e-mail is not sent again');
	pg_assert_same(array('retry_confirm', 'delete'), pg_messages_sends_buttons($row('sms', 'uncertain')), 'an unknown text is asked first');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('sms', 'failed'), true), 'an expired text is not retried');
	pg_assert_same(array('retry', 'delete'), pg_messages_sends_buttons($row('whatsapp', 'failed')), 'a failed WhatsApp message is retried');
	pg_assert_same(array('retry_confirm', 'delete'), pg_messages_sends_buttons($row('whatsapp', 'uncertain')), 'an unknown WhatsApp message is asked first');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('whatsapp', 'sent')), 'a sent WhatsApp message is not sent again');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('whatsapp', 'queued'), true), 'an expired WhatsApp message is not retried');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('automatic', 'failed')), 'a campaign recipient has no Retry');
	pg_assert_same(array('delete'), pg_messages_sends_buttons($row('email_campaign', 'sending', 'campaign')), 'a campaign is deleted, not retried');
}

function test_mail_source_kind()
{
	pg_assert_same('order', pg_mail_source_kind(array('source' => 'order:1044', 'type' => 'system')), 'an order mail');
	pg_assert_same('flow', pg_mail_source_kind(array('source' => 'flow:12', 'type' => 'campaign')), 'a flow mail');
	pg_assert_same('account', pg_mail_source_kind(array('source' => 'account')), 'a kind without a record');
	pg_assert_same('campaign', pg_mail_source_kind(array('source' => 'evil:1', 'type' => 'campaign')), 'an unknown kind keeps the type');
	pg_assert_same('system', pg_mail_source_kind(array('source' => array('order'))), 'a source that is not text');
	pg_assert_same('system', pg_mail_source_kind(array()), 'nothing named is system');
}

function test_messages_sends_source_reads_branches()
{
	$source = pg_messages_sends_list_source(array('id' => 1, 'role' => 1), array('filters' => array('channel' => 'sms')), 1700000000);
	pg_assert_true(is_array($source), 'a manager opens the list');
	pg_assert_same('rid', $source['branch_id'], 'a branch is ordered on its own id');
	pg_assert_true(count($source['branches']) >= 1, 'the SMS branches are read');

	foreach ($source['branches'] as $branch) {
		pg_assert_same(0, strpos($branch['sql'], 'SELECT '), 'each branch is one SELECT');
		pg_assert_true(strpos($branch['sql'], ' AS rid, ') !== false, 'each branch names its rid');
		pg_assert_true(messages_sends_test_bound($branch), 'each branch binds its values');
	}

	pg_assert_same(array('filters' => pg_messages_sends_filters(array('channel' => 'sms'))), $source['params_out'], 'the filters go back with every batch');
	pg_assert_same(null, pg_messages_sends_list_source(array('id' => 77, 'role' => 3), array()), 'no Campaign Manager right, no list');
}

function test_messages_sends_sources_name_every_source_kind()
{
	foreach (pg_mail_source_kinds() as $kind) {
		pg_assert_true(isset(pg_messages_sends_sources()[$kind]), $kind . ' has a label on the Sends list');
	}
}

function test_messages_sends_pill_tones()
{
	pg_assert_same('<span class="pg-pill pg-tone-teal">Sent</span>', pg_messages_sends_pill('Sent', 'theme-success'), 'success is teal');
	pg_assert_contains('pg-tone-rose', pg_messages_sends_pill('Failed', 'theme-danger'), 'danger is rose');
	pg_assert_contains('pg-tone-violet', pg_messages_sends_pill('Sending', 'theme-info'), 'info is violet');
	pg_assert_contains('pg-tone-gray">a&lt;b', pg_messages_sends_pill('a<b', 'bg-1 fg-body'), 'anything else is gray, escaped');
}

function test_messages_sends_channel_cell()
{
	pg_assert_contains('pg-tone-amber" aria-hidden="true"><span class="bi bi-chat-dots">', pg_messages_sends_channel_cell('sms', 'SMS'), 'SMS has its amber tile');
	pg_assert_contains('bi-send', pg_messages_sends_channel_cell('fax', 'Fax'), 'an unknown channel gets the plain icon');
}

function test_messages_sends_whatsapp_row()
{
	$record = array('sid' => pg_messages_sends_sid(9, 3), 'at' => 1700000000, 'channel' => 'whatsapp', 'row_kind' => 'message', 'recipient' => '905321234567',
		'what' => 'siparis_alindi · tr', 'source' => 'order', 'state' => 'sent', 'done' => 0, 'total' => 0, 'error' => '', 'attempts' => 1,
		'next_at' => 1700000100, 'expires' => 0);

	$row = pg_messages_sends_row($record, 1700000500);
	pg_assert_contains('+905321234567', $row['cells']['recipient']['html'] ?? json_encode($row['cells']['recipient']), 'the number in E.164');
	pg_assert_contains('bi-whatsapp', json_encode($row['cells']['channel']), 'the WhatsApp tile');

	$record['delivery'] = pg_messages_sends_whatsapp_delivery_row(array('delivery' => 'read', 'delivered_at' => 1700000200, 'read_at' => '1700000300', 'error_code' => ''));
	pg_assert_contains(h(lang('Read:')), json_encode(pg_messages_sends_row($record, 1700000500)['cells']['result']), 'a read message says so');

	$record['delivery'] = pg_messages_sends_whatsapp_delivery_row(array('delivery' => 'failed', 'error_code' => '131026'));
	$row = json_encode(pg_messages_sends_row($record, 1700000500)['cells']);
	pg_assert_contains(h(lang('Not delivered')), $row, 'a failure after Meta took it');
	pg_assert_contains('131026', $row, 'with Meta\'s code');

	pg_assert_same(array('delivery' => '', 'delivered_at' => 0, 'read_at' => 0, 'error_code' => ''), pg_messages_sends_whatsapp_delivery_row(array()), 'nothing written yet');
}

// A long address or error text is held to one line at its column's width
// (the driver's widest cell size lowered on the cell), so the columns fit a
// 1440 px window and the row's buttons stay in view; the whole error is the
// cell's title, and the details panel and phone card show it whole.
function test_messages_sends_long_cells_give_way()
{
	$columns = pg_messages_sends_columns();
	$caps = pg_messages_sends_caps();
	pg_assert_same($columns['recipient']['width'], $caps['recipient'], 'an address stops at its column');
	pg_assert_same($columns['result']['width'], $caps['result'], 'a result stops at its column');

	pg_assert_same(array(), pg_messages_sends_cell_cap('channel'), 'a short column keeps the list\'s cell size');
	pg_assert_same(array('style' => '--pg-list-table-cell-max: 12rem', 'title' => 'a b'), pg_messages_sends_cell_cap('result', " a \n b "), 'the whole text, on one line, as the title');

	$error = str_repeat('SMTP Error: Could not authenticate. ', 6);
	$record = array('sid' => pg_messages_sends_sid(7, 1), 'at' => 1700000000, 'channel' => 'email', 'row_kind' => 'message', 'recipient' => 'a.long.address@example.com',
		'what' => 'Your order', 'source' => 'order', 'state' => 'failed', 'done' => 0, 'total' => 0, 'error' => $error, 'attempts' => 3,
		'next_at' => 0, 'expires' => 0);
	$cell = pg_messages_sends_row($record, 1700000500)['cells']['result'];
	pg_assert_same(false, strpos($cell['html'], 'white-space:normal'), 'the error does not wrap the row to many lines');
	pg_assert_contains(h(trim($error)), $cell['html'], 'the whole error stays in the cell for the details panel');
	pg_assert_same(trim($error), $cell['attributes']['title'], 'and is its title');
	pg_assert_same('--pg-list-table-cell-max: 12rem', $cell['attributes']['style'], 'held to its column');
}

// functions.php does not load includes/fn/sms_campaigns.php, and both the
// list and the calendar ask pg_sms_campaigns_ready() through
// function_exists(): unless the modules load it themselves, the SMS
// campaigns branch is left out and no SMS campaign is listed or drawn.
function test_messages_sends_modules_load_sms_campaigns()
{
	$functions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	pg_assert_same(false, strpos($functions, "/includes/fn/sms_campaigns.php'"), 'functions.php leaves the SMS campaigns to the screens');

	foreach (array('messages_sends.php', 'messages_calendar.php') as $module) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module);
		pg_assert_true((bool) preg_match('~^require_once\(PG_FUNCTIONS_DIR \. \'/includes/fn/sms_campaigns\.php\'\);~m', $source), $module . ' loads the SMS campaigns module');
	}
}

function test_messages_sends_whatsapp_retry_keeps_a_switched_off_key_back()
{
	// A failed row's single-use offer key was switched off when it failed
	// (pg_whatsapp_queue_run()): Retry would send a code that no longer works.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');
	pg_assert_contains("AND NOT ((status = 'failed') AND (key_code_id > 0))", $source, 'a failed row holding a key is not put back in the queue');
	pg_assert_contains("'offer_key'", $source, 'the refusal is named');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php');
	pg_assert_contains("\$sends_outcome === 'offer_key'", $screen, 'the screen says why nothing was queued');
}

function test_messages_sends_run_now_totals()
{
	pg_assert_same(
		array('sent' => 6, 'failed' => 3),
		pg_messages_sends_run_totals(array(
			array('sent' => 2, 'failed' => 1),
			array('sent' => 1, 'failed' => 0),
			array('sent' => 3, 'failed' => 2),
		)),
		'the e-mail, SMS and WhatsApp runs are counted together'
	);

	pg_assert_same(
		array('sent' => 1, 'failed' => 0),
		pg_messages_sends_run_totals(array(array('sent' => 1), false, null, array('sent' => '0', 'failed' => 'x'))),
		'a run that returned nothing or a part counts as nothing'
	);

	pg_assert_same(array('sent' => 0, 'failed' => 0), pg_messages_sends_run_totals(array()), 'no run');
}

// The queues know when a message left; a campaign's e-mails do not pass them.
function test_messages_sends_day_figure_says_what_it_leaves_out()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php');

	pg_assert_contains("(\$sends_tile[1] === 'sent') ? lang('Campaign e-mails are not counted') : ''", $screen);
}
