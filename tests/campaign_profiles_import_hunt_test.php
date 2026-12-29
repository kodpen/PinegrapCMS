<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Campaign Profiles (import_email_campaign_profiles.php): a cell
 * longer than 100,000 bytes, a row with values but no name, and the cells
 * the screen's own export blanks for the other format. The loop needs a
 * database, so the screen is checked for the code that reads and writes the
 * row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

function campaign_profiles_import_hunt_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_email_campaign_profiles.php');
}

// A plain text body is one cell; written unquoted over 100,000 bytes,
// fgetcsv() with that length cut it and read the rest of its line as a row
// of its own. The screen reads the header and the rows with no cap.
function test_campaign_profiles_import_reads_rows_without_length_cap()
{
	$source = campaign_profiles_import_hunt_test_source();

	pg_assert_same(0, preg_match('/fgetcsv\(\$handle, [1-9]/', $source), 'no fgetcsv() with a length cap');
	pg_assert_same(2, substr_count($source, 'pg_csv_row_read($handle, $separator)'), 'header and rows read with no cap');

	// What the cap did: a 150,000-byte unquoted cell came back cut, and its
	// tail as one more row.
	$long = str_repeat('a', 150000);
	$handle = fopen('php://temp', 'w+');
	fwrite($handle, "x," . $long . "\ny,z\n");
	rewind($handle);
	$rows = array();

	while (($row = pg_csv_row_read($handle, ',')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);

	pg_assert_same(2, count($rows), 'two rows with no cap');
	pg_assert_same(150000, strlen($rows[0][1]), 'the long cell whole');
}

// A blank line is passed over; a row with values and an empty name cell is
// named in the result as "Line n: Name is required" instead of dropped
// without a word.
function test_campaign_profiles_import_names_row_without_name()
{
	$source = campaign_profiles_import_hunt_test_source();
	$blank = strpos($source, "if (!pg_csv_row_blank(\$row)) {");
	$problem = strpos($source, "\$problems[] = array(\$line, lang(array('string' => '{var:1} is required', 'vars' => lang('Name'))));");
	$lookup = strpos($source, 'pg_email_campaign_profile_import_match(db_items(');

	pg_assert_true($blank !== false, 'blank rows told apart');
	pg_assert_true(($problem !== false) && ($blank < $problem) && ($problem < $lookup), 'a row without a name recorded before the lookup');
}

// The export writes an HTML profile's body and a plain text profile's page
// empty; an unchanged export read back wiped the stored body (or page), so
// a profile switched back to plain text later had no text.
function test_campaign_profiles_import_keeps_cells_the_export_blanks()
{
	$source = campaign_profiles_import_hunt_test_source();
	$keep = strpos($source, 'pg_email_campaign_profile_import_blanked_cells(');
	$update = strpos($source, 'UPDATE email_campaign_profiles');

	pg_assert_true(($keep !== false) && ($update !== false) && ($keep < $update), 'blanked cells left out before the update');
	pg_assert_same(array('body'), pg_email_campaign_profile_import_blanked_cells('html', array('body' => '', 'page_id' => '7')));
	pg_assert_same(array('page_id'), pg_email_campaign_profile_import_blanked_cells('plain_text', array('body' => 'Hi', 'page_id' => '')));
	pg_assert_same(array(), pg_email_campaign_profile_import_blanked_cells('html', array('body' => 'Old text', 'page_id' => '7')));
	pg_assert_same(array(), pg_email_campaign_profile_import_blanked_cells('plain_text', array('subject' => 'Hello')));
}

// Two rows of one file with one name (case and accents as the column's
// collation compares them): the second wrote over the profile the first had
// just made or updated, and the summary counted one import and one update
// for one profile. The second row is now named in the result instead.
function test_campaign_profiles_import_refuses_second_row_with_one_name()
{
	$stored = array('id' => '7', 'name' => 'Welcome');

	$match = pg_email_campaign_profile_import_match(array($stored), array());
	pg_assert_same($stored, $match['profile'], 'the first row updates the stored profile');
	pg_assert_same('', $match['reason']);

	$match = pg_email_campaign_profile_import_match(array($stored), array(7 => 4));
	pg_assert_same(null, $match['profile'], 'a later row with that name writes nothing');
	pg_assert_contains('line 4', $match['reason'], 'the reason names the first row');

	$match = pg_email_campaign_profile_import_match(array(), array(7 => 4));
	pg_assert_same(null, $match['profile'], 'no match: a new profile');
	pg_assert_same('', $match['reason']);

	$source = campaign_profiles_import_hunt_test_source();
	$match_call = strpos($source, 'pg_email_campaign_profile_import_match(');
	$insert = strpos($source, 'INSERT INTO email_campaign_profiles');
	pg_assert_true(($match_call !== false) && ($match_call < $insert), 'the screen matches the row before it writes');
	pg_assert_true(strpos($source, '$written[$id] = $line;') !== false, 'each profile written is kept with its line');
}

// Two stored profiles with one name (made before the form refused a taken
// name): the row wrote over whichever the database returned first, and a
// basic user's row was skipped as another user's though one was theirs.
function test_campaign_profiles_import_refuses_name_two_profiles_share()
{
	$match = pg_email_campaign_profile_import_match(array(array('id' => '3'), array('id' => '9')), array());

	pg_assert_same(null, $match['profile']);
	pg_assert_same('Two or more campaign profiles have this name; rename one of them first.', $match['reason']);
	pg_assert_true(strpos(campaign_profiles_import_hunt_test_source(), 'LIMIT 2') !== false, 'the screen reads up to two matches');
}

// A manager's row naming a calendar event, product or custom form that does
// not exist (a typo, a deleted record, another site's id) was saved: the
// access check let roles 0-2 through without looking the item up, and a
// custom form id was any page. The profile never sent. The import now asks
// as the API asks (pg_email_campaign_profile_owner_access_problem()).
function test_campaign_profiles_import_refuses_missing_trigger_item()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	$start = strpos($source, 'function pg_email_campaign_profile_access_problem(');
	$end = strpos($source, "\n}\n", $start);
	$body = substr($source, $start, $end - $start);

	pg_assert_contains("SELECT COUNT(*) FROM calendar_events WHERE id = '", $body, 'the calendar event is looked up');
	pg_assert_contains("lang('The calendar event does not exist.')", $body);
	pg_assert_contains("page_type", $body, 'a custom form id must be a custom form page');
	pg_assert_contains("lang('The custom form does not exist.')", $body);
	pg_assert_contains("SELECT COUNT(*) FROM products WHERE id = '", $body, 'the product is looked up');
	pg_assert_contains("lang('The product does not exist.')", $body);
}

