<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail before bought access ends
 * (includes/fn/access_ending_mails.php): its moment, who is told, once, the
 * fields and the link, and every place that lists the campaign profile
 * actions.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
}

// Runs $check with the clock of a zone, and gives the old one back.
function access_ending_mails_test_in_zone($zone, $check)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$check();
	} finally {
		date_default_timezone_set($before);
	}
}

// The profile's days are counted back from the start of the last day, across
// the days the clocks change in Berlin and in New York.
function test_access_ending_moment_counts_back_from_the_last_day()
{
	foreach (array('Europe/Berlin' => '2027-03-29', 'America/New_York' => '2027-03-15', 'Europe/Istanbul' => '2027-03-29') as $zone => $last_day) {
		access_ending_mails_test_in_zone($zone, function () use ($zone, $last_day) {
			$at = function ($text) {
				return strtotime($text);
			};

			pg_assert_same($at($last_day . ' -3 days'), pg_access_ending_moment($last_day, 3, 'days', '00:00:00'), $zone . ': any time');
			pg_assert_same($at(date('Y-m-d', $at($last_day . ' -3 days')) . ' 09:30:00'), pg_access_ending_moment($last_day, 3, 'days', '09:30:00'), $zone . ': at a time');
			pg_assert_same($at($last_day . ' 00:00:00'), pg_access_ending_moment($last_day, 0, 'days', '00:00:00'), $zone . ': on the last day');
			pg_assert_same($at($last_day . ' 10:00:00'), pg_access_ending_moment($last_day, 0, 'days', '10:00:00'), $zone . ': on the last day, at a time');
		});
	}

	pg_assert_same(strtotime('2027-05-09 12:00:00'), pg_access_ending_moment('2027-05-10', 12, 'hours', '00:00:00'), 'hours');
	pg_assert_same(strtotime('2027-05-10 09:00:00'), pg_access_ending_moment('2027-05-10', 12, 'hours', '09:00:00'), 'hours, then the next such time');
}

function test_access_ending_moment_of_no_end_is_none()
{
	foreach (array('0000-00-00', '', '9999-99-99', 'soon', null) as $last_day) {
		pg_assert_same(0, pg_access_ending_moment($last_day, 3, 'days', '00:00:00'), var_export($last_day, true));
	}
}

// Once per person, folder and end date; a renewal moves the date.
function test_access_ending_due_once_per_end_date()
{
	$profile = array('schedule_length' => '3', 'schedule_unit' => 'days', 'schedule_time' => '09:00:00');
	$bought = strtotime('2027-04-10 15:00:00');
	$moment = strtotime('2027-05-07 09:00:00');

	pg_assert_false(pg_access_ending_due('2027-05-10', $bought, $profile, $moment - 1800, $moment - 900), 'before its moment');
	pg_assert_true(pg_access_ending_due('2027-05-10', $bought, $profile, $moment - 900, $moment), 'at its moment');
	pg_assert_false(pg_access_ending_due('2027-05-10', $bought, $profile, $moment, $moment + 900), 'a second pass');
	pg_assert_false(pg_access_ending_due('2027-06-09', $bought, $profile, $moment, $moment + 900), 'renewed: not at the old moment');
	pg_assert_true(pg_access_ending_due('2027-06-09', $bought, $profile, strtotime('2027-06-06 08:55:00'), strtotime('2027-06-06 09:05:00')), 'renewed: at the new one');
}

function test_access_ending_due_after_a_long_stop_and_a_late_sale()
{
	$profile = array('schedule_length' => '3', 'schedule_unit' => 'days', 'schedule_time' => '00:00:00');
	$bought = strtotime('2027-04-10 15:00:00');

	pg_assert_true(pg_access_ending_due('2027-05-10', $bought, $profile, strtotime('2027-05-01'), strtotime('2027-05-10 20:00:00')), 'the last day still counts');
	pg_assert_false(pg_access_ending_due('2027-05-10', $bought, $profile, strtotime('2027-05-01'), strtotime('2027-05-11 00:05:00')), 'an ended access is not told');

	// Two days sold under a notice of three: the order said the last day.
	pg_assert_false(pg_access_ending_due('2027-05-10', strtotime('2027-05-08 10:00:00'), $profile, strtotime('2027-05-08 09:55:00'), strtotime('2027-05-08 10:05:00')), 'bought inside the notice');
	pg_assert_false(pg_access_ending_due('0000-00-00', $bought, $profile, 0, strtotime('2027-05-10')), 'no end');
}

