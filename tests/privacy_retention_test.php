<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the retention of the audit trail and the consent log
 * (includes/fn/privacy_retention.php): the years the Security screen takes,
 * the cutoff moment, and which consent lines the daily pass may remove.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');

// 0 or a whole number within the bounds; anything else is refused.
function test_audit_retention_years_from_input()
{
	pg_assert_same(0, pg_audit_retention_years_from_input('0'), 'keep every line');
	pg_assert_same(2, pg_audit_retention_years_from_input(' 2 '), 'trimmed');
	pg_assert_same(10, pg_audit_retention_years_from_input('10'), 'upper bound');

	foreach (array('', '11', '-1', '1.5', 'two', null, array('2')) as $bad) {
		pg_assert_same(null, pg_audit_retention_years_from_input($bad), var_export($bad, true));
	}
}

// The same moment the given years ago; 0 years removes nothing.
function test_privacy_retention_cutoff()
{
	$now = mktime(14, 30, 0, 10, 27, 2026);

	pg_assert_same(mktime(14, 30, 0, 10, 27, 2024), pg_privacy_retention_cutoff(2, $now), 'two years');
	pg_assert_same(mktime(14, 30, 0, 10, 27, 2023), pg_privacy_retention_cutoff(3, $now), 'three years');
	pg_assert_same(0, pg_privacy_retention_cutoff(0, $now), 'kept');
	pg_assert_same(0, pg_privacy_retention_cutoff(-1, $now), 'negative');
}

// Old lines go only without a person or behind a newer line of the same person, channel and purpose.
function test_consent_log_trim_query_keeps_the_answer_in_force()
{
	$query = preg_replace('/\s+/', ' ', pg_consent_log_trim_query(1700000000, 500));

	pg_assert_contains("(c.created_at < '1700000000')", $query, 'older than the cutoff');
	pg_assert_contains("((c.person_token = '') AND (c.user_id = '0') AND (c.contact_id = '0'))", $query, 'no person');

	foreach (array('person_token', 'user_id', 'contact_id', 'channel', 'purpose') as $column) {
		pg_assert_contains('(n.' . $column . ' = c.' . $column . ')', $query, 'same ' . $column);
	}

	pg_assert_contains('((n.created_at > c.created_at) OR ((n.created_at = c.created_at) AND (n.id > c.id)))', $query, 'a newer line');
	pg_assert_contains("((n.status <> 'pending') OR (c.status = 'pending'))", $query, 'a waiting request ends no answer');
	pg_assert_contains('LIMIT 500', $query, 'batch');
}

// "Newer" is the order pg_consent_log_current() reads the answer in force
// by: time first, then id. A line written later with an earlier time (an
// IYS refusal stamped with IYS's own time) does not supersede a newer answer.
function test_consent_log_trim_query_newer_by_time_then_id()
{
	$query = preg_replace('/\s+/', ' ', pg_consent_log_trim_query(1700000000, 500));

	pg_assert_true(strpos($query, 'AND (n.id > c.id) )') === false, 'a higher id alone is not newer');

	$older = array('id' => 11, 'created_at' => 100, 'channel' => 'email', 'purpose' => 'marketing', 'status' => 'refused');
	$newer = array('id' => 10, 'created_at' => 200, 'channel' => 'email', 'purpose' => 'marketing', 'status' => 'granted');
	$current = pg_consent_log_current(array($older, $newer));

	pg_assert_same(10, $current['email:marketing']['id'], 'the answer in force is the newer time, not the higher id');
}

// The bounds the screen, the save and the job share.
function test_privacy_retention_limits()
{
	$limits = pg_privacy_retention_limits();

	pg_assert_same(2, $limits['audit_default'], 'default two years');
	pg_assert_same(3, $limits['consent_years'], 'consent three years');
	pg_assert_true($limits['audit_min'] <= $limits['audit_default'] && $limits['audit_default'] <= $limits['audit_max'], 'default within bounds');
}

// The erasure and rule records stay at least three years, whatever the
// Security screen keeps; every other line goes at the cutoff.
function test_audit_retention_delete_query_keeps_destruction_records()
{
	$query = preg_replace('/\s+/', ' ', pg_audit_retention_delete_query(1700000000, 1600000000, 1000));

	pg_assert_contains("(created_at < '1700000000')", $query, 'older than the cutoff');
	pg_assert_contains("(created_at < '1600000000')", $query, 'records past three years');
	pg_assert_contains("(entity_type = 'privacy_rule')", $query, 'rule runs kept');
	pg_assert_contains("((entity_type = 'person') AND (action IN ('erase', 'leave')))", $query, 'erasures and marks kept');
	pg_assert_contains('LIMIT 1000', $query, 'batch');
	pg_assert_same(3, pg_privacy_retention_limits()['record_years'], 'three years');

	$now = mktime(12, 0, 0, 11, 20, 2026);
	pg_assert_same(mktime(12, 0, 0, 11, 20, 2023), pg_privacy_rule_record_cutoff($now), 'the keep is three years back');
}

