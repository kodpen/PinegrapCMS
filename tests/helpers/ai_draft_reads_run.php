<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_ai_draft_reads_test.php: the draft reads of an
 * assistant (includes/workspace/ai_draft_reads.php) for each person of the test,
 * over an SQLite database and stand-ins for the folder rights and the routes.
 * Prints what each person was given.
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
define('PG_DESIGN_AI_ROWS', "agent <> 'editor'");
define('WS_AI_ANSWER_MAX', 11500);

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER, publish_at INTEGER);
	CREATE TABLE design_proposals (id INTEGER, page_id INTEGER, status TEXT, agent TEXT, requested_by INTEGER, request_id INTEGER, message_id INTEGER, ops TEXT, created_at INTEGER);
	CREATE TABLE ws_ai_requests (id INTEGER, channel_id INTEGER, message_id INTEGER, requested_by INTEGER);
	CREATE TABLE user (user_id INTEGER, user_username TEXT);
	INSERT INTO user VALUES (1, 'ada'), (5, 'can'), (6, 'eda');
	INSERT INTO page VALUES (10, 'home', 100, 0), (11, 'news', 200, 0), (12, 'thrown', 900, 0), (20, 'form', 100, 0);
	INSERT INTO ws_ai_requests VALUES (70, 40, 120, 1), (71, 40, 90, 1), (72, 41, 130, 5);");

$ops = json_encode(array(array('op' => 'text', 'node' => 'n1', 'text' => 'NEW WORDS', 'was' => 'old words')));
$insert = $pdo->prepare('INSERT INTO design_proposals VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)');

foreach (array(
	array(1, 10, 'pending', 'editor', 5, 0, 0), array(2, 10, 'applied', 'editor', 5, 0, 0),
	array(3, 11, 'pending', 'editor', 5, 0, 0), array(4, 12, 'pending', 'editor', 5, 0, 0),
	array(5, 10, 'pending', 'editor', 6, 0, 0),
	array(34, 10, 'pending', 'ai', 1, 70, 121), array(35, 10, 'pending', 'ai', 1, 71, 91), array(36, 10, 'pending', 'ai', 5, 72, 131),
) as $row) {
	$insert->execute(array_merge($row, array($ops)));
}

function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has() { return true; }
function pg_recycle_bin_folder_ids() { return array(900); }

function pg_page_person_edit_access($page, $folder, $user, $role) { return pg_folder_edit_access($folder, $user, $role); }

// The folders each person may edit: person id => folder ids.
$rights = array(5 => array(100), 6 => array(200));

function pg_folder_edit_access($folder, $user, $role)
{
	return ($role < 3) || in_array((int) $folder, $GLOBALS['rights'][(int) $user] ?? array(), true);
}

function ws_ai_answer_length($value) { return strlen(json_encode($value)); }
function ws_ai_card_in_talk($owner, $channel, $floor)
{
	return ((int) $owner['channel_id'] === $channel['id']) && ((int) $owner['message_id'] > $floor) && ((int) $owner['requested_by'] === $channel['created_by']);
}
function ws_ai_card_handle($letter, $id) { return $letter . $id; }
function ws_ai_card_view($handle, $kind, $title, $state, $text, $rows) { return array('handle' => $handle, 'kind' => $kind, 'state' => $state); }
function ws_change_kind_read($kind, $scopes) { return ($scopes === null) || in_array('pages:read', $scopes, true); }
function ws_design_ai() { return true; }
function ws_ai_app() { return $GLOBALS['app']; }
function pg_design_ai_user_may($user) { return is_array($user) && ($user['role'] <= 1); }
function pg_design_ai_talk_pages($rows) { return array(); }
function pg_design_ai_proposal_present($row) { return array('id' => $row['id'], 'summary' => 'A change', 'status' => $row['status'], 'page_name' => 'home', 'words' => array(), 'steps' => array(), 'details' => array(), 'places' => array()); }

