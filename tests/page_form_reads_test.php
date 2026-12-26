<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the page form reads the calendars' ticks and the contact groups
 * once, whatever their number: pg_page_form_calendar_check_boxes(),
 * pg_contact_group_choices() and select_contact_group(), and that the lists
 * offer what the user's rights offer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The helper's answers for $many of each and a role; null without SQLite.
function page_form_reads($many, $role)
{
	static $runs = array();
	$key = $many . '-' . $role;

	if (!array_key_exists($key, $runs)) {
		$runs[$key] = null;

		if (function_exists('exec') && defined('PHP_BINARY') && (PHP_BINARY !== '')) {
			$lines = array();
			@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/page_form_reads_run.php') . ' ' . (int) $many . ' ' . (int) $role . ' 2>&1', $lines);
			$answer = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answer), 'the helper answers: ' . substr(implode("\n", $lines), 0, 600));
			$runs[$key] = (is_array($answer) && !isset($answer['skipped'])) ? $answer : null;
		}
	}

	return $runs[$key];
}

// The ids of a list's ticked boxes or chosen options, and of all of them.
function page_form_reads_ids($markup, $mark)
{
	preg_match_all('/<(?:input|option)[^>]*?(?:_calendar_|value=")(\d+)"[^>]*>/', $markup, $found, PREG_SET_ORDER);
	$ids = array('all' => array(), 'marked' => array());

	foreach ($found as $tag) {
		$ids['all'][] = (int) $tag[1];

		if (strpos($tag[0], $mark) !== false) {
			$ids['marked'][] = (int) $tag[1];
		}
	}

	return $ids;
}

function test_page_form_reads_do_not_grow_with_the_rows()
{
	foreach (array(0, 3) as $role) {
		$few = page_form_reads(8, $role);
		$many = page_form_reads(60, $role);

		if (($few === null) || ($many === null)) {
			pg_assert_true(true, 'SQLite is not here');

			return;
		}

		foreach (array('new' => 3, 'page' => 3, 'refused' => 3, 'groups' => ($role < 3) ? 1 : 2, 'one_group_list' => ($role < 3) ? 1 : 2) as $part => $reads) {
			pg_assert_same(array($reads, $reads), array($few[$part]['reads'], $many[$part]['reads']), 'role ' . $role . ', ' . $part . ': no read a row');
		}

		// A user's right is asked at most once a calendar, not once for each of
		// the two lists; the groups' rights are one read,
		// which the list drawn after them uses too.
		pg_assert_true($many['page']['rights'] <= (($role < 3) ? 0 : 60), 'role ' . $role . ': the rights on calendars');

		foreach (array('groups' => 1, 'one_group_list' => 0) as $part => $rights) {
			pg_assert_same(($role < 3) ? 0 : $rights, $many[$part]['rights'], 'role ' . $role . ', ' . $part . ': the rights on groups');
		}
	}
}

function test_page_form_calendar_boxes_follow_the_page_and_the_rights()
{
	foreach (array(0 => array(1, 2, 3, 4, 5, 6, 7, 8), 3 => array(2, 4, 6, 8)) as $role => $offered) {
		$run = page_form_reads(8, $role);

		if ($run === null) {
			pg_assert_true(true, 'SQLite is not here');

			return;
		}

		foreach (array(
			'new' => array(array(), array()),
			'page' => array(array_values(array_intersect($offered, array(1, 2))), array(4)),
			'refused' => array(array(4), array()),
		) as $part => $ticked) {
			foreach (array('calendar view', 'calendar event view') as $at => $page_type) {
				$ids = page_form_reads_ids($run[$part]['answer'][$page_type], ' checked="checked"');
				pg_assert_same($offered, $ids['all'], 'role ' . $role . ', ' . $part . ', ' . $page_type . ': the calendars offered');
				pg_assert_same($ticked[$at], $ids['marked'], 'role ' . $role . ', ' . $part . ', ' . $page_type . ': the calendars ticked');
			}
		}
	}

	$first = '<div class="form-field"><input type="checkbox" id="calendar_event_view_calendar_2" name="calendar_event_view_calendar_2" value="1" class="check multiselect-checkbox" /><label class="" for="calendar_event_view_calendar_2">N002 &lt;b&gt;</label></div>';
	pg_assert_same(0, strpos($run['page']['answer']['calendar event view'], $first), 'the markup of a box');
}

function test_page_form_group_lists_follow_the_rights()
{
	foreach (array(0 => array(1, 2, 3, 4, 5, 6, 7, 8), 3 => array(2, 4, 6, 8)) as $role => $offered) {
		$run = page_form_reads(8, $role);

		if ($run === null) {
			pg_assert_true(true, 'SQLite is not here');

			return;
		}

		pg_assert_same($run['group_rule'], $offered, 'role ' . $role . ': the groups validate_contact_group_access() opens');

		// Group 3 is not the user's: only the list that has it chosen offers it.
		$with_3 = ($role < 3) ? $offered : array(2, 3, 4, 6, 8);

		foreach (array(array($offered, array()), array($with_3, array(3)), array($offered, array(4))) as $at => $expected) {
			$ids = page_form_reads_ids($run['groups']['answer'][$at], ' selected="selected"');
			pg_assert_same($expected, array($ids['all'], $ids['marked']), 'role ' . $role . ', list ' . $at);
		}

		pg_assert_same($run['groups']['answer'][1], $run['one_group_list']['answer'], 'a list that reads for itself is the same');
		pg_assert_same(array(1, 2, 3, 4, 5, 6, 7, 8), page_form_reads_ids($run['every_group']['answer'], ' selected')['all'], 'every group with no user');
	}

	pg_assert_same(0, strpos($run['groups']['answer'][0], '<option value="2">N002 &lt;b&gt;</option>'), 'the markup of an option');
}

function test_page_form_draws_from_one_read()
{
	$source = str_replace("\r", '', (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/forms/page_form.php'));

	pg_assert_same(1, substr_count($source, 'pg_contact_group_choices($user)'), 'the groups are read once');
	pg_assert_same(3, substr_count($source, ', $user, $contact_group_choices)'), 'and drawn three times');
	pg_assert_same(3, substr_count($source, 'select_contact_group('), 'no list reads for itself');
}
