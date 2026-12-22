<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of an application key that sends e-mail
 * under its own permission found: Application Access's "Send e-mail without
 * approval" row on a site whose Workspace is off, and its Turkish label.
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

function app_key_mail_send_hunt_function($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));
}

// Mail is read and answered with the Workspace off (ws_mail_on()), and a key
// then holds "Send e-mail" through the mail module and passes the send gate
// on its stored mailboxes. The mailbox list asked WORKSPACE_ENABLED, so the
// row was never drawn there: a key could not be allowed, and one allowed
// before the Workspace was switched off kept sending with no row to turn it
// off. The list follows the mail gate now.
function test_app_key_mail_send_row_follows_the_mail_gate()
{
	$list = app_key_mail_send_hunt_function('includes/api/app_mail_send_view.php', 'api_app_mail_send_box_list');

	pg_assert_true($list !== '', 'the list is there');
	pg_assert_contains('ws_mail_on()', $list, 'asks the mail gate');
	pg_assert_false(strpos($list, 'WORKSPACE_ENABLED') !== false, 'not the Workspace switch');
	pg_assert_false(strpos($list, 'ws_enabled()') !== false, 'not the Workspace module');
}

// "Onaysız e-posta gönderme" reads in Turkish as the order "do not send
// e-mail without approval", the opposite of what turning the switch on does.
function test_app_key_mail_send_turkish_label_reads_as_a_permission()
{
	$tr = json_decode((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local/tr/s.json'), true);
	$label = is_array($tr) ? (string) ($tr['Send e-mail without approval'] ?? '') : '';

	pg_assert_true($label !== '', 'translated');
	pg_assert_false((bool) preg_match('/gönderme$/u', $label), 'not a prohibition: ' . $label);
}
