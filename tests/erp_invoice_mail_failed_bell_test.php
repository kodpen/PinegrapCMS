<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell notice of automatic invoice e-mails that did not leave
 * (erp_alert_invoice_mail_failed(), includes/erp/alerts.php): one names its
 * customer, several ring once, and who sees it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

function test_erp_invoice_mail_failed_one_keeps_its_invoice()
{
	$notice = erp_alert_invoice_mail_notice(array(41), null, false, 1798790400);

	pg_assert_same(array('joins' => false, 'title' => '1', 'form_id' => 41, 'timestamp' => 1798790400), $notice);
}

function test_erp_invoice_mail_failed_a_run_rings_once()
{
	$notice = erp_alert_invoice_mail_notice(range(1, 100), null, false, 1798790400);

	pg_assert_same('100', $notice['title']);
	pg_assert_same('', $notice['form_id'], 'no single invoice to open');
}

// A mail server that stays down: each run joins the notice before it.
function test_erp_invoice_mail_failed_later_runs_join()
{
	$now = 1798790400;
	$last = array('title' => '1', 'form_id' => '41', 'timestamp' => $now);

	$notice = erp_alert_invoice_mail_notice(array(42, 43, 44), $last, false, $now + 3600);
	pg_assert_same(array('joins' => true, 'title' => '4', 'form_id' => '', 'timestamp' => $now + 3600), $notice);

	$notice = erp_alert_invoice_mail_notice(array(45), array('title' => '4', 'form_id' => '', 'timestamp' => $now), false, $now + 60);
	pg_assert_same('5', $notice['title'], 'a count goes on');

	pg_assert_false(erp_alert_invoice_mail_notice(array(46), $last, true, $now + 3600)['joins'], 'a read one is left after an hour');
	pg_assert_false(erp_alert_invoice_mail_notice(array(46), $last, false, $now + 86400)['joins'], 'the next day tells again');
}

function test_erp_invoice_mail_failed_words()
{
	$words = erp_notice_invoice_mail_words(array('title' => '1', 'form_id' => '41'), array('full_number' => 'RE-2027-7', 'customer' => 'Müller & Söhne GmbH'));

	pg_assert_contains('Müller &amp; Söhne GmbH', $words['description'], 'the customer, escaped');
	pg_assert_contains('RE-2027-7', $words['description']);
	pg_assert_same('edit_erp_invoice.php?id=41', $words['url']);

	$words = erp_notice_invoice_mail_words(array('title' => '100', 'form_id' => ''), null);
	pg_assert_contains('100', $words['description']);
	pg_assert_same('erp_invoices.php', $words['url']);

	pg_assert_same('', erp_notice_invoice_mail_words(array('title' => '1', 'form_id' => '41'), null)['description'], 'an invoice that is gone');
}

// Who sees the two kinds of notice, read in a PHP process of its own:
// ERP_ENABLED can be defined once, and the runner has Accounting off.
function erp_invoice_mail_failed_seen($erp_on)
{
	$script = <<<'PHP'
error_reporting(E_ALL);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('ERP_ENABLED', $argv[2] === '1');
require PG_FUNCTIONS_DIR . '/includes/notifications.php';
$invoice = array('action' => 'mail_failed', 'form_id' => '41', 'order_total' => 'erp_invoice');
$queue = array('action' => 'mail_failed', 'form_id' => '7', 'order_total' => 'anna@example.test');
$clerk = array('id' => 5, 'role' => 3, 'manage_erp' => true);
$editor = array('id' => 6, 'role' => 3, 'manage_erp' => false);
$manager = array('id' => 1, 'role' => 2, 'manage_erp' => true);
echo json_encode(array(
	'invoice' => array(pg_notification_visible($invoice, $clerk), pg_notification_visible($invoice, $editor), pg_notification_visible($invoice, $manager)),
	'queue' => array(pg_notification_visible($queue, $clerk), pg_notification_visible($queue, $editor), pg_notification_visible($queue, $manager)),
));
PHP;

	return shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($script) . ' -- ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . ($erp_on ? '1' : '0') . ' 2>&1');
}

// For whoever may use the ERP; the mail queue's own notices stay with
// managers.
function test_erp_invoice_mail_failed_readers()
{
	if (!function_exists('shell_exec') || (PHP_BINARY === '')) {
		return;
	}

	pg_assert_same('{"invoice":[true,false,true],"queue":[false,false,true]}', erp_invoice_mail_failed_seen(true), 'clerk with the ERP, editor without, manager');
	pg_assert_same('{"invoice":[false,false,false],"queue":[false,false,true]}', erp_invoice_mail_failed_seen(false), 'Accounting off');
}
