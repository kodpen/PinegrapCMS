<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the undo of a new page an assistant's job made at once, on an
 * SQLite database: by its own Undo and with "Undo this run", the page comes
 * off the site first and then goes to the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $scenario where job 9 made page 70 (change 1, decided at the second
 * after its publishing, change 2) and changed product 5 (change 3). Folder 1
 * is on the site, 2 the drafts, 3 the Recycle Bin. The undo, its checks and
 * the two writers are the product's; what they ask of the rest of the site
 * stands in for it.
 *
 * @param string $scenario
 * @return array ok, error, done and failed of the undo; steps, folder and
 *               the changes' status after it
 */
function workspace_undo_new_page_test_run($scenario)
{
	$code = '';

	foreach (array(
		'change_made_undo.php' => array('ws_made_undo_is'),
		'agent_tiers.php'     => array('ws_agent_undo_reverse', 'ws_agent_undo_compares_nothing', 'ws_agent_undo_kinds', 'ws_agent_undo_stamps', 'ws_agent_undo_touched', 'ws_agent_undo_filled', 'ws_agent_undo_draft_stays', 'ws_agent_undo_open', 'ws_agent_change_undo_check', 'ws_agent_change_undo'),
		'assist_page_new.php' => array('ws_assist_pn_check', 'ws_assist_pn_own_publishing', 'ws_assist_pn_undo_held', 'ws_assist_pn_record_of', 'ws_assist_pn_undo_publishing', 'ws_change_write_page_new', 'ws_change_write_page_publish'),
		'assist_card.php'     => array('ws_assist_undo_run', 'ws_assist_undo_run_offered', 'ws_assist_undo_run_text', 'ws_assist_card_plural'),
	) as $file => $names) {
		foreach ($names as $name) {
			$code .= pg_test_function_text('includes/workspace/' . $file, $name) . "\n";
		}
	}

	$code = str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS[\'affected\']', $code);
	$code = preg_replace("~require_once\\(PG_FUNCTIONS_DIR[^;]*;~", '', $code);

	return pg_test_php_run('$code = ' . var_export($code, true) . ";\n" . <<<'PHP'
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, request_id INT, assist_job_id INT, channel_id INT DEFAULT 4, message_id INT DEFAULT 8, chain_id INT DEFAULT 0, record_type TEXT, record_id INT,
	action TEXT, fields TEXT, snapshot TEXT, status TEXT DEFAULT 'applied', applied_by_kind TEXT DEFAULT 'assist', decided_at INT, undone_by INT DEFAULT 0, undone_at INT DEFAULT 0, requested_by INT DEFAULT 5);
CREATE TABLE page (page_id INT, page_name TEXT, page_folder INT, page_user INT DEFAULT 5);
INSERT INTO page (page_id, page_name, page_folder) VALUES (70, 'spring', 1);");
$now = time() - 1200;
$add = $pdo->prepare('INSERT INTO ws_ai_changes (id, request_id, assist_job_id, record_type, record_id, action, fields, decided_at) VALUES (?, ?, 9, ?, ?, ?, ?, ?)');
$add->execute(array(1, 20, 'page_new', 70, 'create', '[{"name":"title","from":null,"to":"Spring"},{"name":"publish","from":null,"to":true}]', $now + 1));
$add->execute(array(2, 20, 'page_publish', 70, 'update', '[{"name":"published","from":false,"to":true}]', $now));
$add->execute(array(3, 21, 'product', 5, 'update', '[{"name":"name","from":"A","to":"B"}]', $now - 60));
define('WS_TIER_REVERSIBLE', 2);
define('WS_AGENT_UNDO_SECONDS', 604800);
define('WS_AGENT_UNDO_WRITE_SECONDS', 10);
$steps = array();
$bin_ready = true;
$held = '';
function db($sql) { $GLOBALS['affected'] = $GLOBALS['pdo']->exec($sql); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => is_array($text['vars']) ? $text['vars'][0] : $text['vars'], '{suffix:1}' => $text['suffix'] ?? '')) : $text; }
function ws_change_types()
{
	return array(
		'page_new'     => array('tag' => 'page', 'actions' => array('create', 'delete'), 'fields' => array('title' => array('text', 255, 'Title', ''), 'publish' => array('bool', 0, 'Publish', ''))),
		'page_publish' => array('tag' => 'page', 'actions' => array('update'), 'fields' => array('published' => array('bool', 0, 'On the site', '__pn_live'))),
		'product'      => array('tag' => 'product', 'actions' => array('create', 'update', 'delete'), 'fields' => array('name' => array('text', 255, 'Name', 'name'))),
	);
}
function ws_change_apply_record_check($viewer, $change)
{
	$folder = (int) db_value('SELECT page_folder FROM page');
	$record = array('id' => (int) $change['record_id'], 'page_name' => 'spring', '__pn_live' => $folder === 1, '__pn_binned' => $folder === 3);
	$fields = json_decode($change['fields'], true);
	$error = ($change['record_type'] === 'product') ? '' : ws_assist_pn_check($viewer, $change['record_type'], $change['action'], $record, array_column($fields, 'to', 'name'));
	$stale = ($change['record_type'] === 'page_publish') && ($record['__pn_live'] !== $fields[0]['from']);
	return array('ok' => ($error === '') && !$stale, 'error' => $error, 'stale' => $stale, 'record' => $record, 'fields' => $fields, 'values' => array_column($fields, 'to', 'name'));
}
function ws_change_write($viewer, $type, $action, $record, $values)
{
	return ($type === 'product') ? array('ok' => true, 'error' => '') : call_user_func('ws_change_write_' . $type, $viewer, $action, $record, $values);
}
function pg_page_draft_move($id, $off, $folder, $user) { $GLOBALS['steps'][] = $off ? 'off the site' : 'on the site'; db('UPDATE page SET page_folder = ' . ($off ? 2 : 1) . (($user === null) ? '' : ', page_user = ' . (int) $user)); return true; }
function pg_recycle_page($id, $user) { $GLOBALS['steps'][] = 'binned'; db('UPDATE page SET page_folder = 3'); return array('status' => 'binned', 'message' => ''); }
function pg_experiment_variant_hold_message($id, $name) { return $GLOBALS['held']; }
function pg_recycle_bin_folder_ids() { return array(3); }
function pg_page_is_draft($folder) { return $folder === 2; }
function pg_user_id_is_keeper($id) { return (int) $id === 99; }
function ws_keeper_page_touched($id) { return (int) db_value('SELECT page_user FROM page') !== 99; }
function ws_change_recycle_ready() { return $GLOBALS['bin_ready']; }
function ws_agent_undo_said($viewer, $change) { return array('ok' => true, 'error' => '', 'decision_id' => 1); }
function ws_task_whole_kept($row) { return null; }
function ws_change_row_tier($row, $types) { return 2; }
function ws_change_undo_name() { return 'x'; }
function ws_change_maker($change) { return 'Someone'; }
function ws_assist_job($id) { return array('id' => $id, 'channel_id' => 4, 'actor_id' => $GLOBALS['actor'] ?? 0); }
function ws_assist_config_change($id, $change) { $GLOBALS['steps'][] = json_encode($change(array('keeper' => array('opened' => array('order:1')), 'v' => 1))); return true; }
function ws_keeper_chain_waiting($job) { return array($job); }
function ws_site_keeper_waiting_remove($ids, $by, $now) { $GLOBALS['steps'][] = 'no wake for ' . implode(',', $ids) . ' by ' . $by; return 1; }
function ws_channel($id) { return array('id' => $id); }
foreach (array('ws_changes_ready', 'ws_agent_undo_ready', 'ws_change_place_open', 'ws_change_allowed', 'ws_enabled', 'ws_can_read_channel', 'ws_can_post_channel') as $yes) { eval('function ' . $yes . '() { return true; }'); }
foreach (array('ws_bulk_work_row_is', 'ws_change_erased', 'ws_agent_undo_asked', 'ws_agent_undo_texts', 'ws_change_decision_named') as $no) { eval('function ' . $no . '() { return false; }'); }
foreach (array('ws_ai_tw_undone', 'ws_agent_undo_always', 'ws_bulk_work_types', 'ws_assist_design_undo_ids', 'ws_change_site_after', 'ws_change_notice_lines', 'ws_pr_alts_back') as $none) { eval('function ' . $none . '() { return array(); }'); }
foreach (array('ws_change_open_load', 'ws_change_site_before', 'ws_change_new_decided', 'ws_assist_pn_load', 'ws_change_log', 'ws_assist_pl_left') as $quiet) { eval('function ' . $quiet . '() { }'); }
if (!defined('PG_FUNCTIONS_DIR')) { define('PG_FUNCTIONS_DIR', $pg_dir); }
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
eval($code);
$viewer = array('id' => 5, 'role' => 0);
PHP
	. "\n" . $scenario . "\n" . <<<'PHP'