// Each rule is off by default; the cart's period is at least 31 days and
// the pass interval at most six months.
function test_privacy_rules_defaults_and_bounds()
{
	$rules = pg_privacy_rules_normalise(array());

	foreach (array('contacts', 'forms', 'carts', 'orders') as $key) {
		pg_assert_same(false, $rules[$key]['on'], $key . ' off');
		pg_assert_same(0, $rules[$key]['approved_at'], $key . ' not approved');
	}

	pg_assert_same(3, $rules['contacts']['period'], 'passive contact: 3 years');
	pg_assert_same(2, $rules['forms']['period'], 'form submissions: 2 years');
	pg_assert_same(90, $rules['carts']['period'], 'carts: 90 days');
	pg_assert_same(null, $rules['orders']['period'], 'orders: never until typed');

	$catalogue = pg_privacy_rules_catalogue();
	pg_assert_same(31, $catalogue['carts']['min'], 'the 31-day floor');
	pg_assert_same(183, pg_privacy_rules_interval_limits()['max'], 'the 6-month bound');

	$stored = pg_privacy_rules_normalise(array('carts' => array('on' => 1, 'period' => 5), 'interval' => 400));
	pg_assert_same(31, $stored['carts']['period'], 'a stored cart period under the floor is raised');
	pg_assert_same(183, $stored['interval'], 'a stored interval over six months is lowered');
}

// What the panel posts: bounds, empty meaning never for orders, and a
// switched or changed rule waits for a new yes.
function test_privacy_rules_from_input()
{
	$current = pg_privacy_rules_normalise(array('contacts' => array('on' => 1, 'period' => 3, 'approved_at' => 1700000000, 'approved_by' => 4)));

	$out = pg_privacy_rules_from_input(array('carts' => array('on' => '1', 'period' => '30')), $current);
	pg_assert_same(array('carts' => 'period'), $out['errors'], '30 days refused');

	$out = pg_privacy_rules_from_input(array('carts' => array('on' => '1', 'period' => '31'), 'interval' => '183'), $current);
	pg_assert_same(array(), $out['errors'], '31 days and 183 days taken');
	pg_assert_same(31, $out['rules']['carts']['period'], 'cart period');
	pg_assert_same(183, $out['rules']['interval'], 'interval');

	$out = pg_privacy_rules_from_input(array('interval' => '184'), $current);
	pg_assert_same(array('interval' => 'interval'), $out['errors'], 'over six months refused');

	$out = pg_privacy_rules_from_input(array('orders' => array('on' => '1', 'period' => '')), $current);
	pg_assert_same(array('orders' => 'period'), $out['errors'], 'an order rule switched on needs its years');

	$out = pg_privacy_rules_from_input(array('orders' => array('period' => '')), $current);
	pg_assert_same(null, $out['rules']['orders']['period'], 'empty: never');

	$out = pg_privacy_rules_from_input(array('contacts' => array('on' => '1', 'period' => '3')), $current);
	pg_assert_same(1700000000, $out['rules']['contacts']['approved_at'], 'unchanged rule keeps its yes');

	$out = pg_privacy_rules_from_input(array('contacts' => array('on' => '1', 'period' => '2')), $current);
	pg_assert_same(0, $out['rules']['contacts']['approved_at'], 'a changed period waits for a new dry run');

	$out = pg_privacy_rules_from_input(array('contacts' => array('period' => '3')), $current);
	pg_assert_same(false, $out['rules']['contacts']['on'], 'unticked: off');
	pg_assert_same(0, $out['rules']['contacts']['approved_at'], 'switched off loses its yes');

	$out = pg_privacy_rules_from_input(array('forms' => array('on' => '1', 'period' => '2', 'pages' => array('12' => '5', '13' => '0', '14' => '', 'x' => '1'))), $current);
	pg_assert_same(array(12 => 5, 13 => 0), $out['rules']['forms']['pages'], 'per form: years, 0 keeps, empty follows the rule');

	$out = pg_privacy_rules_from_input(array('forms' => array('on' => '1', 'period' => '2', 'pages' => array('12' => '99'))), $current);
	pg_assert_same(array('forms' => 'pages'), $out['errors'], 'a form period out of bounds');
}

// Only the role that may save Site Settings switches a rule or says yes.
function test_privacy_rules_may_change()
{
	pg_assert_same(true, pg_privacy_rules_may_change(array('role' => 0)), 'administrator');
	pg_assert_same(true, pg_privacy_rules_may_change(array('role' => 2)), 'manager saves Site Settings');
	pg_assert_same(false, pg_privacy_rules_may_change(array('role' => 3)), 'user');
	pg_assert_same(false, pg_privacy_rules_may_change(array()), 'nobody');
}

