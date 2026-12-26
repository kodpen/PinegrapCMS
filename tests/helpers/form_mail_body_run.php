<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_cf_email_body_or_default() (includes/fn/custom_form.php) with the
 * database replaced by a stand-in, and prints the body it answers as JSON. A
 * process of its own, because the test runner has the real db_items().
 * Usage: php form_mail_body_run.php <json: body, stored, for_submitter,
 * fields (name, label, office_use_only)>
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

$pg_fmb_input = json_decode((string) $argv[1], true);

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return $GLOBALS['pg_fmb_input']['fields']; }
function pg_schema_has($table, $column = '') { return true; }
function db_value($sql) { return $GLOBALS['pg_fmb_input']['stored']; }

require PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php';

echo json_encode(pg_cf_email_body_or_default(7, $pg_fmb_input['body'], $pg_fmb_input['for_submitter']));