$states = array_column(db_items('SELECT id, status FROM ws_ai_changes ORDER BY id'), 'status', 'id');
echo json_encode(array_intersect_key($done, array('ok' => 1, 'error' => 1, 'done' => 1, 'failed' => 1)) + array('steps' => $steps, 'folder' => (int) db_value('SELECT page_folder FROM page'), 'states' => $states));
PHP
	);
}

// The new page of the catalogue has a way back though no field of it is kept
// in a column; an update of such a field, or a kind with a column, has not.
function test_workspace_undo_new_page_way_back()
{
	$types = ws_assist_pn_kinds();
	$row = array('record_type' => 'page_new', 'action' => 'create', 'record_id' => 70, 'fields' => json_encode(array(
		array('name' => 'title', 'from' => null, 'to' => 'Spring'), array('name' => 'words', 'from' => null, 'to' => array('sd_2:text' => 'New')), array('name' => 'pictures', 'from' => null, 'to' => array()))));

	pg_assert_same(array('action' => 'delete', 'fields' => array()), ws_agent_undo_reverse($row, $types));
	pg_assert_same(null, ws_agent_undo_reverse(array('record_id' => 0) + $row, $types), 'no page was made');

	$some = array('thing' => array('actions' => array('create', 'update', 'delete'), 'fields' => array('name' => array('text', 9, 'Name', 'name'), 'parent' => array('int', 9, 'Parent', ''))));
	$thing = array('record_type' => 'thing', 'action' => 'create', 'record_id' => 7, 'fields' => json_encode(array(array('name' => 'name', 'from' => '', 'to' => 'A'), array('name' => 'parent', 'from' => 0, 'to' => 3))));
	pg_assert_same(null, ws_agent_undo_reverse($thing, $some), 'one value of it cannot be compared');

	unset($some['thing']['fields']['name']);
	pg_assert_same(null, ws_agent_undo_reverse(array('action' => 'update') + $thing, $some), 'an update has no value to go back to');
}

