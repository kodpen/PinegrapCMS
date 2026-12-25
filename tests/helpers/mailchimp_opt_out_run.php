<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs mailchimp_sync_opt_outs() (mailchimp.php) against small tables given
 * as JSON, with the database and MailChimp replaced by stand-ins, and prints
 * the queries it asked, the requests it would send and the record it wrote.
 * A process of its own, because the test runner has the real db_items().
 * Usage: php mailchimp_opt_out_run.php <json: contacts, users, audit, members,
 * stored, missing>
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
define('MAILCHIMP_LIST_ID', 'l1');
define('MAILCHIMP_SYNC_LIMIT', '');

$pg_mc_input = json_decode((string) $argv[1], true) + array('contacts' => array(), 'users' => array(), 'audit' => array(), 'members' => array(), 'stored' => array(), 'missing' => array());
$pg_mc_seen = array('queries' => array(), 'patched' => array(), 'asked' => array(), 'saved' => array());

function e($value) { return addslashes((string) $value); }
function escape($value) { return e($value); }
function escape_like($value) { return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_format_number($number, $decimals) { return (string) $number; }
function log_activity($message) { }

function pg_schema_has($table, $column = '')
{
	global $pg_mc_input;
	return !in_array($table, $pg_mc_input['missing'], true);
}

function pg_audit_ready() { return pg_schema_has('audit_log'); }

function pg_config_text_save($name, $value)
{
	global $pg_mc_seen;
	$pg_mc_seen['saved'][$name] = $value;
}

/** The rows whose $column is one of the quoted addresses of the query, compared as the database does. */
function _pg_mc_listed(array $rows, $column, $sql)
{
	preg_match_all("/'([^']*@[^']*)'/", $sql, $found);
	$listed = array_map('strtolower', $found[1]);

	return array_values(array_filter($rows, function ($row) use ($column, $listed) {
		return in_array(strtolower($row[$column]), $listed, true);
	}));
}

function db_items($sql)
{
	global $pg_mc_input, $pg_mc_seen;

	$sql = trim((string) preg_replace('/\s+/', ' ', (string) $sql));
	$pg_mc_seen['queries'][] = $sql;
	$contacts = $pg_mc_input['contacts'];

	if (strpos($sql, 'FROM config_text') !== false) {
		$rows = array();
		foreach ($pg_mc_input['stored'] as $name => $value) {
			$rows[] = array('name' => $name, 'value' => $value);
		}
		return $rows;
	}

	if (strpos($sql, 'FROM audit_log') !== false) {
		$rows = array();
		foreach ($pg_mc_input['audit'] as $line) {
			foreach ($contacts as $contact) {
				if (($contact['id'] === $line['id']) && ($line['source'] === 'site')) {
					$rows[] = array(
						'entity_id' => (string) $line['id'],
						'before_json' => json_encode($line['before']),
						'after_json' => json_encode($line['after']),
						'address_now' => $contact['email_address'],
					);
				}
			}
		}
		return $rows;
	}

	if (strpos($sql, 'FROM contacts AS out_contact') !== false) {
		$opted = array('0' => array(), '1' => array());
		foreach ($contacts as $contact) {
			$opted[(string) $contact['opt_in']][strtolower($contact['email_address'])] = true;
		}
		$rows = array();
		foreach (array_keys(array_diff_key($opted['0'], $opted['1'])) as $address) {
			$rows[] = array('address' => $address);
		}
		return $rows;
	}

	if (strpos($sql, 'FROM contacts') !== false) {
		return _pg_mc_listed($contacts, 'email_address', $sql);
	}

	if (strpos($sql, 'FROM user') !== false) {
		return _pg_mc_listed($pg_mc_input['users'], 'user_email', $sql);
	}

	fwrite(STDERR, 'No stand-in for: ' . $sql);
	exit(1);
}

/** MailChimp: 'members' is address => status; anybody else is a 404. */
function mailchimp_request($request)
{
	global $pg_mc_input, $pg_mc_seen;

	foreach ($pg_mc_input['members'] as $address => $status) {
		if (strpos($request['path'], '/lists/l1/members/' . md5($address)) !== 0) {
			continue;
		}

		if (isset($request['method'])) {
			$pg_mc_seen['patched'][] = array($request['method'], $address, $request['data']);
			$pg_mc_input['members'][$address] = $request['data']['status'];
		} else {
			$pg_mc_seen['asked'][] = $address;
		}

		return array('status' => 'success', 'mailchimp_response' => array('status' => $pg_mc_input['members'][$address]));
	}

	return array('status' => 'error', 'mailchimp_response' => array('status' => 404));
}

require(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

// mailchimp.php reads the settings and defines mailchimp_request() as it is
// loaded, so only the step itself is taken from it.
$pg_mc_source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mailchimp.php');
$pg_mc_from = (int) strpos($pg_mc_source, 'function mailchimp_sync_opt_outs()');
eval(substr($pg_mc_source, $pg_mc_from, (int) strpos($pg_mc_source, "\n}", $pg_mc_from) + 2 - $pg_mc_from));

mailchimp_sync_opt_outs();

echo json_encode($pg_mc_seen);
