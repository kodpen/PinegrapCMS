<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the contact group rights of includes/fn/auth.php over rows held in an
 * array, beside the two queries that asked the database for each group, and
 * counts what each asks. Prints the outcomes as JSON after @@RESULT@@.
 *
 * Not a test file: tests/contact_group_rights_read_once_test.php runs it as a
 * process of its own, because it declares its own database helpers.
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

// contact group id => its e-mail subscription setting.
$GLOBALS['run_groups'] = array(4 => 1, 5 => 0, 14 => 1, 17 => 0, 40 => 1);

// Rows of users_contact_groups_xref: user, group. User 11 has none, 12 one, 13
// several, one of them twice and one that is deleted, 14 the group 0.
$GLOBALS['run_rights'] = array(
	array(1, 4), array(12, 4), array(13, 5), array(13, 14), array(13, 14), array(13, 999), array(14, 0), array(15, 17),
);

$GLOBALS['run_queries'] = array();
$GLOBALS['run_fails'] = false;
$GLOBALS['run_errors'] = 0;

function lang($text) { return $text; }
function output_error($message) { $GLOBALS['run_errors']++; }

// The number a text starts with, as the database compares it with an id.
function run_number($text)
{
	return (float) $text;
}

function run_next($result) { $row = $result->current(); $result->next(); return $row; }
function run_first($result) { return array_values($result->current()); }

function db_q($sql, $params = array())
{
	pg_folder_rights_drop($sql);
	$GLOBALS['run_queries'][] = $sql;

	if ($GLOBALS['run_fails']) {
		return false;
	}

	$rows = array();

	foreach ($GLOBALS['run_rights'] as $right) {
		if (($right[0] == run_number($params[0])) && (!isset($params[1]) || ($right[1] == run_number($params[1])))) {
			$rows[] = array('contact_group_id' => (string) $right[1]);
		}
	}

	if (stripos($sql, 'count(*)') !== false) {
		$rows = array(array('count(*)' => (string) count($rows)));
	}

	return new ArrayIterator($rows);
}

// A statement as the database helpers run it: the reading is told of it, then
// the rows change.
function run_write($sql, $change)
{
	pg_folder_rights_drop($sql);
	$change();
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));

foreach (array('pg_contact_group_rights_kept', 'pg_contact_group_rights_drop', 'pg_contact_group_rights_of', 'validate_contact_group_access', 'validate_contacts_access') as $name) {
	if (!preg_match('/^function &?' . $name . '\(.*?^}/ms', $source, $found)) {
		exit('No function ' . $name);
	}

	eval(str_replace('mysqli_fetch_assoc(', 'run_next(', $found[0]));
}

// ─── The two questions as they were asked of the database ────────────────────

function old_group($user, $group_id)
{
	if ($user['role'] < 3) {
		return true;
	}

	return count(db_q('SELECT user_id FROM users_contact_groups_xref WHERE (user_id = ?) AND (contact_group_id = ?)', array((string) $user['id'], (string) $group_id))) > 0;
}

function old_contacts($user)
{
	if ($user['role'] < 3) {
		return true;
	}

	return ($user['manage_contacts'] == true) && (run_first(db_q('SELECT count(*) FROM users_contact_groups_xref WHERE user_id = ?', array((string) $user['id'])))[0] > 0);
}

// Every user, role and group; what the two answer differently.
function run_compare($name, &$result)
{
	$groups = array_merge(array_keys($GLOBALS['run_groups']), array(0, 999, 1000, '4', ' 14', '4.0', '4.5', '4 or 1', 'abc', '', null, '-4'));
	$wrong = array();
	$opened = array(0 => 0, 1 => 0);
	$asked = 0;

	foreach (array(0, 1, 2, 3) as $role) {
		foreach (array(1, 11, 12, '13', 14, 15, 16) as $id) {
			foreach (array(true, false) as $manages) {
				$user = array('id' => $id, 'role' => $role, 'manage_contacts' => $manages);

				if (old_contacts($user) !== validate_contacts_access($user, true)) {
					$wrong[] = json_encode(array($user, 'contacts'));
				}

				foreach ($groups as $group) {
					$old = old_group($user, $group);
					$asked++;

					if (isset($GLOBALS['run_groups'][(int) $group])) {
						$opened[$GLOBALS['run_groups'][(int) $group]] += (int) (($role === 3) && $old);
					}

					if ($old !== validate_contact_group_access($user, $group)) {
						$wrong[] = json_encode(array($user, $group, $old));
					}
				}
			}
		}
	}

	$result['compare'][$name] = array('wrong' => $wrong, 'opened' => $opened, 'asked' => $asked);
}

// How many of the statements run by $does read the rights.
function run_counted($does)
{
	$GLOBALS['run_queries'] = array();
	$does();

	return count($GLOBALS['run_queries']);
}