// The button is left off where the undo would be refused, with the undo's own
// words: a page a person put on the site or into the Recycle Bin.
function test_workspace_undo_new_page_is_not_offered_where_it_is_refused()
{
	$run = workspace_undo_new_page_test_run(<<<'PHP'
$row = db_item('SELECT * FROM ws_ai_changes WHERE id = 1');
$ask = function ($folder) use ($row, $viewer) { db('UPDATE page SET page_folder = ' . $folder); return array(ws_assist_pn_undo_held($row), ws_assist_undo_run_offered($viewer, array('id' => 9, 'channel_id' => 4))); };
$said = array('own' => $ask(1), 'draft' => $ask(2), 'binned' => $ask(3));
db("UPDATE ws_ai_changes SET status = 'undone' WHERE id = 2");
$said['by a person'] = $ask(1);
$undone = ws_agent_change_undo($viewer, 1);
$done = array('done' => $said, 'error' => $undone['error']);
PHP
	);

	if ($run === null) {
		return;
	}

	$live = 'This page is on the site now, so it is not taken back from here.';
	pg_assert_same(array('own' => array('', 3), 'draft' => array('', 3), 'binned' => array('This page is in the Recycle Bin.', 2), 'by a person' => array($live, 1)), $run['done']);
	pg_assert_same($live, $run['error'], 'the undo says the same');
	pg_assert_contains('$can_undo ? ws_assist_pn_undo_held($row) : \'\'', pg_test_function_text('includes/workspace/changes.php', 'ws_changes_map'));
}

