<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Panel notifications: who may see one, and who has read it.
//
// The four notification endpoints in api.php each carried their own copy of the
// same visibility ladder - which meant four places to change when a rule moved,
// and four chances for them to disagree about what a person is allowed to see.
// The ladder lives here once. The push sender asks the same question of the
// same function, so a notification that never reaches a person's bell can never
// reach their phone either.
//
// Loaded on demand from api.php, which has already run init.php.
if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// Whether read state can be kept per person yet.
//
// Files land before the schema does: software_update.php replaces the code and
// runs the upgrade afterwards, and an operator who copies files by hand may not
// run it for days. Every reader below therefore has to answer on the previous
// schema too, where the only thing available is the single notifications.readed
// flag. Probed once per request; information_schema rather than SHOW TABLES
// LIKE, because '_' is a wildcard in LIKE.
function pg_notification_reads_available()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'notification_reads'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// Whether a notification can be addressed to one person yet (4.83):
// notifications.target_user_id, and reference_id pointing at what the row is
// about in the module that wrote it. Probed once per request.
function pg_notification_targets_available()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'notifications'
			AND COLUMN_NAME = 'target_user_id'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// The kinds of Workspace inbox line a flow writes: a run of one's flow
// ended or failed (flow_finished), a Let people know box told one
// (scheduled_notice), a flow was shared with one (flow_shared; the Flows
// screen opens with the Workspace off), a deleted account's flows were
// stopped (flows_stopped), a flow shared with one got a new owner
// (flow_taken_over). With the Workspace switched off the
// bell shows these lines while flows run. Pure.
function pg_notification_flow_kinds()
{
	return array('flow_finished', 'scheduled_notice', 'flow_shared', 'flows_stopped', 'flow_taken_over');
}

// The kinds of Workspace inbox line Data writes: a table was shared with one
// (wtable_shared) or got one as its new owner (wtable_taken). Data answers with the Workspace off (pg_data_enabled()),
// so the bell shows them then too. Pure.
function pg_notification_data_kinds()
{
	return array('wtable_shared', 'wtable_taken');
}

// The kinds of Workspace inbox line incoming e-mail writes: a conversation
// given to one (mail_assigned), its customer wrote again to its holder
// (mail_customer) or wrote in one nobody holds (mail_unheld), an e-mail one
// wrote could not be sent or missed some of its recipients (mail_unsent), a conversation set aside with Remind me later came back (mail_remind), no
// answer came in time to a mail one wrote (mail_no_answer), a mail waiting
// for its time was held because its writer may no longer answer there
// (mail_held), an application key one owns reached its daily limit of
// e-mails sent by itself (mail_app_limit), one stands in for somebody who is
// away, on other days than before, or no longer (stand_in_named,
// stand_in_moved, stand_in_released). Mail
// is read with the Workspace off (ws_mail_on()), so the bell shows them
// then too. Pure.
function pg_notification_mail_kinds()
{
	return array('mail_assigned', 'mail_customer', 'mail_unheld', 'mail_unsent', 'mail_remind', 'mail_no_answer', 'mail_held', 'mail_app_limit',
		'stand_in_named', 'stand_in_moved', 'stand_in_released');
}

// The kinds of Workspace inbox line the bell shows with the Workspace off:
// a flow's while flows run, mail's while mail is on, Data's while Data is
// on. Pure.
//
// @param bool $flows_on pg_flows_enabled()
// @param bool $mail_on  ws_mail_on()
// @param bool $data_on  pg_data_enabled()
// @return string[]
function pg_notification_off_kinds($flows_on, $mail_on, $data_on = false)
{
	return array_merge($flows_on ? pg_notification_flow_kinds() : array(), $mail_on ? pg_notification_mail_kinds() : array(),
		$data_on ? pg_notification_data_kinds() : array());
}

// The kinds pg_notification_off_kinds() gives on this site now, from the
// switches of flows, mail and Data. The bell's ladder and the push sender
// both read it, so a device is woken only for a line the bell shows.
function pg_notification_off_kinds_now()
{
	return pg_notification_off_kinds(function_exists('pg_flows_enabled') && pg_flows_enabled(), function_exists('ws_mail_on') && ws_mail_on(),
		function_exists('pg_data_enabled') && pg_data_enabled());
}

// Does a Workspace inbox line of this kind get through to the bell and the
// devices? Every kind while the Workspace is on; with it off only the kinds
// of pg_notification_off_kinds(). Whether the line is still the person's
// to see is asked beside it (ws_inbox_row_visible()). Pure.
//
// @param string   $kind         ws_inbox.kind
// @param bool     $workspace_on WORKSPACE_ENABLED
// @param string[] $off_kinds    pg_notification_off_kinds()
// @return bool
function pg_notification_ws_kind_through($kind, $workspace_on, $off_kinds)
{
	return $workspace_on || in_array((string) $kind, (array) $off_kinds, true);
}

// The same question with this site's switches, for the push sender.
function pg_notification_ws_kind_through_now($kind)
{
	return pg_notification_ws_kind_through($kind, defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED, pg_notification_off_kinds_now());
}

// Does the bell show any Workspace line with the Workspace off: flows run,
// mail is on or Data is on?
function pg_notification_off_lines_on()
{
	return (function_exists('pg_flows_enabled') && pg_flows_enabled())
		|| (function_exists('ws_mail_on') && ws_mail_on())
		|| (function_exists('pg_data_enabled') && pg_data_enabled());
}

// Is this Workspace inbox line one a flow or incoming e-mail wrote, for the
// bell of a site whose Workspace is switched off? One read per person per
// request: the ids of their inbox lines of pg_notification_off_kinds().
function pg_notification_off_line($user_id, $inbox_id)
{
	static $lines = array();

	$user_id = (int) $user_id;
	$inbox_id = (int) $inbox_id;

	if (($user_id <= 0) || ($inbox_id <= 0)) {
		return false;
	}

	$kinds = pg_notification_off_kinds_now();

	if (empty($kinds)) {
		return false;
	}

	if (!isset($lines[$user_id])) {
		$ids = db_values("SELECT id FROM ws_inbox
			WHERE user_id = '" . $user_id . "' AND kind IN ('" . implode("', '", $kinds) . "')");

		$lines[$user_id] = array_fill_keys(array_map('intval', (array) $ids), true);
	}

	return isset($lines[$user_id][$inbox_id]);
}

// Whether the Workspace inbox line a bell row points at is still its
// person's to see (ws_inbox_row_visible(), as ws_bell_describe() asks it). A
// line that is gone keeps the row: its title was written for that day. Asked
// once per line and person per request; a list is read ahead for it
// (pg_notification_ws_lines_ahead()).
function pg_notification_ws_line_open($user_id, $inbox_id)
{
	static $open = array();

	$user_id = (int) $user_id;
	$inbox_id = (int) $inbox_id;
	$key = $user_id . ':' . $inbox_id;

	if (($user_id <= 0) || ($inbox_id <= 0)) {
		return true;
	}

	if (!isset($open[$key])) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

		$row = ws_ready() ? ws_inbox_row($inbox_id, $user_id) : null;

		if (!is_array($row) || empty($row)) {
			$open[$key] = true;
		} else {
			include_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

			$open[$key] = (bool) ws_inbox_row_visible(ws_bell_viewer($user_id), $row);
		}
	}

	return $open[$key];
}

// How many bell rows are read ahead at a time.
if (!defined('PG_NOTIFICATION_AHEAD')) {
	define('PG_NOTIFICATION_AHEAD', 500);
}

