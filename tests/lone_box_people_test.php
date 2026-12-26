<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list of people who ticked a lone e-mail consent box on a
 * designed form and were never subscribed (includes/fn/lone_box_people.php):
 * who is on it, what a press keeps, how long, and what the readers of the
 * consent log see of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function _lone_box_why(array $facts, $at = 1000)
{
	$facts += array('ticks' => array(array('form_id' => 7, 'at' => $at, 'refusal' => '')), 'done' => 0, 'subscribed' => false, 'answer' => null, 'no' => false, 'iys_no' => false, 'blocked' => false);

	return pg_lone_box_decide($facts)['why'];
}

function test_lone_box_people_later_answer_wins()
{
	$answer = function ($status, $at) { return array('status' => $status, 'created_at' => $at); };

	pg_assert_same('', _lone_box_why(array()), 'never asked again: on the list');
	pg_assert_same('done', _lone_box_why(array('subscribed' => true)));
	pg_assert_same('refused', _lone_box_why(array('answer' => $answer('refused', 1001), 'no' => true)), 'unsubscribed or erased since');
	pg_assert_same('refused', _lone_box_why(array('answer' => $answer('refused', 1000))), 'the same second: the no');
	pg_assert_same('answered', _lone_box_why(array('answer' => $answer('granted', 1001))));
	pg_assert_same('', _lone_box_why(array('answer' => $answer('refused', 999), 'no' => true)), 'the tick came after that no');
	pg_assert_same('refused', _lone_box_why(array('no' => true)), 'a no nobody knows the day of');
	pg_assert_same('refused', _lone_box_why(array('answer' => $answer('granted', 500), 'no' => true)), 'switched off since, on a day nobody knows');
	pg_assert_same('refused', _lone_box_why(array('iys_no' => true)));
	pg_assert_same('blocked', _lone_box_why(array('blocked' => true)));
	pg_assert_same('refused', _lone_box_why(array('blocked' => true, 'no' => true)), 'counted once');
}

function test_lone_box_people_newest_tick_counts()
{
	$tick = function ($form_id, $at, $refusal = '') { return array('form_id' => $form_id, 'at' => $at, 'refusal' => $refusal); };
	$facts = array('ticks' => array($tick(7, 100), $tick(9, 300), $tick(8, 200), $tick(12, 400, 'other')), 'done' => 0, 'subscribed' => false, 'answer' => null, 'no' => false, 'iys_no' => false, 'blocked' => false);

	pg_assert_same(9, pg_lone_box_decide($facts)['tick']['form_id'], 'the newest of their own');
	pg_assert_same('done', pg_lone_box_decide(array('done' => 9) + $facts)['why'], 'the older ones go with it');
	pg_assert_same('', pg_lone_box_decide(array('done' => 8) + $facts)['why'], 'ticked again since');
	pg_assert_same('other', pg_lone_box_decide(array('ticks' => array($tick(12, 400, 'other'))) + $facts)['why']);
}

function test_lone_box_people_tick_of_that_person()
{
	$row = array('held' => 5, 'email_address' => 'Ann@Example.org ', 'typed' => 0, 'sender_email' => null, 'sender_contact_email' => null);

	pg_assert_same('', pg_lone_box_tick_refusal($row, 'ann@example.org'));
	pg_assert_same('', pg_lone_box_tick_refusal($row, ''), 'a form that asks no address');
	pg_assert_same('moved', pg_lone_box_tick_refusal($row, 'old@example.org'));
	pg_assert_same('moved', pg_lone_box_tick_refusal(array('held' => null, 'email_address' => null) + $row, 'ann@example.org'), 'the contact is gone');
	pg_assert_same('moved', pg_lone_box_tick_refusal(array('email_address' => '') + $row, ''));
	pg_assert_same('other', pg_lone_box_tick_refusal(array('typed' => 1) + $row, 'ann@example.org'), 'staff typed it in');
	pg_assert_same('other', pg_lone_box_tick_refusal(array('sender_email' => 'bob@example.org') + $row, 'ann@example.org'));
	pg_assert_same('', pg_lone_box_tick_refusal(array('sender_email' => 'bob@example.org', 'sender_contact_email' => 'ann@example.org') + $row, 'ann@example.org'));
}

