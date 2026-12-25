<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the administrator notification add_comment.php sends about a
 * new comment: it goes through the mail queue, so the writer never waits on
 * the mail server, and the attachment values its body reads are set on every
 * post, so a comment without an attachment logs no undefined variable.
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

function comment_admin_mail_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
}

// The administrator e-mail is queued; email() sends at once only when the
// general job has not run lately.
function test_comment_admin_mail_queued()
{
	$source = comment_admin_mail_test_source();
	$found = preg_match("/email\\(array\\(\\s*'to' => \\\$administrator_email_addresses,(.*?)\\)\\);/s", $source, $match);
	pg_assert_true((bool) $found, 'administrator e-mail call found');
	pg_assert_true(strpos($match[1], "'queue' => true") !== false, 'administrator e-mail is queued');
}

// $file_name and $file_size are set beside $file_id = 0, before the
// attachment branch, because the mail closure takes them in its use list.
function test_comment_admin_mail_attachment_defaults()
{
	$source = comment_admin_mail_test_source();
	$defaults = strpos($source, "\$file_id = 0;\n\$file_name = '';\n\$file_size = 0;");
	$branch = strpos($source, "if ((\$comments_allow_file_attachments == 1) && isset(\$_FILES['file'])");
	$closure = strpos($source, '$file_id, $file_name, $file_size,');
	pg_assert_true($defaults !== false, 'attachment defaults set together');
	pg_assert_true($branch !== false && $closure !== false, 'attachment branch and mail closure found');
	pg_assert_true($defaults < $branch && $branch < $closure, 'defaults come before the branch and the closure');
}

// The moderators' addresses: the page's own, then the record's conditional
// administrators (several to an option, separated by commas) and its form
// editor; each once whatever its case, and never an empty one, which would
// make the mailer refuse the whole message.
function test_comment_admin_addresses()
{
	pg_assert_same(
		array('desk@example.com', 'ann@example.com', 'bob@example.com', 'cem@example.com', 'editor@example.com'),
		pg_comment_admin_addresses('desk@example.com', array('ann@example.com,', ' bob@example.com , ,cem@example.com'), 'editor@example.com'),
		'a stray comma names nobody');
	pg_assert_same(
		array('desk@example.com', 'ann@example.com'),
		pg_comment_admin_addresses(' desk@example.com ', array('Desk@Example.com', 'ann@example.com', 'ANN@example.com'), 'ann@example.com'),
		'each address once, whatever its case');
	pg_assert_same(array(), pg_comment_admin_addresses('', array(',', ' '), ''), 'no address at all');
	pg_assert_same(array('ann@example.com'), pg_comment_admin_addresses(null, array(array(), 'ann@example.com', null), array()), 'what is no value');
}

// Both senders of the moderators' e-mail take their list from it.
function test_comment_admin_addresses_used()
{
	pg_assert_contains('pg_comment_admin_addresses(', comment_admin_mail_test_source(), 'add_comment.php');

	$mail = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$start = strpos($mail, 'function send_comment_email_to_administrators(');
	$end = strpos($mail, 'function send_comment_email_to_custom_form_submitter(');
	pg_assert_true(($start !== false) && ($end !== false), 'the scheduled and ordered comment sender is found');
	pg_assert_contains('pg_comment_admin_addresses(', substr($mail, $start, $end - $start), 'send_comment_email_to_administrators()');
}

// A notice goes to enabled accounts: both senders read the form editor's
// address with that condition in the join, so a record whose editor is not
// enabled is still found and only the editor's address is left out.
function test_comment_admin_mail_goes_to_enabled_accounts()
{
	foreach (array('add_comment.php', 'includes/fn/mail.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$found = preg_match_all('/user\.user_email as form_editor_email_address.*?LEFT JOIN user ON ([^\n]*)/si', $source, $joins);

		pg_assert_same(1, $found, $file . ' reads the form editor\'s address once');
		pg_assert_same('forms.form_editor_user_id = user.user_id" . pg_user_enabled_sql(\'user\') . "', trim($joins[1][0]), $file . ' writes to an enabled account only');
	}
}

// Every comment e-mail is queued as a comment's, so Communication > Sends
// lists it under Comment rather than System.
function test_comment_mails_carry_source()
{
	$mail = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');

	foreach (array('send_comment_email_to_administrators', 'send_comment_email_to_custom_form_submitter', 'send_comment_email_to_watchers') as $function) {
		$start = strpos($mail, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . ' is found');
		$next = strpos($mail, "\nfunction ", $start + 10);
		$body = substr($mail, $start, ($next === false) ? strlen($mail) : $next - $start);
		pg_assert_contains("'source' => 'comment'", $body, $function . ' queues its e-mail as a comment\'s');
	}
}