// A draft a run wrote is offered its Undo while it reads as it was written;
// once its publication was taken back, or a person edited it, it stays and
// nothing is left to undo.
function test_workspace_undo_of_a_draft_that_changed_is_not_offered()
{
	$run = pg_test_php_run('$code = ' . var_export(pg_test_function_text('includes/workspace/agent_tiers.php', 'ws_agent_undo_draft_stays') . "\n"
		. pg_test_function_text('includes/workspace/agent_tiers.php', 'ws_agent_undo_touched') . "\n" . pg_test_function_text('includes/workspace/agent_tiers.php', 'ws_agent_undo_stamps'), true) . ";\n" . <<<'PHP'
define('WS_AGENT_UNDO_WRITE_SECONDS', 10);
function lang($text) { return $text; }
function db_value($sql) { return $GLOBALS['complete']; }
function ws_agent_undo_reverse($change) { return array('action' => 'delete', 'fields' => array(array('name' => 'answers', 'from' => 'A', 'to' => ''))); }
function ws_change_apply_record_check($viewer, $change) { $GLOBALS['asked'] = $change['action']; return $GLOBALS['laid']; }
eval($code);
$change = array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 7, 'decided_at' => 1000);
$ask = function ($complete, $laid, $more = array()) use ($change) { $GLOBALS['complete'] = $complete; $GLOBALS['laid'] = $laid + array('error' => '', 'stale' => false); return ws_agent_undo_draft_stays(array('id' => 5), $more + $change); };
$as_made = array('ok' => true, 'record' => array('last_modified_timestamp' => 1004));
$edited = array('ok' => true, 'record' => array('last_modified_timestamp' => 1300));
echo json_encode(array($ask('0', $as_made), $asked, $ask('0', $edited), $ask('0', array('ok' => false, 'stale' => true)), $ask('0', array('ok' => false, 'error' => 'No right')), $ask('1', $edited), $ask('0', $edited, array('record_type' => 'task'))));
PHP
	);

	if ($run === null) {
		return;
	}

	$stays = 'The record changed after this change, so it cannot be undone.';
	pg_assert_same(array('', 'delete', $stays, $stays, 'No right', '', ''), $run);
	pg_assert_contains('ws_agent_undo_draft_stays($viewer, $change) === \'\'', pg_test_function_text('includes/workspace/assist_card.php', 'ws_assist_undo_run_offered'));
	pg_assert_contains('ws_agent_undo_draft_stays($viewer, $row)', pg_test_function_text('includes/workspace/changes.php', 'ws_changes_map'));
}

// "Undo this run": the publishing goes first though it carries the older
// second, and nothing of the run is left.
function test_workspace_undo_new_page_with_the_run()
{
	$run = workspace_undo_new_page_test_run('$done = ws_assist_undo_run($viewer, 9);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ok' => true, 'error' => '', 'done' => 3, 'failed' => 0, 'steps' => array('off the site', 'binned'), 'folder' => 3, 'states' => array(1 => 'undone', 2 => 'undone', 3 => 'undone')), $run);

	$keeper = workspace_undo_new_page_test_run('$actor = 99; $done = ws_assist_undo_run($viewer, 9);');
	pg_assert_same(array('off the site', 'binned', '{"keeper":{"undone":true,"opened":["order:1"]},"v":1}', 'no wake for 9 by 5'), $keeper['steps'], 'a run of the Site keeper that was cut is not gone on with');
}

