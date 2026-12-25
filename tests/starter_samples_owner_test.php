<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample records of the classic starter site: they belong to the
 * administrator the installation made, so they do not count as sent by
 * visitors, and no layout of a page visitors or members read prints or
 * searches the sign-in name of the account they belong to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/starter_dump.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');

// The rows a dump holds for a table, by column name, values as written in the
// dump (escapes kept).
function _starter_samples_rows($sql, $table)
{
	$create = strpos($sql, 'CREATE TABLE `' . $table . '` (');
	pg_assert_true($create !== false, 'the dump makes ' . $table);
	preg_match_all('/^  `(\w+)`/m', substr($sql, $create, strpos($sql, "\n)", $create) - $create), $columns);

	$start = 'INSERT INTO `' . $table . '` VALUES ';
	$rows = array();
	$at = 0;

	while (($at = strpos($sql, $start, $at)) !== false) {
		$at += strlen($start);

		do {
			$at++;
			$values = array();

			do {
				if ($sql[$at] === "'") {
					$from = $at + 1;
					$at = $from;
					while ($sql[$at] !== "'") {
						$at += strcspn($sql, "'\\", $at);
						if ($sql[$at] === '\\') {
							$at += 2;
						}
					}
					$values[] = substr($sql, $from, $at - $from);
					$at++;
				} else {
					$length = strcspn($sql, ',)', $at);
					$values[] = substr($sql, $at, $length);
					$at += $length;
				}
				$end = $sql[$at];
				$at++;
			} while ($end === ',');

			$rows[] = array_combine($columns[1], $values);
			$next = $sql[$at];
			$at++;
		} while ($next === ',');
	}

	return $rows;
}

// Who may open a folder: its own access, else the nearest parent's.
function _starter_samples_access($folders, $folder_id)
{
	while (isset($folders[$folder_id])) {
		if ($folders[$folder_id]['folder_access_control_type'] !== '') {
			return $folders[$folder_id]['folder_access_control_type'];
		}
		$folder_id = $folders[$folder_id]['folder_parent'];
	}

	return 'public';
}

// `submitter` and `last_modifier` are sign-in names. Staff pages (private
// folders) keep them; every other page, in both collections, does not.
function test_starter_samples_no_sign_in_name_on_a_page_visitors_read()
{
	foreach (array('english_default', 'turkish_default') as $dump) {
		$sql = (string) pg_test_read_source(pg_test_starter_path($dump, 'sql.sql'));
		$folders = array_column(_starter_samples_rows($sql, 'folder'), null, 'folder_id');
		$pages = array_column(_starter_samples_rows($sql, 'page'), null, 'page_id');
		$read = array();
		$staff = 0;

		foreach (array('form_list_view_pages', 'form_item_view_pages') as $table) {
			foreach (_starter_samples_rows($sql, $table) as $row) {
				$page = isset($pages[$row['page_id']]) ? $pages[$row['page_id']] : null;
				$names = preg_match('/\^\^(submitter|last_modifier)\^\^|name:\s*(\\\\\'|&#39;|\\\\"|&quot;)(submitter|last_modifier)\b/', implode("\n", $row)) === 1;

				if (($page !== null) && (_starter_samples_access($folders, $page['page_folder']) === 'private')) {
					$staff += $names ? 1 : 0;
					continue;
				}

				$name = ($page !== null) ? $page['page_name'] : 'page ' . $row['page_id'];
				$read[$name] = true;
				pg_assert_false($names, $dump . '/' . $name . ' (' . $table . ' ' . $row['id'] . ') binds no sign-in name');
			}
		}

		foreach (array('blog', 'blog-post', 'blog-posts-widget', 'forum', 'forum-thread-view', 'classified-ads') as $name) {
			pg_assert_true(isset($read[$name]), $dump . ': ' . $name . ' was read');
		}

		pg_assert_true($staff > 0, $dump . ': the staff lists keep the name, so the search finds it where it stands');
	}
}

// The starter's own records and a customer's order form beside them, then
// what the installation writes over them.
function _starter_samples_db($dump)
{
	$sql = (string) pg_test_read_source(pg_test_starter_path($dump, 'sql.sql'));

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_role INT, user_contact INT)');
	$db->exec('INSERT INTO user VALUES (1, 0, 0)');
	$db->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, user_id INT, contact_id INT, last_modified_user_id INT, complete INT)');

	$insert = $db->prepare('INSERT INTO forms VALUES (?, ?, ?, ?, ?)');
	foreach (_starter_samples_rows($sql, 'forms') as $row) {
		$insert->execute(array((int) $row['id'], (int) $row['user_id'], (int) $row['contact_id'], (int) $row['last_modified_user_id'], (int) $row['complete']));
	}

	return $db;
}

function _starter_samples_counted($db)
{
	return intval($db->query('SELECT COUNT(*) FROM forms WHERE ' . pg_form_visitor_sql())->fetchColumn());
}

function test_starter_samples_belong_to_the_administrator()
{
	foreach (array('english_default' => 'en', 'turkish_default' => 'tr') as $dump => $language) {
		$db = _starter_samples_db($dump);
		$all = intval($db->query('SELECT COUNT(*) FROM forms')->fetchColumn());

		pg_assert_true(_starter_samples_counted($db) > 20, $dump . ': as dumped they count as visitors\' records');

		$db->exec(pg_install_samples_owner_sql($language, 1));

		pg_assert_same(0, _starter_samples_counted($db), $dump . ': none counts after the installation');
		pg_assert_same($all, intval($db->query('SELECT COUNT(*) FROM forms WHERE (user_id = 1) AND (last_modified_user_id = 1) AND (contact_id = 0)')->fetchColumn()), $dump . ': each is the administrator\'s');

		// What a visitor sends afterwards counts.
		$db->exec('INSERT INTO forms VALUES (9001, 0, 0, 0, 1)');
		pg_assert_same(1, _starter_samples_counted($db), $dump . ': a visitor\'s record counts');
	}
}

// A backup's records are its visitors'; without an account there is nobody to
// give the samples to; a starter without samples changes nothing.
function test_starter_samples_left_alone()
{
	pg_assert_same('', pg_install_samples_owner_sql('', 1), 'a restored backup');
	pg_assert_same('', pg_install_samples_owner_sql('en', 0), 'no administrator');

	$db = _starter_samples_db('english_default');
	$db->exec('DELETE FROM forms');
	pg_assert_same(0, intval($db->exec(pg_install_samples_owner_sql('en', 1))), 'no samples');
}

// The installer asks with the language that is '' for a backup, after the
// administrator is known.
function test_starter_samples_installer_call()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$call = strpos($source, 'pg_install_samples_owner_sql($install_new_site_language, $user_id)');

	pg_assert_true($call !== false, 'the installer gives the samples away');
	pg_assert_true($call > strpos($source, '$install_admin_created = true;'), 'once the administrator is made');
}
