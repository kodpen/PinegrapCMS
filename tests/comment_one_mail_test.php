<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that one comment puts one e-mail to an address, whatever
 * roles the address has (pg_comment_mail_recipients() in
 * includes/fn/comments.php): the table of cases, the messages of an
 * announcement that pass it, and that each path hands over whom it told.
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

function comment_one_mail_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// Each case: administrators, asker, submitter, watchers, writer, then who
// gets the asker's, the submitter's and the watchers' e-mail.
function test_comment_one_mail_table_of_cases()
{
	$cases = array(
		'nobody shares a role' => array(array('desk@example.com'), array(), array('host@example.com'), array('fan@example.com'), '', array(), array('host@example.com'), array('fan@example.com')),
		'the administrator is the submitter' => array(array('desk@example.com'), array(), array('desk@example.com'), array('fan@example.com'), '', array(), array(), array('fan@example.com')),
		'the administrator is a watcher' => array(array('desk@example.com'), array(), array(), array('desk@example.com', 'fan@example.com'), '', array(), array(), array('fan@example.com')),
		'the submitter is a watcher' => array(array(), array(), array('host@example.com'), array('host@example.com', 'fan@example.com'), '', array(), array('host@example.com'), array('fan@example.com')),
		'one address in every role' => array(array('desk@example.com'), array('desk@example.com'), array('desk@example.com'), array('desk@example.com'), '', array(), array(), array()),
		'the asker is a watcher' => array(array('desk@example.com'), array('ask@example.com'), array(), array('ask@example.com', 'fan@example.com'), '', array('ask@example.com'), array(), array('fan@example.com')),
		'case and spaces' => array(array(' Desk@Example.com '), array(), array('desk@example.COM'), array(" FAN@example.com", 'fan@example.com '), '', array(), array(), array('FAN@example.com')),
		'letters beyond ASCII' => array(array('BÜRO@example.de'), array(), array('büro@example.de'), array('Küche@example.de', 'KÜCHE@example.de'), '', array(), array(), array('Küche@example.de')),
		'the second of several administrators' => array(array('desk@example.com', 'editor@example.com'), array(), array('editor@example.com'), array(), '', array(), array(), array()),
		'the writer hears of nothing' => array(array('desk@example.com'), array('me@example.com'), array('Me@example.com'), array('me@example.com ', 'fan@example.com'), 'me@Example.com', array(), array(), array('fan@example.com')),
		'a guest wrote it' => array(array(), array(), array('host@example.com'), array('fan@example.com'), '', array(), array('host@example.com'), array('fan@example.com')),
		'empty addresses' => array(array(''), array(''), array(' '), array('', null, 'fan@example.com'), '', array(), array(), array('fan@example.com')),
		'nobody told before' => array(array(), array(), array('desk@example.com'), array('desk@example.com'), '', array(), array('desk@example.com'), array()),
	);

	foreach ($cases as $name => $case) {
		list($administrators, $asker, $submitter, $watchers, $writer, $asker_gets, $submitter_gets, $watchers_get) = $case;
		// The order the lists are given in decides nothing.
		$plan = pg_comment_mail_recipients(array('watcher' => $watchers, 'submitter' => $submitter, 'asker' => $asker, 'administrator' => $administrators), $writer);

		pg_assert_same($asker_gets, $plan['asker'], $name . ': asker');
		pg_assert_same($submitter_gets, $plan['submitter'], $name . ': submitter');
		pg_assert_same($watchers_get, $plan['watcher'], $name . ': watchers');
	}
}

// The e-mail about a waiting comment carries the link that publishes it, so
// an administrator who wrote the comment keeps it, and hears nothing more.
function test_comment_one_mail_waiting_writer_keeps_the_link()
{
	$plan = pg_comment_mail_recipients(array('administrator' => array('desk@example.com'), 'watcher' => array('desk@example.com')), 'desk@example.com');

	pg_assert_same(array('desk@example.com'), $plan['administrator']);
	pg_assert_same(array(), $plan['watcher']);
	pg_assert_same(array('administrator' => array(), 'asker' => array(), 'submitter' => array(), 'watcher' => array()), pg_comment_mail_recipients(array()), 'every role is answered');
}

// The announcement's messages that go out, by the address each is for.
function test_comment_one_mail_messages_kept()
{
	$message = function ($to, $subject) {
		return array('to' => $to, 'subject' => $subject);
	};
	$built = array(
		'submitter' => array($message('Host@example.com', 'submitter')),
		'watcher' => array($message('desk@example.com', 'watcher'), $message('host@example.com', 'watcher'), $message('fan@example.com', 'watcher')),
	);

	pg_assert_same(array($built['submitter'][0], $built['watcher'][2]),
		pg_comment_announce_kept($built, array('administrator' => array('Desk@example.com')), ''), 'one each');
	pg_assert_same(array($built['submitter'][0], $built['watcher'][0], $built['watcher'][2]),
		pg_comment_announce_kept($built, array('administrator' => array()), ''), 'no administrator was told');
	pg_assert_same(array($built['watcher'][0]),
		pg_comment_announce_kept($built, array('administrator' => array(), 'asker' => array('fan@example.com')), 'host@example.com'), 'without the writer and the asker');
	pg_assert_same(array(), pg_comment_announce_kept(array(), array(), ''));
}

// Whoever announces says who was told, or the announcement works it out.
function test_comment_one_mail_paths_hand_over_who_was_told()
{
	$add = comment_one_mail_test_source('add_comment.php');
	$admin_mail = strpos($add, "'to' => \$administrator_email_addresses");
	$asker_mail = strpos($add, 'pg_product_question_answer_mail($parent_id, $administrator_email_addresses)');

	pg_assert_contains("'told' => \$administrator_email_addresses", $add, 'a comment posted on the page');
	pg_assert_true(($admin_mail !== false) && ($asker_mail !== false) && ($admin_mail < $asker_mail), 'the asker\'s e-mail knows the administrators');
	pg_assert_contains("pg_comment_announce(\$reply_id, array('told' => array()))", comment_one_mail_test_source('includes/workspace/assist_upkeep.php'), 'a reply that tells no administrator');

	$job = comment_one_mail_test_source('job.php');
	$told = strpos($job, 'pg_comment_admin_told($comment[');
	$guard = strpos($job, 'if (!$told) {');
	$send = strpos($job, 'send_comment_email_to_administrators($comment[');
	pg_assert_true(($told !== false) && ($told < $guard) && ($guard < $send), 'a scheduled comment told the administrators when it was written');

	$announce = pg_test_function_source('pg_comment_announce');
	pg_assert_contains('pg_comment_admin_told($comment_id)', $announce, 'approved later');
	pg_assert_contains("'import_items'", pg_test_function_source('pg_comment_admin_told'), 'an imported comment told nobody');
	pg_assert_contains('pg_comment_admin_told($id)', pg_test_function_source('pg_product_question_published'), 'an answer approved later');
	pg_assert_contains('pg_comment_mail_recipients(', pg_test_function_source('pg_product_question_answer_mail'));
	pg_assert_contains('pg_comment_mail_recipients(', pg_test_function_source('pg_comment_announce_kept'));
}
