<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one write under an Idempotency-Key that fails after it was written, and
 * the retry with the same key, over a table row kept in memory. Prints the
 * answers and the row as JSON. A process of its own, as an answer ends the
 * request. Usage: php idempotency_written_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_API_ENTRY', true);

class Answered extends Exception {}

class db
{
	public static $con = true;
}

class S
{
	public static $row = null;
	public static $hook = null;
	public static $refuse = false;
}

// The four statements the file sends, over S::$row.
function table_run($sql)
{
	if (strpos($sql, 'INSERT IGNORE') === 0) {
		if (S::$row !== null) {
			return 0;
		}

		preg_match("/'(hash-\w+)'/", $sql, $hash);
		S::$row = array('request_hash' => $hash[1], 'status_code' => '0', 'response' => null, 'created_timestamp' => (string) time());

		return 1;
	}

	// The states of the row a statement takes, as its WHERE names them.
	preg_match("/status_code (?:= ('\d+')|IN \(([^)]*)\))\s*LIMIT 1/", preg_replace('/\s+/', ' ', $sql), $where);
	$states = str_replace("'", '', $where[1] !== '' ? $where[1] : $where[2]);

	if ((S::$row === null) || !in_array(S::$row['status_code'], array_map('trim', explode(',', $states)), true)) {
		return 0;
	}

	if (strpos($sql, 'DELETE') === 0) {
		S::$row = null;

		return 1;
	}

	preg_match("/SET\s+status_code = '(\d+)',\s+response = '(.*?)'\s+WHERE/s", $sql, $set);
	S::$row['status_code'] = $set[1];
	S::$row['response'] = stripslashes($set[2]);

	return 1;
}

function escape($value) { return addslashes((string) $value); }
function lang($text) { return $text; }
function api_row($sql) { return S::$row; }
function api_exec($sql) { return table_run($sql); }
function db_q($sql, $params = array())
{
	if (S::$refuse) {
		return false;
	}

	foreach ($params as $value) {
		$sql = preg_replace('/\?/', "'" . str_replace('\\', '\\\\', addslashes($value)) . "'", $sql, 1);
	}

	table_run($sql);

	return true;
}
function api_json_encode($value) { return json_encode($value); }
function api_send_hook() { return S::$hook; }
function api_extra_headers($name = null, $value = null) {}
function api_send($status, $body)
{
	api_idempotency_finish($status, $body);

	throw new Answered(json_encode(array($status, $body)));
}
function api_fail($status, $code, $message) { api_send($status, array('error' => $code)); }
function api_fail_server() { api_fail(500, 'server_error', ''); }

require dirname(dirname(__DIR__)) . '/pinegrap/includes/api/idempotency.php';

// The answer of the write, read again on a retry.
function sale_answer($id, $status)
{
	api_send($status, array('id' => $id));
}

function call($write)
{
	api_idempotency_reservation('none');
	api_idempotency_context(3, 'k1', 'hash-one');

	try {
		api_idempotency_replay(3, 'k1', 'hash-one');
		$write();
	} catch (Answered $e) {
		return json_decode($e->getMessage(), true);
	} catch (RuntimeException $e) {
		// A fatal error: the shutdown function of the request.
		api_idempotency_release();

		return 'fatal';
	}

	return null;
}

$out = array();
$sold = 0;

$late = function () use (&$sold) {
	$sold++;
	api_idempotency_written('sale_answer', array(40 + $sold, 201));
	api_fail_server();
};
$out['late'] = array(call($late), call($late), $sold);

S::$row = null;
$sold = 0;
$fatal = function () use (&$sold) {
	$sold++;
	api_idempotency_written('sale_answer', array(40 + $sold, 201));
	throw new RuntimeException();
};
$out['fatal'] = array(call($fatal), call($fatal), $sold);

S::$row = null;
$sold = 0;
$well = function () use (&$sold) {
	$sold++;
	api_idempotency_written('sale_answer', array(40 + $sold, 201));
	api_send(201, array('id' => 40 + $sold, 'first' => true));
};
$out['well'] = array(call($well), call($well), $sold, S::$row['status_code']);

S::$row = null;
$out['unknown'] = array(call(function () { api_idempotency_written('no_such_function', array()); api_fail_server(); }), S::$row);

// A tool call of the MCP endpoint: the key is the endpoint's own.
S::$row = null;
S::$hook = 'strlen';
$out['hook'] = array(call($late), S::$row);
S::$hook = null;

// The note could not be kept: the write goes on as it did without it.
S::$row = null;
S::$refuse = true;
$out['refused'] = array(call($well), S::$row['status_code']);

echo json_encode($out);
