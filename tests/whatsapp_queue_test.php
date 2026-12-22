<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the WhatsApp queue (whatsapp_outbox, includes/fn/whatsapp.php):
 * the row a queued template message gets, what refuses it, the reasons a
 * claimed row is not sent, how a send's answer becomes the row's state, the
 * migration step and the general job's pass. No database and no call to Meta.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

function whatsapp_queue_test_template($changes = array())
{
	return $changes + array(
		'name'       => 'order_received',
		'language'   => 'tr',
		'category'   => 'UTILITY',
		'components' => array(array('type' => 'body', 'parameters' => array(array('type' => 'text', 'text' => '438')))),
		'id'         => 7,
	);
}

function test_whatsapp_queue_row_shape()
{
	$row = pg_whatsapp_queue_row('0532 123 45 67', whatsapp_queue_test_template(), array(
		'kind'       => 'order',
		'reference'  => 'order:438:received',
		'contact_id' => 12,
	), 1000);

	pg_assert_same('905321234567', $row['recipient'], 'national number read as a Turkish mobile');
	pg_assert_same('queued', $row['status'], 'queued');
	pg_assert_same(1000, $row['send_after'], 'due now');
	pg_assert_same(0, $row['expires_at'], 'no expiry');
	pg_assert_same('order:438:received', $row['reference'], 'reference kept');
	pg_assert_same(12, $row['contact_id'], 'contact');
	pg_assert_same(7, $row['template_id'], 'template row');
	pg_assert_same('UTILITY', $row['category'], 'category');
	pg_assert_same('[{"type":"body","parameters":[{"type":"text","text":"438"}]}]', $row['payload'], 'components as JSON');

	$row = pg_whatsapp_queue_row('+44 7700 900123', whatsapp_queue_test_template(array('category' => 'marketing', 'components' => null)), array('kind' => 'flow'), 1000);
	pg_assert_same('447700900123', $row['recipient'], 'international number');
	pg_assert_same('MARKETING', $row['category'], 'category upper-cased');
	pg_assert_same('[]', $row['payload'], 'no components');
	pg_assert_same(null, $row['reference'], 'no reference');
}

function test_whatsapp_queue_row_refusals()
{
	$refused = function ($to, $template, $options) {
		$row = pg_whatsapp_queue_row($to, $template, $options + array('kind' => 'order'), 1000);
		return isset($row['error']) && (count($row) === 1);
	};

	pg_assert_true($refused('abc', whatsapp_queue_test_template(), array()), 'no number');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(array('name' => 'Order Received')), array()), 'name with capitals and a space');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(array('name' => '')), array()), 'empty name');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(array('language' => 'turkish')), array()), 'language not a code');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(array('category' => 'SERVICE')), array()), 'unknown category');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(array('components' => array(str_repeat('x', 70000)))), array()), 'payload too large');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(), array('kind' => '')), 'no kind');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(), array('kind' => 'Order received')), 'kind not a name');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(), array('reference' => 'order 438')), 'reference with a space');
	pg_assert_true($refused('05321234567', whatsapp_queue_test_template(), array('send_after' => 2000, 'expires_at' => 2000)), 'expires before it is due');

	$row = pg_whatsapp_queue_row('05321234567', whatsapp_queue_test_template(array('language' => 'en_US')), array('kind' => 'order', 'send_after' => 500, 'expires_at' => 5000), 1000);
	pg_assert_same(1000, $row['send_after'], 'a past send_after is now');
	pg_assert_same(5000, $row['expires_at'], 'expiry kept');
}

