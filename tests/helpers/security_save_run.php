<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the save of Accounts and sign-in (includes/settings/security.save.php)
 * for one person and one post, and prints as JSON the queries it wrote and
 * what it stored for the assistants' bulk deletes, what it logged and whether
 * it stopped at the encryption key. A process of its own with the database
 * faked: the Workspace is a stand-in under a temporary folder
 * that holds the setting named by the first argument.
 *
 * Arguments: a JSON object with role (null for a row without one), post,
 * workspace (the Workspace is on), ready (it has what a bulk change needs),
 * stored (the assistants may delete in bulk now) and upgraded (every column a
 * later release added is there).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$case = (array) json_decode((string) $argv[1], true);
$source = dirname(dirname(__DIR__)) . '/pinegrap';
$folder = sys_get_temp_dir() . '/pg-security-save-' . getmypid() . '-' . bin2hex(random_bytes(4));
$files = array('includes/fn/security_settings_fold.php', 'includes/fn/account_existence.php');

mkdir($folder . '/includes/fn', 0700, true);
mkdir($folder . '/includes/workspace', 0700, true);

foreach ($files as $file) {
	copy($source . '/' . $file, $folder . '/' . $file);
}

file_put_contents($folder . '/includes/workspace/bootstrap.php', '<?php
function ws_enabled() { return true; }
function ws_bulk_ready() { global $case; return !empty($case["ready"]); }
function ws_bulk_delete_allowed() { global $case; return !empty($case["stored"]); }
function ws_bulk_settings_save($allowed) { global $bulk_saved; $bulk_saved[] = $allowed; }
');

register_shutdown_function(function () use ($folder, $files) {
	foreach (array_merge($files, array('includes/workspace/bootstrap.php')) as $file) {
		@unlink($folder . '/' . $file);
	}

	foreach (array('/includes/fn', '/includes/workspace', '/includes', '') as $part) {
		@rmdir($folder . $part);
	}
});

define('PG_FUNCTIONS_DIR', $folder);
define('PG_INIT_LOADED', true);
define('PG_SETTINGS_ENTRY', true);
define('USER_ID', 7);
define('DB_DATABASE', 'test');
define('WORKSPACE_ENABLED', !empty($case['workspace']));

$bulk_saved = array();
$queries = array();
$logged = array();

function post_value($key) { return $_POST[$key] ?? null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($value) { return addslashes((string) $value); }
function db($sql) { global $queries; $queries[] = preg_replace('/\s+/', ' ', $sql); return true; }
function db_value($sql) { return ''; }
// The blocked addresses' column stays away: ending the sessions reads the database itself.
function pg_schema_has($table, $column = '') { global $case; return !empty($case['upgraded']) && !in_array($column, array('', 'banned_email_addresses'), true); }
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_signin_schema_ready() { return pg_schema_has('config', 'signin_providers'); }
function pg_connect_scope_list($scopes) { return array_filter(explode(' ', $scopes)); }
function pg_audit_retention_years_from_input($input) { return pg_whole_number_in_range($input, 0, 10); }
function pg_privacy_retention_limits() { return array('audit_min' => 1, 'audit_max' => 10); }
function pg_parse_whole_number($raw, $max) { return min($max, (int) $raw); }
function pg_whole_number_in_range($raw, $min, $max) { return (is_string($raw) && ctype_digit($raw) && ($raw >= $min) && ($raw <= $max)) ? (int) $raw : null; }
function log_activity($text, $user = '') { global $logged; $logged[] = $text; }
// The key's reset asks for a lock first, which the faked database refuses.
function pg_encryption_key_reset_lock($database) { return 'lock'; }
function e($value) { return escape($value); }
function output_error($text) { global $key_asked; $key_asked = true; throw new RuntimeException('stopped'); }
function pg_email_field_errors($values) { return array(); }

class security_save_run_form
{
	public $errors = array();
	public function mark_error($field, $text) { $this->errors[$field] = $text; }
	public function check_form_errors() { return (bool) $this->errors; }
}

$_POST = (array) ($case['post'] ?? array());
$liveform = new security_save_run_form();
$user = array_key_exists('role', $case) ? array('id' => 7, 'role' => $case['role']) : array('id' => 7);

$key_asked = false;

try {
	(function () use ($source, $liveform, $user) {
		include($source . '/includes/settings/security.save.php');
	})();
} catch (RuntimeException $stopped) {
	// output_error() ends the request.
}

echo '@@RESULT@@' . json_encode(array('queries' => $queries, 'bulk' => $bulk_saved, 'errors' => $liveform->errors, 'logged' => $logged, 'key' => $key_asked));
