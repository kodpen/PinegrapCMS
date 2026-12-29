<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// E-mail campaigns: a message, who it goes to, when, and how far the sending
// job has got.
//
// Read, held, released, cancelled, corrected and removed here as on the
// campaign screens; a campaign is put together on its own screen, where the
// recipients are picked from contact groups. An account with the e-mail right
// but the user role reaches only the campaigns it created, as on those
// screens.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

// The campaigns an owner may reach: all of them from the manager role up, its
// own below that.
function api_campaign_owner_filter($owner) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return "email_campaigns.created_user_id = '" . (int)$owner['id'] . "'";

}

function api_campaign_select() {

	return "SELECT email_campaigns.*, page.page_name, email_campaign_profiles.name AS profile_name,
			created_user.user_username AS created_username, modified_user.user_username AS modified_username
		FROM email_campaigns
		LEFT JOIN page ON page.page_id = email_campaigns.page_id
		LEFT JOIN email_campaign_profiles ON email_campaign_profiles.id = email_campaigns.email_campaign_profile_id
		LEFT JOIN user AS created_user ON created_user.user_id = email_campaigns.created_user_id
		LEFT JOIN user AS modified_user ON modified_user.user_id = email_campaigns.last_modified_user_id";

}

// When the job may start sending, as a unix time; 0 when no time is set,
// which means as soon as the job reaches it. The column holds the site's
// wall-clock time, which the job compares with NOW() on a connection set to
// the same offset.
function api_campaign_start_unix($value) {

	$value = (string)$value;

	if (($value === '') || (strpos($value, '0000-00-00') === 0) || (strpos($value, '1000-01-01') === 0)) {

		return 0;

	}

	$time = strtotime($value);

	return ($time === false) ? 0 : (int)$time;

}

// The column value for send_at: the column's own default when it is cleared,
// which the job reads as "now" (it sorts before any NOW()).
function api_campaign_start_time($send_at) {

	if (($send_at === '') || ($send_at === null)) {

		return '1000-01-01 00:00:00';

	}

	return date('Y-m-d H:i:s', (int)$send_at);

}

// One campaign's totals from the grouped count row. A recipient the job gave
// up on is marked complete as well, so the campaign can finish; it is counted
// as failed, never as sent.
function api_campaign_counts_from_row($row) {

	$total = (int)$row['total'];

	$sent = (int)$row['sent'];

	$failed = (int)$row['failed'];

	return array(
		'total'   => $total,
		'sent'    => $sent,
		'failed'  => $failed,
		'pending' => max(0, $total - $sent - $failed)
	);

}