function test_whatsapp_queue_refusal_at_send()
{
	$app = array(
		'enabled' => true, 'app_id' => '1234567890123', 'app_secret' => 'secret', 'token' => 'token',
		'phone_number_id' => '106540352242922', 'account_id' => '102290129340398',
	);
	$row = array('category' => 'UTILITY', 'payload' => '[]');

	pg_assert_same(null, pg_whatsapp_queue_refusal($row, $app, false), 'utility needs no consent');
	pg_assert_same(null, pg_whatsapp_queue_refusal(array('category' => 'MARKETING') + $row, $app, true), 'marketing with consent');

	$refusal = pg_whatsapp_queue_refusal(array('category' => 'MARKETING') + $row, $app, false);
	pg_assert_true(is_array($refusal) && !$refusal['ok'] && !$refusal['retry'] && !$refusal['uncertain'], 'marketing without consent fails for good');

	$refusal = pg_whatsapp_queue_refusal($row, array('enabled' => false) + $app, true);
	pg_assert_true(is_array($refusal) && !$refusal['retry'], 'switched off fails, never a burst later');

	$refusal = pg_whatsapp_queue_refusal($row, array('token' => '') + $app, true);
	pg_assert_true(is_array($refusal), 'incomplete account');

	$refusal = pg_whatsapp_queue_refusal(array('payload' => '{broken') + $row, $app, true);
	pg_assert_true(is_array($refusal), 'unreadable payload');

	// Queued as utility, but Meta moved its template to marketing since, or
	// the row holds a single-use offer key: the consent is asked as for
	// marketing, and its absence fails the row.
	$refusal = pg_whatsapp_queue_refusal($row, $app, false, true);
	pg_assert_true(is_array($refusal) && !$refusal['ok'] && !$refusal['retry'], 'gated as marketing at the send without consent fails');
	pg_assert_same(null, pg_whatsapp_queue_refusal($row, $app, true, true), 'gated as marketing with consent goes');
}

function test_whatsapp_queue_run_passes_the_marketing_gate()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

	pg_assert_true(strpos($source, 'pg_whatsapp_queue_refusal($row, $app, $consent, $marketing)') !== false,
		'the run hands the marketing gate it computed to the refusal');
}

function test_whatsapp_queue_outcome_follows_the_sms_rules()
{
	$row = array('attempts' => 0, 'send_after' => 1000, 'expires_at' => 0);

	$sent = pg_sms_queue_outcome($row, array('ok' => true, 'id' => 'wamid.HBg', 'code' => '', 'error' => '', 'retry' => false, 'uncertain' => false), 1000);
	pg_assert_same('sent', $sent['status'], 'sent');
	pg_assert_same('wamid.HBg', $sent['provider_id'], 'wamid kept');

	$later = pg_sms_queue_outcome($row, array('ok' => false, 'id' => '', 'code' => '130429', 'error' => 'throughput', 'retry' => true, 'uncertain' => false), 1000);
	pg_assert_same('queued', $later['status'], 'rate limit tried again');
	pg_assert_true($later['send_after'] > 1000, 'later');

	$unknown = pg_sms_queue_outcome($row, array('ok' => false, 'id' => '', 'code' => '', 'error' => 'timeout', 'retry' => false, 'uncertain' => true), 1000);
	pg_assert_same('uncertain', $unknown['status'], 'unknown outcome never sent again by itself');

	$closed = pg_sms_queue_outcome($row, array('ok' => false, 'id' => '', 'code' => '131026', 'error' => 'not a WhatsApp number', 'retry' => false, 'uncertain' => false), 1000);
	pg_assert_same('failed', $closed['status'], 'refused for good');

	$expired = pg_sms_queue_outcome($row, null, 1000);
	pg_assert_same('failed', $expired['status'], 'expired');
	pg_assert_same(0, $expired['attempts'], 'expired without an attempt');
}

function test_whatsapp_queue_wiring()
{
	$migration = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_true(strpos($migration, "upgrade_2026_11_0_whatsapp_outbox();") !== false, 'step called');
	pg_assert_true(strpos($migration, "install_create_table('whatsapp_outbox'") !== false, 'table created with the helper');
	pg_assert_true((bool) preg_match('/UNIQUE KEY uq_reference \(reference\)/', substr($migration, strpos($migration, 'CREATE TABLE whatsapp_outbox'))), 'reference unique');

	$install = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_true(strpos($install, "'whatsapp_outbox',") !== false, 'in get_tables()');

	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_true(strpos($job, 'pg_whatsapp_queue_run(10, 15);') !== false, 'the general job sends');

	pg_assert_true(isset(pg_contact_holders()['whatsapp_outbox']), 'a contact holder');
}

