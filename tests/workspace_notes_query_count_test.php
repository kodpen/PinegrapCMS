<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many queries the notes screen's list costs
 * (ws_notes_present(), includes/workspace/notes.php): the tags, the
 * channels, the memberships and the folders of a list are read for the whole
 * list, never note by note, and every check of the reader's rights stays:
 * a private channel, a folder and a message they may not read keep their
 * neutral words. And that the days off of several years are read as one span.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Runs a script in a PHP process of its own on a fake db layer that counts
// what it is asked. Null when PHP cannot be started again.
function workspace_notes_query_count_test_run($count)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnotesq');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_PANEL', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');
$GLOBALS['asked'] = array();

function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function pg_row_own_name($name, $id) { return (string) $name; }
function encode_url_path($path) { return $path; }
function pg_page_is_draft($folder_id) { return false; }
function pg_page_draft_judged_folders() { return array(); }
function pg_schema_has($table, $column = '') { return false; }

// The rows of one id list: page 10n+1 and 10n+2 sit in folders 7 and 9; a
// channel is private when its id is even.
function db_items($sql)
{
	$GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql);
	$ids = preg_match('/ IN \(([0-9,]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : array();
	$rows = array();

	foreach ($ids as $id) {
		if (strpos($sql, 'FROM ws_channels ') !== false) {
			$rows[] = array('id' => $id, 'name' => 'Channel ' . $id, 'kind' => ($id % 2) ? 'public' : 'private', 'topic' => '', 'icon' => '');
		} elseif (strpos($sql, 'FROM ws_channel_members') !== false) {
			// In every fourth channel only.
			if ($id % 4 === 0) {
				$rows[] = array('channel_id' => $id, 'user_id' => 5, 'role' => 'member');
			}
		} elseif (strpos($sql, 'FROM page ') !== false) {
			$rows[] = array('page_id' => $id, 'page_name' => 'page-' . $id, 'page_folder' => ($id % 2) ? 7 : 9);
		}
	}

	if (strpos($sql, 'FROM aclfolder') !== false) {
		$rows[] = array('aclfolder_folder' => 3, 'aclfolder_rights' => 2);
	}

	return $rows;
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $GLOBALS['asked'][] = $sql; return ''; }
function db_values($sql) { $GLOBALS['asked'][] = $sql; return array(); }
function pg_folder_hidden($id, $person = null) { return false; }
// Folder 7 lies under 3, which the reader edits; 9 under 8, which they do not.
function pg_folder_access_tree()
{
	$rows = array();
	foreach (array(3 => 1, 7 => 3, 8 => 1, 9 => 8, 1 => 0) as $id => $parent) {
		$rows[$id] = array('folder_id' => $id, 'folder_parent' => $parent);
	}
	return array('rows' => $rows, 'bin' => 0);
}

require PG_FUNCTIONS_DIR . '/includes/fn/name_search.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

$rows = array();
for ($n = 1; $n <= (int) $argv[2]; $n++) {
	$rows[] = array('id' => $n, 'user_id' => 0, 'title' => '', 'pinned' => 0, 'access' => 'owner',
		'body' => 'Note ' . $n . ' <#page:' . $n . '> <#channel:' . $n . '>',
		'source_message_id' => 0, 'source_channel_id' => 0, 'source_user_id' => 0, 'channel_id' => $n, 'updated_by' => 0,
		'created_at' => 0, 'updated_at' => 0, 'owner_channel_id' => 0, 'locked' => 0);
}

$viewer = array('id' => 5, 'role' => 3, 'member' => true);
$notes = ws_notes_present($viewer, $rows);
$list_asked = $GLOBALS['asked'];
$words = array();
foreach ($notes as $note) {
	$words[$note['id']] = array($note['name'], $note['excerpt'], $note['channel'] ? $note['channel']['name'] : null);
}
// The answer one note gets by itself, its text resolved on its own.
$alone = array();
foreach (array_slice($rows, 0, 8) as $row) {
	$alone[$row['id']] = array(ws_note_title($viewer, $row), ws_plain_text($viewer, $row['body'], null, true));
}
echo json_encode(array('asked' => $list_asked, 'words' => $words, 'alone' => $alone));
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . (int) $count . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the list is drawn: ' . substr(implode("\n", $output), 0, 600));

	return is_array($result) ? $result : null;
}

