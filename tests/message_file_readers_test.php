<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A file sent with a message on a record opens for whoever the page shows
 * that message (pg_file_open_comment_shown(), includes/fn/file_open.php).
 * The first tests ask the real modules over a copy of their tables
 * (tests/helpers/message_file_readers_run.php); the last ones hold what
 * includes/record_files.php carries for them to the page's own functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

function message_file_readers_run($arguments = array())
{
	static $runs = array();

	$key = implode(' ', $arguments);

	if (!isset($runs[$key])) {
		$out = array();
		exec(implode(' ', array_map('escapeshellarg', array_merge(array(PHP_BINARY, __DIR__ . '/helpers/message_file_readers_run.php'), $arguments))) . ' 2>&1', $out);
		$parts = explode('@@RESULT@@', implode("\n", $out));
		$answer = json_decode((string) end($parts), true);
		pg_assert_same('', trim($parts[0]), 'the run prints nothing else');
		$runs[$key] = is_array($answer) ? $answer : array('open' => array(), 'queries' => array(), 'together' => array(), 'queries_together' => 0);
	}

	return $runs[$key];
}

// Whether $who opens the files named, and none of $closed.
function message_file_readers_check($open, $who, $opens, $closed)
{
	$mine = $open[$who] ?? array();

	pg_assert_same(array(), array_values(array_diff($opens, $mine)), $who . ' opens');
	pg_assert_same(array(), array_values(array_intersect($closed, $mine)), $who . ' does not open');
}

// What is no message on a record, or on a page that shows the record to
// everybody.
function message_file_readers_for_all()
{
	return array('everybody', 'unknown_setting', 'classic_everybody', 'post', 'review', 'filter_passes', 'filter_standard', 'filter_author', 'filter_reference', 'filter_reference_old', 'filter_site_date');
}

// What the page shows to nobody but the staff of the page or of the record.
function message_file_readers_for_staff()
{
	return array('no_record_view', 'other_form', 'gone', 'draft_public', 'not_published', 'comments_off', 'filter_fails', 'filter_own_fails', 'filter_reference_other', 'filter_address', 'filter_no_field');
}

// On a page that no longer shows the record, while other pages do: the
// comment is read there, by whoever may open both. The request's own person
// alone. A record that is not complete is shown by pages without filters
// alone, several of them: none takes the comment.
function message_file_readers_moved()
{
	return array('filter_fails', 'filter_reference_other');
}

function test_message_file_opens_for_the_record_s_own_people()
{
	$open = message_file_readers_run()['open'];
	$own = array_merge(array('own', 'classic_own', 'signed_in'), message_file_readers_for_all());

	message_file_readers_check($open, 'sender', array_merge($own, message_file_readers_moved(), array('draft_own', 'registration', 'filter_viewer')), array_merge(array_diff(message_file_readers_for_staff(), message_file_readers_moved()), array('filter_viewer_not')));
	message_file_readers_check($open, 'proven', array_merge($own, array('registration', 'filter_viewer_mail', 'filter_viewer_not')), array_merge(message_file_readers_for_staff(), array('filter_viewer')));
	message_file_readers_check($open, 'watcher', $own, array_merge(message_file_readers_for_staff(), array('registration', 'draft_own')));
}

function test_message_file_stays_with_the_message_for_everybody_else()
{
	$open = message_file_readers_run()['open'];
	$closed = array_merge(message_file_readers_for_staff(), array('own', 'classic_own', 'draft_own', 'registration', 'filter_viewer', 'filter_viewer_mail'));

	message_file_readers_check($open, 'stranger', array_merge(message_file_readers_for_all(), array('signed_in')), $closed);
	// The record's address on an account that never proved it.
	message_file_readers_check($open, 'unproven', array_merge(message_file_readers_for_all(), array('signed_in')), array_diff($closed, array('filter_viewer_mail')));
	pg_assert_false(in_array('filter_viewer_mail', $open['unproven'], true));
	message_file_readers_check($open, 'nobody', message_file_readers_for_all(), array_merge($closed, array('signed_in')));
}