// P8: every skip, in its order; a passive contact with a booking ahead and
// a staff member are never removed.
function test_privacy_rule_skips()
{
	pg_assert_same(array('staff', 'open_order', 'invoice', 'open_return', 'refund', 'balance', 'booking', 'subscription', 'event', 'to_send', 'return_period', 'access', 'points', 'commission', 'consent', 'waiting', 'judged', 'shown', 'request', 'link', 'active'), pg_privacy_rule_skip_reasons(), 'the skips');
	pg_assert_same(lang('Open privacy request'), pg_privacy_rules_labels()['skips']['request'], 'its label');
	pg_assert_same('', pg_privacy_rule_skip_reason(array()), 'nothing holds the person');

	foreach (pg_privacy_rule_skip_reasons() as $reason) {
		pg_assert_same($reason, pg_privacy_rule_skip_reason(array($reason => 1)), $reason);
	}

	pg_assert_same('booking', pg_privacy_rule_skip_reason(array('booking' => 1, 'active' => 0)), 'a passive contact with a booking ahead');
	pg_assert_same('staff', pg_privacy_rule_skip_reason(array('booking' => 1, 'staff' => true)), 'staff first');

	pg_assert_same(true, pg_privacy_rule_is_staff(array('user_role' => '2')), 'manager');
	pg_assert_same(true, pg_privacy_rule_is_staff(array('user_role' => '0')), 'administrator');
	pg_assert_same(false, pg_privacy_rule_is_staff(array('user_role' => '3', 'user_manage_forms' => 'no', 'user_publish_calendar_events' => 'yes')), 'member');
	pg_assert_same(true, pg_privacy_rule_is_staff(array('user_role' => '3', 'user_manage_ecommerce' => 'yes')), 'a member who manages orders');
	pg_assert_same(true, pg_privacy_rule_is_staff(array('user_role' => '3', 'manage_workspace' => '1')), 'a Workspace member');
	pg_assert_same(true, pg_privacy_rule_is_staff(array('user_role' => null)), 'unknown role: kept');
}

// Invoices, ERP records and order legal documents are never reached by a
// rule; carts keep their row, through the orders entry's own field set.
function test_privacy_rule_entries()
{
	$tables = pg_privacy_erase_tables();
	$never = pg_privacy_rules_never_entries();

	foreach (array('erp_accounts', 'erp_invoices', 'erp_quotes', 'erp_waybills', 'erp_cash_transactions', 'erp_cheques', 'order_documents') as $entry) {
		pg_assert_true(in_array($entry, $never, true), $entry . ' never');
	}

	foreach (array_keys(pg_privacy_rules_catalogue()) as $key) {
		$entries = pg_privacy_rule_entries($key);
		pg_assert_true(count($entries) > 0, $key . ' reaches something');
		pg_assert_same(array(), array_values(array_intersect($entries, $never)), $key . ' leaves invoices, ERP and legal documents');

		foreach ($entries as $entry) {
			pg_assert_true(isset($tables[$entry]), $key . ': ' . $entry . ' is an erase entry');
		}
	}

	pg_assert_true(in_array('contacts', pg_privacy_rule_entries('contacts'), true), 'a passive contact is erased');
	pg_assert_same(array('ship_tos', 'orders'), pg_privacy_rule_entries('carts'), 'carts');

	foreach (array('carts', 'orders') as $key) {
		foreach (pg_privacy_rule_entries($key) as $entry) {
			pg_assert_same('anonymise', $tables[$entry]['action'], $key . ': ' . $entry . ' keeps its row');
		}
	}

	$fields = pg_privacy_rule_cart_fields();
	pg_assert_same($tables['orders']['fields'], $fields, 'the orders entry field set');

	foreach (array('user_id' => 0, 'contact_id' => 0, 'billing_email_address' => '{token}', 'billing_phone_number' => '', 'billing_address_1' => '', 'ip_address' => 0) as $column => $value) {
		pg_assert_same($value, $fields[$column], 'cart ' . $column);
	}
}

// A row is still personal while one of the field set's columns holds a value.
function test_privacy_rule_pending_where()
{
	$where = pg_privacy_rule_pending_where(array('user_id' => 0, 'billing_city' => '', 'billing_first_name' => '{name}', 'billing_email_address' => '{token}'));

	pg_assert_contains('(`user_id` <> 0)', $where, 'a link');
	pg_assert_contains("((`billing_city` IS NOT NULL) AND (`billing_city` <> ''))", $where, 'a text');
	pg_assert_contains("(`billing_email_address` NOT REGEXP '^[0-9a-f]{64}$')", $where, 'an address not yet a token');
	pg_assert_true(strpos($where, 'billing_first_name') === false, 'the name placeholder is no sign');
	pg_assert_same('', pg_privacy_rule_pending_where(array()), 'no field');
}

