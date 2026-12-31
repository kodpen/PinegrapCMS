<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the visitor journey lists the bookings its reader may see
 * (pg_lead_journey_read(), pg_lead_journey_booking_right()): on the contact
 * screen, on the Workspace customer card and in GET /customers/{id}/journey;
 * and that the interest score is worked out from every booking.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a fresh PHP with the database answered from arrays: contact 8
// has one visit, one finished course and two bookings, 'Massage' with staff
// member 3 and 'Haircut' with staff member 4. User 21 is staff member 3,
// user 22 a staff member switched off, any other user none. $body prints JSON.
// Null when PHP cannot be started again.
function lead_journey_bookings_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadbk');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('PG_API_PANEL', true);
define('PG_COURSE_KIND_DONE', 1);
define('PG_COURSE_KIND_COMPLETE', 3);
define('ECOMMERCE', false);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$GLOBALS['writes'] = array();

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ($text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function get_absolute_time($options) { return gmdate('Y-m-d H:i', $options['timestamp']); }
function pg_visitor_channel_labels() { return array('direct' => 'Direct'); }
function pg_lead_ready() { return true; }
function pg_course_ready() { return true; }
function pg_booking_ready() { return true; }
function pg_schema_has() { return true; }
function pg_config_text() { return ''; }
function check_edit_access($folder) { return true; }
function pg_page_draft_judged_folders() { return array(); }
function ws_viewer_folder_open($viewer, $folder) { return true; }
function get_folders_that_user_has_access_to($user_id) { return array(); }
function api_has_scope($scopes, $scope) { return in_array($scope, $scopes, true); }

function db_values($sql) { return (strpos($sql, 'FROM user ') !== false) ? array('5') : array(); }

function db_value($sql)
{
	if (strpos($sql, 'FROM booking_staff') !== false) {
		return ((strpos($sql, "user_id = '21'") !== false) || ((strpos($sql, "user_id = '22'") !== false) && (strpos($sql, 'enabled = 1') === false))) ? '3' : null;
	}

	return '0';
}

function db_item($sql)
{
	return (strpos($sql, 'FROM contacts') !== false) ? array('email_address' => 'a@example.test', 'company' => '', 'title' => '') : null;
}

function db($sql)
{
	$GLOBALS['writes'][] = $sql;

	return true;
}

function db_q($sql, $params = array())
{
	$GLOBALS['writes'][] = $params;

	return false;
}

function db_items($sql)
{
	if (strpos($sql, 'user.user_contact') !== false) {
		return array(array('user_id' => '5', 'user_role' => '3', 'edits_folder' => '0'));
	}

	if (strpos($sql, 'FROM lead_visits') !== false) {
		return array(array('id' => '1', 'started_at' => (string) (time() - 86400), 'channel' => 'direct', 'campaign' => '', 'landing_page' => '/', 'pages' => '[]'));
	}

	if (strpos($sql, 'FROM course_progress') !== false) {
		return array(array('course_id' => '11', 'lesson_id' => '40', 'kind' => '1', 'created_at' => (string) (time() - 7200), 'name' => 'Pottery'));
	}

	if (strpos($sql, 'FROM bookings') !== false) {
		$rows = array();

		foreach (array(array('31', '3', 'Massage'), array('32', '4', 'Haircut')) as $row) {
			if (!preg_match("/staff_id = '(\d+)'/", $sql, $match) || ($match[1] === $row[1])) {
				$rows[] = array('id' => $row[0], 'created_at' => (string) (time() - 3600), 'name' => $row[2]);
			}
		}

		return $rows;
	}

	return array();
}

require $pg_dir . '/includes/fn/lead_journey_view.php';

function booked($text)
{
	return array_values(array_filter(array('Massage', 'Haircut'), function ($name) use ($text) {
		return strpos($text, $name) !== false;
	}));
}
PHP;

	file_put_contents($file, "<?php\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n" . $body . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

// The readers every door is asked with, and the bookings each may see.
function lead_journey_bookings_readers()
{
	return array(
		'a user who is no staff member'    => array(20, 3, array()),
		'a staff member switched off'      => array(22, 3, array()),
		'a staff member sees their own'    => array(21, 3, array('Massage')),
		'a manager sees every booking'     => array(2, 2, array('Massage', 'Haircut')),
	);
}

function lead_journey_bookings_assert($body, $expected, $message)
{
	$run = lead_journey_bookings_run($body);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

function test_lead_journey_bookings_on_the_contact_screen()
{
	foreach (lead_journey_bookings_readers() as $name => $reader) {
		lead_journey_bookings_assert('$html = pg_lead_journey_contact_card(8, array(\'id\' => ' . $reader[0] . ', \'role\' => ' . $reader[1] . ', \'manage_contacts\' => 1));
			echo json_encode(array(booked($html), substr_count($html, \'data-lead-row \'), strpos($html, \'Pottery\') !== false));',
			array($reader[2], 2 + count($reader[2]), true), $name . ': no other row, the course step stays');
	}
}

function test_lead_journey_bookings_on_the_workspace_card()
{
	foreach (lead_journey_bookings_readers() as $name => $reader) {
		lead_journey_bookings_assert('$card = pg_lead_journey_card(array(\'id\' => ' . $reader[0] . ', \'role\' => ' . $reader[1] . ', \'contacts\' => 1), 8, \'/\');
			echo json_encode(array(booked(json_encode($card)), count($card[\'rows\'])));',
			array($reader[2], 2 + count($reader[2])), $name);
	}
}

function test_lead_journey_bookings_in_the_api()
{
	foreach (lead_journey_bookings_readers() as $name => $reader) {
		foreach (array('customers:read' => array(), 'bookings:read' => $reader[2]) as $scope => $expected) {
			lead_journey_bookings_assert('require $pg_dir . \'/includes/api/resources/leads.php\';
				$journey = pg_lead_journey_read(8, api_lead_journey_rights(array(\'id\' => ' . $reader[0] . ', \'role\' => ' . $reader[1] . '), array(\'customers:read\', \'' . $scope . '\'), false));
				echo json_encode(booked(json_encode($journey)));',
				$expected, $name . ', a key with ' . $scope);
		}
	}
}

// A caller that names no bookings right gets none; only null opens them all.
function test_lead_journey_bookings_closed_unless_given()
{
	lead_journey_bookings_assert('$out = array();
		foreach (array(array(), array(\'bookings\' => false), array(\'bookings\' => 0), array(\'bookings\' => true), array(\'bookings\' => 4), array(\'bookings\' => null)) as $rights) {
			$out[] = booked(json_encode(pg_lead_journey_read(8, $rights)));
		}
		echo json_encode($out);',
		array(array(), array(), array(), array(), array('Haircut'), array('Massage', 'Haircut')), 'the right as the reader takes it');
}

// The score asks with every right itself: nobody's screen changes a figure.
function test_lead_journey_bookings_all_count_in_the_score()
{
	lead_journey_bookings_assert('require $pg_dir . \'/includes/fn/lead_score.php\';
		pg_lead_score_contact(8, pg_lead_settings(), time());
		$kinds = json_decode($GLOBALS[\'writes\'][0][5], true)[\'kinds\'];
		echo json_encode(array((int) round($kinds[\'booking\'])));',
		array(60), 'both bookings are counted');
}
