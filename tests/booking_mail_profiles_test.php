<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the booking e-mails a site is given once
 * (includes/fn/booking_mail_profiles.php): the four profiles, when one is
 * made and when not, the built-in words in the reader's language, and what
 * the screens say of the message a change sends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

function test_booking_mail_profiles_are_four_of_one_kind()
{
	$fields = array_keys(pg_booking_mail_field_meanings());
	$names = array();

	foreach (pg_booking_mail_actions() as $action) {
		$profile = pg_booking_mail_profile($action, ' Corner Salon ', ' salon@example.com ');

		pg_assert_same(array('1', $action, '0', 'transactional', 'plain_text', '0', '00:00:00', 'action'), array($profile['enabled'], $profile['action'], $profile['action_item_id'],
			$profile['purpose'], $profile['format'], $profile['schedule_length'], $profile['schedule_time'], $profile['schedule_base']), $action);
		pg_assert_same(array('Corner Salon', 'salon@example.com', 'salon@example.com', ''),
			array($profile['from_name'], $profile['from_email_address'], $profile['reply_email_address'], $profile['bcc_email_address']), $action);
		pg_assert_same(array(), array_diff(pg_email_campaign_profile_columns(), array_keys($profile)), $action . ': every column is given');

		preg_match_all('/\^\^(\w+)\^\^/', $profile['subject'] . $profile['body'], $used);
		pg_assert_same(array(), array_values(array_diff($used[1], $fields)), $action . ': only fields a booking mail fills');
		pg_assert_same($action !== 'booking_cancelled', in_array('booking_manage_url', $used[1], true), $action . ': the link, but for a cancelled booking');
		$names[] = $profile['name'];
		$names[] = $profile['subject'];
	}

	pg_assert_same(8, count(array_unique($names)), 'each says what happened');
}