// Its own Undo takes the publishing back with it, and touches nothing else.
function test_workspace_undo_new_page_by_itself()
{
	$run = workspace_undo_new_page_test_run('$done = ws_agent_change_undo($viewer, 1);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ok' => true, 'error' => '', 'steps' => array('off the site', 'binned'), 'folder' => 3, 'states' => array(1 => 'undone', 2 => 'undone', 3 => 'applied')), $run);

	$draft = workspace_undo_new_page_test_run('ws_agent_change_undo($viewer, 2); $steps[] = "then"; $done = ws_agent_change_undo($viewer, 1);');
	pg_assert_same(array('off the site', 'then', 'binned'), $draft['steps'], 'a draft goes straight to the bin');
}

// A page a person put on the site is not taken off it by the undo.
function test_workspace_undo_new_page_a_person_published()
{
	$run = workspace_undo_new_page_test_run('db("UPDATE ws_ai_changes SET applied_by_kind = \'user\' WHERE id = 2"); $done = ws_agent_change_undo($viewer, 1);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ok' => false, 'error' => 'This page is on the site now, so it is not taken back from here.', 'steps' => array(), 'folder' => 1, 'states' => array(1 => 'applied', 2 => 'applied', 3 => 'applied')), $run);
}

// A page the Recycle Bin would not take stays on the site.
function test_workspace_undo_new_page_no_half_undo()
{
	foreach (array('$bin_ready = false;' => 'This site has no Recycle Bin, so a page is not deleted from here.', '$held = "An experiment holds it.";' => 'An experiment holds it.') as $world => $why) {
		$run = workspace_undo_new_page_test_run($world . ' $done = ws_agent_change_undo($viewer, 1);');

		if ($run === null) {
			return;
		}

		pg_assert_same(array('ok' => false, 'error' => $why, 'steps' => array(), 'folder' => 1, 'states' => array(1 => 'applied', 2 => 'applied', 3 => 'applied')), $run);
	}
}

// The Site keeper's page goes as it was left; one a person changed since stays
// as it is, on the site too.
function test_workspace_undo_new_page_of_the_site_keeper()
{
	$keeper = "db('UPDATE ws_ai_changes SET requested_by = 99'); db('UPDATE page SET page_user = 99'); ";
	$run = workspace_undo_new_page_test_run($keeper . '$done = ws_agent_change_undo($viewer, 1);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, array('off the site', 'binned')), array($run['ok'], $run['steps']));

	$run = workspace_undo_new_page_test_run($keeper . "db('UPDATE page SET page_user = 5'); " . '$done = ws_agent_change_undo($viewer, 1);');
	pg_assert_same(array(false, array(), 1), array($run['ok'], $run['steps'], $run['folder']));
}

// The draft a run wrote stays: said beside what was undone, and pressed once
// more there is nothing left to undo.
function test_workspace_undo_new_page_a_draft_that_stays()
{
	$scenario = 'db("CREATE TABLE forms (id INT, complete INT); INSERT INTO forms VALUES (8, 0); UPDATE ws_ai_changes SET record_type = \'record_new\', record_id = 8 WHERE id = 1; DELETE FROM ws_ai_changes WHERE id = 2");
		$first = $done = ws_assist_undo_run($viewer, 9); $steps[] = $first["done"] . " " . $first["failed"] . " " . substr_count($first["text"], "draft it wrote stays");';
	$run = workspace_undo_new_page_test_run($scenario);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('1 0 1'), $run['steps']);
	$again = workspace_undo_new_page_test_run($scenario . ' $done = ws_assist_undo_run($viewer, 9);');
	pg_assert_same(array(false, 'Nothing of this run can be undone any more.'), array($again['ok'], $again['error']));
}
