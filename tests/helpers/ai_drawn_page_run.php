<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/page_as_visitor_test.php: who may have a page read as a
 * visitor meets it (includes/workspace/ai_drawn_page.php), for people of
 * different folder rights in a talk, a channel, a note and a task, over
 * stand-ins for the pages, the rights and the drawing. Prints what each read
 * answered and which pages were asked to be drawn.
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
define('PATH', '/');
define('HOSTNAME_SETTING', 'example.test');
define('WS_AI_ANSWER_MAX', 11500);
define('PG_VISITOR_PAGE_SECONDS', 20);

// Pages: id => name, folder, type. Folder 1 public, 2 private, 3 drafts, 9 the bin.
$pages = array(
	10 => array('news', 1, 'standard'), 20 => array('staff', 2, 'standard'), 30 => array('next', 3, 'standard'), 90 => array('gone', 9, 'standard'),
	40 => array('blog', 1, 'form list view'), 41 => array('post', 2, 'form item view'),
);
$people = array(1 => array('id' => 1, 'role' => 1), 5 => array('id' => 5, 'role' => 3), 6 => array('id' => 6, 'role' => 3));
$edits = array(5 => array(2, 3));
$drawn = array();
$scope = true;

function page_row($id)
{
	$page = $GLOBALS['pages'][$id] ?? null;

	return $page ? array('page_id' => (string) $id, 'page_name' => $page[0], 'page_type' => $page[2], 'page_folder' => (string) $page[1], 'folder_archived' => '0') : null;
}