function test_access_ending_window_start()
{
	pg_assert_same(1000000 - 900, pg_access_ending_window_start('', 1000000), 'a first pass looks back one tick');
	pg_assert_same(500, pg_access_ending_window_start('500', 1000000), 'a later one from the pass before it');
}

function test_access_ending_fields()
{
	$fields = pg_access_ending_fields(array('product' => 'Yoga course', 'last_day' => 'May 10, 2027', 'buy_url' => '', 'name' => 'Ada'));
	$names = array_map(function ($field) {
		return $field['name'];
	}, $fields);

	pg_assert_same(array('access_product', 'access_last_day', 'access_buy_url', 'access_name'), $names);
	pg_assert_same(array_keys(pg_access_ending_field_meanings()), $names, 'the form lists the same');
	pg_assert_same(
		'Yoga course, May 10, 2027.',
		replace_variables(array('content' => '^^access_product^^, ^^access_last_day^^.[[ Buy it again: ^^access_buy_url^^]]', 'fields' => $fields, 'format' => 'plain_text')),
		'with no way to buy the sentence is left out');
	pg_assert_contains('href="^^access_buy_url^^"', pg_mail_merge_address_hrefs('<a href="http://^^access_buy_url^^">x</a>'), 'an editor link keeps the field');
}

// The pass against a faked database: what each account's rows hold decides
// who is mailed. Null when PHP cannot be started again.
function access_ending_mails_test_run($setup, $body)
{
	return pg_test_php_run('
date_default_timezone_set("Europe/Berlin");
define("PG_FUNCTIONS_DIR", $pg_dir);
$GLOBALS["store"] = array("access_ending_mails_at" => (string) strtotime("2027-05-07 08:55:00"));
$GLOBALS["waits"] = false;
$GLOBALS["claimed_at"] = 0;
$GLOBALS["sent"] = array();
$GLOBALS["log"] = array();
$GLOBALS["queries"] = array();
$GLOBALS["profiles"] = array(array("id" => "7", "schedule_length" => "3", "schedule_unit" => "days", "schedule_time" => "09:00:00"));
$GLOBALS["rows"] = array(array("user_id" => "11", "folder_id" => "5", "folder_name" => "Yoga", "expiration_date" => "2027-05-10"));
$GLOBALS["above"] = array(5 => array(5, 2, 1));
$GLOBALS["held"] = 0;
$GLOBALS["subscribed"] = 0;
$GLOBALS["lines"] = array(11 => array(array("order_id" => 3, "order_item_id" => 30, "quantity" => 1, "private_days" => 30)));
$GLOBALS["order_date"] = strtotime("2027-04-10 15:00:00");
$GLOBALS["flow_rules"] = array();
$GLOBALS["events"] = array();
$GLOBALS["sale"] = array("enabled" => "1", "selection_type" => "", "inventory" => "0", "inventory_quantity" => "0", "backorder" => "0");
function pg_stock_web_sql($table) { return $table . ".inventory_quantity"; }
function e($v) { return addslashes((string) $v); }
function lang($t) { return is_array($t) ? $t["string"] : $t; }
function pg_log_lang($t) { return is_array($t) ? $t["string"] . "|" . implode("|", (array) $t["vars"]) : $t; }
function log_activity($t, $u = "") { $GLOBALS["log"][] = $t; }
function pg_schema_has($t, $c = "") { return true; }
function pg_flows_enabled() { return true; }
function pg_event_record($event, $payload) { $GLOBALS["events"][] = array($event, $payload, count($GLOBALS["sent"])); }
function pg_event_number($n) { return (string) $n; }
function pg_event_days_before($days) { return (int) ($days ?? 7); }
function pg_subscriptions_ready() { return true; }
function pg_config_text($n) { return $GLOBALS["store"][$n] ?? ""; }
function pg_config_text_save($n, $v) { return true; }
function pg_config_text_claim($n, $old, $new) { if (($GLOBALS["store"][$n] ?? "") !== $old) { return false; } $GLOBALS["store"][$n] = $new; return true; }
function pg_cron_waits($n) { return ($n === "access_ending_notice") && $GLOBALS["waits"]; }
function pg_user_enabled_sql($a = "") { return " AND " . $a . ".user_disabled_at = 0"; }
function pg_order_item_active_sql() { return ""; }
function pg_order_access_folder_and_above($f) { return $GLOBALS["above"][(int) $f] ?? array((int) $f); }
function pg_order_folder_access_bought_lines($u, $f) { return $GLOBALS["lines"][(int) $u] ?? array(); }
function pg_order_mail_lang($order, $build) { $GLOBALS["mail_lang"] = $order["legal_acceptance"] ?? null; return $build(); }
function pg_order_legal_acceptance_read() { return array("language" => ""); }
function pg_tr_served_languages() { return array(); }
function pg_tr_data_text($t) { return $t; }
function get_absolute_time($p) { return date("d.m.Y", $p["timestamp"]); }
function pg_customer_rhythm_product_available($r) { return $r["enabled"] === "1"; }
function pg_customer_rhythm_link_url($p, $now) { return "https://shop.example/reorder.php?p=" . $p[0]["product_id"] . "-" . $p[0]["quantity"]; }
function pg_subscription_running_names($u, $ids) { return array(); }
function pg_order_access_last_order($u, $sql) { return $GLOBALS["last_order"] ?? array("", ""); }
define("URL_SCHEME", "https://");
define("HOSTNAME_SETTING", "shop.example");
function db_items($sql) {
	$GLOBALS["queries"][] = $sql;
	if (strpos($sql, "FROM email_campaign_profiles") !== false) { return $GLOBALS["profiles"]; }
	if (strpos($sql, "FROM aclfolder") !== false) { return $GLOBALS["rows"]; }
	if (strpos($sql, "FROM ws_scheduled_actions") !== false) { return $GLOBALS["flow_rules"]; }
	throw new Exception("unexpected db_items: " . $sql);
}
function db_value($sql) {
	$GLOBALS["queries"][] = $sql;
	if (strpos($sql, "FROM aclfolder") !== false) { return $GLOBALS["held"]; }
	if (strpos($sql, "FROM subscriptions") !== false) { return $GLOBALS["subscribed"]; }
	if (strpos($sql, "recurring_profile_enabled") !== false) { return 0; }
	throw new Exception("unexpected db_value: " . $sql);
}
function db_item($sql) {
	$GLOBALS["queries"][] = $sql;
	if (strpos($sql, "FROM order_items") !== false) {
		return array("product_id" => "8", "short_description" => "Yoga course", "order_number" => "R-3", "order_date" => $GLOBALS["order_date"], "legal_acceptance" => "LA") + $GLOBALS["sale"];
	}
	if (strpos($sql, "FROM user") !== false) {
		return array("user_id" => "11", "user_email" => "ada@example.com", "user_contact" => "21", "first_name" => "Ada", "last_name" => "L");
	}
	throw new Exception("unexpected db_item: " . $sql);
}
function create_auto_email_campaigns($p) {
	$fields = array();
	foreach ($p["fields"] as $field) { $fields[$field["name"]] = $field["data"]; }
	$GLOBALS["sent"][] = array("claimed" => $GLOBALS["store"]["access_ending_mails_at"], "fields" => $fields) + $p;
}
require($pg_dir . "/includes/fn/order_line_title.php");
require($pg_dir . "/includes/fn/access_ending_mails.php");
' . $setup . '
$now = strtotime("2027-05-07 09:05:00");
' . $body);
}

function test_access_ending_pass_mails_once()
{
	$out = access_ending_mails_test_run('', '
$first = pg_access_ending_mails_run($now);
$second = pg_access_ending_mails_run($now + 900);
echo json_encode(array($first, $second, $GLOBALS["sent"], $now, $GLOBALS["queries"], $GLOBALS["mail_lang"]));');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array(1, 0), array($out[0], $out[1]), 'one mail, a second pass none');

	$sent = $out[2][0];
	pg_assert_same('access_ending', $sent['action']);
	pg_assert_same(7, $sent['due_profile_id'], 'made of the profile whose moment came');
	pg_assert_same(5, $sent['campaign_item_id'], 'the folder');
	pg_assert_same(3, $sent['order_id'], 'the order that sold it last');
	pg_assert_same(array(21, 'ada@example.com'), array($sent['contact_id'], $sent['email_address']));
	pg_assert_same((string) $out[3], $sent['claimed'], 'the pass time is claimed before the send');
	pg_assert_same(
		array('access_product' => 'Yoga course', 'access_last_day' => '10.05.2027', 'access_buy_url' => 'https://shop.example/reorder.php?p=8-1', 'access_name' => 'Ada L'),
		$sent['fields']);
	pg_assert_same('LA', $out[5], 'built in the language of that order');

	$rows = implode("\n", array_filter($out[4], function ($sql) {
		return strpos($sql, 'INNER JOIN user') !== false;
	}));
	pg_assert_contains('aclfolder.aclfolder_rights = 1', $rows, 'no edit right');
	pg_assert_contains('user.user_role = 3', $rows, 'no staff member');
	pg_assert_contains('user.user_disabled_at = 0', $rows, 'no disabled account');
}

function test_access_ending_pass_leaves_out()
{
	$cases = array(
		'maintenance or the shop off'         => '$GLOBALS["waits"] = true;',
		'no enabled profile'                  => '$GLOBALS["profiles"] = array();',
		'an active subscription'              => '$GLOBALS["subscribed"] = 1;',
		'held longer through a folder above'  => '$GLOBALS["held"] = 1;',
		'a row staff gave'                    => '$GLOBALS["lines"] = array();',
		'every unit returned'                 => '$GLOBALS["lines"][11][0]["quantity"] = 0;',
		'a line that gives it without an end' => '$GLOBALS["lines"][11][] = array("order_id" => 4, "order_item_id" => 40, "quantity" => 1, "private_days" => 0);',
		'sold after the moment'               => '$GLOBALS["order_date"] = strtotime("2027-05-07 09:02:00");',
	);

	foreach ($cases as $name => $setup) {
		$out = access_ending_mails_test_run($setup, 'echo json_encode(array(pg_access_ending_mails_run($now), $GLOBALS["sent"], $GLOBALS["store"]["access_ending_mails_at"], $now));');

		if ($out === null) {
			return;
		}

		pg_assert_same(array(0, array()), array_slice($out, 0, 2), $name . ' ' . ($out['error'] ?? ''));
		pg_assert_same($setup !== '$GLOBALS["waits"] = true;', $out[2] === (string) $out[3], $name . ': the pass time moves unless the pass waits');
	}
}

// The live flows' own days, each number once; the profile's mail beside them.
function test_access_ending_pass_tells_the_flows()
{
	$setup = '
$rule = function ($days) { return array("rules" => json_encode(array(array("type" => "event", "event" => "access.ending") + $days))); };
$GLOBALS["flow_rules"] = array($rule(array()), $rule(array("days_before" => 7)), $rule(array("days_before" => 30)), array("rules" => json_encode(array(array("type" => "event", "event" => "order.created", "days_before" => 3)))), array("rules" => "broken"));
$GLOBALS["rows"] = array(array("user_id" => "11", "folder_id" => "5", "folder_name" => "Yoga", "expiration_date" => "2027-05-14"));
$GLOBALS["store"]["access_ending_mails_at"] = (string) strtotime("2027-05-06 23:55:00");
';
	$body = 'pg_access_ending_mails_run($now); $first = $GLOBALS["events"]; pg_access_ending_mails_run($now + 900); echo json_encode(array($first, count($GLOBALS["events"]), count($GLOBALS["sent"]), pg_access_ending_flow_days()));';

	foreach (array('no profile' => '$GLOBALS["profiles"] = array();', 'a profile of the same days' => '$GLOBALS["profiles"][0] = array("schedule_length" => "7", "schedule_time" => "00:00:00") + $GLOBALS["profiles"][0];') as $case => $profiles) {
		$out = access_ending_mails_test_run($setup . $profiles, $body);

		if ($out === null) {
			return;
		}

		pg_assert_false(isset($out['error']), $out['error'] ?? '');
		pg_assert_same(array(7, 30), $out[3], 'each number once, seven where the rule names none');
		pg_assert_same(1, $out[1], $case . ': told once, at the seven days alone, and not by a second pass');
		pg_assert_same('access.ending', $out[0][0][0]);
		pg_assert_same(array('user_id' => 11, 'folder_id' => 5, 'folder_name' => 'Yoga', 'last_day' => '2027-05-14', 'days_before' => 7, 'order_id' => 3, 'order_number' => 'R-3', '_key' => '11:5:2027-05-14:7'), $out[0][0][1], $case . ': ids and plain facts, no link');
		pg_assert_same(($case === 'no profile') ? 0 : 1, $out[2], $case);
	}
}

// A flow that takes the place of a profile with a time of day still to come:
// the day it starts on has begun, so it is told of that day now.
function test_access_ending_day_begun_for_a_new_flow()
{
	$setup = '
$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . "/includes/fn/campaign_profile_switch.php"));
preg_match("/^function pg_profile_flow_access_day_begun\(.*?^\}/ms", $source, $match);
eval(preg_replace("/^\s*require_once\(.*$/m", "", $match[0]));
$GLOBALS["rows"] = array(array("user_id" => "11", "folder_id" => "5", "folder_name" => "Yoga", "expiration_date" => "2027-05-14"), array("user_id" => "12", "folder_id" => "5", "folder_name" => "Yoga", "expiration_date" => "2027-05-15"));
$GLOBALS["lines"][12] = $GLOBALS["lines"][11] ?? array();
$at = function ($last, $time) { $GLOBALS["store"]["access_ending_mails_at"] = (string) strtotime($last); $GLOBALS["events"] = array(); pg_profile_flow_access_day_begun(7, $time, strtotime("2027-05-07 09:05:00")); return array_map(function ($event) { return $event[1]["_key"]; }, $GLOBALS["events"]); };
';
	$out = access_ending_mails_test_run($setup, 'echo json_encode(array($at("2027-05-07 09:00:00", "10:00:00"), $at("2027-05-07 09:00:00", "08:00:00"), $at("2027-05-06 23:55:00", "10:00:00")));');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array('11:5:2027-05-14:7'), $out[0], 'the one whose day it is');
	pg_assert_same(array(), $out[1], 'the profile has written already');
	pg_assert_same(array(), $out[2], 'the next pass tells of it');
}

