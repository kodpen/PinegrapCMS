<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the calendar check boxes and the three contact group lists of the page
 * form against small SQLite tables, for an administrator and for a user with
 * every second calendar and group: the markup, and how many queries each took.
 * Prints JSON. A process of its own, because the test runner has the real
 * db_items().
 * Usage: php page_form_reads_run.php <how many of each> <role>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('USER_ID', 5);
define('USER_ROLE', (int) $argv[2]);

$pg_page_reads_queries = array();
$pg_page_reads_db = new PDO('sqlite::memory:');
$pg_page_reads_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

class db { public static $con = true; }

function db_q($sql, $params = array())
{
	global $pg_page_reads_db, $pg_page_reads_queries;

	// SQLite compares a number column with a text value by its type.
	$query = $pg_page_reads_db->prepare($sql);
	$query->execute(array_map('intval', $params));
	$pg_page_reads_queries[] = preg_match('/users_\w+_xref/', $sql, $found) ? $found[0] : 'read';

	return new ArrayIterator($query->fetchAll(PDO::FETCH_ASSOC));
}

function read_all($sql) { return db_q($sql); }
function db_items($sql) { return iterator_to_array(db_q($sql)); }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function pg_contact_form_kind_column() { return "'static' AS kind"; }
function next_row($rows) { $row = $rows->current(); $rows->next(); return $row; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return $text; }
function output_error($message) { exit($message); }

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');

foreach (array(
	'includes/fn/auth.php' => array('pg_contact_group_rights_kept', 'pg_contact_group_rights_drop', 'pg_contact_group_rights_of', 'validate_contact_group_access', 'validate_calendar_access'),
	'includes/forms/contact_form.php' => array('pg_contact_form_groups'),
	'includes/fn/forms.php' => array('pg_contact_group_choices', 'select_contact_group'),
	'includes/forms/page_form.php' => array('pg_page_form_calendar_check_boxes', 'pg_page_form_redraw_box'),
) as $pg_page_reads_file => $pg_page_reads_names) {
	$pg_page_reads_source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $pg_page_reads_file));

	foreach ($pg_page_reads_names as $pg_page_reads_name) {
		if (!preg_match('/^function &?' . $pg_page_reads_name . '\(.*?^}/ms', $pg_page_reads_source, $pg_page_reads_found)) {
			exit('No function ' . $pg_page_reads_name);
		}

		eval(str_replace(
			array("require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');", 'mysqli_query(db::$con, ', 'mysqli_fetch_assoc(', 'mysqli_num_rows('),
			array('', 'read_all(', 'next_row(', 'count('),
			$pg_page_reads_found[0]));
	}
}

foreach (array(
	'calendars (id INT, name TEXT)',
	'contact_groups (id INT, name TEXT, email_subscription INT)',
	'users_calendars_xref (user_id INT, calendar_id INT)',
	'users_contact_groups_xref (user_id INT, contact_group_id INT)',
	'calendar_views_calendars_xref (page_id INT, calendar_id INT)',
	'calendar_event_views_calendars_xref (page_id INT, calendar_id INT)',
) as $pg_page_reads_table) {
	$pg_page_reads_db->exec('CREATE TABLE ' . $pg_page_reads_table);
}

// User 5 has the even ones. Page 7 shows calendars 1 and 2 as a calendar view
// and calendar 4 as an event view; page 8 shows calendar 6.
for ($pg_page_reads_at = 1; $pg_page_reads_at <= (int) $argv[1]; $pg_page_reads_at++) {
	$pg_page_reads_name = sprintf("'N%03d <b>'", $pg_page_reads_at);
	$pg_page_reads_user = ($pg_page_reads_at % 2 === 0) ? 5 : 6;
	$pg_page_reads_db->exec("INSERT INTO calendars VALUES ($pg_page_reads_at, $pg_page_reads_name)");
	$pg_page_reads_db->exec("INSERT INTO contact_groups VALUES ($pg_page_reads_at, $pg_page_reads_name, 0)");
	$pg_page_reads_db->exec("INSERT INTO users_calendars_xref VALUES ($pg_page_reads_user, $pg_page_reads_at)");
	$pg_page_reads_db->exec("INSERT INTO users_contact_groups_xref VALUES ($pg_page_reads_user, $pg_page_reads_at)");
}

$pg_page_reads_db->exec('INSERT INTO calendar_views_calendars_xref VALUES (7, 1), (7, 2), (8, 6)');
$pg_page_reads_db->exec('INSERT INTO calendar_event_views_calendars_xref VALUES (7, 4), (8, 6)');

// The answer of $does and what it asked: reads of rights apart from the rest.
function pg_page_reads_counted($does)
{
	global $pg_page_reads_queries;

	$pg_page_reads_queries = array();
	$answer = $does();
	$counts = array_count_values($pg_page_reads_queries) + array('read' => 0);
	$reads = $counts['read'];
	unset($counts['read']);

	return array('answer' => $answer, 'reads' => $reads, 'rights' => array_sum($counts));
}

$pg_page_reads_person = array('id' => 5, 'role' => USER_ROLE);

echo json_encode(array(
	'new' => pg_page_reads_counted(function () { return pg_page_form_calendar_check_boxes(0, array()); }),
	'page' => pg_page_reads_counted(function () { return pg_page_form_calendar_check_boxes(7, array()); }),
	'refused' => pg_page_reads_counted(function () { return pg_page_form_calendar_check_boxes(7, array('type' => 'calendar view', 'calendar_view_calendar_4' => '1')); }),
	'groups' => pg_page_reads_counted(function () use ($pg_page_reads_person) {
		$choices = pg_contact_group_choices($pg_page_reads_person);

		return array(
			select_contact_group('', $pg_page_reads_person, $choices),
			select_contact_group('3', $pg_page_reads_person, $choices),
			select_contact_group('4', $pg_page_reads_person, $choices),
		);
	}),
	'one_group_list' => pg_page_reads_counted(function () use ($pg_page_reads_person) { return select_contact_group('3', $pg_page_reads_person); }),
	'group_rule' => array_values(array_filter(range(1, (int) $argv[1]), function ($id) use ($pg_page_reads_person) { return validate_contact_group_access($pg_page_reads_person, $id); })),
	'every_group' => pg_page_reads_counted(function () { return select_contact_group('3'); }),
));
