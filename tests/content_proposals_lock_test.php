<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the change's lock beyond Apply and Dismiss
 * (includes/fn/content_proposals.php): the editor's own save of a page with
 * a waiting change, Withdraw and Take back hold it too, so a designer's
 * Apply never marks applied a change its editor replaced or withdrew while
 * it ran.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

// Runs $call in a PHP process of its own on a fake database: GET_LOCK
// answers $lock, each read of design_proposals answers the next of $rows
// (the last one again when they run out). Answers the result and the
// statements run ('read', 'lock', 'write', 'unlock'), null when PHP cannot
// be started.
function content_proposals_lock_run($call, $lock, array $rows, $page = 'gone')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcplock');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["lock"] = ' . var_export((int) $lock, true) . ';' . "\n"
		. '$GLOBALS["rows"] = ' . var_export($rows, true) . ';' . "\n"
		. '$GLOBALS["call"] = ' . var_export((string) $call, true) . ';' . "\n"
		. '$GLOBALS["page"] = ' . var_export((string) $page, true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['ran'] = array();
function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_page_tree_json($page_id) { return '{"type":"root","props":[],"children":[]}'; }
function pg_designer_tree_encode($tree) { return json_encode($tree); }
function pg_designer_load_pages($style_id) { return array(); }
function pg_db_bind($sql, array $params, $escape) { return $sql; }
function pg_recycle_page_binned($page_id) { return $GLOBALS['page'] === 'binned'; }
function db_item($sql)
{
	if (strpos($sql, 'FROM page') !== false) {
		return ($GLOBALS['page'] === 'binned') ? array('page_id' => 7, 'page_style' => 2) : null;
	}
	if (strpos($sql, 'FROM design_proposals') === false) {
		return null;
	}
	$GLOBALS['ran'][] = 'read';
	$row = (count($GLOBALS['rows']) > 1) ? array_shift($GLOBALS['rows']) : $GLOBALS['rows'][0];
	return $row;
}
function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		$GLOBALS['ran'][] = 'lock';
		return $GLOBALS['lock'];
	}
	if (strpos($sql, 'RELEASE_LOCK') !== false) {
		$GLOBALS['ran'][] = 'unlock';
		return 1;
	}
	return null;
}
function db_values($sql) { return array(); }
function db_items($sql) { return array(); }
function db_q($sql, $params = array()) { $GLOBALS['ran'][] = 'write'; return true; }
class db { public static $con = null; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

$editor = array('id' => 9, 'role' => 2, 'username' => 'editor');
$designer = array('id' => 1, 'role' => 0, 'username' => 'designer');
$tree = array('type' => 'root', 'props' => array(), 'children' => array());

if ($GLOBALS['call'] === 'hold') {
	$result = pg_content_proposals_hold($editor, 7, 2, $tree, array());
} elseif ($GLOBALS['call'] === 'withdraw') {
	$result = pg_content_proposals_withdraw($editor, 3);
} else {
	$result = pg_content_proposals_revert($designer, 3);
}

echo json_encode(array('result' => $result, 'ran' => $GLOBALS['ran']));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the fake run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

function content_proposals_lock_row($status, $requested_by = 9)
{
	return array('id' => 3, 'agent' => 'editor', 'page_id' => 7, 'style_id' => 2, 'status' => $status, 'ops' => '[]', 'steps' => '',
		'requested_by' => $requested_by, 'decided_by' => 1, 'message_id' => 0, 'channel_id' => 0,
		'applied_to' => 'page', 'before_tree' => '{}', 'after_hash' => 'x');
}

// An editor's save of a page whose change a designer is applying (or
// dismissing) waited for nothing: Apply wrote the operations it had read and
// then marked the row applied, which by then held the editor's newer save,
// so that save was never put on the page and never shown again. The save now
// takes the change's lock and is refused while a designer decides it.
function test_content_proposals_editor_save_waits_for_the_decision()
{
	$busy = content_proposals_lock_run('hold', 0, array(content_proposals_lock_row('pending')));

	if ($busy === null) {
		return;
	}

	pg_assert_false($busy['result']['ok'], 'refused while a designer decides the change');
	pg_assert_contains('Try again in a moment', $busy['result']['error']);
	pg_assert_false(in_array('write', $busy['ran'], true), 'nothing written without the lock');
	pg_assert_same(array('read', 'lock'), $busy['ran'], 'the waiting change found, then its lock asked for');
}

// Withdraw took no lock either: a withdrawal while Apply ran was then marked
// applied over, and the editor told their withdrawn change was put on the
// site. It now reads the change under the lock.
function test_content_proposals_withdraw_holds_the_lock()
{
	$busy = content_proposals_lock_run('withdraw', 0, array(content_proposals_lock_row('pending')));

	if ($busy === null) {
		return;
	}

	pg_assert_false($busy['result']['ok'], 'withdraw refused while another holds the change');
	pg_assert_same(array('lock'), $busy['ran'], 'nothing read or written without the lock');

	$free = content_proposals_lock_run('withdraw', 1, array(content_proposals_lock_row('pending')));
	pg_assert_same('lock', $free['ran'][0], 'the lock first');
	pg_assert_same('read', $free['ran'][1], 'the change read under it');
	pg_assert_same('unlock', end($free['ran']), 'let go at the end');
}

// Take back pressed twice wrote the page back twice: two History revisions
// and two Site Log lines. It holds the change's lock as Apply does.
function test_content_proposals_take_back_holds_the_lock()
{
	$busy = content_proposals_lock_run('revert', 0, array(content_proposals_lock_row('applied')));

	if ($busy === null) {
		return;
	}

	pg_assert_false($busy['result']['ok'], 'take back refused while another holds the change');
	pg_assert_same(array('lock'), $busy['ran'], 'nothing read or written without the lock');
}

// Apply under the lock marks only a change still waiting applied.
function test_content_proposals_apply_marks_only_a_waiting_change()
{
	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

	pg_assert_contains("error = '' WHERE id = ? AND status = 'pending'", $module, 'the applied mark is guarded');
}

// Take back of a change whose page was deleted said the page was saved again
// and to use History, which a deleted page has not; one whose page is in the
// Recycle Bin said only an applied change can be taken back. Each now names
// what stands in the way, and nothing is written.
function test_content_proposals_take_back_of_a_missing_page()
{
	$gone = content_proposals_lock_run('revert', 1, array(content_proposals_lock_row('applied')), 'gone');

	if ($gone === null) {
		return;
	}

	pg_assert_false($gone['result']['ok']);
	pg_assert_contains('was deleted', $gone['result']['error'], 'a deleted page');
	pg_assert_false(in_array('write', $gone['ran'], true), 'nothing written');

	$binned = content_proposals_lock_run('revert', 1, array(content_proposals_lock_row('applied')), 'binned');
	pg_assert_contains('Recycle Bin', $binned['result']['error'], 'a page in the Recycle Bin');
	pg_assert_false(in_array('write', $binned['ran'], true), 'nothing written');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/content_changes.php');
	pg_assert_contains("(\$status === 'applied') && !\$page_gone", $screen, 'no Take back button for a deleted page');
}