function test_lone_box_people_consent_line()
{
	$row = pg_consent_log_row(pg_lone_box_event(array('form_id' => 1234, 'email' => 'ann@example.org', 'contact_id' => 5, 'at' => 1000, 'ip' => '203.0.113.7')), 9999);

	pg_assert_same(array('granted', 'form:1234', 1000, 5, '203.0.113.7', ''), array($row['status'], $row['source'], $row['created_at'], $row['contact_id'], $row['ip'], $row['user_agent']), 'the day of the tick, not today');
	pg_assert_same(1234, pg_consent_log_submission('form:1234'));

	foreach (array('form', 'form:', 'form:0', 'form:12a', 'panel', 'form:-1') as $source) {
		pg_assert_same(0, pg_consent_log_submission($source), $source);
	}

	pg_assert_same(true, pg_consent_log_source_valid('form'));
	pg_assert_same('source', pg_consent_log_row(array('channel' => 'email', 'purpose' => 'marketing', 'status' => 'granted', 'source' => 'form:0', 'contact_id' => 1)));
}

// The trail's line holds who and today by itself, and no address.
function test_lone_box_people_trail_line()
{
	$keep = pg_test_function_source('pg_lone_box_keep');

	foreach (array("'form_id'", "'contact_id'", "'channel'", "'ticked_at'", "'consent_id'") as $field) {
		pg_assert_contains($field, $keep);
	}

	pg_assert_false(strpos($keep, 'email\']') !== false, 'no address');

	$query = preg_replace('/\s+/', ' ', pg_audit_retention_delete_query(200, 100, 10));
	pg_assert_contains("AND NOT ((entity_type = 'ticked_consent') AND ( EXISTS (SELECT 1 FROM forms WHERE forms.id = audit_log.entity_id) OR EXISTS (SELECT 1 FROM consent_log WHERE consent_log.source = CONCAT('form:', audit_log.entity_id)) ))", $query, 'half of the proof outlives the years');
	pg_assert_contains('pg_lone_box_forget($scope);', pg_test_function_source('pg_privacy_erase'), 'an erasure takes it away');
	pg_assert_contains("DELETE FROM audit_log WHERE (entity_type = 'ticked_consent')", pg_test_function_source('_pg_lone_box_forget'));
}

// Staff's own address and browser are not the person's.
function test_lone_box_people_mail_asked_by_staff()
{
	pg_assert_contains("\$person['group_id'], true)", pg_test_function_source('pg_lone_box_ask'));
	pg_assert_contains("\$by_staff ? array('ip' => '', 'user_agent' => '')", pg_test_function_source('pg_fs_hold_submission'));
}

function test_lone_box_people_words()
{
	pg_assert_same(array('1 refused or unsubscribed', '3 whose form somebody else filled in'), pg_lone_box_reasons(array('other' => 3, 'refused' => 1, 'blocked' => 0)));
	pg_assert_same('', pg_lone_box_left_html(array()));

	$texts = pg_lone_box_result_texts(array('subscribed' => 2, 'asked' => 1, 'failed' => 1));
	pg_assert_same('2 people were subscribed.', $texts['notices'][0]);
	pg_assert_same(2, count($texts['notices']));
	pg_assert_same(1, count($texts['errors']));
	pg_assert_same('', pg_lone_box_views_html(false, 0), 'no second view while nobody is set aside');
}

// Submitted Forms asks one read of a site without such a box.
function test_lone_box_people_entry_is_cheap()
{
	$waiting = pg_test_function_source('pg_lone_box_waiting');

	pg_assert_true(strpos($waiting, 'if (!$fields)') < strpos($waiting, 'pg_lone_box_read('));
	pg_assert_contains('LIMIT " . PG_LONE_BOX_WINDOW', pg_test_function_source('pg_lone_box_read'));
}
