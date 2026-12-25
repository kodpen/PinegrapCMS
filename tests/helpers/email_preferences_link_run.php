<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs calls of the preferences link functions of includes/fn/mail.php on a
 * site that has a key and prints the answers as JSON. A process of its own,
 * because the test runner stands for a site without a key.
 * Usage: php email_preferences_link_run.php <json: list of [function, arguments]>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ENCRYPTION_KEY', 'test-key');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.com');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

require(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
require(PG_FUNCTIONS_DIR . '/includes/authentication.php');

echo json_encode(array_map(function ($call) {
	return call_user_func_array($call[0], $call[1]);
}, json_decode((string) $argv[1], true)));
