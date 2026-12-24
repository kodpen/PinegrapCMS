<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two requests that store a file of one name at the same moment get two
 * names: get_unique_name() claims a file name before it asks whether the
 * name is free (pg_file_name_claim() in includes/fn/files.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs get_unique_name() in a process of its own, with a stand-in for the
// database: $held are the names another request is storing, $taken the names
// that have a record. Answers the name and the order of what was asked.
function _file_name_claim_run($name, $type, $held, $taken)
{
	$code = 'define("PG_FUNCTIONS_DIR", $argv[1]);'
		. '$GLOBALS["in"] = json_decode($argv[2], true); $GLOBALS["asked"] = array();'
		. 'function e($v) { return addslashes($v); }'
		. 'function db_value($sql) { foreach ($GLOBALS["in"]["held"] as $n) { if (strpos($sql, "\'" . $n . "\'") !== false) { $GLOBALS["asked"][] = "held " . $n; return "0"; } }'
		. ' $GLOBALS["asked"][] = "claim"; return $GLOBALS["in"]["answer"]; }'
		. 'function check_name_availability($p) { $GLOBALS["asked"][] = "free " . $p["name"]; return !in_array($p["name"], $GLOBALS["in"]["taken"], true); }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/files.php";'
		. '$got = get_unique_name(array("name" => $GLOBALS["in"]["name"], "type" => $GLOBALS["in"]["type"]));'
		. 'echo json_encode(array("name" => $got, "asked" => $GLOBALS["asked"]));';
	$in = array('name' => $name, 'type' => $type, 'held' => $held, 'taken' => $taken, 'answer' => '1');

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- '
		. escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(json_encode($in))), true);
}

// The name is claimed first and looked up after: asked the other way round,
// the other request could write its record in between.
function test_file_name_claim_comes_before_the_lookup()
{
	$answer = _file_name_claim_run('minutes.pdf', 'file', array(), array());

	pg_assert_same('minutes.pdf', $answer['name']);
	pg_assert_same(array('claim', 'free minutes.pdf'), $answer['asked']);
}

// A name another request is storing at this moment has no record yet; both
// files went to one path and one was lost.
function test_file_name_claim_held_name_counts_as_taken()
{
	$answer = _file_name_claim_run('Minutes.pdf', 'file', array('minutes.pdf', 'minutes[1].pdf'), array());

	pg_assert_same('Minutes[2].pdf', $answer['name'], 'the next free name, the case of the name aside');
}

// A page is a record alone, with no file to write over.
function test_file_name_claim_leaves_pages_alone()
{
	$answer = _file_name_claim_run('about', 'page', array('about'), array());

	pg_assert_same('about', $answer['name']);
	pg_assert_same(array('free about'), $answer['asked']);
}