function test_whatsapp_queue_sent_key_touch()
{
	$row = array('key_code_id' => '41', 'contact_id' => '12', 'template_id' => '7');
	$sent = array('status' => 'sent', 'sent_at' => 1800000000);

	pg_assert_same(array('contact_id' => 12, 'template_id' => 7, 'sent_at' => 1800000000),
		pg_whatsapp_queue_sent_touch($row, $sent), 'a sent message with a key is a touch, at its send time');

	pg_assert_same(null, pg_whatsapp_queue_sent_touch($row, array('status' => 'failed', 'sent_at' => 0)), 'a failed message is no touch');
	pg_assert_same(null, pg_whatsapp_queue_sent_touch($row, array('status' => 'uncertain', 'sent_at' => 0)), 'nor one that may have gone');
	pg_assert_same(null, pg_whatsapp_queue_sent_touch($row, array('status' => 'queued', 'sent_at' => 0)), 'nor one still waiting');
	pg_assert_same(null, pg_whatsapp_queue_sent_touch(array('key_code_id' => '0') + $row, $sent), 'no key: no touch');
	pg_assert_same(null, pg_whatsapp_queue_sent_touch(array('contact_id' => '0') + $row, $sent), 'no contact: no cart to find');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
	$enqueue = substr($source, strpos($source, 'function pg_whatsapp_enqueue('));
	$enqueue = substr($enqueue, 0, strpos($enqueue, "\nfunction ", 10));
	pg_assert_true(strpos($enqueue, 'pg_cart_recovery_whatsapp_key_sent') === false, 'queuing a message writes no touch');
}

function test_whatsapp_queue_run_sends_nothing_from_a_demo_site()
{
	// A demonstration site made from a copy of a live one carries its queue
	// and its account; enqueue refuses there, and the send must too.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
	$run = substr($source, strpos($source, 'function pg_whatsapp_queue_run('));
	$run = substr($run, 0, strpos($run, 'SELECT id FROM whatsapp_outbox LIMIT 1'));

	pg_assert_contains("if (!pg_whatsapp_queue_ready() || (function_exists('pg_demo') && pg_demo())) {", $run, 'the run stops on a demo site');
}

// A run that stopped mid-send leaves its row in 'sending'; the next run's
// sweep turns it uncertain. A Workspace answer among them must learn it too,
// or its message reads Waiting to be sent for good and Send again refuses it.
function test_whatsapp_queue_stuck_rows_tell_their_answers()
{
	$now = 1800000000;
	$rows = array(
		array('id' => '5', 'kind' => 'reply', 'status' => 'sending', 'claimed_at' => (string) ($now - 901), 'reference' => 'wsr:41:0'),
		array('id' => '6', 'kind' => 'order', 'status' => 'sending', 'claimed_at' => (string) ($now - 3600), 'reference' => 'order:438:received'),
		array('id' => '7', 'kind' => 'campaign', 'status' => 'sending', 'claimed_at' => (string) ($now - 3600), 'reference' => 'campaign:3:12'),
		array('id' => '8', 'kind' => 'flow', 'status' => 'sending', 'claimed_at' => (string) ($now - 3600), 'reference' => 'flow:9:2'),
		array('id' => '9', 'kind' => 'reply', 'status' => 'sending', 'claimed_at' => (string) ($now - 899), 'reference' => 'wsr:42:0'),
		array('id' => '10', 'kind' => 'reply', 'status' => 'sending', 'claimed_at' => (string) ($now - 900), 'reference' => 'wsr:43:0'),
		array('id' => '11', 'kind' => 'reply', 'status' => 'queued', 'claimed_at' => '0', 'reference' => 'wsr:44:0'),
		array('id' => '12', 'kind' => 'reply', 'status' => 'uncertain', 'claimed_at' => '0', 'reference' => 'wsr:45:0'),
	);

	pg_assert_same(array(
		array('id' => 5, 'reference' => 'wsr:41:0', 'status' => 'uncertain', 'error' => 'it may have gone'),
	), pg_whatsapp_queue_stuck_outcomes($rows, $now, 'it may have gone'),
		'only an answer stuck more than 15 minutes is told, uncertain, with its reference and the reason');

	pg_assert_same(array(), pg_whatsapp_queue_stuck_outcomes(array(), $now, 'x'), 'none stuck: none told');
	pg_assert_same(array(), pg_whatsapp_queue_stuck_outcomes(null, $now, 'x'), 'a failed read: none told');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
	$start = strpos($source, 'function pg_whatsapp_queue_run(');
	$run = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	$read = strpos($run, 'pg_whatsapp_queue_stuck_outcomes(');
	$sweep = strpos($run, "status = 'uncertain',");
	$told = strpos($run, "pg_whatsapp_reply_outcome(\$stuck['id'], \$stuck['reference'], \$stuck['status'], \$stuck['error']);");

	pg_assert_true(($read !== false) && ($sweep !== false) && ($read < $sweep), 'the stuck answers are read before the sweep');
	pg_assert_true(($told !== false) && ($told > $sweep), 'and each is told after it');
}