$file = PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php';

if (is_file($file)) {
	require $file;
}

$person = function ($id, $role, $more = array()) {
	return $more + array('id' => $id, 'role' => $role, 'member' => true, 'forms' => ($role < 3), 'erp' => ($role < 3), 'erp_readonly' => false);
};
$people = array(
	'administrator'    => $person(1, 0),
	'designer'         => $person(2, 1),
	'manager'          => $person(3, 2),
	'contributor'      => $person(5, 3, array('forms' => true, 'erp' => true)),
	'other_folder'     => $person(6, 3, array('forms' => true, 'erp' => true)),
	'without_module'   => $person(5, 3),
	'erp_reads_only'   => $person(5, 3, array('forms' => true, 'erp' => true, 'erp_readonly' => true)),
	'disabled'         => null,
	'narrow_app'       => $person(1, 0, array('record_scopes' => array('tasks:read'))),
);

// A route that answers whoever asks: the rights asked here are the only ones.
$run = function ($query) {
	$draft = (($query['complete'] ?? '') === 'false') || (($query['status'] ?? '') === 'draft');

	return array('status' => 200, 'body' => array('data' => array(array('id' => $draft ? 9 : 1, 'complete' => !$draft, 'status' => $draft ? 'draft' : 'issued'))));
};
$app = array('scopes' => array('pages:read'));
$talk = array('id' => 40, 'created_by' => 1);
$out = array();

foreach ($people as $name => $asker) {
	$handles = function ($id) use ($asker, $talk) {
		$card = ws_ai_draft_reads_proposal_read($asker, $talk, 100, $id);

		return $card ? $card['handle'] : null;
	};
	$changes = ws_ai_draft_reads_changes($asker);

	$out[$name] = array(
		'submissions' => ws_ai_draft_reads_extra('form_submissions', array('of_id' => 20), $asker, $run, array('limit' => '20')),
		'invoices'    => ws_ai_draft_reads_extra('invoices', array(), $asker, $run, array('limit' => '20')),
		'changes'     => array_column($changes, 'id'),
		'words'       => $changes ? $changes[0]['changes'] : array(),
		'mark'        => $changes ? $changes[0]['mark'] : '',
		'proposal'    => $handles(34),
		'older'       => $handles(35),
		'not_theirs'  => $handles(36),
		'editors_row' => $handles(1),
		'none'        => $handles(999),
		'told'        => array_map(function ($cards) { return array_column($cards, 'handle'); }, ws_ai_draft_reads_proposals_told($asker, array(121), array())),
	);
}

// Pinegrap AI's own application without the scope: its reader carries none.
$app = array('scopes' => array('tasks:read'));
$out['narrow_assistant'] = array(
	'changes'  => ws_ai_draft_reads_changes($people['administrator']),
	'proposal' => ws_ai_draft_reads_proposal_read($people['administrator'], $talk, 100, 34),
);
$app = array('scopes' => array('pages:read'));

// Taken away between two turns: the same person, asked again.
$rights[5] = array();
$out['taken_away'] = array(
	'submissions' => ws_ai_draft_reads_extra('form_submissions', array('of_id' => 20), $people['contributor'], $run, array('limit' => '20')),
	'changes'     => array_column(ws_ai_draft_reads_changes($people['contributor']), 'id'),
);
$out['no_form'] = ws_ai_draft_reads_extra('form_submissions', array('of_id' => 999), $people['contributor'], $run, array('limit' => '20'));
$out['next_page'] = ws_ai_draft_reads_extra('invoices', array(), $people['administrator'], $run, array('limit' => '20', 'cursor' => 'x'));
$out['by_status'] = ws_ai_draft_reads_extra('invoices', array('status' => 'issued'), $people['administrator'], $run, array('limit' => '20', 'status' => 'issued'));

echo '@@RESULT@@' . json_encode($out);