// Which rows each rule looks at.
function test_privacy_rule_candidate_where()
{
	$now = mktime(12, 0, 0, 11, 20, 2026);
	$rules = pg_privacy_rules_normalise(array('orders' => array('period' => 10)));

	$where = pg_privacy_rule_candidate_where('carts', $rules['carts'], $now, array('pending' => '(`user_id` <> 0)'));
	pg_assert_contains("(status = 'incomplete')", $where, 'carts only');
	pg_assert_contains("< '" . ($now - 90 * 86400) . "'", $where, '90 days');
	pg_assert_contains('(`user_id` <> 0)', $where, 'still personal');

	$where = pg_privacy_rule_candidate_where('orders', $rules['orders'], $now, array('pending' => '(`user_id` <> 0)'));
	pg_assert_contains("(status IN ('complete', 'exported', 'cancelled'))", $where, 'placed orders');
	pg_assert_contains("(order_date < '" . mktime(12, 0, 0, 11, 20, 2016) . "')", $where, '10 years');

	pg_assert_same('', pg_privacy_rule_candidate_where('orders', pg_privacy_rules_normalise(array())['orders'], $now, array('pending' => '(1)')), 'orders: never');
	pg_assert_same('', pg_privacy_rule_candidate_where('carts', $rules['carts'], $now, array('pending' => '')), 'no personal column');

	$where = pg_privacy_rule_candidate_where('contacts', $rules['contacts'], $now, array());
	$cutoff = mktime(12, 0, 0, 11, 20, 2023);
	pg_assert_contains("(COALESCE(contacts.timestamp, 0) < '" . $cutoff . "')", $where, 'unchanged for 3 years');
	pg_assert_contains("(o.order_date >= '" . $cutoff . "')", $where, 'no order');
	pg_assert_contains("(f.submitted_timestamp >= '" . $cutoff . "')", $where, 'no form');
	pg_assert_contains("(u.user_online_timestamp >= '" . $cutoff . "')", $where, 'no sign-in');

	$forms = pg_privacy_rules_normalise(array('forms' => array('period' => 2, 'pages' => array(12 => 5, 13 => 0))))['forms'];
	$where = preg_replace('/\s+/', ' ', pg_privacy_rule_candidate_where('forms', $forms, $now, array()));
	pg_assert_contains("((submitted_timestamp < '" . mktime(12, 0, 0, 11, 20, 2024) . "') AND (page_id NOT IN ('12', '13')))", $where, 'the rule');
	pg_assert_contains("((page_id = '12') AND (submitted_timestamp < '" . mktime(12, 0, 0, 11, 20, 2021) . "'))", $where, 'a form that says otherwise');
	pg_assert_true(strpos($where, "page_id = '13'") === false, 'a form kept');
}

// A rule runs only after its yes, at night, not before its interval.
function test_privacy_rule_due()
{
	$now = mktime(2, 0, 0, 11, 20, 2026);
	$rule = array('on' => true, 'period' => 3, 'approved_at' => $now - 100, 'approved_by' => 1);
	$idle = array('last_run_at' => 0, 'started_at' => 0);

	pg_assert_same(true, pg_privacy_rule_due($rule, $idle, 1, $now), 'approved, never run');
	pg_assert_same(false, pg_privacy_rule_due(array_merge($rule, array('approved_at' => 0)), $idle, 1, $now), 'the dry run waits for a yes');
	pg_assert_same(false, pg_privacy_rule_due(array_merge($rule, array('on' => false)), $idle, 1, $now), 'off');
	pg_assert_same(false, pg_privacy_rule_due(array_merge($rule, array('period' => null)), $idle, 1, $now), 'never');
	pg_assert_same(false, pg_privacy_rule_due($rule, array('last_run_at' => $now - 3 * 86400, 'started_at' => 0), 7, $now), 'within the interval');
	pg_assert_same(true, pg_privacy_rule_due($rule, array('last_run_at' => $now - 8 * 86400, 'started_at' => 0), 7, $now), 'past the interval');
	pg_assert_same(true, pg_privacy_rule_due($rule, array('last_run_at' => $now - 3600, 'started_at' => $now - 60), 7, $now), 'a pass under way goes on');

	pg_assert_same(true, pg_privacy_rules_night(mktime(0, 30, 0, 11, 20, 2026)), 'after midnight');
	pg_assert_same(true, pg_privacy_rules_night(mktime(5, 59, 0, 11, 20, 2026)), 'before six');
	pg_assert_same(false, pg_privacy_rules_night(mktime(6, 0, 0, 11, 20, 2026)), 'six');
	pg_assert_same(false, pg_privacy_rules_night(mktime(14, 0, 0, 11, 20, 2026)), 'afternoon');
}

// P9: the run's line names the rule and counts, never a person.
function test_privacy_rule_audit_entry()
{
	$counts = pg_privacy_rule_counts_add(pg_privacy_rule_counts_add(pg_privacy_rule_counts(), array('skip' => 'booking', 'tables' => array())), array('skip' => '', 'tables' => array('contacts' => array('action' => 'delete', 'rows' => 1), 'orders' => array('action' => 'anonymise', 'rows' => 2))));
	$entry = pg_privacy_rule_audit_entry('contacts', array('on' => true, 'period' => 3), $counts);

	pg_assert_same('contacts', $entry['rule'], 'rule');
	pg_assert_same(3, $entry['period'], 'period');
	pg_assert_same('years', $entry['unit'], 'unit');
	pg_assert_same(2, $entry['checked'], 'checked');
	pg_assert_same(1, $entry['changed'], 'changed');
	pg_assert_same(array('booking' => 1), $entry['skipped'], 'skipped');
	pg_assert_same(array('contacts' => 1), $entry['deleted'], 'deleted');
	pg_assert_same(array('orders' => 2), $entry['anonymised'], 'anonymised');

	foreach (array('person', 'user_ids', 'contact_ids', 'email', 'name') as $field) {
		pg_assert_true(!array_key_exists($field, $entry), 'no ' . $field);
	}
}

