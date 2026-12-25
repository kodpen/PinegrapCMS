<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the operations alerts' text and recipients
 * (includes/fn/ops_alerts.php): an alert's detail carries no server path and
 * no full address, and the Backup Manager's link goes only to an enabled
 * account the backup rule allows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A PHP error line names the file under the install: the bell and the mail
// say it relative to the software directory, never the server's full path.
function test_ops_alerts_hunt_scrub_cuts_install_paths()
{
	$roots = array('/home/acme/public_html/pinegrap', '/home/acme/public_html');

	pg_assert_same(
		'Undefined index: x in includes/fn/cart.php on line 12',
		pg_ops_alert_scrub('Undefined index: x in /home/acme/public_html/pinegrap/includes/fn/cart.php on line 12', $roots)
	);

	pg_assert_same(
		'fopen(custom/feed.xml): Failed to open stream',
		pg_ops_alert_scrub('fopen(/home/acme/public_html/custom/feed.xml): Failed to open stream', $roots)
	);

	// A Windows install's backslashes are cut the same way.
	pg_assert_same(
		'in includes\\fn\\cart.php',
		pg_ops_alert_scrub('in C:\\sites\\acme\\pinegrap\\includes\\fn\\cart.php', array('C:\\sites\\acme\\pinegrap'))
	);

	// A root that is only a prefix of another folder's name is left alone.
	pg_assert_same(
		'/home/acme/public_html_old/x.php',
		pg_ops_alert_scrub('/home/acme/public_html_old/x.php', $roots)
	);
}

// An address in an error keeps its scheme and host: a token in the query or
// a password before the host never reaches the bell or the mail.
function test_ops_alerts_hunt_scrub_masks_addresses()
{
	pg_assert_same(
		'Upload to ftp://backup.example.com/… failed',
		pg_ops_alert_scrub('Upload to ftp://bob:s3cret@backup.example.com/site/x.zip failed', array())
	);

	pg_assert_same(
		'cURL error 28 for https://api.example.com/…',
		pg_ops_alert_scrub('cURL error 28 for https://api.example.com/v1?key=SECRET', array())
	);

	pg_assert_same('Nothing to cut here.', pg_ops_alert_scrub('Nothing to cut here.', array()));
}

// The stored detail is scrubbed before it is cut to the row's length.
function test_ops_alerts_hunt_clean_detail_scrubs()
{
	$detail = pg_ops_alert_clean_detail('Failed in ' . PG_FUNCTIONS_DIR . '/includes/fn/x.php at https://h.example.com/a?t=1');

	pg_assert_same('Failed in includes/fn/x.php at https://h.example.com/…', $detail);
}

// The roots cut are the software directory and the folder that holds it.
function test_ops_alerts_hunt_detail_roots()
{
	$roots = pg_ops_alert_detail_roots();

	pg_assert_true(in_array(rtrim(PG_FUNCTIONS_DIR, '/\\'), $roots, true));
	pg_assert_true(in_array(dirname(rtrim(PG_FUNCTIONS_DIR, '/\\')), $roots, true));
}

// A disabled account's address gets the alert without the Backup Manager's
// link: its role is not read for the rule.
function test_ops_alerts_hunt_recipient_roles_skip_disabled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');

	pg_assert_true(preg_match('/SELECT user_role FROM user WHERE " \. pg_email_address_sql\(\'user_email\', \$address\) \. pg_user_enabled_sql\(\)/', $source) === 1);
}
