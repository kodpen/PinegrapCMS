<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real reads behind the event choices that name events
 * (pg_feedback_survey_choices(), get_calendar_event_options()) and behind the
 * survey results by event (pg_feedback_report_labels()) and the campaign
 * profile list (pg_calendar_event_names_of()) over an in-memory
 * database, and prints their answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/calendar_event_names_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgEventNames;

if (PHP_SAPI !== 'cli') {
	exit;
}

date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require __DIR__ . '/sqlite.php';

$con = \pg_test_sqlite(array('IF' => function ($if, $then, $else) { return $if ? $then : $else; }));

function db_items($sql)
{
	return $GLOBALS['con']->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
}

// Only the events and the forms are read here.
function pg_schema_has($table) { return $table === 'calendar_events'; }
function pg_user_enabled_sql() { return ''; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function get_absolute_time($properties) { return date('H:i', $properties['timestamp']); }
function prepare_form_data_for_output($data, $type) { return $data; }
function validate_calendar_event_access($id) { return (int) $id !== 6; }

// Reads some functions of a file, or the whole of it, into this namespace.
function take($path, array $names = array())
{
	$file = PG_FUNCTIONS_DIR . '/includes/fn/' . $path . '.php';
	$source = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '<?php';

	if ($names) {
		$found = array();

		foreach ($names as $name) {
			preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $function);
			$found[] = $function[0];
		}

		$source = implode("\n", $found);
	}

	eval('namespace PgEventNames; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', $source));
}

take('event_check_in_day', array('pg_check_in_hour'));
take('calendar_event_names');
take('feedback_surveys', array('pg_feedback_survey_choices'));
take('feedback_report', array('pg_feedback_report_labels'));
take('calendar', array('get_calendar_event_options'));

$con->exec('CREATE TABLE calendar_events (id INT, name TEXT, short_description TEXT, start_time TEXT, all_day INT, reservations INT)');
$con->exec('CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)');
$con->exec('CREATE TABLE user (user_id INT, user_username TEXT, user_role INT, manage_workspace INT)');
$con->exec('CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_rights TEXT)');
$con->exec('CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, type TEXT, sort_order INT)');

// Aurora is shown twice a day; Cobalt once; Yoga is two courses at one hour;
// Fair is two all-day events; event 6 is on a calendar this user may not see,
// event 10 takes no reservations.
foreach (array(
	array(1, 'Aurora', 'Aurora', '2026-12-28 20:30:00', 0, 1),
	array(2, 'Aurora', '', '2026-12-28 16:00:00', 0, 1),
	array(3, 'Cobalt & Co', 'Late show', '2026-12-28 20:30:00', 0, 1),
	array(4, 'Yoga', 'Beginners', '2027-01-04 09:00:00', 0, 1),
	array(5, 'Yoga', 'Advanced', '2027-01-05 09:00:00', 0, 1),
	array(6, 'Cobalt & Co', 'Late show', '2026-12-28 16:00:00', 0, 1),
	array(7, 'Fair', '', '2027-05-01 00:00:00', 1, 1),
	array(8, 'Fair', '', '2027-06-01 00:00:00', 1, 1),
	array(10, 'Fair', '', '2027-07-01 10:00:00', 0, 0),
) as $event) {
	$con->prepare('INSERT INTO calendar_events VALUES (?, ?, ?, ?, ?, ?)')->execute($event);
}

$out = array(
	'survey' => pg_feedback_survey_choices()['events'],
	'report' => pg_feedback_report_labels('event', array('1', '2', '4')),
	'alone'  => pg_feedback_report_labels('event', array('1', '3', '99')),
	'profiles' => pg_calendar_event_names_of(array('1', 2, 3, 99, 1, 0)),
	'none'   => pg_calendar_event_names_of(array(0, '')),
	'picker' => array_column(get_calendar_event_options(array('reservations' => true)), 'label', 'value'),
);

echo '@@RESULT@@' . json_encode($out);
