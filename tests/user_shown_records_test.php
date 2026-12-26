<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records of a person the site still shows, named before the
 * person's account is deleted (includes/fn/user_shown_records.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');

function user_shown_records_test_has($records, array $subscriptions = array())
{
	return array('subscriptions' => $subscriptions, 'credit' => '', 'points' => 0, 'records' => $records);
}

// The account went without a word of the ads that stayed on the site.
function test_user_shown_records_are_named_before_a_delete()
{
	$has = user_shown_records_test_has(array('count' => 1200, 'link' => 'view_submitted_forms.php?query=a'));
	$said = 'Records of this person still shown on the site, which stay there: 1,200.';

	pg_assert_same($said, pg_user_still_has_text($has, 'delete'));
	pg_assert_same($said, pg_user_still_has_text($has, 'cancel'), 'the switch changes nothing about them');
	pg_assert_same('', pg_user_still_has_text($has, 'disable'), 'a disabled account changes nothing on the site');
	pg_assert_same('What the person still has: reward points, which are lost: 5. ' . $said, pg_user_still_has_text(array('points' => 5) + $has, 'delete'), 'last, before the link');
	pg_assert_same(
		'Selected people who still have store credit, which is voided: 1. Records of the selected people still shown on the site, which stay there: 7.',
		pg_user_still_have_text(array('credit' => 1, 'records' => array('count' => 7, 'link' => '')))
	);
}

function test_user_shown_records_none_or_unknown_says_nothing()
{
	pg_assert_same('', pg_user_still_has_text(user_shown_records_test_has(array('count' => 0, 'link' => '')), 'delete'));
	pg_assert_same('', pg_user_still_has_text(user_shown_records_test_has(null), 'delete'));
	pg_assert_same('', pg_user_shown_records_text(null, true));
	pg_assert_same(null, pg_user_shown_records_read('SELECT 1 FROM forms WHERE id = ?', array()), 'a failed read is no empty answer');
}

function test_user_shown_records_link_is_in_the_question()
{
	$button = pg_user_form_delete_button(true);
	$has = user_shown_records_test_has(array('count' => 2, 'link' => 'view_submitted_forms.php?query=a&unread=0'), array('12.00 EUR'));
	$asked = pg_user_delete_question_button($button, '', $has);

	pg_assert_contains('data-confirm-link-href="view_submitted_forms.php?query=a&amp;unread=0" data-confirm-link-text="Open the records"', $asked);
	pg_assert_same(1, substr_count($asked, 'data-confirm-link-href='));
	pg_assert_same(1, preg_match('/data-confirm-check-content="[^"]*Records of this person still shown[^"]*"/', $asked), 'named while the switch is on too');

	$one = pg_user_delete_question_button($button, '', user_shown_records_test_has(array('count' => 1, 'link' => 'edit_submitted_form.php?id=9')));
	pg_assert_contains('data-confirm-link-text="Open the record"', $one);

	$no_way = pg_user_delete_question_button($button, '', user_shown_records_test_has(array('count' => 3, 'link' => '')));
	pg_assert_contains('stay there: 3.', $no_way);
	pg_assert_true(strpos($no_way, 'data-confirm-link') === false, 'the sentence without a link');
}

function test_user_shown_records_need_a_view_open_to_everyone()
{
	$view = array('access' => 'public', 'viewable' => true);

	pg_assert_true(pg_user_shown_records_open(array(array('access' => 'logged_in') + $view, $view)));
	pg_assert_false(pg_user_shown_records_open(array()), 'only a list prints them, or nothing does');
	pg_assert_false(pg_user_shown_records_open(array(array('viewable' => false) + $view)), 'a page in a private folder');
	pg_assert_false(pg_user_shown_records_open(array(array('access' => 'logged_in') + $view, array('access' => 'submitter_only') + $view)));
}

function test_user_shown_records_address_clears_the_other_filters()
{
	$now = mktime(12, 0, 0, 12, 25, 2026);
	parse_str((string) parse_url(pg_user_shown_records_url(array('username' => 'zoë & co', 'form_field_12' => ''), array(296, 313), mktime(1, 0, 0, 3, 9, 2024), $now), PHP_URL_QUERY), $filters);

	pg_assert_same(array('zoë & co', '', ''), array($filters['username'], $filters['contact_name'], $filters['form_field_12']));
	pg_assert_same('', $filters['query'], 'nothing narrows the list that its screen does not show');
	pg_assert_same(array('true', array('296', '313'), 'complete', 'submitted', ''), array($filters['advanced_filters'], $filters['custom_forms'], $filters['status'], $filters['date_type'], $filters['form_page']));
	pg_assert_same(array('0', 'any', 'any', '0', '', ''), array($filters['unread'], $filters['payment'], $filters['answered'], $filters['recent'], $filters['member_id'], $filters['form_editor']));
	pg_assert_same('2024-03-09 2026-12-25', $filters['start_year'] . '-' . $filters['start_month'] . '-' . $filters['start_day'] . ' ' . $filters['stop_year'] . '-' . $filters['stop_month'] . '-' . $filters['stop_day']);
}

function test_user_shown_records_are_wired()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	pg_assert_contains('pg_user_still_has($id, $allow_delete ? $user : null)', $edit);

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_users.php');
	pg_assert_contains('link: link.href ? link : null,', $list, 'the question with a switch');
	pg_assert_contains("button.setAttribute(\\'data-confirm-link-href\\', link.href);", $list, 'the plain question');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
	$body = substr($api, (int) strpos($api, 'function api_users_delete('));
	$count = strpos($body, "api_has_scope(api_current_scopes(), 'forms:read')");
	pg_assert_true(($count !== false) && ($count < strpos($body, 'api_dry_run_stop(')) && ($count < strpos($body, 'pg_user_delete(')), 'counted for the dry run, while the account is there');
}
