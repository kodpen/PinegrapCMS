<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The company name a certificate printed again carries, and the list of
 * places that still say the old one, handed on when a proposal or the API
 * changed it (includes/fn/company_renamed.php, includes/fn/settings_fields.php,
 * includes/workspace/changes.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_certificate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_certificate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

// Runs a check with the site's clock in a time zone, then puts it back.
function company_name_told_test_in_zone($zone, $check)
{
	$was = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$check();
	} finally {
		date_default_timezone_set($was);
	}
}

// A UK firm that took a new name twice.
function company_name_told_test_history($first, $second)
{
	$old = array_fill_keys(pg_company_seller_fields(), '');
	$json = pg_company_history_add('', array('organization_name' => 'Harbour Trading Ltd', 'erp_seller_vkn' => 'GB123456789') + $old, $first);

	return pg_company_history_add($json, array('organization_name' => 'Harbour & Sons Ltd', 'erp_seller_vkn' => 'GB123456789') + $old, $second);
}

function test_company_name_then_before_on_and_after_the_change()
{
	company_name_told_test_in_zone('Pacific/Auckland', function () {
		$first = strtotime('2026-03-10 14:30:00');
		$json = company_name_told_test_history($first, strtotime('2026-09-01 09:00:00'));

		pg_assert_same('Harbour Trading Ltd', pg_company_name_then($json, strtotime('2026-03-09 23:00:00'), 'Harbour Group plc'), 'the day before');
		pg_assert_same('Harbour Trading Ltd', pg_company_name_then($json, $first - 1, 'Harbour Group plc'), 'that morning');
		pg_assert_same('Harbour & Sons Ltd', pg_company_name_then($json, $first, 'Harbour Group plc'), 'the moment of the change');
		pg_assert_same('Harbour Group plc', pg_company_name_then($json, strtotime('2026-10-01 12:00:00'), 'Harbour Group plc'), 'after the last change');
	});
}

function test_company_name_then_without_a_history()
{
	pg_assert_same('Harbour Group plc', pg_company_name_then('', strtotime('2026-03-09'), 'Harbour Group plc'), 'nothing kept');
	pg_assert_same('Harbour Group plc', pg_company_name_then('not json', strtotime('2026-03-09'), 'Harbour Group plc'), 'a text that cannot be read');
	pg_assert_same('Harbour Group plc', pg_company_name_then(company_name_told_test_history(2000000000, 2100000000), 0, 'Harbour Group plc'), 'no moment');

	$unnamed = json_encode(array(array('until' => 2000000000, 'organization_name' => ' ')));
	pg_assert_same('Harbour Group plc', pg_company_name_then($unnamed, 1000, 'Harbour Group plc'), 'an entry without a name');
}

// The certificate of a period says the name in force when its last day ended,
// by the site's clock: thirteen hours ahead of UTC, half a day behind it.
function test_company_day_end_is_the_sites()
{
	foreach (array('Pacific/Auckland', 'Pacific/Honolulu') as $zone) {
		company_name_told_test_in_zone($zone, function () use ($zone) {
			$json = company_name_told_test_history(strtotime('2026-03-10 14:30:00'), strtotime('2026-09-01 09:00:00'));
			$name = function ($day) use ($json) {
				return pg_company_name_then($json, pg_company_day_end($day), 'Harbour Group plc');
			};

			pg_assert_same('Harbour Trading Ltd', $name('2026-03-09'), $zone . ': the day before');
			pg_assert_same('Harbour & Sons Ltd', $name('2026-03-10'), $zone . ': the day of the change');
			pg_assert_same('Harbour & Sons Ltd', $name('2026-08-31'), $zone . ': the last day of the second name');
			pg_assert_same('Harbour Group plc', $name('2026-09-01'), $zone . ': the day of the second change');
		});
	}

	// The day the clocks change has 23 or 25 hours.
	company_name_told_test_in_zone('Europe/London', function () {
		foreach (array('2026-03-29', '2026-10-25') as $day) {
			pg_assert_same($day . ' 23:59:59', date('Y-m-d H:i:s', pg_company_day_end($day)));
		}
	});

	pg_assert_same(0, pg_company_day_end(''), 'no day');
	pg_assert_same(0, pg_company_day_end('soon'), 'not a day');
}

