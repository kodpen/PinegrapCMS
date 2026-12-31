<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stand-ins of includes/fn/contact_number_since.php for a helper that runs a
 * reader without the audit trail: no contact number was given again, so every
 * query and every row is as the reader made it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

function pg_contact_since($contact_id) { return 0; }
function pg_contact_since_list(array $contact_ids) { return array(); }
function pg_contact_since_holds($contact_id, $at) { return true; }
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '') { return ''; }
function pg_contact_since_of($table, $id, $contact_id) { return (int) $contact_id; }

// A helper that tries a number given again brings its own.
if (!function_exists('pg_contact_since_rows')) {
	function pg_contact_since_rows($table, array $rows) { return $rows; }
}