// Reads the Workspace lines of one person among these bell rows together,
// with the channels, messages, tasks, notes and plans they name, so that
// pg_notification_ws_line_open() and pg_notification_display() read nothing
// more for each. The rows of other kinds and of other people are left alone.
//
// @param array[] $rows     notifications rows, with their target and reference
// @param int     $user_id
// @param bool    $describe the rows are drawn too, not asked alone
// @return bool true when the caller forgets it (ws_rows_ahead_forget())
function pg_notification_ws_lines_ahead($rows, $user_id, $describe = false)
{
	$user_id = (int) $user_id;
	$lines = array();
	$workspace_on = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

	foreach ($rows as $row) {
		$line = (int) ($row['reference_id'] ?? 0);

		if ((($row['action'] ?? '') == 'workspace') && ($user_id > 0) && ((int) ($row['target_user_id'] ?? 0) === $user_id) && ($line > 0)
			&& ($workspace_on || pg_notification_off_line($user_id, $line))) {
			$lines[] = $line;
		}
	}

	if (empty($lines)) {
		return false;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	include_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

	return ws_ready() && ws_bell_lines_ahead($user_id, $lines, $describe);
}

// These bell rows in their order, each page of them read ahead for the person
// before its first row is given. With $describe the rows are drawn by the
// caller; without it they are only asked for (pg_notification_visible()).
function pg_notification_rows_ahead($rows, $user_id, $describe = false)
{
	foreach (array_chunk(is_array($rows) ? $rows : array(), PG_NOTIFICATION_AHEAD) as $page) {
		$ahead = pg_notification_ws_lines_ahead($page, $user_id, $describe);

		try {
			foreach ($page as $row) {
				yield $row;
			}
		} finally {
			if ($ahead) {
				ws_rows_ahead_forget();
			}
		}
	}
}

// Can this person see this notification?
//
// The rights are passed in rather than read from the session, because the
// question is asked about two different people: the one whose bell is being
// drawn, and the ones whose devices are about to be woken by something they did
// not do. The two wrappers below fill them in from either source.
//
// The ecommerce branch reads as a single test on purpose. What the endpoints
// carried was an outer gate (role below 3, or either ecommerce permission)
// wrapped around an inner one (manage ecommerce), and the inner test is the
// narrower of the two - anything that satisfies it satisfies the outer gate as
// well, so the pair only ever answered what the inner test answered.
function pg_notification_visible($notification, $rights)
{
	$action = isset($notification['action']) ? $notification['action'] : '';

	// A row addressed to one person is theirs alone, whatever its kind.
	$target = isset($notification['target_user_id']) ? (int) $notification['target_user_id'] : 0;

	if (($target > 0) && ($target !== (int) $rights['id'])) {
		return false;
	}

	// A mention, a task handed over, an invitation to a channel: always
	// addressed, and only while the workspace is switched on. With it off,
	// flows still run (pg_flows_enabled()) and mail is read (ws_mail_on()),
	// so the lines they write stay: a run of one's flow that ended or failed,
	// Let people know, a conversation given to one, its customer's answer, an
	// e-mail that could not be sent.
	if ($action == 'workspace') {
		if ($target <= 0) {
			return false;
		}

		// The inbox line itself must still be the person's to see: a mention
		// in a private channel they were taken out of, a task no longer
		// theirs, a mailbox taken from them. The row's kept title names the
		// channel and what was said, so it is left out, not shown bare.
		if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
			return pg_notification_ws_line_open($target, (int) ($notification['reference_id'] ?? 0));
		}

		return pg_notification_off_line($target, (int) ($notification['reference_id'] ?? 0))
			&& pg_notification_ws_line_open($target, (int) ($notification['reference_id'] ?? 0));
	}

	// A customer's return request, or their word that the goods are on their
	// way back: for whoever manages the orders (includes/fn/returns.php), as
	// is a buyer's online withdrawal (includes/fn/withdrawal_staff.php).
	// An order sold beyond the stock (pg_stock_oversold_warn()) reaches whoever
	// the out_stock line reaches, and so does an order whose folder access
	// or membership found no account to go to (pg_order_access_notify()), or
	// whose gift cards a person has to send (pg_order_gift_cards_held_notify()),
	// or a line of which needs a proof (pg_order_proof_notify_staff()).
	if (($action == 'new_order') || ($action == 'out_stock') || ($action == 'oversold') || ($action == 'order_return') || ($action == 'order_withdrawal') || ($action == 'access_waits') || ($action == 'gift_cards_wait') || ($action == 'customer_quantity') || ($action == 'order_proof') || ($action == 'subscription_no_card')) {

		// An API caller's rights also say whether its scopes hold
		// orders:read (api_notifications_rights()); the panel's and the
		// push sender's carry no such key.
		if ((($action == 'new_order') || ($action == 'order_return') || ($action == 'order_withdrawal') || ($action == 'oversold') || ($action == 'access_waits') || ($action == 'gift_cards_wait') || ($action == 'customer_quantity') || ($action == 'order_proof') || ($action == 'subscription_no_card'))
			&& isset($rights['orders_read']) && !$rights['orders_read']) {
			return false;
		}

		// While the shop is off the lines about what it still owes stay.
		$parts = array('order_return' => 'returns', 'order_withdrawal' => 'returns', 'subscription_no_card' => 'subscriptions', 'new_order' => 'orders', 'access_waits' => 'orders', 'gift_cards_wait' => 'orders');

		return $rights['manage_ecommerce'] && (isset($parts[$action]) ? pg_shop_part_open($parts[$action]) : (ECOMMERCE === true));
	}

	// A submission is for whoever may open it: edit_submitted_form.php also
	// asks for edit access to the folder of the form's page.
	if ($action == 'form_submited') {
		return ((FORMS === true) && $rights['manage_forms'] && pg_notification_form_visible($notification, $rights));
	}

	// A release bundle that did not go out at its time
	// (includes/fn/page_bundles.php): addressed to who set the time and who
	// made it.
	if ($action == 'bundle_held') {
		return ($target > 0);
	}

	// A calendar event that waits for being published
	// (includes/fn/calendar_event_waits.php): the shared line for whoever may
	// publish it, while it is unpublished.
	if ($action == 'event_waits') {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');
		return pg_calendar_event_waits_visible($notification, $rights);
	}

	// A bulk campaign held because it was over a day late, or for its
	// scheduler's right (includes/fn/campaign_hold.php): the shared line for whoever manages
	// every campaign, manager and above; its maker's own line for them.
	if ($action == 'campaign_held') {
		return (($target > 0) || ($rights['role'] < 3));
	}

	// A person's own connected account that stopped
	// (includes/fn/connect_stopped.php): addressed to them.
	if ($action == 'connection_stopped') {
		return ($target > 0);
	}

	// An account that waits for a contact's membership, or an activation the
	// reader of its e-mail refused (includes/fn/membership_activation.php):
	// for whoever may edit the contact. An application's rights carry
	// orders_read; it sees the row only when they say customers_read too.
	if (($action == 'membership_waits') || ($action == 'membership_refused')) {
		return ((!isset($rights['orders_read']) || !empty($rights['customers_read']))
			&& pg_notification_whatsapp_visible($rights, (int) ($notification['reference_id'] ?? 0), 'pg_notification_whatsapp_contact_open'));
	}

	// A booking's move in a staff member's own calendar that was written back
	// (includes/fn/booking_agenda.php): always addressed to them.
	if ($action == 'booking_refused') {
		return ($target > 0);
	}

	// A booking its customer made, moved or cancelled
	// (includes/fn/booking_staff_bell.php): for its staff member, or for
	// whoever manages bookings; an application needs bookings:read.
	if ($action == 'booking_customer') {
		return ((!isset($rights['bookings_read']) || $rights['bookings_read'])
			&& pg_booking_staff_bell_open_to((int) ($notification['reference_id'] ?? 0), $rights));
	}

	// A content change waiting for a designer, and what became of an editor's
	// change (includes/fn/content_proposals.php): addressed to one person,
	// with the Workspace on or off.
	if (in_array($action, array('content_change', 'content_applied', 'content_dismissed', 'content_stale'), true)) {
		return ($target > 0);
	}

	// A guest's comment or verdict on a prototype link: addressed to the
	// link's maker (includes/fn/prototype_comments.php, prototype_verdicts.php).
	if (($action == 'prototype_comment') || ($action == 'prototype_verdict')) {
		return ($target > 0);
	}

	// A customer's answer on the agency summary's page: addressed to the
	// line's writer (includes/fn/launch_summary.php).
	if ($action == 'launch_answer') {
		return ($target > 0);
	}

	// A goal of the person's own reached on their dashboard
	// (includes/dashboard/v2/cards/goals.php): addressed to them.
	if ($action == 'goal_reached') {
		return ($target > 0);
	}

	if ($action == 'software_update') {
		return ($rights['role'] < 3);
	}

	// E-mail campaign profiles turned into flows at the update
	// (includes/fn/campaign_profile_switch.php): one line for the
	// administrators, leading to the report.
	if ($action == 'profile_flows') {
		return ((int) $rights['role'] === 0);
	}

	// An update that changed a rate of the EU's VAT list while Rates by the
	// buyer's country is on (pg_eu_vat_rate_notice_run()): for the
	// administrators, as the mail is, while the shop is on.
	if ($action == 'tax_rate_change') {
		return (((int) $rights['role'] === 0) && (ECOMMERCE === true));
	}

	// An update that made zones cover a whole country
	// (pg_zone_whole_country_notice_run()): for the administrators, as the
	// mail is, while the shop is on.
	if ($action == 'zone_whole_country') {
		return (((int) $rights['role'] === 0) && (ECOMMERCE === true));
	}

	// The shop's move to another base currency is complete
	// (pg_base_move_tell()): for the administrators, who may change it.
	if ($action == 'base_currency_moved') {
		return ((int) $rights['role'] === 0);
	}

	// A privacy request's 30 days ending (includes/fn/privacy_requests.php):
	// for whoever opens the Privacy centre, manager and above.
	if ($action == 'privacy_request') {
		return ($rights['role'] < 3);
	}

	// An operations alert (includes/fn/ops_alerts.php) is for whoever sees
	// System Status and may open the screens it points at: backups, the
	// scheduled jobs, the software update - manager and above; one about the
	// shop only while commerce is on (pg_ops_alert_visible()). One about the
	// shop names orders, so an API caller needs orders:read for it, as for
	// the order lines.
	if ($action == 'ops') {
		$code = (string) ($notification['order_total'] ?? '');

		if (isset($rights['orders_read']) && !$rights['orders_read'] && pg_ops_alert_about_shop($code)) {
			return false;
		}

		return pg_ops_alert_visible($code, $rights['role'], (defined('ECOMMERCE') && (ECOMMERCE === true)));
	}

	// An e-mail the mail queue gave up on (includes/fn/mail_queue.php): for
	// whoever may open the mail queue screen, manager and above.
	// An invoice's e-mail (erp_alert_invoice_mail_failed()) is for the ERP's.
	if ($action == 'mail_failed') {
		if ((string) ($notification['order_total'] ?? '') === 'erp_invoice') {
			return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
		}

		return ($rights['role'] < 3);
	}

	// An event subscription skipped for a scope its application lacks or the
	// application's owner may not hand on (api_webhook_scope_skip_note()): for
	// the administrators, who give applications and accounts their rights.
	if (($action == 'webhook_scope') || ($action == 'webhook_owner')) {
		return ((int) $rights['role'] === 0);
	}

	if ($action == 'new_comment') {
		return pg_notification_comment_visible($notification, $rights);
	}

	// A customer's WhatsApp message (includes/fn/whatsapp_webhook.php): for
	// whoever may open the contact it came from, as the contact screens ask.
	if ($action == 'whatsapp_message') {
		if ((int) $rights['role'] < 3) {
			return true;
		}

		if (!function_exists('pg_whatsapp_inbox_row')) {
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');
		}

		$received = pg_whatsapp_inbox_row((int) ($notification['form_id'] ?? 0));

		return pg_notification_whatsapp_visible($rights, is_array($received) ? (int) $received['contact_id'] : 0, 'pg_notification_whatsapp_contact_open');
	}

	// An overdue-receivable digest is for whoever may use the ERP; with the
	// module off the row stays in the table but reaches nobody.
	if ($action == 'erp_overdue') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
	}

	// Money in is for whoever may open the receipt: the ERP with its cash
	// right. A low stock notice is for whoever may use the ERP.
	if ($action == 'erp_money') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']
			&& (isset($rights['manage_erp_cash']) ? $rights['manage_erp_cash'] : $rights['manage_erp']));
	}

	if ($action == 'erp_low_stock') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
	}

	// Quotes about to run out: for whoever may use the ERP.
	if ($action == 'erp_quote_expiry') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
	}

	// An order that did not get its automatic invoice: for whoever may use
	// the ERP and open the order screen, where it is issued.
	if ($action == 'erp_auto_invoice') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && pg_notification_auto_invoice_open_to($rights));
	}

	// A product sold at a loss: for whoever may use the ERP, as only they see
	// an order's profit.
	if ($action == 'erp_profit_loss') {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
	}

	// A repeating invoice or expense that ended or was not written, and what a
	// customer did with a sales quote through its link: for whoever may use the
	// ERP.
	if (in_array($action, array('erp_invoice_repeat', 'erp_expense_repeat', 'erp_quote_signed', 'erp_quote_declined', 'erp_quote_change'), true)) {
		return ((defined('ERP_ENABLED') && ERP_ENABLED) && $rights['manage_erp']);
	}

	// Unpaid bank transfer orders held back from being cancelled, and old
	// ones cancelled although their payment is not known
	// (includes/fn/transfer_cancel_wait.php): for whoever may manage orders,
	// as the order lines; an application needs orders:read.
	if (($action == 'transfer_cancel_wait') || ($action == 'transfer_cancel_old')) {
		return ((ECOMMERCE === true) && $rights['manage_ecommerce'] && (!isset($rights['orders_read']) || $rights['orders_read']));
	}

	// Orders that need only their card's last four digits
	// (includes/fn/order_card_data.php): for the administrators, while one is
	// left.
	if ($action == 'order_card_data') {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');
		return pg_order_card_data_bell_open($rights, pg_order_card_data_left()['count'], pg_order_card_data_gateway());
	}

	// Anything else - a message written by the software itself - is for
	// everybody who can sign in.
	return true;
}

// Who the notice of an order not invoiced is for: the accounting right to
// issue the invoice and the commerce right View Order asks for, where the
// notice leads. Pure.
function pg_notification_auto_invoice_open_to($rights)
{
	return !empty($rights['manage_erp']) && !empty($rights['manage_ecommerce']);
}

// A customer's WhatsApp message: the manager role and up see every one; the
// user role needs the contacts right and sees only a message whose contact
// is filed in one of the contact groups given to them (the rule of
// validate_contact_access() and pg_contact_owner_sql()). A message from a
// number tied to no contact belongs to no group, so it is the staff's alone.
// $contact_id is the message's contact (0 for none); $open answers whether a
// person's contact groups hold a contact. Pure apart from $open.
function pg_notification_whatsapp_visible($rights, $contact_id, $open)
{
	if ((int) $rights['role'] < 3) {
		return true;
	}

	if (empty($rights['manage_contacts']) || ((int) $contact_id <= 0)) {
		return false;
	}

	return (bool) call_user_func($open, (int) $rights['id'], (int) $contact_id);
}