// How far sending has got, for many campaigns in one query. Before the retry
// columns exist nothing is ever failed.
function api_campaign_recipient_counts($ids) {

	$counts = array();

	foreach ($ids as $id) {

		$counts[(int)$id] = array('total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'estimate' => false);

	}

	if (empty($counts)) {

		return $counts;

	}

	$failed = pg_email_retry_ready() ? 'failed' : '0';

	foreach (api_rows("SELECT email_campaign_id,
			COUNT(*) AS total,
			SUM(CASE WHEN complete = 1 AND " . $failed . " = 0 THEN 1 ELSE 0 END) AS sent,
			SUM(CASE WHEN " . $failed . " = 1 THEN 1 ELSE 0 END) AS failed
		FROM email_recipients
		WHERE email_campaign_id IN (" . implode(',', array_map('intval', array_keys($counts))) . ")
		GROUP BY email_campaign_id") as $row) {

		$counts[(int)$row['email_campaign_id']] = api_campaign_counts_from_row($row) + array('estimate' => false);

	}

	// Picked when the send starts (a group filled by rules): today's count.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php');

	foreach (pg_email_campaign_pick_waiting_ids(array_keys($counts)) as $id) {

		$estimate = pg_email_campaign_pick_estimate($id);

		$counts[$id]['estimate'] = true;

		if ($estimate !== null) {

			$counts[$id]['total'] = $counts[$id]['pending'] = $estimate;

		}

	}

	return $counts;

}

function api_campaign_present($row, $recipients) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

	$automatic = ((string)$row['type'] === 'automatic');
	$held = pg_email_campaign_held_reason($row['id'], $row['status']);

	return array(
		'id'              => (int)$row['id'],
		'subject'         => (string)$row['subject'],
		// ready (waiting for its time, or sending), paused, cancelled or complete.
		'status'          => (string)$row['status'],
		// Why a paused campaign is on hold: the account of the person who
		// scheduled it is deleted or disabled, or has no_right to send it.
		// null for one a person paused.
		'held_reason'     => ($held !== '') ? $held : null,
		// Whether a ready campaign goes out by itself on this site; false: it
		// waits for Send Campaign on its screen.
		'sends_by_itself' => email_campaign_job_enabled(),
		// manual: sent to contact groups from the campaign screen; automatic:
		// made by a campaign profile when something happened (an order, a
		// reservation, a form).
		'type'            => (string)$row['type'],
		'purpose'         => (string)$row['purpose'],
		'format'          => (string)$row['format'],
		'from_name'       => (string)$row['from_name'],
		'from_email'      => (string)$row['from_email_address'],
		'reply_to'        => ((string)$row['reply_email_address'] !== '') ? (string)$row['reply_email_address'] : null,
		'bcc'             => ((string)$row['bcc_email_address'] !== '') ? (string)$row['bcc_email_address'] : null,
		// The page an HTML campaign is made of.
		'page_id'         => ((int)$row['page_id'] > 0) ? (int)$row['page_id'] : null,
		'page_name'       => ((int)$row['page_id'] > 0 && (string)$row['page_name'] !== '') ? (string)$row['page_name'] : null,
		'send_at'         => api_time(api_campaign_start_unix($row['start_time'])),
		'profile_id'      => ($automatic && (int)$row['email_campaign_profile_id'] > 0) ? (int)$row['email_campaign_profile_id'] : null,
		'profile_name'    => ($automatic && (string)$row['profile_name'] !== '') ? (string)$row['profile_name'] : null,
		'action'          => ((string)$row['action'] !== '') ? (string)$row['action'] : null,
		'action_item_id'  => ((int)$row['action_item_id'] > 0) ? (int)$row['action_item_id'] : null,
		'order_id'        => ((int)$row['order_id'] > 0) ? (int)$row['order_id'] : null,
		'order_number'    => api_record_number($row['order_number'] ?? '', 'orders:read'),
		'recipients'      => $recipients,
		'created_by'      => ((string)$row['created_username'] !== '') ? (string)$row['created_username'] : null,
		'created_at'      => api_time($row['created_timestamp']),
		'updated_at'      => api_time($row['last_modified_timestamp']),
		'updated_at_unix' => (int)$row['last_modified_timestamp']
	);

}

function api_campaign_schema() {

	return array(
		'id'               => 'integer',
		'subject'          => 'string',
		'status'           => 'string',
		'held_reason'      => 'string?',
		'sends_by_itself'  => 'boolean',
		'type'             => 'string',
		'purpose'          => 'string',
		'format'           => 'string',
		'from_name'        => 'string',
		'from_email'       => 'string',
		'reply_to'         => 'string?',
		'bcc'              => 'string?',
		'page_id'          => 'integer?',
		'page_name'        => 'string?',
		'send_at'          => 'datetime?',
		'profile_id'       => 'integer?',
		'profile_name'     => 'string?',
		'action'           => 'string?',
		'action_item_id'   => 'integer?',
		'order_id'         => 'integer?',
		'order_number'     => 'string?',
		'recipients'       => array('total' => 'integer', 'sent' => 'integer', 'failed' => 'integer', 'pending' => 'integer', 'estimate' => 'boolean'),
		'created_by'       => 'string?',
		'created_at'       => 'datetime?',
		'updated_at'       => 'datetime?',
		'updated_at_unix'  => 'integer',
		// The single read adds the message and the contact groups a manual
		// campaign was put together from: the groups it went to and the groups
		// whose members were left out.
		'body'             => 'string',
		'contact_group_ids' => 'integer[]',
		'excluded_contact_group_ids' => 'integer[]',
		// Fields (^^key_code^^) this kind of campaign cannot fill: every
		// recipient gets them as they are written.
		'unfilled_fields'  => 'CampaignUnfilledField[]',
		// Only where a write has something to say beside the record.
		'warnings'         => 'string[]'
	);

}

// One field a campaign sends as it is written: where it stands (subject,
// text, link, picture or code), what is read there, and the field probably
// meant (the same one when only the way it is written keeps it from being
// filled).
function api_campaign_unfilled_field_schema() {

	return array(
		'field'      => 'string',
		'place'      => 'string',
		'reads'      => 'string',
		'suggestion' => 'string?'
	);

}

// pg_campaign_unfilled_fields() as the API answers them.
function api_campaign_unfilled_present($unfilled) {

	return array_map(function ($entry) {

		return array(
			'field'      => (string)$entry['field'],
			'place'      => (string)$entry['place'],
			'reads'      => (string)$entry['reads'],
			'suggestion' => ((string)$entry['suggestion'] !== '') ? (string)$entry['suggestion'] : null
		);

	}, $unfilled);

}

// The unfilled fields of a campaign's row (channel email or sms), with what a
// call changes of it.
function api_campaign_unfilled($channel, $row, $changes = array()) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');

	return api_campaign_unfilled_present(pg_campaign_unfilled_fields($channel, $changes + $row));

}

function api_campaign_load_or_fail($id, $owner) {

	$where = array("email_campaigns.id = '" . (int)$id . "'");

	$filter = api_campaign_owner_filter($owner);

	if ($filter !== '') {

		$where[] = $filter;

	}

	$row = api_row(api_campaign_select() . " WHERE " . implode(' AND ', $where) . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Campaign'));

	}

	return $row;

}

function api_campaign_answer($id, $owner, $status_code = 200) {

	$row = api_campaign_load_or_fail($id, $owner);

	$counts = api_campaign_recipient_counts(array($row['id']));

	$out = api_campaign_present(api_rows_numbered(array($row))[0], $counts[(int)$row['id']]);

	// For an HTML campaign, the page as it was rendered when the campaign was
	// made, with its links already rewritten for tracking: what goes out.
	$out['body'] = (string)$row['body'];

	$out['contact_group_ids'] = array();

	$out['excluded_contact_group_ids'] = array();

	foreach (api_rows("SELECT contact_group_id, type FROM contact_groups_email_campaigns_xref
		WHERE email_campaign_id = '" . (int)$row['id'] . "'
		ORDER BY contact_group_id ASC") as $group) {

		$key = ((string)$group['type'] === 'excluded') ? 'excluded_contact_group_ids' : 'contact_group_ids';

		$out[$key][] = (int)$group['contact_group_id'];

	}

	$out['unfilled_fields'] = api_campaign_unfilled('email', $row);

	api_ok($out, $status_code);

}

// Newest first.
function api_campaigns_list($params) {

	api_campaigns_list_for(api_current_app()['owner'], $params);

}

// api_campaigns_list() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_campaigns_list_for($owner, $params) {

	$where = array();

	$filter = api_campaign_owner_filter($owner);

	if ($filter !== '') {

		$where[] = $filter;

	}

	foreach (array('status', 'type', 'purpose') as $field) {

		if (isset($params[$field])) {

			$where[] = "email_campaigns." . $field . " = '" . escape($params[$field]) . "'";

		}

	}

	if (isset($params['profile_id'])) {

		$where[] = "email_campaigns.email_campaign_profile_id = '" . (int)$params['profile_id'] . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$where[] = "email_campaigns.subject LIKE '%" . escape(escape_like($params['q'])) . "%'";

	}

	if (isset($params['created_since'])) {

		$where[] = "email_campaigns.created_timestamp >= '" . (int)$params['created_since'] . "'";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "email_campaigns.id < '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_campaign_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY email_campaigns.id DESC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['id'];

	}

	$counts = api_campaign_recipient_counts($ids);

	$out = array();

	foreach (api_rows_numbered($rows) as $row) {

		$out[] = api_campaign_present($row, $counts[(int)$row['id']]);

	}

	api_ok_list($out, $limit, $next);

}