// What keeps the mail from a customer keeps the event back too.
function test_access_ending_pass_tells_no_flow()
{
	$flow = '$GLOBALS["flow_rules"] = array(array("rules" => json_encode(array(array("type" => "event", "event" => "access.ending", "days_before" => 3)))));
$GLOBALS["profiles"] = array(); $GLOBALS["store"]["access_ending_mails_at"] = (string) strtotime("2027-05-06 23:55:00");';
	$cases = array(
		'an active subscription'             => '$GLOBALS["subscribed"] = 1;',
		'held longer through a folder above' => '$GLOBALS["held"] = 1;',
		'a row staff gave'                   => '$GLOBALS["lines"] = array();',
		'sold after the moment'              => '$GLOBALS["order_date"] = strtotime("2027-05-07 09:02:00");',
		'no live flow'                       => '$GLOBALS["flow_rules"] = array();',
	);

	foreach (array('nothing in the way' => '') + $cases as $name => $setup) {
		$out = access_ending_mails_test_run($flow . $setup, 'pg_access_ending_mails_run($now); echo json_encode(array(count($GLOBALS["events"]), $GLOBALS["queries"]));');

		if ($out === null) {
			return;
		}

		pg_assert_same(($setup === '') ? 1 : 0, $out[0] ?? $out, $name);

		if ($name === 'no live flow') {
			pg_assert_same(2, count($out[1]), 'the profiles and the waiting flows are asked, no access is read');
		}
	}
}