function test_message_file_opens_for_the_staff_of_the_page_and_the_record()
{
	$open = message_file_readers_run()['open'];
	$all = array_merge(message_file_readers_for_all(), message_file_readers_for_staff(), array('own', 'signed_in', 'classic_own', 'draft_own', 'filter_viewer', 'filter_viewer_mail'));

	message_file_readers_check($open, 'manager', array_merge($all, array('registration')), array());
	message_file_readers_check($open, 'page_editor', $all, array());

	// The form's side reads what stands on a page that is on, published; a
	// record that is gone has no form.
	foreach (array('form_editor_folder', 'form_editor') as $who) {
		message_file_readers_check($open, $who, array_diff(array_merge($all, array('registration')), array('gone', 'not_published', 'comments_off')), array('gone', 'not_published', 'comments_off'));
	}
}

// The request's own person, and a visitor who sent the record in this
// browser session. The runs above ask in the sender's own request, whose
// session holds the record: it counts for nobody else.
function test_message_file_of_the_session_s_own_person()
{
	$closed = array_diff(message_file_readers_for_staff(), message_file_readers_moved());
	$all = array_merge(message_file_readers_for_all(), message_file_readers_moved());

	message_file_readers_check(message_file_readers_run(array('0'))['open'], 'session', $all, array_merge($closed, array('own', 'classic_own', 'signed_in')));
	message_file_readers_check(message_file_readers_run(array('0', 'SENT000500'))['open'], 'session', array_merge($all, array('own', 'classic_own')), array_merge($closed, array('signed_in', 'draft_own', 'registration')));
	message_file_readers_check(message_file_readers_run(array('10'))['open'], 'session', array('own', 'classic_own', 'draft_own', 'registration'), $closed);
	message_file_readers_check(message_file_readers_run(array('11'))['open'], 'session', $all, array_merge($closed, array('own', 'classic_own', 'draft_own', 'registration')));
}

// A record view filtered by its sender's name: a record of an earlier holder
// of the contact's number is not the person's who holds it today.
function test_message_file_filter_by_the_sender_asks_whose_number_it_was()
{
	$run = function ($day) { return message_file_readers_run(array('', '', $day))['open']['nobody']; };
	$before = message_file_readers_run()['open']['nobody'];

	pg_assert_same($before, $run('1764899999'), 'a record of the holder of today');
	pg_assert_same(array_values(array_diff($before, array('filter_author'))), $run('1764900000'), 'a record of an earlier holder has no sender');
}

// A classic page that shows its records to everybody, and one that is not
// complete: its sender, whoever the page lets edit it, and the page's editors.
function test_message_file_of_a_record_a_classic_page_does_not_show()
{
	$open = message_file_readers_run()['open'];
	$both = array('classic_draft', 'classic_draft_members');

	foreach (array('sender', 'manager', 'page_editor', 'form_editor') as $who) {
		message_file_readers_check($open, $who, $both, array());
	}

	foreach (array('stranger', 'proven', 'unproven', 'watcher') as $who) {
		message_file_readers_check($open, $who, array('classic_draft_members'), array('classic_draft'));
	}

	message_file_readers_check($open, 'nobody', array(), $both);
	message_file_readers_check(message_file_readers_run(array('0'))['open'], 'session', array(), $both);
	message_file_readers_check(message_file_readers_run(array('0', 'SENT000501'))['open'], 'session', $both, array());
}

function test_message_files_asked_together_answer_the_same_at_few_queries()
{
	$run = message_file_readers_run();

	pg_assert_same($run['open'], $run['together']);

	foreach ($run['queries'] as $who => $counts) {
		// Asked of the form's other pages, a few statements each: 27 of them
		// here.
		$moved = array_intersect_key($counts, array_flip(array_merge(message_file_readers_moved(), array('draft_public'))));
		pg_assert_true(max($moved) - $counts['post'] <= 27 * 5, $who . ': a comment on a page the record left');
		$counts = array_diff_key($counts, $moved);
		pg_assert_true(max($counts) - $counts['post'] <= 15, $who . ': at most ' . (max($counts) - $counts['post']) . ' more than a post\'s file');
	}
}