// Whether a user-role person's contact groups hold a contact; cached per
// request, as the bell asks it once per row and per person.
function pg_notification_whatsapp_contact_open($user_id, $contact_id)
{
	static $cache = array();

	$key = (int) $user_id . ':' . (int) $contact_id;

	if (!isset($cache[$key])) {
		$cache[$key] = ((int) db_value("SELECT COUNT(*) FROM contacts
			WHERE id = '" . (int) $contact_id . "' AND " . pg_contact_owner_sql((int) $user_id, 'contacts.id')) > 0);
	}

	return $cache[$key];
}

// The signed-in person, as the panel endpoints ask it.
function pg_notification_visible_to($notification, $user)
{
	return pg_notification_visible($notification, array(
		'id'               => $user['id'],
		'role'             => $user['role'],
		'manage_ecommerce' => (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE),
		'manage_forms'     => (($user['role'] < 3) || ($user['manage_forms'] == true)),
		'manage_erp'       => (($user['role'] < 3) || !empty($user['manage_erp'])),
		'manage_erp_cash'  => (($user['role'] < 3) || !empty($user['manage_erp_cash'])),
		'manage_contacts'  => (($user['role'] < 3) || (($user['manage_contacts'] ?? false) === true))
	));
}

// Somebody else, from their row in the user table. The two permissions are
// derived here exactly the way initialize_user() derives the constants, so an
// account that would see the notification in the panel is the account that gets
// it on a device.
function pg_notification_visible_to_user($notification, $user_row)
{
	$role = (int) $user_row['role'];

	return pg_notification_visible($notification, array(
		'id'               => (int) $user_row['id'],
		'role'             => $role,
		'manage_ecommerce' => (($role < 3) || ($user_row['manage_ecommerce'] == 'yes')),
		'manage_forms'     => (($role < 3) || ($user_row['manage_forms'] == 'yes')),
		'manage_erp'       => (($role < 3) || ((int) ($user_row['manage_erp'] ?? 0) === 1)),
		'manage_erp_cash'  => (($role < 3) || ((int) ($user_row['manage_erp_cash'] ?? 0) === 1)),
		'manage_contacts'  => (($role < 3) || (($user_row['manage_contacts'] ?? '') === 'yes'))
	));
}

// Whether a comment is the reader's own: written from their account. A comment
// written signed out or brought in from the Fediverse has no account (0) and
// one that is gone has no row, so neither is anybody's own. Pure.
function pg_notification_comment_own($writer_id, $reader_id)
{
	return ((int) $writer_id > 0) && ((int) $writer_id === (int) $reader_id);
}

// A comment notification is visible to whoever may edit the page it was left
// on, but not to the person who wrote it. Cached per request and per person:
// the list is walked twice on a dropdown open, and once per account when a
// device notification is being prepared.
function pg_notification_comment_visible($notification, $rights)
{
	static $access = array();

	$comment_id = isset($notification['comment_id']) ? (string) $notification['comment_id'] : '';
	$key = $rights['id'] . ':' . $comment_id;

	if (!isset($access[$key])) {

		$comment = db_item("SELECT page.page_folder, comments.created_user_id
			FROM comments
			LEFT JOIN page ON page.page_id = comments.page_id
			WHERE comments.id = '" . escape($comment_id) . "'");

		$access[$key] = !pg_notification_comment_own($comment['created_user_id'] ?? 0, $rights['id'])
			&& (pg_folder_edit_right($comment['page_folder'] ?? '', $rights['id'], $rights['role']) == true);
	}

	return $access[$key];
}

// A form submission is visible to whoever may edit the folder of the form's
// page, as edit_submitted_form.php asks. Manager and above edit every folder;
// the rest are cached per request and per person like a comment.
function pg_notification_form_visible($notification, $rights)
{
	static $access = array();

	if ((int) $rights['role'] < 3) {
		return true;
	}

	$form_id = isset($notification['form_id']) ? (string) $notification['form_id'] : '';
	$key = $rights['id'] . ':' . $form_id;

	if (!isset($access[$key])) {

		$folder_id = db_value("SELECT page.page_folder
			FROM forms
			LEFT JOIN page ON page.page_id = forms.page_id
			WHERE forms.id = '" . escape($form_id) . "'");

		$access[$key] = (pg_folder_edit_right($folder_id, $rights['id'], $rights['role']) == true);
	}

	return $access[$key];
}

// The notification ids this person has already read. One query per request; the
// dropdown asks about every row it draws.
function pg_notification_read_ids($user_id)
{
	static $cache = array();

	$user_id = (int) $user_id;

	if (!isset($cache[$user_id])) {
		$read = array();

		if (pg_notification_reads_available()) {
			$rows = db_values("SELECT notification_id FROM notification_reads
				WHERE user_id = '" . $user_id . "'");

			foreach ($rows as $notification_id) {
				$read[(int) $notification_id] = true;
			}
		}

		$cache[$user_id] = $read;
	}

	return $cache[$user_id];
}

// The rows this person has not read yet. The filter is done in SQL rather than
// in PHP because the badge is polled every twenty seconds by every open panel,
// and the table keeps everything the site has ever announced.
function pg_notification_unread_rows($user_id, $full_row = false)
{
	$user_id = (int) $user_id;

	// The badge only needs enough to run the visibility ladder. Anything that
	// has to render the notification asks for the whole row instead.
	// order_total is an operations alert's code (pg_ops_alert_visible()).
	$columns = ($full_row) ? 'notifications.*' : 'notifications.id, notifications.action, notifications.comment_id, notifications.form_id, notifications.order_total';

	// Rows addressed to somebody else are not even read.
	$target_filter = '';

	if (pg_notification_targets_available()) {
		$columns .= ($full_row) ? '' : ', notifications.target_user_id, notifications.reference_id';
		$target_filter = " AND notifications.target_user_id IN (0, '" . $user_id . "')";
	}

	if (!pg_notification_reads_available()) {
		return db_items("SELECT " . (($full_row) ? '*' : 'id, action, comment_id, form_id, order_total, readed') . " FROM notifications
			WHERE readed = 0
			ORDER BY timestamp DESC");
	}

	return db_items("SELECT " . $columns . "
		FROM notifications
		LEFT JOIN notification_reads
			ON notification_reads.notification_id = notifications.id
			AND notification_reads.user_id = '" . $user_id . "'
		WHERE notification_reads.notification_id IS NULL" . $target_filter . "
		ORDER BY notifications.timestamp DESC");
}

// A row written only to carry a device banner (the overdue digest with the
// panel notification off, erp_overdue_send()) is read for everybody from the
// start, so no bell counts it. Its read mark has no time (0), which tells it
// from a row a person read: the push queue and the service worker still take
// it. The worker is handed such a row while it waits in the person's push
// queue, and for an hour after it was written, since the queue's row may be
// gone by the time the woken worker asks. Pure.
function pg_notification_banner_only_sql($user_id, $now)
{
	$user_id = (int) $user_id;

	return "SELECT notifications.*
		FROM notification_reads
		INNER JOIN notifications ON notifications.id = notification_reads.notification_id
		WHERE notification_reads.user_id = '" . $user_id . "' AND notification_reads.timestamp = 0
			AND notifications.action = 'erp_overdue'
			AND (notifications.timestamp > '" . ((int) $now - 3600) . "'
				OR EXISTS (SELECT 1 FROM push_queue
					WHERE push_queue.user_id = '" . $user_id . "' AND push_queue.source = 'notification'
						AND push_queue.reference_id = notifications.id))
		ORDER BY notifications.timestamp DESC";
}

function pg_notification_banner_only_rows($user_id)
{
	include_once(dirname(__FILE__) . '/push.php');

	if (!pg_notification_reads_available() || !pg_push_queue_available()) {
		return array();
	}

	return (array) db_items(pg_notification_banner_only_sql($user_id, time()));
}

// Whether one row is read for this person only by such a timeless mark.
function pg_notification_banner_only($notification_id, $user_id)
{
	if (!pg_notification_reads_available()) {
		return false;
	}

	return (int) db_value("SELECT COUNT(*) FROM notification_reads
		WHERE notification_id = '" . (int) $notification_id . "' AND user_id = '" . (int) $user_id . "' AND timestamp = 0") > 0;
}

// The columns the visibility ladder reads, for the endpoints that act on a
// notification without drawing it: removing one, removing them all, marking
// one unread. target_user_id is among them once the schema has it. Without it
// every addressed row looks unaddressed to the ladder, so a workspace
// notification - always addressed - fails it and can never be removed, while a
// row addressed to somebody else passes it.
function pg_notification_ladder_columns()
{
	return 'id, action, comment_id, form_id, order_total' . (pg_notification_targets_available() ? ', target_user_id, reference_id' : '');
}

/**
 * The stock plan's low stock sentence: the most urgent product's days left
 * and the day to order by, and how many more need ordering.
 *
 * @param int    $count  Products in the notice
 * @param string $name   The first product's name, '' when it is gone
 * @param int    $days   Its days left
 * @param string $day    Its order-by day (Y-m-d), '' when its lead time is unknown
 * @return string
 */
function pg_notification_stock_plan_sentence($count, $name, $days, $day)
{
	if ($name === '') {
		return lang(array('string' => '{var:1} product(s) should be ordered before they run out.', 'vars' => array((int) $count)));
	}

	$when = '';

	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
		$when = function_exists('prepare_form_data_for_output') ? (string) prepare_form_data_for_output($day, 'date', false) : $day;
	}

	$sentence = ($when !== '')
		? lang(array('string' => '{var:1} runs out in {var:2} day(s), order by {var:3}.', 'vars' => array(h($name), (int) $days, h($when))))
		: lang(array('string' => '{var:1} runs out in {var:2} day(s).', 'vars' => array(h($name), (int) $days)));

	if ($count > 1) {
		$sentence .= ' ' . lang(array('string' => '{var:1} more product(s) should be ordered too.', 'vars' => array((int) $count - 1)));
	}

	return $sentence;
}

// What a notification says and where it points.
//
// The wording is not a property of the row - the row carries an order number or
// a reference code, and the sentence around it is built here - so both the
// dropdown and the push sender have to agree on it. They agree by asking the
// same function.
//
// The bell's title, short title and description of a new comment, as HTML.
// The page's own label for its comments names them; a page that keeps the
// default (an empty label, or the English word Edit Page once saved) reads
// "Comment" in the panel language, as get_comment_label() reads it on the
// site, instead of leaving a gap ("There is a new  exist."). A question
// about a product (includes/fn/product_questions.php) waits for staff to
// answer it on the comment's screen. $comment is the comment's row
// (comments_label, kind), null when it is gone. Pure but for lang().
function pg_notification_comment_texts($comment, $message)
{
	$label = is_array($comment) && isset($comment['comments_label']) && is_scalar($comment['comments_label'])
		? pg_comment_label_stored((string) $comment['comments_label'])
		: '';

	if (trim($label) === '') {
		$label = lang('Comment');
	}

	$texts = array(
		'title'       => lang(array('string' => 'There is a new {var:1} exist.', 'vars' => array(h($label)))),
		'short'       => lang('New comment'),
		'description' => h($label) . ': ' . h(is_scalar($message) ? (string) $message : '')
	);

	if (is_array($comment) && isset($comment['kind']) && ($comment['kind'] === 'question')) {
		$texts['title'] = lang('A product question is waiting for an answer.');
		$texts['short'] = lang('New product question');
	}

	return $texts;
}

/**
 * The period a "Goal reached" line names: "This year" while the span the
 * goal was reached in still runs, that span's own name ("2026", "Q4 2026",
 * "Dec 2026", its first day for a day or a week) once it has ended, since
 * the line is worded when it is read.
 *
 * @param string $span      a key of pg_dashboard_v2_goal_spans()
 * @param int    $timestamp when the line was written; 0 when unknown
 * @param int    $now       unix time
 * @return string plain text; '' for an unknown span
 */
function pg_notification_goal_period($span, $timestamp, $now)
{
	// layout.php first: it defines the constant the others check.
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

	$labels = pg_dashboard_v2_goal_span_labels();

	if (!isset($labels[$span])) {
		return '';
	}

	$reached = pg_dashboard_v2_goal_span($span, $timestamp);

	if (($timestamp <= 0) || ($now < $reached['end'])) {
		return $labels[$span];
	}

	return pg_dashboard_v2_goal_span_name($span, $reached['start'], array(
		'day'     => pg_date_pattern('plain', null, false),
		'months'  => pg_short_month_names(),
		'quarter' => lang('Q{var:1} {var:2}'),
	));
}

// title, description and details are returned as HTML: the dropdown inserts
// them as markup (details carries a <br/>), so every value that came from the
// row is escaped here. The row's title is whatever the creator passed - a
// comment message typed by an anonymous visitor, a product name, a billing
// name - and must never reach the panel as markup. pg_notification_body()
// strips the tags and decodes the entities again for a plain-text banner.
function pg_notification_display($notification, $reader_role = null)
{
	$action = isset($notification['action']) ? $notification['action'] : '';

	$display = array(
		'title'       => isset($notification['title']) ? h($notification['title']) : '',
		'description' => '',
		'details'     => '',
		'url'         => '#!',
		'action'      => 'custom',
		'icon'        => '',
		'badge'       => '',
		// A workspace row's own: what kind of inbox row it is, its bi- icon,
		// the call of a meeting about to start and the key that folds the
		// runs of one flow into a line (ws_bell_describe()).
		'kind'        => '',
		'glyph'       => '',
		'join'        => '',
		'fold'        => '',
		// A missed call's Call back address (ws_call_notice_back_url()).
		'call_back'   => '',
		// The text is kept from "Watch my screen" (ws_unwatched_channel()).
		'unwatched'   => false,
		'button'      => '',
		// The bell's short title and the channel under it (ws_bell_title());
		// the push banner keeps the whole sentence in title.
		'short'       => '',
		'place'       => '',
		// The bell's text under a short title when the details would only
		// repeat it ("Order Number: #1044" under "New order #1044").
		'brief'       => ''
	);

	if ($action == 'new_order') {

		$display['title']   = lang('Congratulations! There is a new successful order.');
		$display['details'] = lang('Order Number') . ': #' . h($notification['title']) . '<br/>' . lang('Total') . ':' . h($notification['order_total']);
		$display['short']   = lang(array('string' => 'New order #{var:1}', 'vars' => array(h($notification['title']))));
		$display['brief']   = '<b>' . h($notification['order_total']) . '</b>';
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']     = 'assets/images/notification-order.png';
		$display['badge']    = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'order_return') {

		// title is the order number, order_total what happened (requested;
		// shipped when the customer sent the goods back; refund_due and
		// refund_overdue from the daily reminder, refund_unrecorded in place
		// of either while no payment is recorded) and form_id the return
		// (pg_return_notify_staff()), whose screen the line opens.
		$number = h($notification['title']);
		switch ((string) ($notification['order_total'] ?? '')) {
			case 'shipped':
				$display['title'] = lang('A customer sent back the goods of a return.');
				$display['short'] = lang(array('string' => 'Return sent back #{var:1}', 'vars' => array($number)));
				break;
			case 'refund_due':
				$display['title'] = lang(array('string' => 'The refund of a return is due within {var:1} days.', 'vars' => array(defined('PG_RETURN_REMIND_DAYS') ? PG_RETURN_REMIND_DAYS : 3)));
				$display['short'] = lang(array('string' => 'Refund due #{var:1}', 'vars' => array($number)));
				break;
			case 'refund_overdue':
				$display['title'] = lang('The refund of a return is overdue.');
				$display['short'] = lang(array('string' => 'Refund overdue #{var:1}', 'vars' => array($number)));
				break;
			case 'refund_unrecorded':
				$display['title'] = lang('Payment not recorded: check it, then refund or close the return');
				$display['short'] = lang(array('string' => 'Payment not recorded #{var:1}', 'vars' => array($number)));
				break;
			default:
				$display['title'] = lang('A customer asked to return goods.');
				$display['short'] = lang(array('string' => 'Return asked for #{var:1}', 'vars' => array($number)));
		}
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['brief']   = $display['title'];
		$display['url']     = ((int) ($notification['form_id'] ?? 0) > 0)
			? 'view_return.php?id=' . (int) $notification['form_id']
			: 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'order_withdrawal') {

		// title is the order number, order_total what happened (stated;
		// waits_3 and waits_10 from the general job) and form_id the statement
		// (pg_withdrawal_notify()).
		$number = h($notification['title']);
		switch ((string) ($notification['order_total'] ?? '')) {
			case 'waits_3':
				$display['title'] = lang('A withdrawal has waited for your answer for 3 days.');
				$display['short'] = lang(array('string' => 'Withdrawal waits #{var:1}', 'vars' => array($number)));
				break;
			case 'waits_10':
				$display['title'] = lang('A withdrawal has waited for your answer for 10 days. The money is due 14 days after it.');
				$display['short'] = lang(array('string' => 'Withdrawal waits #{var:1}', 'vars' => array($number)));
				break;
			default:
				$display['title'] = lang('A buyer withdrew from an order.');
				$display['short'] = lang(array('string' => 'Withdrawal #{var:1}', 'vars' => array($number)));
		}
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['brief']   = $display['title'];
		$display['url']     = 'view_withdrawal.php?id=' . (int) $notification['form_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'out_stock') {

		$display['title']   = lang('A product out of stock by purchased.');
		$display['details'] = h($notification['title']);
		$display['short']   = lang('Out of stock');
		$display['url']     = 'edit_product.php?id=' . (int) $notification['product_id'];
		$display['icon']     = 'assets/images/notification-order.png';
		$display['badge']    = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'oversold') {

		// title is the order number, order_total how many products the order
		// sold beyond their stock and the event places it asked and found
		// (pg_stock_oversold_counts()).
		$number = h($notification['title']);
		$counts = pg_stock_oversold_counts_read($notification['order_total'] ?? '');
		$facts  = array();

		if (($counts['products'] > 0) || ($counts['asked'] <= 0)) {
			$facts[] = lang(array('string' => 'Products short of stock: {var:1}', 'vars' => array($counts['products'])));
			$display['title'] = lang('An order took more units than the stock held.');
			$display['short'] = lang(array('string' => 'Sold beyond stock #{var:1}', 'vars' => array($number)));
		} else {
			$display['title'] = lang('An order reserved more places than the event had left.');
			$display['short'] = lang(array('string' => 'Sold beyond places #{var:1}', 'vars' => array($number)));
		}

		if ($counts['asked'] > 0) {
			$facts[] = lang(array('string' => 'Event places: {var:1} asked, there were {var:2}', 'vars' => array($counts['asked'], $counts['had'])));
		}

		$display['details'] = lang('Order Number') . ': #' . $number . '<br/>' . implode('<br/>', $facts);
		$display['brief']   = implode(' · ', $facts);
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'access_waits') {

		// title is the order number (pg_order_access_notify()). The order
		// screen names what waits and says why.
		$number = h($notification['title']);
		$display['title']   = lang('An order sold access, but no account could be given it.');
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['short']   = lang(array('string' => 'Access waits #{var:1}', 'vars' => array($number)));
		$display['brief']   = lang('Give the access by hand; the order says why.');
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'gift_cards_wait') {

		// title is the order number (pg_order_gift_cards_held_notify()).
		$number = h($notification['title']);
		$display['title']   = lang('The order is paid. Its gift cards wait to be sent.');
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['short']   = lang(array('string' => 'Gift cards wait #{var:1}', 'vars' => array($number)));
		$display['brief']   = lang('The order is paid. Its gift cards wait to be sent.');
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'customer_quantity') {

		// title is the order number (pg_customer_quantity_paid_notify()).
		$number = h($notification['title']);
		$display['title']   = lang('An order went past a product\'s maximum for one customer.');
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['short']   = lang(array('string' => 'Past the maximum #{var:1}', 'vars' => array($number)));
		$display['brief']   = lang('The order is taken. Its history says which product.');
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'order_proof') {

		// title is the order number and order_total the buyer's answer
		// (approved, changes; pg_order_proof_notify_answer()), '' for a proof
		// that is to be sent (pg_order_proof_notify_staff()).
		$number = h($notification['title']);
		switch ((string) ($notification['order_total'] ?? '')) {
			case 'approved':
				$display['title'] = lang('Proof approved');
				$display['short'] = lang(array('string' => 'Proof approved #{var:1}', 'vars' => array($number)));
				$display['brief'] = lang('The buyer approved the proof of an item.');
				break;
			case 'changes':
				$display['title'] = lang('Changes asked for in the proof');
				$display['short'] = lang(array('string' => 'Proof to change #{var:1}', 'vars' => array($number)));
				$display['brief'] = lang('The buyer asked for changes in a proof. Send a new version.');
				break;
			default:
				$display['title'] = lang('A proof is to be sent');
				$display['short'] = lang(array('string' => 'Proof to send #{var:1}', 'vars' => array($number)));
				$display['brief'] = lang('The buyer has to approve a proof before the order is made.');
		}
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'subscription_no_card') {

		// title is the order number (pg_order_receipt_no_renewal_notify()).
		$number = h($notification['title']);
		$display['title']   = lang('A subscription was sold that will not renew by itself.');
		$display['details'] = lang('Order Number') . ': #' . $number;
		$display['short']   = lang(array('string' => 'No renewal #{var:1}', 'vars' => array($number)));
		$display['brief']   = lang('The subscription will not renew');
		$display['url']     = 'view_order.php?id=' . (int) $notification['order_id'];
		$display['icon']    = 'assets/images/notification-order.png';
		$display['badge']   = 'assets/images/notification-order-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'form_submited') {

		$display['title']   = lang('A custom form was submitted.');
		$display['details'] = lang('Reference Code') . ':' . h($notification['title']);
		$display['short']   = lang('Form submitted');
		$display['brief']   = lang('Reference Code') . ' <b>' . h($notification['title']) . '</b>';
		$display['url']     = 'edit_submitted_form.php?id=' . (int) $notification['form_id'];
		$display['icon']     = 'assets/images/notification-form.png';
		$display['badge']    = 'assets/images/notification-form-badge.png';
		$display['action']  = $action;

	} elseif ($action == 'tax_rate_change') {

		// title is the changes (pg_eu_vat_rate_notice_title()), order_total
		// how many there were.
		$lines = array_map('pg_eu_vat_rate_change_text', pg_eu_vat_rate_notice_parse((string) $notification['title']));
		$display['title']   = lang('An update changed EU VAT rates.');
		$display['details'] = implode('<br/>', array_map('h', $lines));
		$display['short']   = lang('EU VAT rates changed');
		$display['brief']   = h(implode(', ', $lines));
		$display['url']     = 'settings_commerce.php#pgset-store';
		$display['action']  = $action;

	} elseif ($action == 'zone_whole_country') {

		// title is the zones and countries (pg_zone_whole_country_line()),
		// order_total the screen to open: 'tax' or 'shipping'.
		$display['title']   = lang('An update made zones cover whole countries.');
		$display['details'] = h((string) $notification['title']);
		$display['short']   = lang('Zones now cover whole countries');
		$display['brief']   = h((string) $notification['title']);
		$display['url']     = ((string) ($notification['order_total'] ?? '') === 'shipping') ? 'view_zones.php' : 'view_tax_zones.php';
		$display['action']  = $action;

	} elseif ($action == 'base_currency_moved') {

		// title is the two currencies, order_total the moment of the move;
		// the counts are read from the move's record.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');
		$told = pg_base_move_notice((string) $notification['title'], (string) ($notification['order_total'] ?? ''), pg_base_move_decode(pg_config_text('base_currency_move')));
		$display['title']   = $told['title'];
		$display['details'] = $told['details'];
		$display['short']   = lang('The base currency changed');
		$display['brief']   = $told['brief'];
		$display['url']     = pg_base_move_sale_url();
		$display['action']  = $action;

	} elseif ($action == 'software_update') {

		$display['title']       = lang('Software update available');
		$display['description'] = lang('A new security and development update is available for your software.');
		$display['url']         = 'software_update.php';
		$display['action']      = $action;

	} elseif ($action == 'new_comment') {

		// The label a page gives its comments is what the operator called them,
		// so it is read from the page the comment sits on rather than assumed.
		$comment = db_item("SELECT
				comments.id AS id,
				comments.page_id,
				" . ((function_exists('pg_product_questions_ready') && pg_product_questions_ready()) ? "comments.kind," : "'comment' AS kind,") . "
				page.comments_label
			FROM comments
			LEFT JOIN page ON page.page_id = comments.page_id
			WHERE comments.id = '" . escape($notification['comment_id']) . "'");

		$display = pg_notification_comment_texts($comment, isset($notification['title']) ? $notification['title'] : '') + $display;

		$display['url']         = 'edit_comment.php?id=' . (($comment) ? (int) $comment['id'] : '');
		$display['icon']     = 'assets/images/notification-comment.png';
		$display['badge']    = 'assets/images/notification-comment-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'workspace') {

		// The row points at the reader's workspace inbox row, which says what
		// happened and where; the row's own title is what it said when it was
		// written, kept for when the inbox row is gone.
		$display['action'] = $action;
		$display['icon']   = 'assets/images/notification-chat.png';
		$display['badge']  = 'assets/images/notification-chat-badge.png';

		// With the Workspace off the ladder let through only a flow's and
		// mail's lines (pg_notification_off_line()), which are still written.
		$workspace_on = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

		if (($workspace_on || pg_notification_off_lines_on()) && ((int) ($notification['reference_id'] ?? 0) > 0)) {

			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

			$described = ws_ready() ? ws_bell_describe((int) $notification['reference_id'], (int) ($notification['target_user_id'] ?? 0)) : null;

			if (is_array($described)) {
				$display['title']       = h($described['title']);
				$display['description'] = h($described['body']);
				$display['url']         = $described['url'];
				$display['kind']        = (string) ($described['kind'] ?? '');
				$display['glyph']       = (string) ($described['icon'] ?? '');
				$display['join']        = (string) ($described['join'] ?? '');
				$display['call_back']   = (string) ($described['call_back'] ?? '');
				$display['unwatched']   = !empty($described['unwatched']);
				$display['button']      = (string) ($described['button'] ?? '');
				$display['fold']        = (string) ($described['fold'] ?? '');
				$display['short']       = pg_notification_title_name((string) ($described['short'] ?? ''), (string) ($described['who'] ?? ''));
				$display['place']       = h((string) ($described['place'] ?? ''));
			}
		}

	} elseif ($action == 'bundle_held') {

		// The row keeps the bundle's name; the reason is read from the bundle
		// when the line is drawn, in the reader's language.
		$bundle_words = pg_page_bundle_bell_display($notification);
		$display['title']       = h($bundle_words['title']);
		$display['short']       = h($bundle_words['short']);
		$display['brief']       = h($bundle_words['brief']);
		$display['description'] = h($bundle_words['description']);
		$display['url']         = $bundle_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'campaign_held') {

		// The row keeps the campaign's name and its numbers; the words are
		// made here, in the reader's language.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');

		$held_words = pg_campaign_held_bell_display($notification);
		$display['title']       = h($held_words['title']);
		$display['description'] = h($held_words['description']);
		$display['url']         = $held_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'event_waits') {

		// title is the event's name and reference_id its id; the words are
		// made here, in the reader's language.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');

		$waits_words = pg_calendar_event_waits_display($notification);
		$display['title']       = h($waits_words['title']);
		$display['short']       = h($waits_words['short']);
		$display['description'] = h($waits_words['description']);
		$display['url']         = $waits_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = 'bi-calendar-event';
		$display['action']      = $action;

	} elseif ($action == 'connection_stopped') {

		// title is the account, order_total its provider and reference_id the
		// connection; the words are made here, in the reader's language.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');

		$stopped_words = pg_connect_stopped_bell_display($notification);
		$display['title']       = h($stopped_words['title']);
		$display['description'] = h($stopped_words['description']);
		$display['url']         = $stopped_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = 'bi-plug';
		$display['action']      = $action;

	} elseif (($action == 'membership_waits') || ($action == 'membership_refused')) {

		// reference_id is the contact; the words are made here, in the
		// reader's language.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

		$membership_words = pg_membership_activation_bell_display($notification);
		$display['title']       = h($membership_words['title']);
		$display['description'] = h($membership_words['description']);
		$display['url']         = $membership_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = 'bi-person-vcard';
		$display['action']      = $action;

	} elseif ($action == 'booking_refused') {

		// The row's title names the booking; reference_id is its id, opened on
		// the agenda.
		$display['description'] = h(lang('A booking keeps the time set on the agenda; the event was written back.'));
		$display['url']         = 'edit_booking.php?id=' . (int) ($notification['reference_id'] ?? 0);
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'booking_customer') {

		// reference_id is the booking, order_total what happened and to which
		// start; the service and the customer are read from the booking.
		$booking_words = pg_booking_staff_bell_display($notification);
		$display['title']       = h($booking_words['title']);
		$display['short']       = h($booking_words['short']);
		$display['details']     = h($booking_words['details']);
		$display['url']         = $booking_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = $booking_words['glyph'];
		$display['action']      = $action;

	} elseif (in_array($action, array('content_change', 'content_applied', 'content_dismissed', 'content_stale'), true)) {

		// The row keeps the page's name; the words are made here, in the
		// reader's language (includes/fn/content_proposals.php).
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
		$content_words = pg_content_proposals_bell_display($notification);
		$display['title']       = h($content_words['title']);
		$display['short']       = h($content_words['short']);
		$display['brief']       = h($content_words['brief']);
		$display['description'] = h($content_words['description']);
		$display['url']         = $content_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'prototype_comment') {

		// The row keeps the page's name and the comment's id; the guest's name
		// and the design are read through it, the words in the reader's
		// language (includes/fn/prototype_comments.php).
		$proto_words = pg_proto_comment_bell_display($notification);
		$display['title']  = h($proto_words['title']);
		$display['short']  = h($proto_words['short']);
		$display['brief']  = h($proto_words['brief']);
		$display['url']    = $proto_words['url'];
		$display['icon']   = 'assets/images/notification-general.png';
		$display['badge']  = 'assets/images/notification-general-badge.png';
		$display['action'] = $action;

	} elseif ($action == 'prototype_verdict') {

		// The row keeps the page's name and the verdict's id
		// (includes/fn/prototype_verdicts.php).
		$proto_words = pg_proto_verdict_bell_display($notification);
		$display['title']  = h($proto_words['title']);
		$display['short']  = h($proto_words['short']);
		$display['brief']  = h($proto_words['brief']);
		$display['url']    = $proto_words['url'];
		$display['icon']   = 'assets/images/notification-general.png';
		$display['badge']  = 'assets/images/notification-general-badge.png';
		$display['action'] = $action;

	} elseif ($action == 'launch_answer') {

		// title keeps the line's text; the words are the reader's language.
		$launch_words = pg_launch_summary_bell_display($notification);
		$display['title']  = h($launch_words['title']);
		$display['short']  = h($launch_words['short']);
		$display['brief']  = h($launch_words['brief']);
		$display['url']    = $launch_words['url'];
		$display['icon']   = 'assets/images/notification-general.png';
		$display['badge']  = 'assets/images/notification-general-badge.png';
		$display['action'] = $action;

	} elseif ($action == 'goal_reached') {

		// title keeps the goal's name, order_total the figure reached,
		// product_id the target and form_id the span's key
		// (pg_dashboard_v2_goal_bell()).
		$period = pg_notification_goal_period((string) ($notification['form_id'] ?? ''), (int) ($notification['timestamp'] ?? 0), time());
		$brief = lang(array('string' => '{var:1} of {var:2}', 'vars' => array((string) ($notification['order_total'] ?? ''), (string) ($notification['product_id'] ?? ''))));
		$goal_name = (string) ($notification['title'] ?? '');
		$display['title']  = h(lang(array('string' => 'You reached your goal "{var:1}".', 'vars' => array($goal_name))));
		$display['short']  = h(lang(array('string' => 'Goal reached: {var:1}', 'vars' => array($goal_name))));
		$display['brief']  = h($brief . (($period === '') ? '' : ' · ' . $period));
		$display['url']    = 'welcome.php';
		$display['icon']   = 'assets/images/notification-general.png';
		$display['badge']  = 'assets/images/notification-general-badge.png';
		$display['action'] = $action;

	} elseif ($action == 'erp_overdue') {

		// The row carries the counts and the formatted total the way an order
		// row carries its number and total: title is the number of documents
		// announced for the first time, form_id the number announced for the
		// second and last time, order_total the total of both. The sentence
		// around them is built here, and the digest mail opens with the same
		// one.
		$first  = (int) $notification['title'];
		$second = (int) ($notification['form_id'] ?? 0);
		$total  = h($notification['order_total']);

		if (($first > 0) && ($second > 0)) {
			$sentence = lang(array('string' => '{var:1} receivable(s) passed the reminder threshold and {var:2} are still open a month past it, {var:3} in total.', 'vars' => array($first, $second, $total)));
		} elseif ($second > 0) {
			$sentence = lang(array('string' => '{var:1} receivable(s) are still open a month past the reminder threshold, {var:2} in total.', 'vars' => array($second, $total)));
		} else {
			$sentence = lang(array('string' => '{var:1} receivable(s) passed the reminder threshold, {var:2} in total.', 'vars' => array($first, $total)));
		}

		$display['title']       = lang('Overdue receivables');
		$display['description'] = $sentence;
		// The aging report while an open line of an opening balance is late too.
		$display['url']         = function_exists('pg_erp_overdue_list_url') ? pg_erp_overdue_list_url() : 'erp_invoices.php?filter=overdue&direction=sales';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_money') {

		// title is the account, or the key of a sale without one, form_id the
		// receipt, order_total the amount as it was received
		// (includes/erp/alerts.php).
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

		$display['title']       = lang('Money received');
		$display['description'] = lang(array('string' => '{var:1} from {var:2}', 'vars' => array(h($notification['order_total']), h(erp_notice_text($notification['title'])))));
		$display['url']         = 'erp_receipt.php?id=' . (int) ($notification['form_id'] ?? 0);
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_low_stock') {

		// title is the number of products; product_id the first of them. The
		// minimum notice names it when it is the only one. The stock plan's
		// notice carries the first one's days left and order-by day in
		// order_total as "days|Y-m-d" (includes/erp/alerts.php).
		$count = (int) $notification['title'];
		$plan  = (string) ($notification['order_total'] ?? '');
		$plan  = (strpos($plan, '|') !== false) ? explode('|', $plan, 2) : null;
		$name  = '';

		if ((($count === 1) || ($plan !== null)) && ((int) ($notification['product_id'] ?? 0) > 0)) {
			$product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $notification['product_id'] . "' LIMIT 1");
			$name = is_array($product) ? ((trim((string) $product['short_description']) !== '') ? (string) $product['short_description'] : (string) $product['name']) : '';
		}

		$display['title'] = lang('Stock running low');

		if ($plan !== null) {
			$display['description'] = pg_notification_stock_plan_sentence($count, $name, (int) $plan[0], (string) $plan[1]);
			$display['url']         = 'erp_stock_plan.php';
		} else {
			$display['description'] = ($name !== '')
				? lang(array('string' => '{var:1} is at or below its minimum stock.', 'vars' => array(h($name))))
				: lang(array('string' => '{var:1} product(s) dropped to or below their minimum stock.', 'vars' => array($count)));
			$display['url']         = 'erp_stock_minimums.php?show=low';
		}

		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_quote_expiry') {

		// title is the number of open quotes about to run out, form_id the
		// first of them (named when it is the only one) and order_total the
		// days the notice looked ahead, or 'ended' for quotes whose last day
		// had passed when it was written (includes/erp/alerts.php).
		$count    = (int) $notification['title'];
		$quote_id = (int) ($notification['form_id'] ?? 0);
		$ended    = ((string) ($notification['order_total'] ?? '') === 'ended');
		$days     = (int) ($notification['order_total'] ?? 0);
		$number   = '';

		if (($count === 1) && ($quote_id > 0)) {
			$number = (string) db_value("SELECT full_number FROM erp_quotes WHERE id = '" . $quote_id . "' LIMIT 1");
		}

		if ($ended) {
			$display['title']       = lang('Quotes have expired');
			$display['description'] = ($number !== '')
				? lang(array('string' => 'Quote {var:1} has expired.', 'vars' => array(h($number))))
				: lang(array('string' => '{var:1} quote(s) have expired.', 'vars' => array($count)));
		} else {
			$display['title']       = lang('Quotes about to expire');
			$display['description'] = ($number !== '')
				? lang(array('string' => 'Quote {var:1} expires within {var:2} days.', 'vars' => array(h($number), $days)))
				: lang(array('string' => '{var:1} quote(s) expire within {var:2} days.', 'vars' => array($count, $days)));
		}

		$display['url']         = ($number !== '') ? 'edit_erp_quote.php?id=' . $quote_id : 'erp_quotes.php?state=' . ($ended ? 'expired' : 'open');
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_auto_invoice') {

		// title is the reason the order screen gives, as a key where it has
		// one, order_id the order and order_total its number
		// (includes/erp/alerts.php). The link opens the order's documents
		// card, where the invoice is issued by hand.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

		$display['title']       = lang('An order was not invoiced automatically');
		$display['short']       = lang(array('string' => 'Order #{var:1} not invoiced', 'vars' => array(h($notification['order_total'] ?? ''))));
		$display['description'] = lang(array('string' => 'Order #{var:1}: {var:2}', 'vars' => array(h($notification['order_total'] ?? ''), h(erp_notice_text($notification['title'] ?? '')))));
		$display['url']         = 'view_order.php?id=' . (int) ($notification['order_id'] ?? 0) . '#erp_order_documents';
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_profit_loss') {

		// title is the number of products and channels newly sold at a loss
		// over the last 30 days, product_id the biggest loss (named when it is
		// the only one) and order_total its channel, a marketplace account's
		// name or a key (includes/erp/alerts.php). The link opens Profitability on the 30
		// days the notice looked at.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

		$count = (int) $notification['title'];
		$name  = '';

		if (($count === 1) && ((int) ($notification['product_id'] ?? 0) > 0)) {
			$product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $notification['product_id'] . "' LIMIT 1");
			$name = is_array($product) ? ((trim((string) $product['short_description']) !== '') ? (string) $product['short_description'] : (string) $product['name']) : '';
		}

		$day = (int) ($notification['timestamp'] ?? 0);
		$day = ($day > 0) ? $day : time();

		$display['title']       = lang('Sold at a loss');
		$display['description'] = ($name !== '')
			? lang(array('string' => '{var:1} sold at a loss on {var:2} over the last 30 days.', 'vars' => array(h($name), h(erp_notice_text($notification['order_total'] ?? '')))))
			: lang(array('string' => '{var:1} product(s) sold at a loss on a channel over the last 30 days.', 'vars' => array($count)));
		$display['url']         = 'erp_profitability.php?' . http_build_query(array('range' => 'dates', 'from' => date('Y-m-d', strtotime('-29 days', $day)), 'to' => date('Y-m-d', $day)));
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'erp_invoice_repeat') {

		// title is what happened, form_id the repeat and order_total the date
		// it happened at (erp_alert_invoice_repeat(), includes/erp/alerts.php).
		// The link opens the repeat's card on the invoice it copies, where the
		// reason stands and it is started again.
		$repeat = db_item("SELECT r.source_invoice_id, a.title AS account_title
			FROM erp_invoice_recurrences r
			LEFT JOIN erp_accounts a ON a.id = r.account_id
			WHERE r.id = '" . (int) ($notification['form_id'] ?? 0) . "' LIMIT 1");
		$repeat = is_array($repeat) ? $repeat : array('source_invoice_id' => 0, 'account_title' => '');
		$vars = array(h((string) $repeat['account_title']), h(prepare_form_data_for_output((string) ($notification['order_total'] ?? ''), 'date', false)));

		switch ((string) $notification['title']) {
			case 'ended':
				$display['title']       = lang('A repeating invoice has ended');
				$display['description'] = lang(array('string' => '{var:1}: the last date of the repeat was {var:2}. Start it again if the agreement goes on.', 'vars' => $vars));
				break;

			case 'skipped':
				$display['title']       = lang('A repeating invoice was left out');
				$display['description'] = lang(array('string' => '{var:1}: the invoice of {var:2} was not written, as the books are locked for that day. The repeat goes on without it.', 'vars' => $vars));
				break;

			case 'stopped':
				$display['title']       = lang('A repeating invoice has stopped');
				$display['description'] = lang(array('string' => '{var:1}: the invoice it repeats was cancelled, so the one of {var:2} was not written.', 'vars' => $vars));
				break;

			default:
				$display['title']       = lang('A repeating invoice was not written');
				$display['description'] = lang(array('string' => '{var:1}: the invoice of {var:2} could not be written and is tried again every day. The reason is on the repeat.', 'vars' => $vars));
		}

		$display['url']         = ((int) $repeat['source_invoice_id'] > 0) ? 'edit_erp_invoice.php?id=' . (int) $repeat['source_invoice_id'] . '#erp-recurring' : 'erp_invoice_recurrences.php';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = 'bi-arrow-repeat';
		$display['action']      = $action;

	} elseif ($action == 'erp_expense_repeat') {

		// title is what happened, form_id the repeat and order_total the date
		// (erp_alert_expense_repeat(), includes/erp/alerts.php). The link
		// opens the repeat's card on the expense it started from. An expense
		// may have no supplier and no description: it is then called by its
		// category, as on the Expenses screen.
		$repeat = db_item("SELECT r.source_expense_id, r.supplier, r.description, c.name AS category_name
			FROM erp_expense_recurrences r
			LEFT JOIN erp_expense_categories c ON c.id = r.category_id
			WHERE r.id = '" . (int) ($notification['form_id'] ?? 0) . "' LIMIT 1");
		$repeat = is_array($repeat) ? $repeat : array();
		$name   = lang('Expense');

		foreach (array('supplier', 'description', 'category_name') as $column) {
			if (trim((string) ($repeat[$column] ?? '')) !== '') {
				$name = trim((string) $repeat[$column]);
				break;
			}
		}

		$vars = array(h($name), h(prepare_form_data_for_output((string) ($notification['order_total'] ?? ''), 'date', false)));

		switch ((string) $notification['title']) {
			case 'ended':
				$display['title']       = lang('A repeating expense has ended');
				$display['description'] = lang(array('string' => '{var:1}: the last date of the repeat was {var:2}. Start it again if the expense goes on.', 'vars' => $vars));
				break;

			case 'skipped':
				$display['title']       = lang('A repeating expense was left out');
				$display['description'] = lang(array('string' => '{var:1}: the expense of {var:2} was not written, as the books are locked for that day. The repeat goes on without it.', 'vars' => $vars));
				break;

			default:
				$display['title']       = lang('A repeating expense was not written');
				$display['description'] = lang(array('string' => '{var:1}: the expense of {var:2} could not be written and is tried again every day. The reason is on the repeat.', 'vars' => $vars));
		}

		$display['url']         = ((int) ($repeat['source_expense_id'] ?? 0) > 0) ? 'edit_erp_expense.php?id=' . (int) $repeat['source_expense_id'] . '#erp-recurring' : 'erp_expenses.php';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = 'bi-arrow-repeat';
		$display['action']      = $action;

	} elseif (($action == 'erp_quote_signed') || ($action == 'erp_quote_declined') || ($action == 'erp_quote_change')) {

		// title is the account, form_id the quote and order_total its total
		// (erp_alert_quote_answered(), includes/erp/alerts.php).
		$quote_id = (int) ($notification['form_id'] ?? 0);
		$number   = (string) db_value("SELECT full_number FROM erp_quotes WHERE id = '" . $quote_id . "' LIMIT 1");
		$vars     = array(h($notification['title']), h($number), h($notification['order_total'] ?? ''));

		if ($action == 'erp_quote_declined') {
			$display['title']       = lang('A sales quote was declined');
			$display['description'] = lang(array('string' => '{var:1} declined quote {var:2} ({var:3}) through its link.', 'vars' => $vars));
		} elseif ($action == 'erp_quote_change') {
			$display['title']       = lang('A change of a sales quote is asked for');
			$display['description'] = lang(array('string' => '{var:1} asks for a change of quote {var:2} ({var:3}) through its link.', 'vars' => $vars));
		} else {
			$display['title']       = lang('A sales quote was signed');
			$display['description'] = lang(array('string' => '{var:1} signed and accepted quote {var:2} ({var:3}) through its link.', 'vars' => $vars));
		}

		$display['url']         = 'edit_erp_quote.php?id=' . $quote_id;
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['glyph']       = ($action == 'erp_quote_signed') ? 'bi-pen' : (($action == 'erp_quote_declined') ? 'bi-x-circle' : 'bi-chat-left-text');
		$display['action']      = $action;

	} elseif (($action == 'mail_failed') && ((string) ($notification['order_total'] ?? '') === 'erp_invoice')) {

		// An invoice's automatic e-mail: form_id the invoice, or title how
		// many (erp_alert_invoice_mail_failed()).
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
		$invoice_words = erp_notice_invoice_mail($notification);
		$display['title']       = $invoice_words['title'];
		$display['description'] = $invoice_words['description'];
		$display['url']         = $invoice_words['url'];
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'mail_failed') {

		// One message: form_id the mail_outbox row, order_total the
		// recipient, title the reason. Several given up in one run: title is
		// their count and form_id empty (pg_mail_given_up_notices()). The
		// subject is read from the row while the queue still keeps it. The
		// link opens Communication › Sends on that message, or on the failed
		// ones of the longest period, as its default shows the last 7 days.
		$outbox_id = (int) ($notification['form_id'] ?? 0);

		if ($outbox_id > 0) {
			$subject = (function_exists('pg_mail_queue_ready') && pg_mail_queue_ready())
				? (string) db_value("SELECT subject FROM mail_outbox WHERE id = '" . $outbox_id . "' LIMIT 1")
				: '';

			$display['title']       = lang('An e-mail could not be sent');
			$display['description'] = ($subject !== '')
				? lang(array('string' => 'To {var:1}: {var:2}', 'vars' => array(h($notification['order_total'] ?? ''), h($subject))))
				: lang(array('string' => 'To {var:1}', 'vars' => array(h($notification['order_total'] ?? ''))));
			$display['details']     = h($notification['title'] ?? '');
			$display['url']         = 'messages_sends.php?message=' . $outbox_id;
		} else {
			$display['url']         = 'messages_sends.php?channel=email&state=failed&period=90';
			$display['title']       = lang('E-mails could not be sent');
			$display['description'] = lang(array('string' => '{var:1} e-mail(s) did not leave. Retry in Communication › Sends sends them again.', 'vars' => array((int) ($notification['title'] ?? 0))));
		}

		$display['icon']   = 'assets/images/notification-general.png';
		$display['badge']  = 'assets/images/notification-general-badge.png';
		$display['action'] = $action;

	} elseif ($action == 'whatsapp_message') {

		// title is the message's text, order_total who sent it and form_id
		// the whatsapp_inbox row (pg_whatsapp_inbox_notice()). The link opens
		// the contact the number belongs to while the row is kept.
		if (!function_exists('pg_whatsapp_inbox_row')) {
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');
		}

		$received   = pg_whatsapp_inbox_row((int) ($notification['form_id'] ?? 0));
		$contact_id = is_array($received) ? (int) $received['contact_id'] : 0;

		$display['title']       = lang(array('string' => 'WhatsApp message from {var:1}', 'vars' => array(h($notification['order_total'] ?? ''))));
		$display['short']       = lang('New WhatsApp message');
		$display['description'] = h($notification['title'] ?? '');
		$display['url']         = ($contact_id > 0) ? 'edit_contact.php?id=' . $contact_id : 'view_contacts.php';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'profile_flows') {

		// title holds how many flows were made, 0 when no profile could be
		// turned into one. The report is on the Automatic sends tab always;
		// the E-mail Campaign Profiles screen leaves once no profile is left
		// there. A phone cuts the sentence, so the drawer shows short words.
		$flows_made = (int) ($notification['title'] ?? 0);

		if ($flows_made <= 0) {
			$display['title']       = h(lang('No e-mail campaign profile was turned into a flow'));
			$display['short']       = h(lang('No profile became a flow'));
			$display['description'] = h(lang('The report on the Automatic sends tab says why.'));
		} elseif ($flows_made === 1) {
			$display['title']       = h(lang('An e-mail campaign profile was turned into a flow'));
			$display['short']       = h(lang('A profile became a flow'));
			$display['description'] = h(lang('1 flow was made. The report is on the Automatic sends tab.'));
		} else {
			$display['title']       = h(lang('E-mail campaign profiles were turned into flows'));
			$display['short']       = h(lang('Profiles became flows'));
			$display['description'] = h(lang(array('string' => 'Flows made: {var:1}. The report is on the Automatic sends tab.', 'vars' => $flows_made)));
		}

		$display['url']         = 'messages_automatic.php#profile-flows';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'webhook_scope') {

		// title is the scope, order_id the application, form_id the
		// subscription (api_webhook_scope_skip_note()).
		$app_name = (string) db_value("SELECT name FROM api_apps WHERE id = '" . (int) ($notification['order_id'] ?? 0) . "' LIMIT 1");

		$display['title']       = lang('Events are not delivered to an application');
		$display['short']       = lang('Events not delivered');
		$display['description'] = h(lang(array('string' => '{var:1} lacks {var:2}, so its subscription is not sent the events that need it. Give it the permission on Application Access › Permissions.', 'vars' => array(($app_name !== '') ? $app_name : '#' . (int) ($notification['order_id'] ?? 0), (string) ($notification['title'] ?? '')))));
		$display['url']         = 'api_settings.php';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'webhook_owner') {

		// The same columns; the scope is one the application's owner may not
		// hand on (api_webhook_scope_skip_note()).
		$app = db_item("SELECT api_apps.name, user.user_username
			FROM api_apps LEFT JOIN user ON user.user_id = api_apps.owner_user_id
			WHERE api_apps.id = '" . (int) ($notification['order_id'] ?? 0) . "' LIMIT 1");

		$display['title']       = lang('Events are not delivered to an application');
		$display['short']       = lang('Events not delivered');
		$display['description'] = h(lang(array('string' => 'Events are not sent to {var:1}: the account that owns it ({var:3}) has no right to {var:2}. Give the account its role back, or create the application again from an account that has the right.', 'vars' => array((string) ($app['name'] ?? '#' . (int) ($notification['order_id'] ?? 0)), (string) ($notification['title'] ?? ''), (string) ($app['user_username'] ?? '')))));
		$display['url']         = 'api_settings.php';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'privacy_request') {

		// title holds the request's id, order_total the days really
		// left when it was written (0 once the time has passed),
		// or 'marketplace' for an erasure eBay asked for when one of the
		// shop's buyers closed their eBay account (includes/fn/ebay.php),
		// 'marketplace_none_named' for one whose request names no order,
		// or 'marketplace_no_address' for one no request could be made of (title
		// holds the member's eBay username then),
		// or 'api' for one an application opened (POST /privacy/requests).
		if (in_array((string) ($notification['order_total'] ?? ''), array('marketplace', 'marketplace_none_named'), true)) {
			$display['title']       = h(lang('An eBay buyer closed their eBay account'));
			$display['short']       = lang('eBay account deletion');
			$display['description'] = ($notification['order_total'] === 'marketplace')
				? h(lang('eBay asks for their data to be erased. The request names their orders: answer it from Contacts › Privacy centre › Data requests.'))
				: h(lang('eBay asks for their data to be erased. No order here is counted as theirs: answer the request from Contacts › Privacy centre › Data requests.'));
		} elseif ((string) ($notification['order_total'] ?? '') === 'marketplace_no_address') {
			$display['title']       = h(lang('An eBay buyer closed their eBay account'));
			$display['short']       = lang('eBay account deletion');
			$display['description'] = h(lang(array('string' => 'eBay asks for the data of its member {var:1} to be erased. No request could be opened, because there is no e-mail address it can be answered at: look for their orders and erase what is no longer needed.', 'vars' => array((string) ($notification['title'] ?? '')))));
		} elseif ((string) ($notification['order_total'] ?? '') === 'api') {
			$display['title']       = h(lang('An application sent an erasure request'));
			$display['short']       = lang('Erasure request');
			$display['brief']       = $display['title'];
			$display['description'] = h(lang('Answer it from Contacts › Privacy centre › Data requests.'));
		} else {
			$days_left = (int) ($notification['order_total'] ?? 0);

			if ($days_left <= 0) {
				$display['title'] = h(lang('The time to answer a privacy request has passed: answer it now.'));
			} elseif ($days_left === 1) {
				$display['title'] = h(lang('A privacy request must be answered within a day.'));
			} else {
				$display['title'] = h(lang(array('string' => 'A privacy request ends within {var:1} days', 'vars' => array($days_left))));
			}

			// The drawer shows the short title and, under it, the sentence
			// with the days; the device banner shows the sentence alone.
			$display['short']       = ($days_left <= 0) ? lang('Privacy request overdue') : lang('Privacy request ending');
			$display['brief']       = $display['title'];
			$display['description'] = h(lang('Answer it from Contacts › Privacy centre › Data requests.'));
		}

		$display['url']         = 'privacy_centre.php?view=requests' . (((string) ($notification['order_total'] ?? '') === 'marketplace_no_address') ? '' : '&request=' . (int) ($notification['title'] ?? 0));
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'ops') {

		// order_total is the alert's code, title its detail - or the code
		// again when it had none (pg_ops_alert()). The sentence comes from
		// the catalogue, so the bell, the banner and the e-mail say the same.
		$code  = (string) ($notification['order_total'] ?? '');
		$codes = function_exists('pg_ops_alert_codes') ? pg_ops_alert_codes() : array();

		if (isset($codes[$code])) {
			$display['title'] = h($codes[$code]['label']);
			// A sales watch row about a product opens that product while it
			// is there.
			$product_id = (int) ($notification['product_id'] ?? 0);
			$product_exists = ($product_id > 0) && (($codes[$code]['group'] ?? '') === 'sales')
				&& ((int) db_value("SELECT COUNT(*) FROM products WHERE id = '" . $product_id . "'") > 0);
			$display['url']   = pg_ops_alert_bell_url($code, $reader_role, $product_id, $product_exists);
		} else {
			$display['title'] = h(lang('Operations alert'));
			$display['url']   = 'welcome.php';
		}

		$display['description'] = (isset($notification['title']) && ((string) $notification['title'] !== $code)) ? h($notification['title']) : '';
		$display['icon']        = 'assets/images/notification-general.png';
		$display['badge']       = 'assets/images/notification-general-badge.png';
		$display['action']      = $action;

	} elseif ($action == 'transfer_cancel_wait') {

		// title is the number of orders, order_total the end of the wait and
		// form_id the date of the oldest order (pg_transfer_cancel_notice()).
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

		$display['title']       = lang('Bank transfer orders past their time');
		$display['description'] = h(pg_transfer_cancel_wait_text((int) $notification['title'], (int) ($notification['order_total'] ?? 0)));
		$display['url']         = pg_transfer_cancel_orders_url((int) ($notification['form_id'] ?? 0), time());
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['glyph']       = 'bi-bank';
		$display['action']      = $action;

	} elseif ($action == 'transfer_cancel_old') {

		// title is the number of orders, form_id and order_total the order
		// date of the oldest and the newest (pg_transfer_cancel_old_notice()).
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

		$display['title']       = lang('Old orders cancelled automatically');
		$display['description'] = h(pg_transfer_cancel_old_text((int) $notification['title'], (int) ($notification['form_id'] ?? 0), (int) ($notification['order_total'] ?? 0)));
		$display['url']         = pg_transfer_cancel_old_url((int) ($notification['form_id'] ?? 0), (int) ($notification['order_total'] ?? 0));
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['glyph']       = 'bi-bank';
		$display['action']      = $action;

	} elseif ($action == 'order_card_data') {

		// The figures are those of the last count, not of the day it was told.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');
		$card_data_left = pg_order_card_data_left();

		$display['title']       = lang('Card Data');
		$display['description'] = h(pg_order_card_data_text($card_data_left['count']));
		$display['url']         = pg_order_card_data_orders_url($card_data_left['oldest'], time());
		$display['icon']        = 'assets/images/notification-order.png';
		$display['badge']       = 'assets/images/notification-order-badge.png';
		$display['glyph']       = 'bi-credit-card-2-front';
		$display['action']      = $action;
	}

	return $display;
}

// The one-line body a device notification carries. The dropdown can show markup
// but a system banner cannot, so the richer of the two fields is flattened.
function pg_notification_body($display)
{
	$body = ($display['description'] != '') ? $display['description'] : $display['details'];
	$body = str_ireplace(array('<br>', '<br/>', '<br />'), ' ', $body);

	return trim(html_entity_decode(strip_tags($body), ENT_QUOTES, 'UTF-8'));
}

function pg_notification_is_read($notification, $user_id)
{
	// Previous schema: the shared flag is all there is.
	if (!pg_notification_reads_available()) {
		return (isset($notification['readed']) && ((int) $notification['readed'] === 1));
	}

	$read = pg_notification_read_ids($user_id);

	return isset($read[(int) $notification['id']]);
}

// Marks notifications read for one person. Takes a list rather than one id
// at a time: "Mark all as read" and a fold's head with its runs are one
// write each.
//
// INSERT IGNORE against the composite primary key is what makes reading a
// row that is already read a no-op instead of a duplicate key error.
function pg_notification_mark_read($notification_ids, $user_id)
{
	$user_id = (int) $user_id;

	if (!is_array($notification_ids)) {
		$notification_ids = array($notification_ids);
	}

	$values = array();

	foreach ($notification_ids as $notification_id) {
		$notification_id = (int) $notification_id;

		if ($notification_id > 0) {
			$values[$notification_id] = "('" . $notification_id . "', '" . $user_id . "', '" . time() . "')";
		}
	}

	if (!$values) {
		return;
	}

	if (!pg_notification_reads_available()) {
		// Previous schema: the flag is shared, which is the behaviour this
		// version replaces, but it is the only one the old table can express.
		db("UPDATE notifications SET readed = '1'
			WHERE id IN (" . implode(',', array_keys($values)) . ")");
		return;
	}

	db("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp)
		VALUES " . implode(',', $values));

	// A workspace row read in the bell is read in the workspace's inbox too;
	// with the Workspace off the ladder lets through only a flow's and mail's
	// lines, which are still written.
	if (((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) || pg_notification_off_lines_on())
		&& pg_notification_targets_available()) {

		$references = db_values("SELECT reference_id FROM notifications
			WHERE action = 'workspace' AND target_user_id = '" . $user_id . "'
			AND id IN (" . implode(',', array_keys($values)) . ")");

		if (!empty($references)) {
			db("UPDATE ws_inbox SET read_at = '" . time() . "'
				WHERE read_at = 0 AND user_id = '" . $user_id . "'
				AND id IN (" . implode(',', array_map('intval', $references)) . ")");
		}
	}
}

// After "Mark all as read": the person's Workspace lines still unread are the
// ones the bell does not show, about what went out of their reach. Nothing on
// any screen leads to one, yet the Workspace list and the menu count it, so
// it goes with the rest, as the Workspace inbox reads a line it hides
// (ws_inbox_visible_rows()). $user is validate_user()'s row.
function pg_notification_mark_rest_read($user)
{
	if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !pg_notification_targets_available()) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

	if (!ws_ready()) {
		return;
	}

	$rows = (array) db_items("SELECT * FROM ws_inbox WHERE user_id = '" . (int) $user['id'] . "' AND read_at = 0");

	if (empty($rows)) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	ws_inbox_visible_rows(ws_viewer($user), $rows);
}

// The runs a fold's head sends with it (the rows the bell drew under it):
// whole positive ids, each once, never the head itself, at most 500 so one
// request cannot ask about the whole table. Anything but a list is nothing.
function pg_notification_run_ids($runs, $head_id)
{
	$head_id = (int) $head_id;
	$ids = array();

	if (!is_array($runs)) {
		return $ids;
	}

	foreach ($runs as $run) {
		if (!is_int($run) && !(is_string($run) && ctype_digit($run))) {
			continue;
		}

		$run = (int) $run;

		if (($run > 0) && ($run !== $head_id) && !in_array($run, $ids, true)) {
			$ids[] = $run;

			if (count($ids) >= 500) {
				break;
			}
		}
	}

	return $ids;
}

// The ids of the rows the caller may see, in their order: the only rows a
// read request may touch. $sees answers for one row (the panel passes
// pg_notification_visible_to() for the signed-in person).
function pg_notification_readable_ids($rows, $sees)
{
	$ids = array();

	foreach ($rows as $row) {
		if (!is_array($row) || ((int) ($row['id'] ?? 0) < 1)) {
			continue;
		}

		if ($sees($row)) {
			$ids[] = (int) $row['id'];
		}
	}

	return $ids;
}

// Back to unread, for this person only. No row means unread, so there is
// nothing to write - the row is simply taken away.
function pg_notification_mark_unread($notification_id, $user_id)
{
	$notification_id = (int) $notification_id;
	$user_id = (int) $user_id;

	if ($notification_id < 1) {
		return;
	}

	if (!pg_notification_reads_available()) {
		db("UPDATE notifications SET readed = '0' WHERE id = '" . $notification_id . "'");
		return;
	}

	db("DELETE FROM notification_reads
		WHERE notification_id = '" . $notification_id . "'
		AND user_id = '" . $user_id . "'");

	// A workspace row's line is unread again in the Workspace too, as
	// pg_notification_mark_read() reads it there. Left read, the line counted
	// on no row of the Workspace list, and the next line read anywhere in the
	// Workspace read the bell's row again (ws_bell_sync_read()).
	if (((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) || pg_notification_off_lines_on())
		&& pg_notification_targets_available()) {

		$inbox_id = (int) db_value("SELECT reference_id FROM notifications
			WHERE id = '" . $notification_id . "' AND action = 'workspace' AND target_user_id = '" . $user_id . "'");

		if ($inbox_id > 0) {
			db("UPDATE ws_inbox SET read_at = 0 WHERE id = '" . $inbox_id . "' AND user_id = '" . $user_id . "'");
		}
	}
}

// Deleting a notification takes its read rows with it. There is no foreign key
// on the table - the software still runs on installations where notifications
// is MyISAM - so the cleanup is explicit and belongs everywhere a notification
// is removed. One id or a list: Delete All Notifications passes every row at
// once, so thousands of rows cost a few queries, not three each.
//
// A workspace row deleted unread would leave its Workspace inbox line unread
// for good: the line is the store of the API, sync and push, it stays, and
// the Workspace counts (ws_inbox_unread_count()) would go on counting it with
// no bell row left to read it by. So the line is marked read for the person
// the row was addressed to, behind the ladder pg_notification_mark_read()
// uses.
function pg_notification_delete($notification_ids)
{
	if (!is_array($notification_ids)) {
		$notification_ids = array($notification_ids);
	}

	$ids = array();

	foreach ($notification_ids as $notification_id) {
		$notification_id = (int) $notification_id;

		if ($notification_id > 0) {
			$ids[$notification_id] = $notification_id;
		}
	}

	if (!$ids) {
		return;
	}

	$sync = ((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) || pg_notification_off_lines_on())
		&& pg_notification_targets_available();

	foreach (array_chunk(array_values($ids), 500) as $chunk) {
		$in = implode(',', $chunk);

		if ($sync) {
			$lines = pg_notification_inbox_lines(db_items("SELECT action, target_user_id, reference_id FROM notifications
				WHERE action = 'workspace' AND id IN (" . $in . ")"));

			foreach ($lines as $user_id => $inbox_ids) {
				db("UPDATE ws_inbox SET read_at = '" . time() . "'
					WHERE read_at = 0 AND user_id = '" . (int) $user_id . "'
					AND id IN (" . implode(',', $inbox_ids) . ")");
			}
		}

		db("DELETE FROM notifications WHERE id IN (" . $in . ")");

		if (pg_notification_reads_available()) {
			db("DELETE FROM notification_reads WHERE notification_id IN (" . $in . ")");
		}
	}
}

// The Workspace inbox lines a set of bell rows to delete stands for, by the
// person each row is addressed to: only workspace rows with a person and a
// line, each line once. [user id => [inbox id, ...]]
function pg_notification_inbox_lines($rows)
{
	$lines = array();

	foreach ((is_array($rows) ? $rows : array()) as $row) {
		if (!is_array($row) || ((string) ($row['action'] ?? '') !== 'workspace')) {
			continue;
		}

		$user_id = (int) ($row['target_user_id'] ?? 0);
		$inbox_id = (int) ($row['reference_id'] ?? 0);

		if (($user_id > 0) && ($inbox_id > 0)) {
			$lines[$user_id][$inbox_id] = $inbox_id;
		}
	}

	foreach ($lines as $user_id => $inbox_ids) {
		$lines[$user_id] = array_values($inbox_ids);
	}

	return $lines;
}

// The person's Workspace count after a bell change, for the bell's answer, so
// the menu's Workspace row and the Workspace list's rows follow without a
// reload: the notifications the list places (ws_notice_count()). Null where
// the Workspace keeps no count.
function pg_notification_notice_count($user_id)
{
	if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
		return null;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');

	return ws_ready() ? ws_notice_count((int) $user_id) : null;
}

// The menu's Workspace row as a whole after a bell change, for a page whose
// Workspace list is not loaded: the notifications the list places, the
// direct messages and the chat's conversations (ws_notice_menu_count()).
// Null where the Workspace keeps no count.
function pg_notification_menu_count($user_id)
{
	$notices = pg_notification_notice_count($user_id);

	return ($notices === null) ? null : $notices + ws_notice_row_rest((int) $user_id);
}

// A new account starts with the history already read. Without this the first
// sign-in of a person hired today opens onto every notification the site has
// kept, none of which is theirs to act on.
function pg_notification_seed_user($user_id)
{
	$user_id = (int) $user_id;

	if (($user_id < 1) || (!pg_notification_reads_available())) {
		return;
	}

	db("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp)
		SELECT id, '" . $user_id . "', '" . time() . "' FROM notifications");
}

// The bell's list folds the lines that share a fold key (the runs of one flow
// that ended the same way, ws_bell_fold_key()) under the newest of them: that
// line carries how many there are (fold_count) and the older ones follow it
// right after, each with the id of the line it folds under (fold_head), drawn
// once that line is opened, and under that line's day heading (day). Everything
// else keeps its place, newest first.
function pg_notification_fold($items)
{
	$heads = array();
	$members = array();

	foreach (array_values($items) as $index => $item) {
		$key = (string) ($item['fold'] ?? '');

		$item['fold_count'] = 1;
		$item['fold_head'] = 0;
		$items[$index] = $item;

		if ($key === '') {
			continue;
		}

		if (!isset($heads[$key])) {
			$heads[$key] = $index;
			$members[$index] = array();
			continue;
		}

		$items[$heads[$key]]['fold_count']++;
		$items[$index]['fold_head'] = (int) $items[$heads[$key]]['id'];

		if (isset($items[$heads[$key]]['day'])) {
			$items[$index]['day'] = $items[$heads[$key]]['day'];
		}
		$members[$heads[$key]][] = $index;
	}

	$folded = array();

	foreach ($items as $index => $item) {
		if ($item['fold_head'] > 0) {
			continue;
		}

		$folded[] = $item;

		foreach ($members[$index] ?? array() as $member) {
			$folded[] = $items[$member];
		}
	}

	return $folded;
}

// The module a bell row belongs to, from its action: the tag at the row's left
// and, with the dashboard's Next up rows, its colour. Shop: what the shop's
// customers did, a customer's WhatsApp message included; Accounting: the ERP's notices; Content: forms and comments;
// Team: what the Workspace told the person; System: updates, mail, operations,
// a custom row and anything else.
function pg_notification_module($action)
{
	$action = (string) $action;

	if (in_array($action, array('new_order', 'order_return', 'out_stock', 'oversold', 'order_withdrawal', 'access_waits', 'gift_cards_wait', 'customer_quantity', 'order_proof', 'subscription_no_card', 'booking_refused', 'booking_customer', 'whatsapp_message'), true)) {
		return 'shop';
	}

	// A release bundle that did not go out at its time.
	if ($action === 'bundle_held') {
		return 'content';
	}

	if (strpos($action, 'erp_') === 0) {
		return 'erp';
	}

	if (in_array($action, array('form_submited', 'new_comment', 'content_change', 'content_applied', 'content_dismissed', 'content_stale', 'prototype_comment', 'prototype_verdict', 'event_waits'), true)) {
		return 'content';
	}

	if ($action === 'workspace') {
		return 'team';
	}

	// Unpaid bank transfer orders held back from being cancelled, old ones
	// that were; orders that need only their card's last four digits.
	if (($action === 'transfer_cancel_wait') || ($action === 'transfer_cancel_old') || ($action === 'order_card_data')) {
		return 'shop';
	}

	return 'system';
}

// Whether a bell row asks something of its reader, for the bell's "Asked of
// me" chip: a Workspace row that mentions them, asks them a question, asks
// them to approve or to decide on what an assistant proposes. Pure.
function pg_notification_asks($action, $kind = '')
{
	if ((string) $action !== 'workspace') {
		return false;
	}

	return in_array((string) $kind, array('mention', 'question_asked', 'approval_requested', 'assist_decide'), true);
}

// The day heading a bell row stands under: today, yesterday or earlier, read
// in the site's time zone (the default one when none is given). A time after
// now counts as today. Pure: now is passed in.
function pg_notification_day($timestamp, $now, $timezone = '')
{
	$timezone = (string) $timezone;

	try {
		$zone = new DateTimeZone(($timezone !== '') ? $timezone : date_default_timezone_get());
	} catch (Exception $error) {
		$zone = new DateTimeZone('UTC');
	}

	$day = function ($time) use ($zone) {
		$date = new DateTime('@' . (int) $time);
		$date->setTimezone($zone);

		return $date;
	};

	$that = $day($timestamp)->format('Y-m-d');
	$today = $day($now);

	if ($that >= $today->format('Y-m-d')) {
		return 'today';
	}

	// Noon keeps the step back on the day before when the clock moves.
	$today->setTime(12, 0);
	$today->modify('-1 day');

	return ($that === $today->format('Y-m-d')) ? 'yesterday' : 'earlier';
}

// A Workspace row's short title as markup: the person's or application's
// name in the title's weight, the rest of the sentence in the recipe's
// quieter .pg-list-row-title-verb. The name is found in the translated
// sentence, so the language's word order stays; every part is escaped. A
// sentence without the name, or a name alone, is only escaped. Pure.
function pg_notification_title_name($title, $name)
{
	$title = (string) $title;
	$name = trim((string) $name);
	$at = ($name === '') ? false : strpos($title, $name);

	if (($at === false) || ($title === $name)) {
		return h($title);
	}

	$verb = function ($part) {
		$part = trim($part);

		return ($part === '') ? '' : '<span class="pg-list-row-title-verb">' . h($part) . '</span>';
	};
	$before = $verb(substr($title, 0, $at));
	$after = $verb(substr($title, $at + strlen($name)));

	return trim($before . ' ' . h($name) . ' ' . $after);
}

// One state of the bell's list, printed hidden beside it and shown by the
// script: no row at all (empty), Unread chosen with none unread (all-read),
// filters or a search that leave nothing (no-match), a load refused or
// failed (failed, its reason filled by the script). Drawn as the Design
// examples' empty screen: the tile in its tone, the title, the sentence,
// one quiet button. '' for a key it does not know. Pure.
function pg_bell_state_note($key, $tone, $icon, $title, $text, $button)
{
	$icons = array('all-read' => '', 'no-match' => 'bi-x-lg', 'failed' => 'bi-arrow-clockwise', 'empty' => '');

	if (!array_key_exists((string) $key, $icons)) {
		return '';
	}

	$key = (string) $key;
	$role = ($key === 'failed') ? ' role="alert"' : ' role="status"';
	$act = '';

	if ((string) $button !== '') {
		$act = '<button type="button" class="pg-button pg-button-quiet pg-button-sm pg-bell-note-act no-popover" data-pg-bell-note-act="' . $key . '">'
			. (($icons[$key] !== '') ? '<span class="bi ' . $icons[$key] . '" aria-hidden="true"></span>' : '')
			. h($button) . '</button>';
	}

	return '<div class="ws-empty-screen pg-bell-note pg-bell-' . $key . '" data-pg-bell-note="' . $key . '"' . $role . ' hidden>'
		. '<span class="pg-icon-tile ws-empty-screen-tile pg-tone-' . h($tone) . '" aria-hidden="true"><span class="bi ' . h($icon) . '"></span></span>'
		. (((string) $title !== '') ? '<div class="pg-title-section ws-empty-screen-title">' . h($title) . '</div>' : '')
		. '<p class="pg-text-2 ws-empty-screen-text pg-bell-note-text">' . h($text) . '</p>'
		. $act . '</div>';
}

// A bell row's short time, the one its head shows: "5 min" and "3 h" today
// (whole minutes and hours, at least one minute, a time after now too),
// "Yesterday", then the day and month ("9 Nov", "Nov 9" where the site writes
// the month first), with the year only when it is not this year. Read in the
// zone given (the reader's, '' for the site's) like pg_notification_day(), so
// the time and the heading above it never disagree. The full date and time stays in the title
// attribute. Pure: now is passed in.
function pg_notification_short_time($timestamp, $now, $timezone = '', $date_format = 'day_month')
{
	$timestamp = (int) $timestamp;
	$now = (int) $now;
	$day = pg_notification_day($timestamp, $now, $timezone);

	if ($day === 'today') {
		$seconds = max(0, $now - $timestamp);

		if ($seconds < 3600) {
			return lang(array('string' => '{var:1} min', 'vars' => array(max(1, (int) floor($seconds / 60)))));
		}

		return lang(array('string' => '{var:1} h', 'vars' => array((int) floor($seconds / 3600))));
	}

	if ($day === 'yesterday') {
		return lang('Yesterday');
	}

	$timezone = (string) $timezone;

	try {
		$zone = new DateTimeZone(($timezone !== '') ? $timezone : date_default_timezone_get());
	} catch (Exception $error) {
		$zone = new DateTimeZone('UTC');
	}

	$date = new DateTime('@' . $timestamp);
	$date->setTimezone($zone);
	$today = new DateTime('@' . $now);
	$today->setTimezone($zone);

	$month = lang($date->format('M'));
	$text = ($date_format === 'month_day') ? ($month . ' ' . $date->format('j')) : ($date->format('j') . ' ' . $month);

	if ($date->format('Y') !== $today->format('Y')) {
		$text .= ' ' . $date->format('Y');
	}

	return $text;
}

// The one button at a bell row's right, named by the job it opens: reply to a
// message or a comment, approve what waits on the reader, join a meeting about
// to start (only when it has a call), show everything else. A custom row has
// no page to open and no button (''). kind is the Workspace row's own
// (ws_bell_describe()), join the meeting's call.
function pg_notification_button($action, $kind = '', $join = '')
{
	$action = (string) $action;
	$kind = (string) $kind;

	if (($action === 'custom') || ($action === '')) {
		return '';
	}

	if ($action === 'new_comment') {
		return 'reply';
	}

	if ($action !== 'workspace') {
		return 'show';
	}

	if ($kind === 'meeting_soon') {
		return ((string) $join !== '') ? 'join' : 'show';
	}

	if (in_array($kind, array('approval_requested', 'approval_reminder'), true)) {
		return 'approve';
	}

	if (in_array($kind, array('mention', 'thread', 'guest_message', 'question_asked', 'mail_assigned', 'mail_customer', 'mail_unheld'), true)) {
		return 'reply';
	}

	return 'show';
}