// Off sale the link leads to what "Buy it again" shows, and is left out when
// that is nothing. A throw stops neither the pass nor the next person.
function test_access_ending_link_and_throw()
{
	$link = 'pg_access_ending_mails_run($now); echo json_encode($GLOBALS["sent"][0]["fields"]["access_buy_url"]);';
	$off = '$GLOBALS["sale"]["enabled"] = "0";';
	$out = access_ending_mails_test_run($off . '$GLOBALS["last_order"] = array("1001", "/my-order?id=3");', $link);

	if ($out === null) {
		return;
	}

	pg_assert_same('https://shop.example/my-order?id=3', $out);
	pg_assert_same('', access_ending_mails_test_run($off, $link), 'no way to buy');

	$out = access_ending_mails_test_run('
$GLOBALS["rows"][] = array("user_id" => "12", "folder_id" => "5", "folder_name" => "Yoga", "expiration_date" => "2027-05-10");
$GLOBALS["rows"][0]["user_id"] = "13";
$GLOBALS["lines"][12] = $GLOBALS["lines"][11];
$GLOBALS["lines"][13] = array(new stdClass());', 'echo json_encode(array(pg_access_ending_mails_run($now), count($GLOBALS["log"])));');
	pg_assert_same(array(1, 1), $out, 'the next person is still told, the throw is logged');
}

// The pass counted the schedule: the campaign goes out now, of that profile
// only.
function test_access_ending_campaign_is_made_now()
{
	// The writing may stand in a function of its own below the one callers use.
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$body = substr($file, (int) strpos($file, 'function create_auto_email_campaigns('));

	pg_assert_contains("'due_profile_id'", $body);
	pg_assert_contains("AND (email_campaign_profiles.id = '", $body, 'one profile');
	pg_assert_contains("case 'access_ending':", $body, 'named in the log');
}

function test_access_ending_is_in_every_list()
{
	pg_assert_true(in_array('access_ending', pg_email_campaign_profile_actions(), true), 'the one list');
	pg_assert_true(pg_email_campaign_profile_action_needs_commerce('access_ending'), 'an order action');
	pg_assert_same(
		array('action_item_id' => '0', 'schedule_period' => 'after', 'schedule_base' => 'action'),
		pg_email_campaign_profile_action_values('access_ending', array('schedule_period' => 'before', 'product_id' => '4')));

	$rows = pg_email_campaign_profile_action_rows('access_ending');
	pg_assert_same(array('show', 'show', ''), array($rows['access_fields'], $rows['access_schedule'], $rows['standard_schedule']));
	$rows = pg_email_campaign_profile_action_rows('order_completed');
	pg_assert_same(array('', '', 'show'), array($rows['access_fields'], $rows['access_schedule'], $rows['standard_schedule']));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	pg_assert_true(isset(pg_profile_flow_action_names()['access_ending']), 'the list screens name it');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_present_text.php');
	pg_assert_true(pg_campaign_present_page_from_record('access_ending'), 'a waiting campaign is drawn again from the record');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	pg_assert_contains("lang('Access Ends Soon')] = 'access_ending'", $form, 'the form offers it');

	$schema = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	pg_assert_same(3, substr_count($schema, "'credit_expiring', 'access_ending')"), 'the API lists it to read, create and change');
}

// A kind outside the list is refused with a sentence.
function test_access_ending_unknown_kind_is_refused()
{
	$values = array(
		'name' => 'Ends', 'enabled' => '1', 'action' => 'access_ending', 'format' => 'plain_text', 'from_email_address' => 'a@example.com',
		'schedule_length' => '3', 'schedule_unit' => 'days', 'purpose' => 'transactional',
	);

	pg_assert_same('', pg_email_campaign_profile_values_problem($values, true));
	pg_assert_true(pg_email_campaign_profile_values_problem(array('action' => 'access_ended') + $values, true) !== '', 'not in the list');
	pg_assert_same(lang('Sorry, you do not have access to that action.'), pg_email_campaign_profile_values_problem($values, false));
}

function test_access_ending_schedule_label()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_schedule.php');

	pg_assert_same('3 ' . lang('days') . ' ' . lang('before the last day'), pg_email_campaign_profile_schedule_label(3, 'days', 'after', 'action', '', 'access_ending'));
	pg_assert_same(lang('on the last day'), pg_email_campaign_profile_schedule_label(0, 'days', 'after', 'action', '', 'access_ending'));
	pg_assert_contains('10:00', pg_email_campaign_profile_schedule_label(0, 'days', 'after', 'action', '10:00', 'access_ending'));
}