// An open order: placed and paid recently or with its refund unresolved.
function test_privacy_rule_a_card_past_its_last_day_holds_nobody()
{
	$now = mktime(1, 0, 0, 1, 2, 2027);
	pg_assert_same("(balance > 0) AND ((expiration_date = '0000-00-00') OR (expiration_date >= '2027-01-02'))", pg_privacy_rule_balance_where($now), 'its last day counts, and a card without one goes on');
	pg_assert_contains('FROM gift_cards WHERE " . pg_privacy_rule_balance_where($now) . "', pg_test_function_source('pg_privacy_rule_facts'), 'what the rules ask');
}

function test_privacy_rule_open_order_where()
{
	$now = mktime(12, 0, 0, 11, 20, 2026);
	$where = pg_privacy_rule_open_order_where($now, true);

	pg_assert_contains("(status IN ('complete', 'exported'))", $where, 'placed');
	pg_assert_contains("(order_date >= '" . ($now - 60 * 86400) . "')", $where, 'recent');
	pg_assert_contains("(refund_status IN ('pending', 'failed', 'manual_required'))", $where, 'money owed back');
	pg_assert_true(strpos(pg_privacy_rule_open_order_where($now, false), 'refund_status') === false, 'no refund column yet');
}

// Customer conversations: one rule for e-mail, SMS and WhatsApp, each to
// tick, none ticked at first; another tick loses the yes as another period
// does.
function test_privacy_rule_customer_conversations()
{
	$catalogue = pg_privacy_rules_catalogue();
	pg_assert_same(array('unit' => 'years', 'default' => 2, 'min' => 1, 'max' => 20, 'table' => 'ws_mail_conversations', 'entries' => array('ws_mail_conversations')), $catalogue['conversations'], 'the rule');

	$rules = pg_privacy_rules_normalise(array());
	pg_assert_same(array(false, 2, array()), array($rules['conversations']['on'], $rules['conversations']['period'], $rules['conversations']['kinds']), 'off, two years suggested, nothing ticked');
	pg_assert_same(array('mail', 'whatsapp'), pg_privacy_rules_normalise(array('conversations' => array('kinds' => array('whatsapp', 'fax', 'mail'))))['conversations']['kinds'], 'known kinds, in their order');

	$post = function ($kinds, $period = '2') {
		return array('conversations' => array('on' => '1', 'period' => $period, 'kinds' => array_fill_keys($kinds, '1')));
	};
	$out = pg_privacy_rules_from_input($post(array()), $rules);
	pg_assert_same(array('conversations' => 'kinds'), $out['errors'], 'on with nothing ticked is refused');
	pg_assert_true(isset(pg_privacy_rules_labels()['errors']['kinds']), 'the refusal has its words');

	$rules = pg_privacy_rules_from_input($post(array('mail')), $rules)['rules'];
	pg_assert_same(0, $rules['conversations']['approved_at'], 'a dry run and a yes come first');
	$rules['conversations']['approved_at'] = 1700000000;
	$rules['conversations']['approved_by'] = 1;
	pg_assert_same(1700000000, pg_privacy_rules_from_input($post(array('mail')), $rules)['rules']['conversations']['approved_at'], 'the same save keeps the yes');
	pg_assert_same(0, pg_privacy_rules_from_input($post(array('mail', 'sms')), $rules)['rules']['conversations']['approved_at'], 'another tick loses it');
	pg_assert_same(0, pg_privacy_rules_from_input($post(array('mail'), '3'), $rules)['rules']['conversations']['approved_at'], 'another period loses it');

	$now = mktime(12, 0, 0, 11, 20, 2026);
	$has = array('transport' => true, 'phone' => true, 'states' => true);
	$where = pg_privacy_rule_candidate_where('conversations', array('kinds' => array('mail')) + $rules['conversations'], $now, $has);
	pg_assert_contains("< '" . mktime(12, 0, 0, 11, 20, 2024) . "'", $where, 'two years back');
	pg_assert_contains("IN ('mail')", $where, 'the ticked kind');
	pg_assert_contains('last_in_at', $where, 'counted from the last message');
	pg_assert_false((bool) preg_match('/\bstatus\b[^)]*open/', $where), 'one still open is no exception');
	pg_assert_contains("\$result['bases'] = pg_privacy_mail_conversation_counts(\$where, \$rule['kinds']);", pg_test_function_source('pg_privacy_rule_dry_run'), 'the dry run counts by kind');
}