function test_workspace_notes_query_count_does_not_grow_with_the_list()
{
	$few = workspace_notes_query_count_test_run(4);
	$many = workspace_notes_query_count_test_run(80);

	if (($few === null) || ($many === null)) {
		return;
	}

	pg_assert_same(count($few['asked']), count($many['asked']), 'as many queries for 80 notes as for 4: ' . implode("\n", $many['asked']));

	foreach (array('FROM page ', 'FROM aclfolder', 'FROM ws_channel_members') as $table) {
		$asked = array_filter($many['asked'], function ($sql) use ($table) { return strpos($sql, $table) !== false; });
		pg_assert_same(1, count($asked), 'one read ' . $table);
	}
}

function test_workspace_notes_query_count_keeps_every_right()
{
	$result = workspace_notes_query_count_test_run(8);

	if ($result === null) {
		return;
	}

	foreach ($result['alone'] as $id => $alone) {
		pg_assert_same($alone[0], $result['words'][$id][0], 'the name of note ' . $id . ' as it reads by itself');
		pg_assert_same($alone[1], $result['words'][$id][1], 'the excerpt of note ' . $id . ' as it reads by itself');
	}

	pg_assert_same('Note 1 page-1 #Channel 1', $result['words'][1][1], 'a page of an open folder, a public channel');
	pg_assert_same('Note 2 Page Private channel', $result['words'][2][1], 'a page of a closed folder, a private channel the reader is not in');
	pg_assert_same('Note 4 Page #Channel 4', $result['words'][4][1], 'a private channel the reader is in');
	pg_assert_same('Channel 1', $result['words'][1][2], 'the public channel it was made in');
	pg_assert_same(null, $result['words'][2][2], 'a private channel is not named');
	pg_assert_same('Channel 4', $result['words'][4][2], 'their own private channel is');
}

// The rights walk up the tree as pg_folder_edit_access() walks it.
function test_workspace_notes_query_count_folder_rights_walk()
{
	$folders = array();

	foreach (array(1 => 0, 3 => 1, 7 => 3, 8 => 1, 20 => 21, 21 => 20, 30 => 99) as $id => $parent) {
		$folders[$id] = array('folder_id' => $id, 'folder_parent' => $parent);
	}

	pg_assert_same(true, ws_folder_rights_open($folders, array(7 => 2), 7), 'given itself');
	pg_assert_same(true, ws_folder_rights_open($folders, array(3 => 2), 7), 'given through the folder above');
	pg_assert_same(false, ws_folder_rights_open($folders, array(7 => 2), 3), 'never upwards');
	pg_assert_same(false, ws_folder_rights_open($folders, array(3 => 1), 7), 'the right to view is not the right to edit');
	pg_assert_same(true, ws_folder_rights_open($folders, array(7 => 1, 3 => 2), 7), 'view on the folder, edit above it');
	pg_assert_same(false, ws_folder_rights_open($folders, array(), 8), 'nothing given');
	pg_assert_same(false, ws_folder_rights_open($folders, array(), 20), 'a loop ends');
	pg_assert_same(false, ws_folder_rights_open($folders, array(), 30), 'a folder above that is gone');
	pg_assert_same(null, ws_folder_rights_open($folders, array(5 => 2), 5), 'an unknown folder is not answered here');
}

// Events read for a span of years fall into their own year.
function test_workspace_notes_query_count_days_off_of_a_span()
{
	$event = function ($title, $from, $to, $more = array()) {
		return $more + array('kind' => 'holiday', 'all_day' => 1, 'scope' => 'company', 'department_id' => 0, 'title' => $title,
			'starts_at' => strtotime($from . ' 00:00:00'), 'ends_at' => strtotime($to . ' 23:59:59'));
	};
	$events = array(
		$event('New Year', '2025-12-31', '2026-01-02'),
		$event('Spring', '2026-04-23', '2026-04-23'),
		$event('Later', '2027-05-01', '2027-05-01', array('scope' => 'department', 'department_id' => 4)),
		$event('Leave', '2026-06-01', '2026-06-05', array('scope' => 'people')),
		$event('Meeting', '2026-06-01', '2026-06-01', array('kind' => 'event')),
	);

	pg_assert_same(array('2025-12-31'), array_keys(ws_holiday_year_days(2025, $events)), 'the old year\'s day');
	pg_assert_same(array('2026-01-01', '2026-01-02', '2026-04-23'), array_keys(ws_holiday_year_days(2026, $events)), 'the days of 2026');
	pg_assert_same(array('2027-05-01' => array(array('name' => 'Later', 'department_id' => 4))), ws_holiday_year_days(2027, $events), 'a department\'s day');
	pg_assert_same(array(), ws_holiday_year_days(2028, $events), 'a year with none');
}