// Runs steps on a site kept in memory. $site: profiles (action => enabled),
// made (the config_text value), flows (actions a live flow mails), address,
// ready, saves (whether an insert goes through).
function booking_mail_profiles_test_run($site, $steps)
{
	$source = '';

	foreach (array('pg_privacy_is_person_token', 'pg_privacy_shown_address', 'pg_booking_mail_actions', 'pg_booking_message_action', 'pg_booking_message_ways', 'pg_booking_message_ways_now', 'pg_email_campaign_profile_delete') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$site = ' . var_export($site + array('profiles' => array(), 'made' => '', 'flows' => array(), 'address' => 'a@example.com', 'ready' => true, 'saves' => true, 'log' => array(), 'locks' => 0), true) . ';
		class db { public static $con; }
		// "page" is a mark on every text worded in the language of the page.
		function lang($text) { return ($GLOBALS["site"]["page"] ?? "") . (is_array($text) ? str_replace("{var:1}", implode("", (array) ($text["vars"] ?? "")), $text["string"]) : $text); }
		function pg_log_lang($text) { return pg_site_lang(function () use ($text) { return lang($text); }); }
		function pg_site_lang($build) { $page = $GLOBALS["site"]["page"] ?? ""; $GLOBALS["site"]["page"] = ""; $said = $build(); $GLOBALS["site"]["page"] = $page; return $said; }
		function log_activity($text) { $GLOBALS["site"]["log"][] = $text; }
		function e($text) { return addslashes($text); }
		function pg_booking_ready() { return $GLOBALS["site"]["ready"]; }
		function pg_schema_has($table, $column = "") { return true; }
		function pg_booking_lock_name($id) { return "l" . $id; }
		function pg_event_flow_mails($event) { return in_array($event, $GLOBALS["site"]["flows"], true); }
		function pg_sms_ready() { return true; }
		function pg_sms_message_settings() { return array("booking_rescheduled" => array("on" => !empty($GLOBALS["site"]["texts"]))); }
		function pg_email_campaign_profile_name_taken($name) { return $name === ($GLOBALS["site"]["name"] ?? ""); }
		function pg_config_text_claim($name, $expected, $value) {
			if ($GLOBALS["site"]["made"] !== $expected) { return false; }
			$GLOBALS["site"]["made"] = $value;
			return true;
		}
		function pg_config_text_save($name, $value) { $GLOBALS["site"]["made"] = $value; return true; }
		function pg_email_campaign_profile_save($id, $values, $user_id) {
			if (!$GLOBALS["site"]["saves"]) { return 0; }
			$GLOBALS["site"]["profiles"][$values["action"]] = $values["enabled"];
			$GLOBALS["site"]["saved"][] = array($values["action"], $values["name"], $user_id);
			return count($GLOBALS["site"]["saved"]);
		}
		function db_value($sql) {
			if (strpos($sql, "GET_LOCK") !== false) {
				$GLOBALS["site"]["locks"]++;
				if (isset($GLOBALS["site"]["meanwhile"])) { $GLOBALS["site"]["profiles"] += $GLOBALS["site"]["meanwhile"]; }
				return "1";
			}
			if (strpos($sql, "RELEASE_LOCK") !== false) { $GLOBALS["site"]["locks"]--; return "1"; }
			if (strpos($sql, "config_text") !== false) { return $GLOBALS["site"]["made"]; }
			if (strpos($sql, "FROM config ") !== false) { return ($GLOBALS["site"]["address"] !== "") ? "1" : null; }
			if (strpos($sql, "SELECT action FROM") === 0) { return "booking_rescheduled"; }
			preg_match("/action = \x27(\w+)\x27/", $sql, $found);
			return isset($GLOBALS["site"]["profiles"][$found[1] ?? ""]) ? "1" : null;
		}
		function db_items($sql) {
			preg_match("/action = \x27(\w+)\x27/", $sql, $found);
			return (($GLOBALS["site"]["profiles"][$found[1]] ?? "0") === "1") ? array(array("format" => "plain_text", "purpose" => "transactional", "page_name" => null)) : array();
		}
		function db_item($sql) { return array("organization_name" => "Salon", "email_address" => $GLOBALS["site"]["address"]); }
		function pg_email_campaign_profile_texts_read($id) {}
		function pg_system_status_forget() {}
		function db_q($sql, $values) { unset($GLOBALS["site"]["profiles"]["booking_rescheduled"]); return true; }
		function saved() { return array_column($GLOBALS["site"]["saved"] ?? array(), 0); }
		' . str_replace('mysqli_affected_rows(db::$con)', '1', $source) . '
		// The flows are the stub\'s.
		eval(substr(str_replace("require_once(PG_FUNCTIONS_DIR . \x27/includes/fn/order_ship_mark.php\x27);", "", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/booking_mail_profiles.php")), 5));
		$customer = array("name" => "Ann", "email" => "ann@example.com", "phone" => "+44 20 7946 0000");
		$out = array();
		' . $steps . '
		echo json_encode($out);');
}

function test_booking_mail_profile_first_move_makes_one()
{
	$out = booking_mail_profiles_test_run(array('profiles' => array('booking_confirmed' => '1')), '
		$out[] = pg_booking_message_ways_now("rescheduled", $customer);
		$out[] = saved();
		$out[] = pg_booking_mail_profile_ensure("booking_rescheduled") > 0;
		$out[] = pg_booking_mail_profile_ensure("booking_rescheduled");
		$out[] = pg_booking_mail_profile_ensure("booking_confirmed");
		$out[] = saved();
		$out[] = array($site["made"], count($site["log"]), $site["locks"]);
		$out[] = pg_booking_message_ways_now("rescheduled", $customer);');

	pg_assert_same(array(array('mail'), array(), true, 0, 0, array('booking_rescheduled'), array('booking_rescheduled', 1, 0), array('mail')), $out,
		'said before it is made, made with the first move, not again with the second');
}

function test_booking_mail_profile_is_named_in_the_sites_language()
{
	$out = booking_mail_profiles_test_run(array('page' => 'de:'), '
		pg_booking_mail_profile_ensure("booking_rescheduled");
		pg_booking_mail_profile_ensure("booking_cancelled");
		$out = array(array_column($site["saved"], 1), $site["log"], pg_booking_mail_names()["booking_cancelled"]);');

	pg_assert_same(array('Booking Rescheduled', 'Booking Cancelled'), $out[0], 'the name the shop reads');
	pg_assert_same('the campaign profile "Booking Cancelled" was made for the e-mails about bookings', $out[1][1], 'and its line in the Site Log');
	pg_assert_same('de:Booking Cancelled', $out[2], 'a screen lists the names in its own language');
}

function test_booking_mail_profile_the_sites_choice_stays()
{
	$out = booking_mail_profiles_test_run(array('profiles' => array('booking_rescheduled' => '0')), '
		$out[] = pg_booking_mail_profile_ensure("booking_rescheduled");
		$out[] = pg_booking_message_ways_now("rescheduled", $customer);
		$out[] = pg_email_campaign_profile_delete(4);
		$out[] = $site["made"];
		$out[] = pg_booking_mail_profile_ensure("booking_rescheduled");
		$out[] = pg_booking_message_ways_now("rescheduled", $customer);
		$out[] = saved();');

	pg_assert_same(array(0, array(), true, 'booking_rescheduled', 0, array(), array()), $out, 'one the site switched off, and then deleted');

	$out = booking_mail_profiles_test_run(array('made' => 'booking_reminder,booking_cancelled'), '
		$out[] = pg_booking_mail_profile_ensure("booking_cancelled");
		$out[] = pg_booking_mail_profile_ensure("booking_reminder", 7);
		$out[] = pg_booking_mail_profile_ensure("booking_reminder", 7, true) > 0;
		$out[] = pg_booking_mail_profile_ensure("booking_reminder", 7, true);
		$out[] = $site["saved"];');

	pg_assert_same(array(0, 0, true, 0, array(array('booking_reminder', 'Booking Reminder', 7))), $out, 'only a person asking for the reminder brings one back');
}

function test_booking_mail_profile_two_saves_make_one()
{
	$out = booking_mail_profiles_test_run(array('meanwhile' => array('booking_cancelled' => '1')), '
		$out[] = pg_booking_mail_profile_ensure("booking_cancelled");
		$out[] = array(saved(), $site["locks"]);');

	pg_assert_same(array(0, array(array(), 0)), $out, 'the second finds the first\'s once it has the lock');
}

function test_booking_mail_profile_none_without_need()
{
	$ensure = '$out[] = pg_booking_mail_profile_ensure("booking_cancelled"); $out[] = $site["made"]; $out[] = $site["locks"];';

	pg_assert_same(array(0, '', 0), booking_mail_profiles_test_run(array('ready' => false), $ensure), 'before the upgrade');
	pg_assert_same(array(0, '', 0), booking_mail_profiles_test_run(array('address' => ''), $ensure), 'no address to send from');
	pg_assert_same(array(0, '', 0), booking_mail_profiles_test_run(array('saves' => false), $ensure), 'a failed insert is tried again next time');
	pg_assert_same(array(0, '', 0), booking_mail_profiles_test_run(array('flows' => array('booking.cancelled')), $ensure), 'a live flow writes to the customer already');
	pg_assert_same(array(0), booking_mail_profiles_test_run(array(), '$out[] = pg_booking_mail_profile_ensure("order_shipped");'));

	$out = booking_mail_profiles_test_run(array('name' => 'Booking Cancelled'), 'pg_booking_mail_profile_ensure("booking_cancelled"); $out = $site["saved"];');
	pg_assert_same(array(array('booking_cancelled', 'Booking Cancelled (2)', 0)), $out, 'a name in use');
}

function test_booking_message_ways_now_of_every_site()
{
	$ways = '$out[] = pg_booking_message_ways_now("rescheduled", $customer); $out[] = pg_booking_message_ways_now("rescheduled", array("email" => "") + $customer);';

	pg_assert_same(array(array('mail'), array()), booking_mail_profiles_test_run(array(), $ways), 'e-mail alone, and nobody to mail');
	pg_assert_same(array(array('mail', 'text'), array('text')), booking_mail_profiles_test_run(array('texts' => true), $ways), 'both');
	pg_assert_same(array(array('text'), array('text')), booking_mail_profiles_test_run(array('texts' => true, 'profiles' => array('booking_rescheduled' => '0')), $ways), 'a text alone');
	pg_assert_same(array(array('flow'), array()), booking_mail_profiles_test_run(array('flows' => array('booking.rescheduled')), $ways), 'a flow alone');
	pg_assert_same(array(array('mail'), array()), booking_mail_profiles_test_run(array('flows' => array('booking.rescheduled'), 'profiles' => array('booking_rescheduled' => '1')), $ways), 'a flow beside a profile');
}

function test_booking_mail_profiles_reach_who_they_may()
{
	$yes = function () {
		return true;
	};
	$no = function () {
		return false;
	};
	$never = function () {
		throw new RuntimeException('not asked');
	};
	$profile = array('format' => 'plain_text', 'purpose' => 'transactional', 'page_name' => null);

	pg_assert_true(pg_booking_mail_profiles_reach(array($profile), $never));
	pg_assert_true(pg_booking_mail_profiles_reach(array(array('purpose' => 'commercial') + $profile), $yes));
	pg_assert_false(pg_booking_mail_profiles_reach(array(array('purpose' => 'commercial') + $profile), $no), 'a commercial one leaves out who opted out');
	pg_assert_true(pg_booking_mail_profiles_reach(array(array('purpose' => 'commercial') + $profile, $profile), $never), 'the other one writes');
	pg_assert_false(pg_booking_mail_profiles_reach(array(array('format' => 'html') + $profile), $never), 'its page is gone');
	pg_assert_false(pg_booking_mail_profiles_reach(array(), $never));
}

// The stored words are the built-in ones of one language: another reader
// gets their own language's. Words the site changed stay.
function test_booking_mail_words_follow_the_reader()
{
	foreach (pg_booking_mail_actions() as $action) {
		$words = array();

		foreach (array('en', 'de', 'tr') as $code) {
			$words[$code] = pg_tr_hold_language($code, function () use ($action) {
				return pg_booking_mail_words($action);
			}) + array('format' => 'plain_text', 'id' => 4);
		}

		pg_assert_same(3, count(array_unique(array_column($words, 'body'))), $action . ': three languages');

		foreach ($words as $stored) {
			$read = pg_tr_hold_language('de', function () use ($action, $stored) {
				return pg_booking_mail_words_read($action, array('body' => str_replace("\n", "\r\n", $stored['body'])) + $stored);
			});
			ksort($read);
			$german = $words['de'];
			ksort($german);
			pg_assert_same($german, $read, $action);
		}

		$own = array('body' => $words['en']['body'] . "\n\nSee you!") + $words['en'];
		$page = array('format' => 'html') + $words['en'];
		pg_assert_same(array($own, $page), pg_tr_hold_language('de', function () use ($action, $own, $page) {
			return array(pg_booking_mail_words_read($action, $own), pg_booking_mail_words_read($action, $page));
		}), $action . ': the site\'s own text');

		$sent = str_replace(array('^^booking_service^^', '^^booking_date^^'), array('Haircut (Ann)', '4/11/2026'), $words['de']['subject']);
		pg_assert_same('de', pg_booking_mail_subject_language($action, $sent, array('en', 'fr', 'de')), 'a sent mail is known by its subject');
		pg_assert_same('', pg_booking_mail_subject_language($action, 'See you on Monday', array('en', 'fr', 'de')));
		pg_assert_contains('(Ann)', pg_booking_mail_subject($words['de']['subject'], 'Ann'), 'the person is named');
	}

	foreach (array('includes/fn/booking_messages.php', 'includes/fn/booking_link_again.php', 'includes/fn/campaign_present_text.php') as $file) {
		pg_assert_contains('pg_booking_mail_words_read(', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// Every screen has words of its own for each case, and only the one where
// nobody tells the customer sends the reader to the messages.
function test_booking_messages_are_said_as_they_go()
{
	$cases = array(array('mail'), array('text'), array('mail', 'text'), array('flow'), array());

	foreach (array('pg_booking_message_ahead_text', 'pg_booking_message_told_text') as $text) {
		pg_assert_same(5, count(array_unique(array_map($text, $cases))), $text);
	}

	pg_assert_same(lang('The customer is told by e-mail.'), pg_booking_message_ahead_text(array('mail')));
	pg_assert_same(lang('The customer is told by text message.'), pg_booking_message_ahead_text(array('text')));
	pg_assert_same(lang('A text message to the customer is on its way.'), pg_booking_message_told_text(array('text')));
	pg_assert_same(pg_booking_message_told_text(array('text')), pg_booking_message_told_text(array('text', 'flow')), 'a text says more than a flow');
	pg_assert_same(lang('No e-mail or text message was sent to the customer. Please tell them yourself.'), pg_booking_message_told_text(array()));

	$links = pg_test_php_run('
		function pg_settings_link($key, $row) { return "settings#" . $key . "/" . $row; }
		function pg_settings_may_open($key, $user) { return $user["role"] < 3; }
		function h($text) { return htmlspecialchars($text); }
		function lang($text) { return $text; }
		' . pg_test_function_source('pg_booking_messages_link') . '
		echo json_encode(array(
			pg_booking_messages_link(array("mail"), array("role" => 0)),
			pg_booking_messages_link(array(), array("role" => 0)),
			pg_booking_messages_link(array(), array("role" => 3))));');
	pg_assert_same(array('', ' <a href="settings#bookings/pgset-booking-messages">Open the booking messages</a>', ''), $links, 'for who may open the settings');

	pg_assert_same(lang('Your booking has been cancelled.'), pg_booking_manage_cancelled_text(false));
	pg_assert_same(lang('Your booking has been cancelled. An e-mail about it is on its way.'), pg_booking_manage_cancelled_text(true));
}