// -- what record_files.php carries, beside its originals ---------------------

function test_message_file_record_view_reads_as_the_page_reads_it()
{
	foreach (array(array('custom_form_page_id' => 12), array('form_page_id' => '13'), array('custom_form_page_id' => 0, 'form_page_id' => 14), array('custom_form_page_id' => array(1)), array('source_page' => 'form'), array()) as $cfg) {
		pg_assert_same(pg_sw_record_view_form_page_id($cfg), pg_record_file_page_view_form($cfg), json_encode($cfg));
	}

	$context = pg_test_function_source('pg_sw_record_comment_context');
	$rule = "isset(\$cfg['access_control']) && in_array(\$cfg['access_control'], array('public', 'submitter_only', 'logged_in'), true))\n        ? \$cfg['access_control'] : 'public';";
	pg_assert_contains($rule, $context);
	pg_assert_contains($rule, pg_test_function_source('pg_record_file_page_view_access'));
	pg_assert_contains("pg_sw_page_widget(\$page_id, 'form_item_view')", $context, 'the first record view of the page');
}

function test_message_file_filter_helpers_match_the_page_s()
{
	foreach (array('Order Number', 'Sipariş Numarası', 'İl / İlçe', 'Größe', ' a--b ', '', 'Paid') as $label) {
		pg_assert_same(pg_sw_slugify($label), pg_record_file_slug($label), $label);
	}

	foreach (array('5.12.2026', '05/12/2026', '31-12-2026') as $date) {
		pg_assert_same(prepare_form_data_for_input(str_replace('.', '-', $date), 'date'), pg_record_file_site_date($date, DATE_FORMAT), $date);
	}

	pg_assert_same('2026-12-05', pg_record_file_site_date('5.12.2026', 'day_month'));
	pg_assert_same('2026-05-12', pg_record_file_site_date('5/12/2026', 'month_day'));

	foreach (pg_sw_standard_fields() as $name => $field) {
		if (pg_sw_form_field_wins($name)) {
			continue;
		}

		$mine = pg_record_file_page_standard($name, 0);
		pg_assert_same($field['sql'], (string) preg_replace('/\s+/', ' ', $mine['sql'] ?? '') === (string) preg_replace('/\s+/', ' ', $field['sql']) ? $field['sql'] : ($mine['sql'] ?? ''), $name);
		pg_assert_same($field['type'] === 'date and time', ($mine['type'] ?? '') === 'date and time', $name . ', its type');
	}

	$own = pg_test_function_source('pg_record_file_page_standard');
	pg_assert_contains(str_replace('$a.', 'submitter_contact.', "NULLIF(TRIM(\$a.first_name), ''), NULLIF(TRIM(\$a.last_name), '')"), $own);
	pg_assert_contains("'(SELECT orders.order_number FROM orders WHERE (forms.order_id != 0) AND (orders.id = forms.order_id) AND (orders.order_number != 0))'", $own);

	foreach (array('order_number FROM orders WHERE (forms.order_id != 0) AND (orders.id = forms.order_id) AND (orders.order_number != 0)') as $sql) {
		pg_assert_contains($sql, $own);
		pg_assert_contains($sql, pg_test_function_source('get_standard_fields_for_view'));
	}

	// Paid: the short form of the views' rule (tests/order_refund_state_test.php
	// runs both on the same records), as get_file.php has no order helpers.
	pg_assert_contains("'CASE WHEN ' . pg_form_payment_stands_sql('forms') . ' THEN \"Paid\" ELSE \"\" END'", $own);
	pg_assert_contains("(forms.paid_at > 0) AND (' . pg_form_payment_ended_sql('forms') . '", pg_test_function_source('get_standard_fields_for_view'));
}
