<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a change whose pictures were put and which was not written after
 * all, on an SQLite database: the pictures leave the site, the change names
 * them as before, and the next press lays them anew.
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
 * Runs $scenario on change 1, a product's pictures with the job's picture m1.
 * The apply, the keeper's last look and what takes the pictures back are the
 * product's; what they ask of the rest of the site stands in for it. A picture
 * is laid only where the change names it by its id.
 *
 * @param string $scenario
 * @return array|null
 */
function workspace_change_put_again_run($scenario)
{
	$code = '';

	foreach (array(
		'changes.php'                  => array('ws_change_apply'),
		'site_keeper_apply.php'        => array('ws_keeper_write_refused', 'ws_keeper_why_whose', 'ws_keeper_leave'),
		'assist_picture_languages.php' => array('ws_assist_pl_left', 'ws_assist_pl_ids'),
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
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT DEFAULT 9, channel_id INT DEFAULT 4, message_id INT DEFAULT 8, chain_id INT DEFAULT 0, record_type TEXT DEFAULT 'product', record_id INT DEFAULT 5,
	action TEXT DEFAULT 'update', fields TEXT, status TEXT DEFAULT 'pending', error TEXT DEFAULT '', decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, requested_by INT DEFAULT 99);");
$pdo->prepare('INSERT INTO ws_ai_changes (id, fields) VALUES (1, ?)')->execute(array('[{"name":"images","from":[],"to":["m1"]}]'));
$why = '';
$write_error = '';
$put = 0;
$on_site = array();
$written = array();
$covers = array();
$forgotten = array();
function db($sql) { $GLOBALS['affected'] = $GLOBALS['pdo']->exec($sql); }
function db_q($sql, $values) { $GLOBALS['pdo']->prepare($sql)->execute($values); return true; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function row() { return $GLOBALS['pdo']->query('SELECT * FROM ws_ai_changes WHERE id = 1')->fetch(PDO::FETCH_ASSOC); }
function ws_change_apply_check() { return array('ok' => true, 'error' => '', 'change' => row(), 'mcp' => null, 'channel' => array('id' => 4), 'choices' => array()); }
function ws_change_types() { return array('product' => array('tag' => 'product')); }
function ws_change_standing_leave() { return array('id' => 1); }
function ws_flow_unread_turned_on() { return ''; }
function ws_assist_tr_kinds() { return array(); }
function ws_change_apply_record_check($viewer, $change)
{
	$fields = json_decode($change['fields'], true);
	return array('ok' => true, 'error' => '', 'stale' => false, 'record' => array('id' => 5), 'fields' => $fields, 'values' => array_column($fields, 'to', 'name'));
}
function ws_assist_pictures_lay($viewer, $change, $laid)
{
	if ($laid['values']['images'] !== array('m1')) { return array('error' => $laid['values']['images'][0] . ' is not a picture you can use from the file manager.'); }
	$name = 'cover-' . (++$GLOBALS['put']) . '.png';
	$GLOBALS['on_site'] = array($name);
	$laid['fields'][0]['to'] = array($name);
	$laid['fields'][0]['put'] = array(array('id' => 'm1', 'name' => $name));
	return array('fields' => $laid['fields'], 'values' => array('images' => array($name)), 'said' => '1 picture put: ' . $name) + ($GLOBALS['covers'] ? array('covers' => $GLOBALS['covers']) : array());
}
function ws_change_covers_forget($covers) { $GLOBALS['forgotten'] = $covers; }
function ws_assist_picture_list() { return array('m1' => array('id' => 'm1', 'put' => array('id' => 60, 'bytes' => 'a', 'beside' => array('61' => 'b')))); }
function ws_assist_pictures_take_back() { $gone = $GLOBALS['on_site']; $GLOBALS['on_site'] = array(); return $gone; }
function ws_assist_job($id) { return array('id' => $id); }
function pg_user_id_is_keeper($id) { return (int) $id === 99; }
function ws_keeper_apply_why() { return $GLOBALS['why']; }
function ws_keeper_why_said($why) { return ($why === '') ? '' : 'Left to a person.'; }
function ws_publish_change() { return null; }
function ws_change_write($viewer, $type, $action, $record, $values)
{
	if ($GLOBALS['write_error'] !== '') { return array('ok' => false, 'error' => $GLOBALS['write_error']); }
	$GLOBALS['written'] = $values['images'];
	throw new RuntimeException('written');
}
foreach (array('ws_change_job_pictures', 'ws_change_keeper_writes', 'ws_keeper_job_is') as $yes) { eval('function ' . $yes . '() { return true; }'); }
foreach (array('ws_change_row_asks_always', 'ws_content_rules_marked', 'ws_change_person_only', 'ws_change_card_only', 'ws_change_deletes_upload', 'ws_change_document_is', 'ws_bulk_work_row_is', 'ws_change_takes_canvas') as $no) { eval('function ' . $no . '() { return false; }'); }
foreach (array('ws_assist_pictures_wait', 'ws_change_open_load', 'ws_change_site_before', 'ws_message_touch', 'ws_change_told_job', 'ws_change_new_decided', 'ws_change_log') as $quiet) { eval('function ' . $quiet . '() { }'); }
eval($code);
// What follows the write is not asked about here.
$press = function ($by_app) {
	try { $said = ws_change_apply(array('id' => 5, 'role' => 0), 1, $by_app)['error']; } catch (RuntimeException $end) { $said = $end->getMessage(); }
	$row = row();
	return array('said' => $said, 'status' => $row['status'], 'to' => json_decode($row['fields'], true)[0]['to'], 'on the site' => $GLOBALS['on_site']);
};
PHP
	. "\n" . $scenario . "\necho json_encode(\$done);");
}

// The Site keeper lost its leave between the picture and the write: the
// proposal waits, and the person's press puts the picture and writes it.
function test_workspace_change_put_again_after_the_keeper_was_refused()
{
	$run = workspace_change_put_again_run(<<<'PHP'
$why = 'permission';
$done = array($press('assist'));
$why = '';
$done[] = $press(false);
$done[] = $written;
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('said' => 'Left to a person.', 'status' => 'pending', 'to' => array('m1'), 'on the site' => array()), $run[0], 'the change names the job\'s picture again');
	pg_assert_same('written', $run[1]['said']);
	pg_assert_same(array('cover-2.png'), $run[1]['on the site']);
	pg_assert_same(array('cover-2.png'), $run[2]);
}

// A write that failed, which a chain's step can try again; a canvas laid in
// another field is taken away with it.
function test_workspace_change_put_again_after_a_failed_write()
{
	$run = workspace_change_put_again_run(<<<'PHP'
$write_error = 'It was not saved.';
$again = function () { db("UPDATE ws_ai_changes SET status = 'pending' WHERE id = 1"); };
$done = array($press(false));
$again();
$covers = array(70 => 'canvas.png');
$done[] = array($press(false)['to'], $forgotten);
$again();
$write_error = '';
$done[] = $press(false)['said'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('said' => 'It was not saved.', 'status' => 'failed', 'to' => array('m1'), 'on the site' => array()), $run[0]);
	pg_assert_same(array(array('m1'), array('70' => 'canvas.png')), $run[1]);
	pg_assert_same('written', $run[2]);
}