function run_wait()
{
	usleep((int) (PG_FOLDER_RIGHTS_SECONDS * 1000000) + 50000);
}

$result = array();
$one = array('id' => 12, 'role' => 3, 'manage_contacts' => true);
$none = array('id' => 11, 'role' => 3, 'manage_contacts' => true);

run_compare('as they stand', $result);

// Edit User takes every row of the user away and writes the ticked ones.
run_write("DELETE FROM users_contact_groups_xref WHERE user_id = '13'", function () {
	$GLOBALS['run_rights'] = array_values(array_filter($GLOBALS['run_rights'], function ($right) { return $right[0] !== 13; }));
});
run_compare('all taken away', $result);

run_write("INSERT INTO users_contact_groups_xref (user_id, contact_group_id) VALUES ('13', '40')", function () { $GLOBALS['run_rights'][] = array(13, 40); });
run_compare('one given', $result);

// An import makes a group and gives it to the user who has none.
$before = validate_contact_group_access($none, 41);
run_write("INSERT INTO contact_groups (name) VALUES ('New')", function () { $GLOBALS['run_groups'][41] = 1; });
$made = validate_contact_group_access($none, 41);
run_write('INSERT INTO `users_contact_groups_xref` VALUES (11, 41)', function () { $GLOBALS['run_rights'][] = array(11, 41); });
$result['new group'] = array($before, $made, validate_contact_group_access($none, 41), validate_contacts_access($none, true));
run_compare('a group made and given', $result);

run_write("DELETE FROM users_contact_groups_xref WHERE contact_group_id = '4'", function () {
	$GLOBALS['run_rights'] = array_values(array_filter($GLOBALS['run_rights'], function ($right) { return $right[1] !== 4; }));
	unset($GLOBALS['run_groups'][4]);
});
run_compare('a group deleted', $result);

// What a list of 300 groups asks, for each kind of user.
foreach (array('one' => $one, 'none' => array('id' => 16) + $none, 'manager' => array('role' => 2) + $one, 'administrator' => array('role' => 0) + $one) as $name => $user) {
	run_wait();
	$result['list'][$name] = run_counted(function () use ($user) {
		validate_contacts_access($user, true);

		for ($group = 1; $group <= 300; $group++) {
			validate_contact_group_access($user, $group);
		}
	});
}

// A right taken away by another request is seen once the reading is old, and at
// once where the request asks who the person is anew.
$other = array('id' => 15, 'role' => 3, 'manage_contacts' => true);
$result['wait'][] = validate_contact_group_access($other, 17);
$kept = $GLOBALS['run_rights'];
$GLOBALS['run_rights'] = array();
run_wait();
$result['wait'][] = validate_contact_group_access($other, 17);
$GLOBALS['run_rights'] = $kept;
$GLOBALS['ws_person_asks'] = 1;
$result['asks'][] = validate_contact_group_access($other, 17);
$GLOBALS['run_rights'] = array();
$GLOBALS['ws_person_asks'] = 2;
$result['asks'][] = validate_contact_group_access($other, 17);
$GLOBALS['run_rights'] = $kept;

// A read that fails gives no group, says so, and is not kept.
pg_folder_rights_drop('ROLLBACK');
$GLOBALS['run_fails'] = true;
$result['failed'] = array(validate_contact_group_access($other, 17), validate_contacts_access($other, true), $GLOBALS['run_errors']);
$GLOBALS['run_fails'] = false;
$result['after a failure'] = validate_contact_group_access($other, 17);

// More users than are held.
$held = array();
for ($user = 1000; $user < 1000 + (2 * PG_FOLDER_RIGHTS_USERS); $user++) {
	pg_contact_group_rights_of($user);
	$held[] = count(pg_contact_group_rights_kept()['of']);
}
$result['held'] = max($held);

// Which statements drop the reading.
foreach (array(
	'SELECT contact_group_id FROM users_contact_groups_xref', '(SELECT 1) UNION (SELECT 2)', 'SHOW COLUMNS FROM users_contact_groups_xref',
	"UPDATE contact_groups SET name = 'A'", 'INSERT INTO contacts_contact_groups_xref VALUES (1, 2)',
	"DELETE FROM users_contact_groups_xref WHERE user_id = '1'", ' insert ignore into `users_contact_groups_xref` values (1, 2)', 'REPLACE INTO users_contact_groups_xref VALUES (1, 2)',
	'TRUNCATE TABLE users_contact_groups_xref', 'ROLLBACK', "SELECT GET_LOCK('a', 5)",
) as $sql) {
	pg_contact_group_rights_of(15);
	pg_folder_rights_drop($sql);
	$result['drops'][$sql] = (pg_contact_group_rights_kept()['of'] === array());
}

echo '@@RESULT@@' . json_encode($result);