// Site chats: a rule of their own, off by default with 60 days suggested,
// reaching only site chats quiet for the period, through the chats' erase
// entries and the attachments' files. The old Chat Retention Period field
// is gone, so the update deletes nothing.
function test_privacy_rule_site_chats()
{
	$catalogue = pg_privacy_rules_catalogue();
	pg_assert_same(array('unit' => 'days', 'default' => 60, 'min' => 7, 'max' => 3650, 'table' => 'chat_conversations', 'entries' => array('files', 'chat_messages', 'chat_conversations')), $catalogue['chats'], 'the rule');

	$rules = pg_privacy_rules_normalise(array());
	pg_assert_same(false, $rules['chats']['on'], 'off by default');
	pg_assert_same(60, $rules['chats']['period'], '60 days suggested');
	pg_assert_same(array('files', 'chat_messages', 'chat_conversations'), pg_privacy_rule_entries('chats'), 'the chats\' erase entries');
	pg_assert_true(isset(pg_privacy_rules_labels()['rules']['chats']), 'a name in the Privacy centre');

	$now = mktime(12, 0, 0, 11, 20, 2026);
	pg_assert_same("(channel = 'site') AND (GREATEST(last_message_at, created_at) < '" . ($now - 60 * 86400) . "')", pg_privacy_rule_candidate_where('chats', $rules['chats'], $now, array()), 'site chats quiet for 60 days');

	$out = pg_privacy_rules_from_input(array('chats' => array('on' => '1', 'period' => '6')), $rules);
	pg_assert_same(array('chats' => 'period'), $out['errors'], 'under a week refused');
	$out = pg_privacy_rules_from_input(array('chats' => array('on' => '1', 'period' => '60')), $rules);
	pg_assert_same(array(), $out['errors'], '60 days taken');
	pg_assert_same(0, $out['rules']['chats']['approved_at'], 'a dry run and a yes come first');

	$one = pg_test_function_source('pg_privacy_rule_one');
	pg_assert_contains("SELECT attachment_file_id FROM chat_messages WHERE (attachment_file_id > 0) AND (conversation_id = '\" . \$id . \"')", $one, 'the attachments go with the chat');

	foreach (array('init.php', 'includes/settings/contact.php', 'includes/settings/contact.save.php', 'includes/settings/prep.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_false(stripos($source, 'chat_retention') !== false, $file . ': no Chat Retention Period');
	}
}

// Amazon orders: off by default, 30 days at most from the day each order is
// counted from (cancellation, recorded delivery, else shipping), only
// Amazon's orders still holding buyer data, through the order erase entries.
function test_privacy_rule_amazon_orders()
{
	$catalogue = pg_privacy_rules_catalogue();
	pg_assert_same(array('unit' => 'days', 'default' => 30, 'min' => 1, 'max' => 30, 'table' => 'orders', 'entries' => array('ship_tos', 'order_returns', 'shipment_labels', 'order_item_proofs', 'order_refund_attempts', 'orders'), 'needs' => array('marketplace' => 'amazon')), $catalogue['amazon_orders'], 'the rule');

	$rules = pg_privacy_rules_normalise(array());
	pg_assert_same(false, $rules['amazon_orders']['on'], 'off by default');
	pg_assert_same(30, $rules['amazon_orders']['period'], '30 days suggested');
	pg_assert_same(array('ship_tos', 'order_returns', 'order_refund_attempts', 'shipment_labels', 'order_item_proofs', 'orders'), pg_privacy_rule_entries('amazon_orders'), 'the order entries');
	pg_assert_true(isset(pg_privacy_rules_labels()['rules']['amazon_orders']), 'a name in the Privacy centre');
	pg_assert_same(array('delivery', 'shipping', 'cancellation', 'none'), array_keys(pg_privacy_rules_labels()['bases']), 'what an order is counted from');

	$out = pg_privacy_rules_from_input(array('amazon_orders' => array('on' => '1', 'period' => '31')), $rules);
	pg_assert_same(array('amazon_orders' => 'period'), $out['errors'], 'more than Amazon\'s 30 days refused');
	$out = pg_privacy_rules_from_input(array('amazon_orders' => array('on' => '1', 'period' => '30')), $rules);
	pg_assert_same(array(), $out['errors'], '30 days taken');
	pg_assert_same(0, $out['rules']['amazon_orders']['approved_at'], 'a dry run and a yes come first');

	$now = mktime(12, 0, 0, 12, 1, 2026);
	$has = array('map' => true, 'parcel_dates' => true, 'cancelled_at' => true);
	$where = pg_privacy_rule_candidate_where('amazon_orders', $rules['amazon_orders'], $now, array('pending' => '(p)', 'amazon' => $has));
	pg_assert_contains("(orders.status IN ('complete', 'exported', 'cancelled'))", $where, 'finished orders');
	pg_assert_contains("(m.order_id = orders.id) AND (a.provider = 'amazon')", $where, 'Amazon\'s orders only');
	pg_assert_contains(' AND (p) AND ', $where, 'still holding buyer data');
	pg_assert_contains(" < '" . ($now - 30 * 86400) . "')", $where, '30 days back');
	pg_assert_same('', pg_privacy_rule_candidate_where('amazon_orders', $rules['amazon_orders'], $now, array('pending' => '(p)', 'amazon' => array('map' => false))), 'no marketplace tables: nothing');
	pg_assert_same('', pg_privacy_rule_candidate_where('amazon_orders', $rules['amazon_orders'], $now, array('pending' => '', 'amazon' => $has)), 'no field set: nothing');

	$sql = pg_privacy_rule_amazon_sql($now, $has);
	pg_assert_contains("(CASE WHEN (orders.status = 'cancelled') THEN NULLIF(orders.cancelled_at, 0) ELSE COALESCE((SELECT MAX(t.shipped_at)", $sql['day'], 'a cancelled order from its cancellation, else a parcel sent after the last delivery first');
	pg_assert_contains("(t.delivered_at = 0) AND (t.shipped_at > (SELECT MAX(d.delivered_at)", $sql['day'], 'only one that is not delivered itself');
	pg_assert_contains("(s.delivery_date > '0000-00-00') AND (s.delivery_date <= '2026-12-01')", $sql['day'], 'a delivery date not after today');
	pg_assert_contains("(SELECT MAX(t.shipped_at) FROM shipping_tracking_numbers t WHERE (t.order_id = orders.id) AND (t.shipped_at > 0))", $sql['day'], 'then the parcel\'s ship day');
	pg_assert_contains("(s.ship_date <= '2026-12-01')", $sql['day'], 'then a ship date not after today');
	pg_assert_true(strpos($sql['day'], 'COALESCE((SELECT MAX(t.delivered_at)') < strrpos($sql['day'], 'SELECT MAX(t.shipped_at)'), 'delivery before shipping');
	pg_assert_contains("THEN 'delivery' WHEN ", $sql['base'], 'delivery base');
	pg_assert_contains("THEN 'shipping' ELSE 'none' END)", $sql['base'], 'shipping base, else no day');
	pg_assert_contains("IS NULL THEN 'none' ELSE 'cancellation' END)", $sql['base'], 'a cancelled order without its time has no day');

	$old = pg_privacy_rule_amazon_sql($now, array('map' => true));
	pg_assert_false(strpos($old['day'], 'shipping_tracking_numbers') !== false, 'parcel dates only where the columns are');
	pg_assert_contains("THEN NULL ELSE", $old['day'], 'no cancelled_at: no cancellation day');

	pg_assert_same('open_return', pg_privacy_rule_skip_reason(array('open_return' => 1, 'refund' => 0)), 'an open return holds it');
	pg_assert_same('refund', pg_privacy_rule_skip_reason(array('open_return' => 0, 'refund' => 1)), 'a refund not settled holds it');
	pg_assert_same(array('pending', 'failed', 'manual_required'), pg_privacy_rule_refund_open_statuses(), 'refund states owing money');

	$one = pg_test_function_source('pg_privacy_rule_one');
	$amazon = substr($one, strpos($one, "if (\$key === 'amazon_orders')"), strpos($one, "if (\$key === 'orders')") - strpos($one, "if (\$key === 'amazon_orders')"));
	pg_assert_contains("SELECT COUNT(*) FROM order_returns WHERE (order_id = '\" . \$id . \"')", $amazon, 'the order\'s own returns');
	pg_assert_contains("_pg_privacy_export_in('refund_status', pg_privacy_rule_refund_open_statuses())", $amazon, 'the order\'s own refund');
	pg_assert_contains("array('order_ids' => array(\$id), 'return_ids' => \$returns)", $amazon, 'only the order and its returns');
	pg_assert_false(strpos($amazon, 'pg_privacy_export_find') !== false, 'the buyer\'s other orders, balance, bookings and account are not asked');
	pg_assert_false(strpos($amazon, 'open_order') !== false, 'no 60-day open order window');

	pg_assert_contains("\$result['bases'] = pg_privacy_rule_amazon_bases(\$rule, \$now);", pg_test_function_source('pg_privacy_rule_dry_run'), 'the dry run counts the bases');
}

// TikTok Shop orders: Amazon's rule over the orders mapped to a tiktok_shop
// account, off by default, 30 days at most (TikTok's policy 18.1).
function test_privacy_rule_tiktok_shop_orders()
{
	$catalogue = pg_privacy_rules_catalogue();
	pg_assert_same(array_diff_key($catalogue['amazon_orders'], array('needs' => 0)), array_diff_key($catalogue['tiktok_shop_orders'], array('needs' => 0)), 'the same rule as Amazon\'s');
	pg_assert_same(array('marketplace' => 'tiktok_shop'), $catalogue['tiktok_shop_orders']['needs'], 'shown with a TikTok Shop account');
	pg_assert_same(array('amazon_orders' => 'amazon', 'tiktok_shop_orders' => 'tiktok_shop'), pg_privacy_rule_marketplaces(), 'the marketplace each rule reads');

	$rules = pg_privacy_rules_normalise(array());
	pg_assert_same(false, $rules['tiktok_shop_orders']['on'], 'off by default');
	pg_assert_same(30, $rules['tiktok_shop_orders']['period'], '30 days suggested');
	pg_assert_true(isset(pg_privacy_rules_labels()['rules']['tiktok_shop_orders']), 'a name in the Privacy centre');

	$out = pg_privacy_rules_from_input(array('tiktok_shop_orders' => array('on' => '1', 'period' => '31')), $rules);
	pg_assert_same(array('tiktok_shop_orders' => 'period'), $out['errors'], 'more than TikTok\'s 30 days refused');
	$out = pg_privacy_rules_from_input(array('tiktok_shop_orders' => array('on' => '1', 'period' => '1')), $rules);
	pg_assert_same(array(), $out['errors'], 'one day taken');
	pg_assert_same(0, $out['rules']['tiktok_shop_orders']['approved_at'], 'a dry run and a yes come first');

	$now = mktime(12, 0, 0, 12, 2, 2026);
	$has = array('map' => true, 'parcel_dates' => true, 'cancelled_at' => true);
	$where = pg_privacy_rule_candidate_where('tiktok_shop_orders', $rules['tiktok_shop_orders'], $now, array('pending' => '(p)', 'tiktok_shop' => $has));
	pg_assert_contains("(m.order_id = orders.id) AND (a.provider = 'tiktok_shop')", $where, 'TikTok Shop\'s orders only');
	pg_assert_false(strpos($where, "'amazon'") !== false, 'not Amazon\'s');
	pg_assert_contains(' AND (p) AND ', $where, 'still holding buyer data');
	pg_assert_contains(" < '" . ($now - 30 * 86400) . "')", $where, '30 days back');
	pg_assert_same('', pg_privacy_rule_candidate_where('tiktok_shop_orders', $rules['tiktok_shop_orders'], $now, array('pending' => '(p)', 'tiktok_shop' => array('map' => false))), 'no marketplace tables: nothing');

	$amazon = pg_privacy_rule_amazon_sql($now, $has);
	$tiktok = pg_privacy_rule_amazon_sql($now, $has, 'tiktok_shop');
	pg_assert_same($amazon['day'], $tiktok['day'], 'the day as Amazon\'s: cancellation, delivery, else shipping');
	pg_assert_same($amazon['base'], $tiktok['base'], 'the same bases');
	pg_assert_same(str_replace("'amazon'", "'tiktok_shop'", $amazon['scope']), $tiktok['scope'], 'only the provider differs');

	$one = pg_test_function_source('pg_privacy_rule_one');
	pg_assert_contains("if (\$key === 'tiktok_shop_orders') {\n        return pg_privacy_rule_one('amazon_orders', \$id, \$cutoff, \$now, \$apply, \$work);", $one, 'held back and anonymised as an Amazon order');
	pg_assert_contains("\$result['bases'] = pg_privacy_rule_amazon_bases(\$rule, \$now, 'tiktok_shop');", pg_test_function_source('pg_privacy_rule_dry_run'), 'the dry run counts the bases');
	pg_assert_contains("'tiktok_shop_orders'", pg_test_function_source('_pg_privacy_rule_where'), 'the order field set is read');
}

// The passive contacts rule skips a person with an open privacy request; the
// other rules do not ask.
function test_privacy_rule_facts_open_request()
{
	$facts = pg_test_function_source('pg_privacy_rule_facts');

	pg_assert_contains("\$facts['request'] = count(pg_privacy_erase_open_requests(\$scope));", $facts, 'the one reader');
	pg_assert_true(strpos($facts, "\$facts['request']") > strpos($facts, 'if ($active !== null) {'), 'only for the passive contacts rule');
}

// An order without an invoice needs its buyer until it has one: the erasure
// and the passive contacts rule hold it, and so does the orders rule.
function test_privacy_rule_orders_leaves_an_order_that_waits_for_its_invoice()
{
	pg_assert_contains("\$facts['invoice'] = count(pg_contact_orders_to_invoice(", pg_test_function_source('pg_privacy_order_facts'), 'asked by the list of orders without an invoice');
	pg_assert_contains('pg_privacy_orders_held(array($id), $now)', pg_test_function_source('pg_privacy_rule_one'), 'before the rule decides');
	pg_assert_contains('pg_privacy_orders_held($ids, $now)', pg_test_function_source('pg_privacy_rule_orders_count'), 'and by the count beforehand, the same question');
	pg_assert_same('invoice', pg_privacy_rule_skip_reason(array('invoice' => 1)), 'the reason staff read');
}

// A rule with more records than a night takes ran alone, night after night:
// contacts came first in the list, and the Amazon orders never had a turn.
function test_privacy_rules_share_the_night()
{
	$now = mktime(1, 0, 0, 1, 2, 2027);
	$on = array('on' => true, 'period' => 1, 'approved_at' => 5);
	$rules = array('contacts' => $on, 'orders' => $on, 'amazon_orders' => $on, 'chats' => array('on' => false) + $on) + pg_privacy_rules_normalise(array());
	$state = array_fill_keys(array_keys(pg_privacy_rules_catalogue()), array('last_run_at' => 0, 'started_at' => 0));
	$state['contacts']['started_at'] = $now - 3 * 86400;

	pg_assert_same(array('orders', 'amazon_orders', 'contacts'), pg_privacy_rules_turns($rules, $state, $now), 'those that begin first, the one under way last');

	$state['orders']['last_run_at'] = $now - 3600;
	pg_assert_same(array('amazon_orders', 'contacts'), pg_privacy_rules_turns($rules, $state, $now), 'one that ran tonight has no turn');

	pg_assert_same(102.5, pg_privacy_rule_turn_end(100.0, 105.0, 2), 'half of the time is left for the other');
	pg_assert_same(105.0, pg_privacy_rule_turn_end(102.5, 105.0, 1), 'the last one has all that is left');
	pg_assert_same(106.0, pg_privacy_rule_turn_end(106.0, 105.0, 2), 'no time is left');

	$run = pg_test_function_source('pg_privacy_rules_run');
	pg_assert_contains('foreach ($turns as $turn => $key)', $run, 'the pass goes by turns');
	pg_assert_contains('while (!$through && (microtime(true) < $turn_end))', $run, 'and ends each one');
}
