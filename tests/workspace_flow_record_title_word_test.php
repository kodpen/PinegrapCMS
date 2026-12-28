<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for {{record_title}} of a flow whose owner may not read the record,
 * or whose record has no name (ws_events_fill_values(),
 * ws_events_own_values() in includes/workspace/watch.php, ws_scheduled_fill()
 * in includes/workspace/scheduled.php): the kind's own word stands in its
 * place, and nothing more than the kind is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgFlowRecordTitle {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	class Site
	{
		/** "type:id" => array(label, known); a record not named is gone. */
		public static $refs = array();
		public static $reads_channel = true;
		public static $sees = true;
	}

	function db_item($sql) { return null; }
	function db_value($sql) { return null; }
	function ws_channel($id) { return ($id > 0) ? array('id' => $id, 'name' => 'Board room', 'kind' => 'private') : null; }
	function ws_can_read_channel($viewer, $channel) { return Site::$reads_channel; }
	function ws_events_creator_sees($user_id, $event, $payload) { return Site::$sees; }
	function ws_channel_filled($viewer, $id) { return ''; }

	function ws_events_catalog()
	{
		$out = array();

		foreach (array('customer.consent_changed' => 'contact', 'whatsapp.received' => 'contact', 'order.created' => 'order', 'form.paid' => 'form',
			'calendar_event.reserved' => 'calendar_event', 'campaign.sent' => '', 'workspace.task.completed' => 'task',
			'workspace.approval.decided' => 'approval', 'workspace.mail.received' => 'channel', 'workspace.guest.message' => 'channel',
			'workspace.flow.run.failed' => 'channel') as $event => $record) {
			$out[$event] = array('label' => $event, 'record' => $record);
		}

		return $out;
	}

	function ws_refs_resolve($viewer, $tokens)
	{
		$out = array();

		foreach ($tokens as $token) {
			$key = $token['type'] . ':' . $token['id'];

			if (isset(Site::$refs[$key])) {
				$out[$key] = array('label' => Site::$refs[$key][0], 'known' => Site::$refs[$key][1], 'url' => '/panel/' . $token['id']);
			}
		}

		return $out;
	}
}

namespace {

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
	require_once(__DIR__ . '/helpers/source_reader.php');
	require_once(__DIR__ . '/helpers/function_text.php');

	// The text of a box, filled for an owner on a site with these records.
	function flow_record_title_word_test_fill($text, $event, $payload, $refs = array(), $language = '')
	{
		\PgFlowRecordTitle\Site::$refs = $refs;

		if (!function_exists('PgFlowRecordTitle\ws_scheduled_fill')) {
			$own = array('db_item', 'db_value', 'ws_channel', 'ws_can_read_channel', 'ws_events_creator_sees', 'ws_channel_filled', 'ws_events_catalog', 'ws_refs_resolve');
			eval('namespace PgFlowRecordTitle; ' . implode("\n", pg_test_functions_followed(array('ws_scheduled_fill', 'ws_events_fill_values'), $own)));
		}

		$context = array('viewer' => array('id' => 7, 'member' => true), 'event' => $event, 'event_payload' => $payload);
		$fill = function () use ($text, $context) {
			return \PgFlowRecordTitle\ws_scheduled_fill($text, $context);
		};

		return ($language !== '') ? pg_tr_hold_language($language, $fill) : $fill();
	}

	function test_flow_record_title_word_of_a_withheld_name()
	{
		$payload = array('id' => 12);
		$secret = array('contact:12' => array('Deniz Kaya', false), 'order:12' => array('Order #1003', false), 'form:12' => array('Entry of Deniz', false));

		pg_assert_same('Call a contact', flow_record_title_word_test_fill('Call {{record_title}}', 'customer.consent_changed', $payload, $secret));
		pg_assert_same('Prepare an order', flow_record_title_word_test_fill('Prepare {{record_title}}', 'order.created', $payload, $secret), 'no order number');
		pg_assert_same('Handle: a form', flow_record_title_word_test_fill('Handle: {{record_title}}', 'form.paid', $payload, $secret));
		pg_assert_same('Done: a task', flow_record_title_word_test_fill('Done: {{record_title}}', 'workspace.task.completed', $payload, array('task:12' => array('Secret task', false))));
	}

	// Withheld, deleted since, or no contact found at all: one answer.
	function test_flow_record_title_word_tells_nothing_of_the_record()
	{
		$said = 'Call a contact';

		pg_assert_same($said, flow_record_title_word_test_fill('Call {{record_title}}', 'whatsapp.received', array('contact_id' => 12), array('contact:12' => array('Deniz Kaya', false))), 'withheld');
		pg_assert_same($said, flow_record_title_word_test_fill('Call {{record_title}}', 'whatsapp.received', array('contact_id' => 12)), 'gone');
		pg_assert_same($said, flow_record_title_word_test_fill('Call {{record_title}}', 'whatsapp.received', array('contact_id' => 0)), 'nobody has the number');
		pg_assert_same('|||', flow_record_title_word_test_fill('{{record_link}}|{{customer}}|{{record_status}}|{{amount}}', 'customer.consent_changed', array('id' => 12), array('contact:12' => array('Deniz Kaya', false))), 'the rest stays empty');
	}