// Each page, its public check included, asks for the name of its own day.
function test_certificates_carry_the_name_of_their_day()
{
	$course = (string) file_get_contents(PG_FUNCTIONS_DIR . '/certificate.php');
	pg_assert_contains("pg_company_name_at((int) \$progress['completed_at'])", $course, 'the course certificate');
	pg_assert_contains("pg_company_name_at((int) \$found['completed_at'])", $course, 'its check');

	$volunteer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/volunteer_certificate.php');
	pg_assert_contains("pg_company_name_at(pg_company_day_end(\$vf_period['to']))", $volunteer, 'the volunteer certificate');
	pg_assert_contains("pg_company_name_at(pg_company_day_end(\$vf_found['to']))", $volunteer, 'its check');
}

// The code names the day and no firm: the check reads the same day from it as
// the paper was drawn for, so both say the same name.
function test_certificate_and_its_check_agree()
{
	company_name_told_test_in_zone('Pacific/Auckland', function () {
		$key = 'company-name-told-test';
		$json = company_name_told_test_history(strtotime('2026-03-10 14:30:00'), strtotime('2026-09-01 09:00:00'));

		foreach (array('2026-03-09' => 'Harbour Trading Ltd', '2026-03-10' => 'Harbour & Sons Ltd', '2026-03-11' => 'Harbour & Sons Ltd', '2026-09-01' => 'Harbour Group plc') as $day => $name) {
			$parsed = pg_volunteer_certificate_parse(pg_volunteer_certificate_code(7, '2026-01-01', $day, 600, $key), $key);
			pg_assert_same($name, pg_company_name_then($json, pg_company_day_end($day), 'Harbour Group plc'), 'the volunteer certificate of ' . $day);
			pg_assert_same($name, pg_company_name_then($json, pg_company_day_end($parsed['to']), 'Harbour Group plc'), 'its check');

			$at = strtotime($day . ' 20:00:00');
			$parsed = pg_course_certificate_parse(pg_course_certificate_code(7, 3, $at, $key), $key);
			pg_assert_same($name, pg_company_name_then($json, $at, 'Harbour Group plc'), 'the course certificate of ' . $day);
			pg_assert_same($name, pg_company_name_then($json, $parsed['completed_at'], 'Harbour Group plc'), 'its check');
		}
	});
}

// A period that has not ended is today's firm's, however late today's name came.
function test_company_period_that_ends_today_says_todays_name()
{
	$json = company_name_told_test_history(time() - 86400 * 30, time());

	pg_assert_same('Harbour Group plc', pg_company_name_then($json, pg_company_day_end(date('Y-m-d')), 'Harbour Group plc'));
}

// What an applied change says besides being done, as plain sentences.
function test_applied_settings_say_where_the_old_name_stands()
{
	$write = pg_test_function_source('pg_settings_fields_write');
	pg_assert_contains('$said = pg_company_renamed($company_before)', $write, 'the list is kept');
	pg_assert_contains("'said' => array_merge(\$said['notices'], \$said['warnings'])", $write, 'and handed on');
	pg_assert_contains("'said' => array()", $write, 'a refusal has none');
}

// The answer to who applied it, on a task and in a channel, and the API's
// answer say the same sentences; no message's text holds them.
function test_applied_change_hands_its_sentences_to_who_applied_it()
{
	$setting = pg_test_function_source('ws_change_write_setting');
	pg_assert_contains("'notice' => implode(\"\\n\", \$done['said']), 'kinds' => array()", $setting, 'the setting writer gives them as its notice, for who applied it alone');

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_false(strpos($apply, '$body .= "\n" . $notice'), 'the decision holds none');
	pg_assert_same(2, substr_count($apply, "'warnings' => \$warnings"), 'both endings return them: on a task and in a channel');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("'warnings' => \$result['warnings'] ?? array()", $actions, 'the screen is told');

	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_delegate.js');
	pg_assert_contains("applied: h.t('dg_change_done')", $panel, 'the task\'s panel says them under its own word');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains('changeApplied(answer, change.agent', $screen, 'by the screen\'s one function');
	pg_assert_contains("el('li', '', line)", $screen, 'as text, never as markup');
}

// Always a list, empty when there is nothing to say; a change read or set
// aside has no such field.
function test_api_apply_answers_with_warnings()
{
	pg_assert_same('string[]', ws_api_change_applied_schema()['warnings']);
	pg_assert_false(isset(ws_api_change_schema()['warnings']));

	$returns = array_column(ws_api_routes(), 'returns', 'id');
	pg_assert_same('WorkspaceChangeApplied', $returns['workspace.changes.apply']);
	pg_assert_same('WorkspaceChangeApplied', $returns['workspace.changes.undo']);
	pg_assert_same('WorkspaceChange', $returns['workspace.changes.dismiss']);

	pg_assert_contains("array('warnings' => \$result['warnings'] ?? array())", pg_test_function_source('ws_api_changes_apply'));
}