function e($text) { return $text; }
function db_value($sql) { return (strpos($sql, "address_name = 'first'") !== false) ? 'REF1' : ''; }
function db_item($sql)
{
	if (preg_match("/page\.page_id = '(\d+)'/", $sql, $match)) { return page_row((int) $match[1]); }
	if (preg_match("/page\.page_name = '([^']*)'/", $sql, $match)) {
		foreach ($GLOBALS['pages'] as $id => $page) { if ($page[0] === $match[1]) { return page_row($id); } }
	}
	if (strpos($sql, "short_links.name = 'to-staff'") !== false) { return array('destination_type' => 'page', 'url' => '', 'page_id' => '20'); }
	if (strpos($sql, 'FROM form_list_view_pages') !== false) { return array('custom_form_page_id' => '50', 'form_item_view_page_id' => '41'); }

	return null;
}
function get_access_control_type($folder) { return ((int) $folder === 1) ? 'public' : 'private'; }
function pg_page_is_draft($folder) { return (int) $folder === 3; }
function pg_page_judged_folder($page, $folder) { return ((int) $folder === 3) ? 2 : (int) $folder; }
function pg_folder_binned($folder) { return (int) $folder === 9; }
function pg_maintenance_active() { return false; }
function pg_sw_page_is_visual($id) { return false; }
function pg_row_own_name($name, $id) { return $name; }
function pg_short_link_without_language($path, $prefixes = null) { return (strncmp($path, 'en/', 3) === 0) ? substr($path, 3) : $path; }
function check_if_pretty_urls_are_enabled($id) { return true; }
function pg_visitor_page_type_draws($type) { return $type !== 'order receipt'; }
function pg_visitor_line($text, $most) { return $text; }
function pg_visitor_page_ask($ask)
{
	$GLOBALS['drawn'][] = $ask;

	return array('state' => 'drawn', 'sample' => '', 'title' => 'T', 'description' => '', 'header' => 'H', 'footer' => 'F', 'text' => 'Words', 'empty' => array());
}
// The real one: it is pure.
eval(preg_match('/\nfunction pg_visitor_page_query\(.*?\n\}\n/s', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php'), $match) ? $match[0] : '');
function ws_ai_answer_length($value) { return strlen(json_encode($value)); }
function ws_ai_text_fitting($text, $room) { return mb_substr($text, 0, $room); }
function ws_ai_reads_scope_refusal($scope) { return 'lacks ' . $scope; }
function ws_ai_draft_reads_pages_scope($asker) { return $GLOBALS['scope']; }
function ws_ai_draft_reads_window($row) { return $row['channel_id'] === 1; }
function ws_viewer_folder_open($viewer, $folder) { return ($viewer['role'] < 3) || in_array($folder, $GLOBALS['edits'][$viewer['id']] ?? array(), true); }
function ws_report_ai_request_channel($row) { return ($row['channel_id'] > 0) ? array('id' => $row['channel_id'], 'kind' => 'private') : null; }
function ws_ai_loop_channel_allowed($channel) { return $channel['id'] !== 8; }
function ws_change_told_channel($channel) { return $channel; }
function ws_change_channel_outsider($channel) { return $channel['id'] === 7; }
// Channel 2: 1 and 5. Channel 3: 1, 5 and 6. The whole team: everybody.
function ws_change_channel_people($channel) { return array_values(array_intersect_key($GLOBALS['people'], array_flip((($channel['id'] ?? 0) === 2) ? array(1, 5) : array(1, 5, 6)))); }
function ws_note($id) { return array('id' => $id); }
function ws_note_readers($note) { return ($note['id'] === 1) ? array(1) : array(1, 6); }
function ws_ai_viewers($ids) { return array_intersect_key($GLOBALS['people'], array_flip($ids)); }
function ws_task($id) { return array('id' => $id); }
function ws_can_see_task($person, $task) { return ($person['id'] !== 6) || ($task['id'] === 2); }

eval('?>' . preg_replace('/^\s*require_once\(.*$/m', '', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php')));

$read = function ($person, $args, $row = array()) use ($people) {
	$GLOBALS['drawn'] = array();
	$answer = ws_ai_drawn_page_tool_run($row + array('channel_id' => 1, 'note_id' => 0, 'task_id' => 0), $people[$person], $args);

	return array('answer' => $answer, 'drawn' => $GLOBALS['drawn']);
};
$out = array(
	'none'            => WS_AI_DRAWN_PAGE_NONE,
	'public'          => $read(6, array('page_id' => 10)),
	'private_editor'  => $read(5, array('page_id' => 20)),
	'private_other'   => $read(6, array('page_id' => 20)),
	'draft_editor'    => $read(5, array('page_id' => 30)),
	'draft_other'     => $read(6, array('page_id' => 30)),
	'missing'         => $read(6, array('page_id' => 999)),
	'binned'          => $read(1, array('page_id' => 90)),
	'binned_other'    => $read(6, array('page_id' => 90)),
	'channel_all'     => $read(1, array('page_id' => 20), array('channel_id' => 2)),
	'channel_not_all' => $read(1, array('page_id' => 20), array('channel_id' => 3)),
	'channel_public'  => $read(1, array('page_id' => 10), array('channel_id' => 3)),
	'channel_guest'   => $read(1, array('page_id' => 20), array('channel_id' => 7)),
	'channel_closed'  => $read(1, array('page_id' => 10), array('channel_id' => 8)),
	'note_own'        => $read(1, array('page_id' => 20), array('channel_id' => 0, 'note_id' => 1)),
	'note_shared'     => $read(1, array('page_id' => 20), array('channel_id' => 0, 'note_id' => 2)),
	'task_closed'     => $read(1, array('page_id' => 20), array('channel_id' => 0, 'task_id' => 1)),
	'task_seen'       => $read(1, array('page_id' => 20), array('channel_id' => 0, 'task_id' => 2)),
	'record_editor'   => $read(5, array('address' => '/blog/first')),
	'record_other'    => $read(6, array('address' => 'https://www.example.test/en/blog/first')),
	'record_none'     => $read(1, array('address' => '/blog/second')),
	'other_site'      => $read(1, array('address' => 'https://example.org/blog')),
	'link_editor'     => $read(5, array('address' => '/to-staff')),
	'link_other'      => $read(6, array('address' => '/to-staff')),
	'nothing'         => $read(1, array()),
);
// A job's own permission stands beside the readers' rights, for the page of a
// record too, and opens nothing they do not.
$job = function ($person, $args, $shut) use ($people) {
	$GLOBALS['drawn'] = array();
	$answer = ws_ai_drawn_page_tool_run(array('channel_id' => 1, 'note_id' => 0, 'task_id' => 0), $people[$person], $args, function ($page) use ($shut) {
		return ((int) $page['page_id'] === $shut) ? 'held' : '';
	});

	return array('answer' => $answer, 'drawn' => $GLOBALS['drawn']);
};
$out['job_open'] = $job(5, array('page_id' => 20), 0);
$out['job_held'] = $job(5, array('page_id' => 20), 20);
$out['job_record_held'] = $job(5, array('address' => '/blog/first'), 41);
$out['job_other'] = $job(6, array('page_id' => 20), 0);
$scope = false;
$out['no_scope'] = $read(1, array('page_id' => 10));

echo '@@RESULT@@' . json_encode($out);