function test_access_ending_waits_and_runs_in_the_job()
{
	pg_assert_true(pg_cron_waits_in_maintenance('access_ending_notice', true), 'maintenance');
	pg_assert_true(pg_cron_waits_for_shop('access_ending_notice', false), 'the shop is off');
	pg_assert_false(pg_cron_waits_for_shop('access_ending_notice', true));

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$pass = strpos($job, 'pg_access_ending_mails_run(time())');
	pg_assert_true(($pass !== false) && ($pass < strpos($job, "pg_job_part('mail_queue')")), 'before the mail pass');
}

// The job loads the module without the account file, which functions.php does
// not load: the module brings the functions it calls from there.
function test_access_ending_loads_what_it_calls()
{
	$out = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
require $pg_dir . "/includes/fn/access_ending_mails.php";
echo json_encode(array(function_exists("pg_order_access_folder_and_above"), function_exists("pg_order_access_last_order")));
');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true), $out);
}

// A subscription to a folder above renews what is inside it.
function test_access_ending_subscription_of_a_parent_folder_renews()
{
	pg_assert_contains('products.private_folder IN (12, 7)', pg_access_ending_grants_sql(array(12, 7)));
	pg_assert_contains('pg_access_ending_grants_sql(pg_order_access_folder_and_above((int) $folder_id))', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php'));
}