function api_campaigns_get($params) {

	api_campaigns_get_for(api_current_app()['owner'], $params);

}

// api_campaigns_get() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_campaigns_get_for($owner, $params) {

	api_campaign_answer($params['id'], $owner);

}

// One address the campaign goes to.
function api_campaign_recipient_present($row) {

	if (!empty($row['failed'])) {

		$status = 'failed';

	} else {

		$status = ((int)$row['complete'] === 1) ? 'sent' : 'pending';

	}

	return array(
		'id'         => (int)$row['id'],
		'email'      => (string)$row['email_address'],
		'contact_id' => ((int)$row['contact_id'] > 0) ? (int)$row['contact_id'] : null,
		'status'     => $status,
		'attempts'   => isset($row['attempts']) ? (int)$row['attempts'] : 0,
		// Why the last attempt did not go through, while it is retried or after
		// the job gave up.
		'last_error' => (isset($row['last_error']) && (string)$row['last_error'] !== '') ? (string)$row['last_error'] : null
	);

}

function api_campaign_recipient_schema() {

	return array(
		'id'         => 'integer',
		'email'      => 'string',
		'contact_id' => 'integer?',
		'status'     => 'string',
		'attempts'   => 'integer',
		'last_error' => 'string?'
	);

}

// The condition for one recipient status. A failed recipient is complete as
// well, so sent has to leave it out; before the retry columns exist no
// recipient is failed.
function api_campaign_recipient_status_where($status, $retry) {

	switch ($status) {

		case 'sent':
			return "complete = 1" . ($retry ? " AND failed = 0" : '');

		case 'failed':
			return $retry ? "failed = 1" : "0 = 1";

		case 'pending':
			return "complete = 0";

	}

	return '';

}

// In the order the job sends them.
function api_campaigns_recipients($params) {

	api_campaigns_recipients_for(api_current_app()['owner'], $params);

}

// api_campaigns_recipients() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_campaigns_recipients_for($owner, $params) {

	$campaign = api_campaign_load_or_fail($params['id'], $owner);

	$retry = pg_email_retry_ready();

	$where = array("email_campaign_id = '" . (int)$campaign['id'] . "'");

	if (isset($params['status'])) {

		$condition = api_campaign_recipient_status_where($params['status'], $retry);

		if ($condition !== '') {

			$where[] = $condition;

		}

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "id > '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT id, email_address, contact_id, complete"
		. ($retry ? ", failed, attempts, last_error" : '') . "
		FROM email_recipients
		WHERE " . implode(' AND ', $where) . "
		ORDER BY id ASC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_campaign_recipient_present($row);

	}

	api_ok_list($out, $limit, $next);

}

// An empty address is allowed, as on the campaign screen: no reply-to, no
// blind copy, or the site's own sender.
function api_campaign_email_or_fail($value, $field) {

	$value = trim((string)$value);

	if (($value !== '') && !validate_email_address($value)) {

		api_fail_validation(lang('That is not an e-mail address.'), $field);

	}

	return $value;

}

// Whether a campaign takes this blind copy: an address only on an automatic
// one. The empty value its read answers goes back on any campaign.
function api_campaign_takes_bcc($type, $value) {

	return ($type === 'automatic') || (trim((string)$value) === '');

}

