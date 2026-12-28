<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the real functions what a change of a form's files is: its tier,
 * whether it is applied at once and whether a leave covers it. File 4 is an
 * upload only form 20 holds, any other is a library file. Prints the answers
 * as JSON for tests/workspace_change_picture_test.php; a process of its own,
 * as the test runner has the real pg_record_files_owned().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);

$upload_asked = array();

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_bulk_work_row_is($row) { return false; }
function ws_flow_unread_turned_on($row) { return ''; }

function pg_record_files_owned(array $ids, $leaving = '')
{
	global $upload_asked;

	$upload_asked[] = array(array_values($ids), $leaving);

	return (in_array(4, $ids, true) && ($leaving === "(form_id = '20')")) ? array(array('id' => 4, 'name' => 'a.jpg')) : array();
}

foreach (array('agent_tiers', 'change_picture', 'assistant_talk_leave') as $upload_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $upload_file . '.php');
}

$upload_types = array('form' => array('actions' => array('update'), 'fields' => array(
	'files' => array('record_files', array(20), 'Files', '__files'),
	'notes' => array('text', 100, 'Notes', 'notes'),
)));
$upload_out = array();

foreach (json_decode(base64_decode($argv[1]), true) as $upload_name => $upload_row) {
	$upload_asked = array();
	$upload_row['fields'] = json_encode($upload_row['fields']);
	$upload_out[$upload_name] = array(
		'tier'    => ws_change_row_tier($upload_row, $upload_types),
		'at_once' => ws_agent_applies_at_once(array($upload_row), WS_TIER_IRREVERSIBLE, $upload_types),
		'leave'   => ws_talk_leave_row_may($upload_row, $upload_types),
		'asked'   => count($upload_asked) > 0,
	);
}

echo json_encode($upload_out);