	// A record its owner reads: its label, whatever that is; a missing one
	// takes the word.
	function test_flow_record_title_word_of_a_record_read()
	{
		pg_assert_same('Call Deniz Kaya', flow_record_title_word_test_fill('Call {{record_title}}', 'customer.consent_changed', array('id' => 12), array('contact:12' => array('Deniz Kaya', true))));
		pg_assert_same('Call Contact', flow_record_title_word_test_fill('Call {{record_title}}', 'customer.consent_changed', array('id' => 12), array('contact:12' => array('Contact', true))), 'a contact without a name keeps its label');
		pg_assert_same('Prepare a calendar event', flow_record_title_word_test_fill('Prepare {{record_title}}', 'calendar_event.reserved', array('id' => 12), array('calendar_event:12' => array('', true))), 'no name');
		pg_assert_same('iPhone day is near', flow_record_title_word_test_fill('{{record_title}} is near', 'calendar_event.reserved', array('id' => 12), array('calendar_event:12' => array('iPhone day', true))), 'a name keeps its letters');
	}

	function test_flow_record_title_word_of_the_workspace_events()
	{
		$channel = array('channel:3' => array('Board room', false));
		$mail = array('channel_id' => 3, 'subject' => 'My parcel');

		pg_assert_same('Handle My parcel', flow_record_title_word_test_fill('Handle {{record_title}}', 'workspace.mail.received', $mail, $channel));
		pg_assert_same('Handle a message', flow_record_title_word_test_fill('Handle {{record_title}}', 'workspace.mail.received', array('subject' => '') + $mail, $channel), 'no subject');
		pg_assert_same('Settled: Buy a desk', flow_record_title_word_test_fill('Settled: {{record_title}}', 'workspace.approval.decided', array('channel_id' => 3, 'title' => 'Buy a desk'), $channel));

		\PgFlowRecordTitle\Site::$reads_channel = false;
		pg_assert_same('Handle a message', flow_record_title_word_test_fill('Handle {{record_title}}', 'workspace.mail.received', $mail, $channel), 'withheld');
		pg_assert_same('Settled: an approval request', flow_record_title_word_test_fill('Settled: {{record_title}}', 'workspace.approval.decided', array('channel_id' => 3, 'title' => 'Buy a desk'), $channel));
		\PgFlowRecordTitle\Site::$reads_channel = true;

		$failed = array('flow_name' => 'Payroll', 'flow_id' => 2, 'run_id' => 5, 'channel_id' => 3);
		pg_assert_same('The flow Payroll', flow_record_title_word_test_fill('The flow {{record_title}}', 'workspace.flow.run.failed', $failed, $channel));
		\PgFlowRecordTitle\Site::$sees = false;
		pg_assert_same('Look at a flow', flow_record_title_word_test_fill('Look at {{record_title}}', 'workspace.flow.run.failed', $failed, $channel));
		\PgFlowRecordTitle\Site::$sees = true;
	}

	// No record, no word: an event about none, a run no event started.
	function test_flow_record_title_word_without_a_record()
	{
		pg_assert_same('About: ', flow_record_title_word_test_fill('About: {{record_title}}', 'campaign.sent', array('id' => 1)));
		pg_assert_same('About: ', flow_record_title_word_test_fill('About: {{record_title}}', '', array()));
	}

	function test_flow_record_title_word_opens_a_sentence()
	{
		$fill = function ($text, $language = '') {
			return flow_record_title_word_test_fill($text, 'customer.consent_changed', array('id' => 12), array('contact:12' => array('Deniz Kaya', false)), $language);
		};

		pg_assert_same('A contact no longer wants our messages: check the lists', $fill('{{record_title}} no longer wants our messages: check the lists'));
		pg_assert_same("Hello. A contact left.\nA contact, a contact", $fill("Hello. {{record_title}} left.\n{{record_title}}, {{record_title}}"));
		pg_assert_same('Bir kişi artık iletilerimizi istemiyor: listeler denetlenecek', $fill('{{record_title}} artık iletilerimizi istemiyor: listeler denetlenecek', 'tr'));
		pg_assert_same('Aranacak: bir kişi', $fill('Aranacak: {{record_title}}', 'tr'));
	}

	// Every catalogue event that names a record's kind has a word for it.
	function test_flow_record_title_word_of_every_event()
	{
		preg_match_all("/'([a-z_.]+)'(?:\]\s*=|\s*=>)\s*array\('label'[^\n]*?'record'\s*=>\s*'([a-z_]*)'/", pg_test_function_source('ws_events_catalog'), $events, PREG_SET_ORDER);
		pg_assert_true(count($events) > 50);

		foreach ($events as $event) {
			$word = ws_events_title_word($event[1], '', $event[2]);
			pg_assert_same($event[2] === '', $word === '', $event[1]);
			pg_assert_true($word !== lang('a record'), $event[1] . ' has a word of its own');
		}
	}

	// The word tells the kind the record's tag already tells.
	function test_flow_record_title_word_is_the_tags_own()
	{
		foreach (array('contact', 'order', 'product', 'form', 'booking', 'invoice') as $kind) {
			pg_assert_same(ws_tag_neutral_label($kind, 5), ws_events_title_word('any.event', $kind, 'page'), $kind);
		}
	}

	// The conditions, value boxes and assistant jobs of a flow read other
	// values, so no condition meets the word.
	function test_flow_record_title_word_reaches_texts_only()
	{
		foreach (array('ws_step_trigger_values', 'ws_step_trigger_values_for', 'ws_step_run_values') as $function) {
			$source = pg_test_function_source($function);
			pg_assert_false(strpos($source, 'ws_scheduled_fill(') !== false, $function);
			pg_assert_false(strpos($source, 'ws_events_fill_values(') !== false, $function);
		}
	}
}