// What the campaign screen lets be changed: its status, its words and its
// sender, its time and its purpose. A sent campaign stays as it went out.
function api_campaigns_update($params) {

	$app = api_current_app();

	$row = api_campaign_load_or_fail($params['id'], $app['owner']);

	$id = (int)$row['id'];

	if ((string)$row['status'] === 'complete') {

		api_fail(409, 'campaign_complete', lang('This campaign has been sent, so it can no longer be changed.'));

	}

	$set = array();

	if (isset($params['status'])) {

		$set['status'] = (string)$params['status'];

	}

	if (isset($params['subject'])) {

		if (trim((string)$params['subject']) === '') {

			api_fail_validation(lang(array('string' => '{var:1} is required.', 'vars' => 'subject')), 'subject');

		}

		$set['subject'] = (string)$params['subject'];

	}

	if (isset($params['body'])) {

		if ((string)$row['format'] !== 'plain_text') {

			api_fail(409, 'campaign_body_is_a_page', lang('An HTML campaign sends the page as it was when the campaign was made, so its message cannot be changed.'), 'body');

		}

		require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');

		$body_error = pg_email_campaign_body_error((string)$row['format'], $params['body']);

		if ($body_error !== '') {

			api_fail_validation($body_error, 'body');

		}

		$set['body'] = (string)$params['body'];

	}

	if (isset($params['from_name'])) {

		$set['from_name'] = (string)$params['from_name'];

	}

	if (isset($params['from_email'])) {

		$set['from_email_address'] = api_campaign_email_or_fail($params['from_email'], 'from_email');

	}

	if (array_key_exists('reply_to', $params)) {

		$set['reply_email_address'] = api_campaign_email_or_fail($params['reply_to'], 'reply_to');

	}

	if (array_key_exists('bcc', $params)) {

		if (!api_campaign_takes_bcc((string)$row['type'], $params['bcc'])) {

			api_fail(409, 'campaign_bcc_automatic_only', lang('Only an automatic campaign takes a blind copy address.'), 'bcc');

		}

		$set['bcc_email_address'] = api_campaign_email_or_fail($params['bcc'], 'bcc');

	}

	if (array_key_exists('send_at', $params)) {

		$set['start_time'] = api_campaign_start_time($params['send_at']);

	}

	if (isset($params['purpose'])) {

		$set['purpose'] = (string)$params['purpose'];

	}

	// Made ready again with a start time more than a day old it goes now, as
	// on the campaign screen: the job would hold it again.
	if (isset($set['status']) && ((string)$row['type'] === 'manual')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');

		$kept = isset($set['start_time']) ? (string)$set['start_time'] : (string)$row['start_time'];
		$released = pg_email_campaign_released_start($kept, (string)$row['status'], $set['status'], time());

		if ($released !== $kept) {

			$set['start_time'] = $released;

		}

	}

	if (empty($set)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	api_dry_run_stop('updated', 'campaign', array('id' => $id, 'changes' => array_keys($set), 'unfilled_fields' => api_campaign_unfilled('email', $row, $set)));

	$columns = array();

	foreach ($set as $column => $value) {

		$columns[] = $column . " = '" . escape($value) . "'";

	}

	api_exec("UPDATE email_campaigns SET " . implode(', ', $columns) . ",
			last_modified_user_id = '" . (int)$app['owner']['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "'");

	if (isset($set['status']) && ($set['status'] !== 'paused')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

		pg_email_campaign_held_clear($id);

	}

	log_activity(lang(array(
		'string' => 'Campaign (subject: {var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(isset($set['subject']) ? $set['subject'] : $row['subject'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_campaign_answer($id, $app['owner']);

}

// As on the campaign screens: the campaign, the groups it was for and the
// recipients still queued go together. Whatever was already sent stays sent.
function api_campaigns_delete($params) {

	$app = api_current_app();

	$row = api_campaign_load_or_fail($params['id'], $app['owner']);

	$id = (int)$row['id'];

	api_dry_run_stop('deleted', 'campaign', array('id' => $id, 'status' => (string)$row['status']));

	api_exec("DELETE FROM email_campaigns WHERE id = '" . $id . "'");

	api_exec("DELETE FROM contact_groups_email_campaigns_xref WHERE email_campaign_id = '" . $id . "'");

	api_exec("DELETE FROM email_recipients WHERE email_campaign_id = '" . $id . "'");

	log_activity(lang(array(
		'string' => 'Campaign (subject: {var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($row['subject'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true));

}

// SMS campaigns (includes/fn/sms_campaigns.php): a text queued once for the
// mobile numbers of chosen contact groups, beside the e-mail campaigns and in
// their own table. Read here as My SMS Campaigns lists them; an account with
// the e-mail right but the user role sees only the campaigns it created, as
// on that screen.

// The SMS campaigns an owner may reach: all from the manager role up, its own
// below that.
function api_sms_campaign_owner_filter($owner) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return "sms_campaigns.created_by = '" . (int)$owner['id'] . "'";

}

// One SMS campaign. outbox is what the SMS queue still holds of a campaign's
// messages (sent rows are swept after 7 days, failed ones after 30), null
// before it is queued; queued and refused are the lasting counts.
// unreadable is filled for the answer of a write only (api_sms_campaign_answer()):
// a list would read the contacts of every group for each of its rows.
function api_sms_campaign_present($row, $groups, $outbox) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

	// The figures the campaign's screen shows, also of one that was stopped.
	$counts = pg_sms_campaign_has_result($row) ? pg_sms_campaign_result_counts($row['queued_count'], $outbox) : null;
	$held = pg_campaign_held_reason('sms', $row['id'], $row['status']);

	return array(
		'id'                => (int)$row['id'],
		'name'              => (string)$row['name'],
		'body'              => (string)$row['body'],
		// draft (kept, never sent), ready (waiting for send_at), paused (on
		// hold, waiting for a person), queued (handed to the SMS queue) or
		// cancelled.
		'status'            => (string)$row['status'],
		// Why a paused one is on hold, as an e-mail campaign's
		// (api_campaign_present()); null for one that is too late.
		'held_reason'       => ($held !== '') ? $held : null,
		'send_at'           => api_time($row['start_at']),
		'queued_at'         => api_time($row['queued_at']),
		'queued'            => (int)$row['queued_count'],
		'refused'           => (int)$row['refused_count'],
		// Fields (^^first_name^^) in the text: an SMS campaign fills none.
		'unfilled_fields'   => api_campaign_unfilled('sms', $row),
		'unreadable'        => isset($row['unreadable']) ? (int)$row['unreadable'] : null,
		'outbox'            => ($counts !== null) ? array(
			'sent'    => $counts['sent'],
			'waiting' => $counts['waiting'],
			'failed'  => $counts['failed'],
			'expired' => $counts['expired']
		) : null,
		'contact_group_ids'          => isset($groups['included']) ? $groups['included'] : array(),
		'excluded_contact_group_ids' => isset($groups['excluded']) ? $groups['excluded'] : array(),
		'created_by'        => ((string)$row['created_username'] !== '') ? (string)$row['created_username'] : null,
		'created_at'        => api_time($row['created_at']),
		'updated_at'        => api_time($row['updated_at'])
	);

}

function api_sms_campaign_schema() {

	return array(
		'id'                => 'integer',
		'name'              => 'string',
		'body'              => 'string',
		'status'            => 'string',
		'held_reason'       => 'string?',
		'send_at'           => 'datetime?',
		'queued_at'         => 'datetime?',
		'queued'            => 'integer',
		'refused'           => 'integer',
		'unfilled_fields'   => 'CampaignUnfilledField[]',
		'unreadable'        => 'integer?',
		'outbox'            => 'SmsCampaignOutbox?',
		'contact_group_ids' => 'integer[]',
		'excluded_contact_group_ids' => 'integer[]',
		'created_by'        => 'string?',
		'created_at'        => 'datetime?',
		'updated_at'        => 'datetime?'
	);

}

// What api_sms_campaign_present() gives as outbox.
function api_sms_campaign_outbox_schema() {

	return array(
		'sent'    => 'integer',
		'waiting' => 'integer',
		'failed'  => 'integer',
		'expired' => 'integer'
	);

}

// The campaign id a queue reference belongs to (smscampaign:<id>:<contact>),
// 0 for any other reference. Pure.
function api_sms_campaign_reference_id($reference) {

	if (preg_match('/^smscampaign:(\d+):/', (string)$reference, $match) !== 1) {

		return 0;

	}

	return (int)$match[1];

}

function api_sms_campaign_select() {

	return "SELECT sms_campaigns.*, created_user.user_username AS created_username
		FROM sms_campaigns
		LEFT JOIN user AS created_user ON created_user.user_id = sms_campaigns.created_by";

}

function api_sms_campaigns_ready_or_fail() {

	// Not one of the modules functions.php loads: My SMS Campaigns and the
	// general job require it the same way.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');

	if (!function_exists('pg_sms_campaigns_ready') || !pg_sms_campaigns_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

}

// Rows of api_sms_campaign_select() as the API answers them.
function api_sms_campaigns_present($rows) {

	$ids = array();
	$queued_ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['id'];

		if (pg_sms_campaign_has_result($row)) {

			$queued_ids[] = (int)$row['id'];

		}

	}

	// The groups and the queue figures of the whole page, one read each.
	$groups = array();

	if ($ids) {

		foreach (api_rows("SELECT sms_campaign_id, contact_group_id, type FROM contact_groups_sms_campaigns_xref
			WHERE sms_campaign_id IN (" . implode(',', $ids) . ")
			ORDER BY contact_group_id ASC") as $group) {

			$groups[(int)$group['sms_campaign_id']][(string)$group['type']][] = (int)$group['contact_group_id'];

		}

	}

	$outbox = array();

	if ($queued_ids) {

		$likes = array();

		foreach ($queued_ids as $queued_id) {

			$likes[] = "reference LIKE 'smscampaign:" . $queued_id . ":%'";

		}

		foreach (api_rows("SELECT SUBSTRING_INDEX(reference, ':', 2) AS campaign, " . pg_sms_campaign_outbox_state_sql(time()) . " AS state, COUNT(*) AS number
			FROM sms_outbox
			WHERE " . implode(' OR ', $likes) . "
			GROUP BY campaign, state") as $count) {

			$campaign_id = api_sms_campaign_reference_id($count['campaign'] . ':');

			$outbox[$campaign_id][(string)$count['state']] = (int)$count['number'];

		}

	}

	$out = array();

	foreach ($rows as $row) {

		$key = (int)$row['id'];

		$out[] = api_sms_campaign_present($row, isset($groups[$key]) ? $groups[$key] : array(), isset($outbox[$key]) ? $outbox[$key] : array());

	}

	return $out;

}

function api_campaigns_sms_list($params) {

	api_campaigns_sms_list_for(api_current_app()['owner'], $params);

}

// api_campaigns_sms_list() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_campaigns_sms_list_for($owner, $params) {

	api_sms_campaigns_ready_or_fail();

	$where = array();

	$filter = api_sms_campaign_owner_filter($owner);

	if ($filter !== '') {

		$where[] = $filter;

	}

	if (isset($params['status'])) {

		$where[] = "sms_campaigns.status = '" . escape($params['status']) . "'";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "sms_campaigns.id < '" . (int)$cursor['i'] . "'";

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_sms_campaign_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY sms_campaigns.id DESC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	api_ok_list(api_sms_campaigns_present($rows), $limit, $next);

}

// Said when a group stands in both lists of a campaign: it is written to
// (pg_email_campaign_checked_groups()), so leaving it out had no effect. ''
// when none does.
function api_campaign_groups_in_both_text($checked) {

	$both = array_unique(array_intersect($checked['included'], $checked['excluded']));

	if (!$both) {

		return '';

	}

	return lang(array(
		'string' => 'A contact group named to be left out is written to all the same, because it is named to be included too: {var:1}.',
		'vars'   => array(implode(', ', $both))
	));

}

// A new manual campaign, made as the create screen makes one: the same
// checks, the same recipients picked from the same groups and the same rows
// (includes/fn/email_campaign_create.php). It is kept paused (a draft) until
// POST /campaigns/{id}/schedule releases it, so creating one never sends.
// A plain-text message only: an HTML campaign is a page rendered for the
// panel user who picks it, which an application has no session for.
function api_campaigns_create($params) {

	$app = api_current_app();

	$owner = $app['owner'];

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

	$checked = pg_email_campaign_text_check($owner, array(
		'start_time' => api_campaign_start_time(isset($params['send_at']) ? $params['send_at'] : '')
	) + $params);

	if ($checked['error'] !== '') {

		api_fail_validation($checked['error'], $checked['field']);

	}

	$both = api_campaign_groups_in_both_text($checked);

	if ($both !== '') {

		api_answer_warnings(array($both));

	}

	// Counted only for a rehearsal, which writes nothing: the real call picks
	// the recipients below, and refuses when there are none.
	if (api_dry_run_requested()) {

		$total = pg_email_campaign_recipient_count($owner, $checked);

		if ($total === 0) {

			api_fail_validation(pg_email_campaign_nobody_to_send_to(), 'contact_group_ids');

		}

		$picked_later = array_intersect(array_map('intval', array_merge($checked['included'], $checked['excluded'])), pg_audience_dynamic_group_ids());

		api_dry_run_stop('created', 'campaign', array(
			'contact_group_ids'          => $checked['included'],
			'excluded_contact_group_ids' => $checked['excluded'],
			'recipients'                 => ($total === null) ? null : array('total' => $total, 'estimate' => (bool)$picked_later),
			'unfilled_fields'            => api_campaign_unfilled('email', $checked['values'])
		));

	}

	$made = pg_email_campaign_text_create($owner, $checked);

	if ($made['failed']) {

		api_fail(500, 'server_error', $made['error']);

	}

	if ($made['error'] !== '') {

		api_fail_validation($made['error'], 'contact_group_ids');

	}

	$id = $made['id'];

	log_activity(lang(array(
		'string' => 'Campaign (subject: {var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($checked['values']['subject'], $app['name'], $app['api_key'])
	)), $owner['username']);

	api_campaign_answer($id, $app['owner'], 201);

}

// Releases a draft (paused) campaign for the e-mail job, at send_at or as
// soon as the job runs. Nothing is sent by this call.
function api_campaigns_schedule($params) {

	$app = api_current_app();

	$row = api_campaign_load_or_fail($params['id'], $app['owner']);

	$id = (int)$row['id'];

	if ((string)$row['status'] !== 'paused') {

		api_fail(409, 'campaign_not_paused', lang('Only a paused campaign can be scheduled.'));

	}

	$start_time = api_campaign_start_time(array_key_exists('send_at', $params) ? $params['send_at'] : '');

	api_dry_run_stop('updated', 'campaign', array('id' => $id, 'status' => 'ready', 'start_time' => $start_time, 'unfilled_fields' => api_campaign_unfilled('email', $row)));

	api_exec("UPDATE email_campaigns SET status = 'ready', start_time = '" . escape($start_time) . "',
			last_modified_user_id = '" . (int)$app['owner']['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "' AND status = 'paused'");

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

	pg_email_campaign_held_clear($id);

	log_activity(lang(array(
		'string' => 'Campaign (subject: {var:1}) was scheduled through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['subject'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_campaign_answer($id, $app['owner']);

}

// One SMS campaign the owner may reach, with its contact groups (included,
// excluded); 404 for any other.
function api_sms_campaign_load_or_fail($id, $owner) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');

	api_sms_campaigns_ready_or_fail();

	$filter = api_sms_campaign_owner_filter($owner);

	$row = api_row(api_sms_campaign_select() . "
		WHERE sms_campaigns.id = '" . (int)$id . "'" . (($filter === '') ? '' : ' AND ' . $filter) . "
		LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Campaign'));

	}

	$row['groups'] = array('included' => array(), 'excluded' => array());

	foreach (api_rows("SELECT contact_group_id, type FROM contact_groups_sms_campaigns_xref
		WHERE sms_campaign_id = '" . (int)$row['id'] . "'
		ORDER BY contact_group_id ASC") as $group) {

		$row['groups'][((string)$group['type'] === 'excluded') ? 'excluded' : 'included'][] = (int)$group['contact_group_id'];

	}

	return $row;

}

function api_sms_campaign_answer($id, $owner, $status_code = 200) {

	$row = api_sms_campaign_load_or_fail($id, $owner);

	// Nobody is written to any more by a cancelled one, so its screen does not
	// count them either.
	if ((string)$row['status'] !== 'cancelled') {

		$contacts = api_sms_campaign_contacts($row['groups']);

		$row['unreadable'] = count(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded']));

	}

	$answer = api_sms_campaigns_present(array($row));

	api_ok($answer[0], $status_code);

}

// The contacts of a campaign's groups, included and excluded lists of ids.
function api_sms_campaign_contacts($group_ids) {

	$groups = array();

	foreach (array('included', 'excluded') as $type) {

		foreach ($group_ids[$type] as $group_id) {

			$groups[] = array('contact_group_id' => $group_id, 'type' => $type);

		}

	}

	return pg_sms_campaign_group_contacts($groups);

}

// 422 for a contact group that does not exist or that the owner may not use,
// the ones the screen does not offer.
function api_sms_campaign_groups_or_fail($owner, $ids, $field) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

	$checked = pg_email_campaign_group_ids($owner, $ids);

	if ($checked['refused'] !== 0) {

		api_fail_validation(lang(array('string' => 'There is no contact group {var:1} that you may use.', 'vars' => array($checked['refused']))), $field);

	}

}

// What a change makes of an SMS campaign, by the screen's own rules
// (pg_sms_campaign_decide()). A scheduled campaign keeps the text and the
// groups it was released with: they change only once it is held (status
// draft), so nothing but the release decides what is sent and to whom. A
// late one held for a person becomes a draft by any change. No database.
//
// $current is name, body, status, start_at; $groups its included and excluded
// ids; $limit the longest text. Answers code ('' when it may be made, invalid
// for a value the rules refuse), message, field and values
// (pg_sms_campaign_save()).
function api_sms_campaign_change($current, $groups, $params, $limit) {

	$out = array('code' => '', 'message' => '', 'field' => null, 'values' => array());

	$status = (string)$current['status'];

	if (!in_array($status, array('draft', 'ready', 'paused'), true)) {

		$out['code'] = 'campaign_not_open';
		$out['message'] = lang('An SMS campaign that was queued or cancelled can no longer be changed.');

		return $out;

	}

	$stays_scheduled = ($status === 'ready') && !(isset($params['status']) && ($params['status'] === 'draft'));

	foreach (array('body', 'contact_group_ids', 'excluded_contact_group_ids') as $field) {

		if ($stays_scheduled && isset($params[$field])) {

			$out['code'] = 'campaign_scheduled';
			$out['message'] = lang('The text and the contact groups of a scheduled SMS campaign cannot be changed. Hold it first.');
			$out['field'] = $field;

			return $out;

		}

	}

	$included = array_map('intval', isset($params['contact_group_ids']) ? $params['contact_group_ids'] : $groups['included']);
	$excluded = array_map('intval', isset($params['excluded_contact_group_ids']) ? $params['excluded_contact_group_ids'] : $groups['excluded']);

	if (array_intersect($included, $excluded)) {

		$out['code'] = 'invalid';
		$out['message'] = lang('A contact group cannot be both included and left out.');
		$out['field'] = isset($params['excluded_contact_group_ids']) ? 'excluded_contact_group_ids' : 'contact_group_ids';

		return $out;

	}

	$post = api_sms_campaign_post(
		isset($params['name']) ? $params['name'] : $current['name'],
		isset($params['body']) ? $params['body'] : $current['body'],
		$included, $excluded);

	$decision = pg_sms_campaign_decide($post, array_merge($included, $excluded), time(), null, isset($params['body']) ? $limit : null);

	if ($decision['errors']) {

		$out['code'] = 'invalid';
		$out['message'] = $decision['errors'][0];
		$out['field'] = 'body';

		return $out;

	}

	$out['values'] = $decision['values'];

	if ($stays_scheduled) {

		$out['values']['status'] = 'ready';
		$out['values']['start_at'] = (int)$current['start_at'];

	}

	return $out;

}

// The fields of the SMS campaign screen's form, as pg_sms_campaign_decide()
// reads them.
function api_sms_campaign_post($name, $body, $included, $excluded, $send = 'draft') {

	$post = array('name' => (string)$name, 'body' => (string)$body, 'send' => $send);

	foreach ($included as $group_id) {

		$post['contact_group_' . (int)$group_id] = 'included';

	}

	foreach ($excluded as $group_id) {

		$post['contact_group_' . (int)$group_id] = 'excluded';

	}

	return $post;

}

// What sending a text to the contacts (api_sms_campaign_contacts()) would do,
// for the answer of a dry run: pg_sms_campaign_rehearse(), and how many
// contacts have a mobile number that cannot be read. $options are its
// stand-ins for a test.
function api_sms_campaign_rehearsal($body, $contacts, $options = array()) {

	$sending = pg_sms_campaign_rehearse($body, pg_sms_campaign_audience_pick($contacts['included'], $contacts['excluded']), $options);

	$sending['unreadable'] = count(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded']));

	return $sending;

}

// Saves what a call decided and answers with the campaign.
function api_sms_campaign_save_or_fail($id, $values, $owner, $read_as = '') {

	$saved = pg_sms_campaign_save($id, $values, $owner['id'], $read_as);

	if ($saved === -1) {

		api_fail(409, 'campaign_changed', lang('The SMS campaign was queued, cancelled or deleted before your changes could be saved. They were not saved.'));

	}

	if ($saved === 0) {

		api_fail(500, 'server_error', lang('The SMS campaign could not be saved.'));

	}

	return $saved;

}

// A new SMS campaign, kept as a draft with what the screen's form would keep:
// POST /campaigns/sms/{id}/schedule releases it, so creating one never sends.
function api_campaigns_sms_create($params) {

	$app = api_current_app();

	$owner = $app['owner'];

	api_sms_campaigns_ready_or_fail();

	$change = api_sms_campaign_change(
		array('name' => '', 'body' => '', 'status' => 'draft', 'start_at' => 0),
		array('included' => array(), 'excluded' => array()),
		$params, pg_sms_campaign_body_limit(pg_sms_marketing_settings()));

	if ($change['code'] !== '') {

		api_fail_validation($change['message'], $change['field']);

	}

	$values = $change['values'];

	api_sms_campaign_groups_or_fail($owner, $values['included'], 'contact_group_ids');
	api_sms_campaign_groups_or_fail($owner, $values['excluded'], 'excluded_contact_group_ids');

	if (api_dry_run_requested()) {

		api_dry_run_stop('created', 'sms_campaign', array('status' => 'draft', 'sending' => api_sms_campaign_rehearsal($values['body'], api_sms_campaign_contacts($values)), 'unfilled_fields' => api_campaign_unfilled('sms', $values)));

	}

	$id = api_sms_campaign_save_or_fail(0, $values, $owner);

	log_activity(lang(array(
		'string' => 'SMS campaign (name: {var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($values['name'], $app['name'], $app['api_key'])
	)), $owner['username']);

	api_sms_campaign_answer($id, $owner, 201);

}

// Changes, holds or cancels an SMS campaign. It never releases one.
function api_campaigns_sms_update($params) {

	$app = api_current_app();

	$owner = $app['owner'];

	$row = api_sms_campaign_load_or_fail($params['id'], $owner);

	$id = (int)$row['id'];

	$sent = array_values(array_filter(array('name', 'body', 'contact_group_ids', 'excluded_contact_group_ids', 'status'), function ($field) use ($params) {

		return isset($params[$field]);

	}));

	if (!$sent) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	if (isset($params['status']) && ($params['status'] === 'cancelled')) {

		if (count($sent) > 1) {

			api_fail_validation(lang('A cancelled SMS campaign takes no other change.'), $sent[0]);

		}

		api_sms_campaign_cancel($row, $app);

		api_sms_campaign_answer($id, $owner);

	}

	$change = api_sms_campaign_change($row, $row['groups'], $params, pg_sms_campaign_body_limit(pg_sms_marketing_settings()));

	if ($change['code'] === 'invalid') {

		api_fail_validation($change['message'], $change['field']);

	}

	if ($change['code'] !== '') {

		api_fail(409, $change['code'], $change['message'], $change['field']);

	}

	$values = $change['values'];

	foreach (array('contact_group_ids', 'excluded_contact_group_ids') as $field) {

		if (isset($params[$field])) {

			api_sms_campaign_groups_or_fail($owner, $params[$field], $field);

		}

	}

	if (api_dry_run_requested()) {

		api_dry_run_stop('updated', 'sms_campaign', array('id' => $id, 'changes' => $sent, 'status' => $values['status'], 'sending' => api_sms_campaign_rehearsal($values['body'], api_sms_campaign_contacts($values)), 'unfilled_fields' => api_campaign_unfilled('sms', $values)));

	}

	api_sms_campaign_save_or_fail($id, $values, $owner, (string)$row['status']);

	log_activity(lang(array(
		'string' => 'SMS campaign (name: {var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($values['name'], $app['name'], $app['api_key'])
	)), $owner['username']);

	api_sms_campaign_answer($id, $owner);

}

// Cancels a scheduled or held campaign, or stops one whose texts are going
// out: the answers its screen has a button for in each status.
function api_sms_campaign_cancel($row, $app) {

	$id = (int)$row['id'];

	$status = (string)$row['status'];

	$user_id = (int)$app['owner']['id'];

	if (!in_array($status, array('ready', 'paused', 'queued'), true)) {

		api_fail(409, 'campaign_not_open', lang('Only an SMS campaign that is scheduled, held or being sent can be cancelled.'));

	}

	$waiting = ($status === 'queued') ? pg_sms_campaign_waiting($id) : 0;

	if (($status === 'queued') && ($waiting === 0)) {

		api_fail(409, 'campaign_sent', lang('Nothing was stopped: no message of the SMS campaign waits any more.'));

	}

	api_dry_run_stop('updated', 'sms_campaign', array('id' => $id, 'changes' => array('status'), 'status' => 'cancelled', 'waiting' => $waiting));

	if ($status === 'queued') {

		$cancelled = (pg_sms_campaign_stop($id, $user_id) > 0);

	} elseif ($status === 'paused') {

		$cancelled = pg_sms_campaign_held_answer($id, 'cancel', $user_id, time());

	} else {

		$cancelled = (pg_sms_campaign_cancel($id, $user_id) === 1);

	}

	if (!$cancelled) {

		api_fail(409, 'campaign_changed', lang('The SMS campaign was not cancelled: it was queued, cancelled or deleted before.'));

	}

	log_activity(lang(array(
		'string' => 'SMS campaign (name: {var:1}) was cancelled through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

}

// Releases an SMS campaign for the general job, which queues its messages at
// send_at or with its next run. Each message is billed, so the route carries
// 'moves_money'.
function api_campaigns_sms_schedule($params) {

	$app = api_current_app();

	$owner = $app['owner'];

	$row = api_sms_campaign_load_or_fail($params['id'], $owner);

	$id = (int)$row['id'];

	if (!in_array((string)$row['status'], array('draft', 'ready', 'paused'), true)) {

		api_fail(409, 'campaign_not_open', lang('An SMS campaign that was queued or cancelled can no longer be changed.'));

	}

	$groups = $row['groups'];

	// Someone else may have chosen the groups.
	api_sms_campaign_groups_or_fail($owner, $groups['included'], 'contact_group_ids');
	api_sms_campaign_groups_or_fail($owner, $groups['excluded'], 'excluded_contact_group_ids');

	$send_at = (isset($params['send_at']) && ((string)$params['send_at'] !== '')) ? (int)$params['send_at'] : null;

	$decision = pg_sms_campaign_decide(
		api_sms_campaign_post($row['name'], $row['body'], $groups['included'], $groups['excluded'], ($send_at === null) ? 'now' : 'at'),
		array_merge($groups['included'], $groups['excluded']),
		time(), $send_at, pg_sms_campaign_body_limit(pg_sms_marketing_settings()));

	$values = $decision['values'];

	if ($decision['errors']) {

		// The rules are asked in this order; the time comes last.
		$field = !$values['included'] ? 'contact_group_ids' : 'send_at';

		if (($values['body'] === '') || (pg_sms_campaign_body_limit(pg_sms_marketing_settings()) < mb_strlen(pg_sms_text($values['body']), 'UTF-8'))) {

			$field = 'body';

		}

		api_fail_validation($decision['errors'][0], $field);

	}

	// Released, it would only have every message refused by the queue.
	$unsendable = pg_sms_campaign_unsendable();

	if ($unsendable !== '') {

		api_fail(409, 'sms_not_set_up', $unsendable);

	}

	if (api_dry_run_requested()) {

		api_dry_run_stop('updated', 'sms_campaign', array('id' => $id, 'status' => 'ready', 'send_at' => api_time($values['start_at']), 'sending' => api_sms_campaign_rehearsal($values['body'], api_sms_campaign_contacts($values)), 'unfilled_fields' => api_campaign_unfilled('sms', $values)));

	}

	api_sms_campaign_save_or_fail($id, $values, $owner, (string)$row['status']);

	log_activity(lang(array(
		'string' => 'SMS campaign (name: {var:1}) was scheduled through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($values['name'], $app['name'], $app['api_key'])
	)), $owner['username']);

	api_sms_campaign_answer($id, $owner);

}