// A file whose headings follow a blank line read the blank line as the
// header: trim(null) raised a deprecation on PHP 8.1 and the screen said no
// valid column names were found. Blank lines before the headings are passed
// over and counted, so the rows keep their file line numbers.
function test_campaign_profiles_import_skips_blank_lines_before_headings()
{
	$source = campaign_profiles_import_hunt_test_source();
	$skip = strpos($source, '} while (($row !== false) && pg_csv_row_blank($row));');
	$empty = strpos($source, "lang('The file was empty.')");

	pg_assert_true(($skip !== false) && ($empty !== false) && ($skip < $empty), 'blank lines before the headings passed over');
	pg_assert_true(strpos($source, '$next_line = $header_line + 1;') !== false, 'rows numbered from the heading line');
	pg_assert_true(pg_csv_row_blank(array(null)), 'a blank line reads as blank');
}

// An exported file imported again stamped every profile and counted it as
// updated; a row that changes nothing is counted apart and not written.
function test_campaign_profiles_import_tells_an_unchanged_row()
{
	$stored = array('id' => '4', 'name' => 'Hoş geldin', 'enabled' => '1', 'body' => "Bir\r\nİki", 'schedule_time' => '17:05:00', 'schedule_length' => '2');

	pg_assert_true(pg_email_campaign_profile_import_unchanged(array('name' => 'Hoş geldin', 'enabled' => '1', 'body' => "Bir\nİki", 'schedule_time' => '17:05', 'schedule_length' => '2'), $stored), 'the exported row as it was');
	pg_assert_true(pg_email_campaign_profile_import_unchanged(array('schedule_time' => ''), array('schedule_time' => '00:00:00')), 'no time is midnight in the column');
	pg_assert_true(pg_email_campaign_profile_import_unchanged(array('schedule_length' => ''), array('schedule_length' => '0')), 'an empty number is 0');
	pg_assert_false(pg_email_campaign_profile_import_unchanged(array('name' => 'hoş geldin'), $stored), 'a changed letter case');
	pg_assert_false(pg_email_campaign_profile_import_unchanged(array('schedule_length' => '3'), $stored), 'a changed number');
	pg_assert_false(pg_email_campaign_profile_import_unchanged(array('subject' => ''), $stored), 'a column the stored row was read without');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_email_campaign_profiles.php');
	$asked = strpos($source, 'pg_email_campaign_profile_import_unchanged($write, $existing_profile)');
	$update = strpos($source, 'UPDATE email_campaign_profiles');
	pg_assert_true(($asked !== false) && ($update !== false) && ($asked < $update), 'the import asks before it writes');
	pg_assert_contains('action_item_id, subject, format, body, page_id,', $source, 'the stored body is read to compare');
}

// With the shop switched off every row of a profile with an order action was
// refused, so an exported file could not bring back a changed subject. The
// stored action stays, as on the edit screen and in the API; a new profile
// and a row that changes to an order action are refused as before.
function test_campaign_profiles_import_keeps_the_order_action_with_the_shop_off()
{
	$source = campaign_profiles_import_hunt_test_source();
	$stored = strpos($source, "\$stored_action = \$existing_profile ? (string) \$existing_profile['action'] : '';");
	$check = strpos($source, "\$commerce = USER_MANAGE_ECOMMERCE && !pg_shop_choice_refused(\$action, array(\$action), \$stored_action);");
	$values = strpos($source, 'pg_email_campaign_profile_values_problem($values, $commerce)');

	pg_assert_true($stored !== false, 'the stored action is read from the database row, a new profile has none');
	pg_assert_true(($check !== false) && ($stored < $check), 'the shop\'s switch is asked with the stored action, the user\'s right as before');
	pg_assert_true(($values !== false) && ($check < $values), 'the row is checked with the answer');

	$reason = function ($action, $stored, $on) {
		return pg_email_campaign_profile_values_problem(array(
			'name' => 'Shipped',
			'enabled' => '1',
			'action' => $action,
			'action_item_id' => '0',
			'format' => 'plain_text',
			'from_email_address' => 'shop@example.com',
			'schedule_time' => '',
			'schedule_length' => '1',
			'schedule_unit' => 'days',
			'schedule_period' => 'after',
			'schedule_base' => 'action',
			'purpose' => 'commercial',
		), !pg_shop_choice_refused($action, array($action), $stored, $on));
	};
	$refused = lang('Sorry, you do not have access to that action.');

	pg_assert_same('', $reason('order_shipped', 'order_shipped', false), 'the stored action is kept');
	pg_assert_same($refused, $reason('order_shipped', '', false), 'a new profile');
	pg_assert_same($refused, $reason('order_shipped', 'order_completed', false), 'a change to another order action');
	pg_assert_same('', $reason('order_shipped', '', true), 'the shop is on');
}
