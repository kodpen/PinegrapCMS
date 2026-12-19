<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_ops_alert_scrub() (includes/fn/ops_alerts.php): no password,
 * user name, token query or fragment of any scheme:// address reaches an
 * operations alert, whatever its scheme and whatever its password holds, and
 * the text around the address stays as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// '(', ')' and "'" are valid unencoded in a password: the whole user info
// up to the last '@' before the host is cut, not only the part before them.
function test_ops_alerts_scrub_password_with_sub_delims()
{
	pg_assert_same(
		'PHP Warning:  fopen(ftp://files.example.com/…): Failed to open stream',
		pg_ops_alert_scrub('PHP Warning:  fopen(ftp://backup:pa(ss)word@files.example.com/site.zip): Failed to open stream', array())
	);

	pg_assert_same(
		'PHP Warning:  fopen(ftp://files.example.com/…): Failed to open stream',
		pg_ops_alert_scrub("PHP Warning:  fopen(ftp://backup:it's9@files.example.com/site.zip): Failed to open stream", array())
	);

	// An unencoded '@' in the password: the user info ends at the last one.
	pg_assert_same(
		'Upload to sftp://backup.example.com:2222/… failed',
		pg_ops_alert_scrub('Upload to sftp://bob:p@ss@backup.example.com:2222/site/x.zip failed', array())
	);
}

// A scheme outside the common web ones is masked the same way.
function test_ops_alerts_scrub_any_scheme()
{
	pg_assert_same(
		'PHP Warning:  session_start(): Failed to read session data: redis (path: tcp://10.0.0.5:6379/…)',
		pg_ops_alert_scrub('PHP Warning:  session_start(): Failed to read session data: redis (path: tcp://10.0.0.5:6379?auth=S3cretRedis)', array())
	);

	pg_assert_same(
		'connect redis://10.0.0.5:6379 failed',
		pg_ops_alert_scrub('connect redis://default:S3cretRedis@10.0.0.5:6379 failed', array())
	);

	pg_assert_same(
		'rediss://cache.example.com:6380, mongodb+srv://cluster0.example.net/…, postgres://db.example.com/…',
		pg_ops_alert_scrub('rediss://:S3cret@cache.example.com:6380, mongodb+srv://app:S3cret@cluster0.example.net/shop?retryWrites=true, postgres://u:S3cret@db.example.com/shop', array())
	);

	pg_assert_same(
		'amqp://mq.example.com/…',
		pg_ops_alert_scrub('amqp://guest:guest@mq.example.com#S3cret', array())
	);

	// A password with no host after it still never goes out.
	pg_assert_same(
		'memcached://… down',
		pg_ops_alert_scrub('memcached://admin:S3cret@ down', array())
	);
}

// The text around the address stays: a closing bracket and a sentence's
// full stop are not part of it.
function test_ops_alerts_scrub_keeps_surrounding_text()
{
	pg_assert_same(
		'Feed failed [https://api.example.com/…].',
		pg_ops_alert_scrub('Feed failed [https://api.example.com/v1?key=SECRET].', array())
	);

	pg_assert_same(
		'cURL error 28 for https://api.example.com/….',
		pg_ops_alert_scrub('cURL error 28 for https://api.example.com/v1?key=SECRET.', array())
	);

	pg_assert_same(
		'Mirror (https://mirror.example.com) is down.',
		pg_ops_alert_scrub('Mirror (https://mirror.example.com) is down.', array())
	);

	pg_assert_same(
		'IPv6 store s3://[2001:db8::5]:9000/… refused',
		pg_ops_alert_scrub('IPv6 store s3://KEY:SECRET@[2001:db8::5]:9000/bucket refused', array())
	);
}

// Words that only name a protocol, and a scheme with no host, are no address.
function test_ops_alerts_scrub_leaves_plain_words()
{
	foreach (array(
		'The https service is down.',
		'mysql server has gone away',
		's3 bucket not reachable',
		'Enter an address starting with https:// first.',
		'Use the redis:// scheme.',
	) as $text) {
		pg_assert_same($text, pg_ops_alert_scrub($text, array()));
	}
}

// A root is cut only where a path starts, never in the middle of another.
function test_ops_alerts_scrub_root_anchored_at_path_start()
{
	$roots = array('/home/acme/public_html');

	pg_assert_same(
		'copy /srv/home/acme/public_html/other/x.php failed',
		pg_ops_alert_scrub('copy /srv/home/acme/public_html/other/x.php failed', $roots)
	);

	pg_assert_same(
		'in other/x.php and other/y.php',
		pg_ops_alert_scrub('in /home/acme/public_html/other/x.php and /home/acme/public_html/other/y.php', $roots)
	);

	pg_assert_same(
		'open "other/x.php" failed',
		pg_ops_alert_scrub('open "/home/acme/public_html/other/x.php" failed', $roots)
	);

	pg_assert_same(
		'/home/acme/public_html',
		pg_ops_alert_scrub('/home/acme/public_html', $roots)
	);
}
