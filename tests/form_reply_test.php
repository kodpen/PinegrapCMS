<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for replies to a form submission (includes/fn/form_reply.php): a
 * reply is a comments row with page_id 0 in the submission's thread. The
 * mark, the condition "answered", the stored text, and the guard that every
 * file querying comments is sorted: a reader that would show a reply among
 * the site's comments leaves it out through the helper.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

// The mark: no page, the submission's item type, a submission id.
function test_form_reply_mark_sql()
{
	pg_assert_same("((comments.page_id = 0) AND (comments.item_type = 'submitted_form') AND (comments.item_id > 0))", pg_form_reply_sql(), 'default table');
	pg_assert_same("((c.page_id = 0) AND (c.item_type = 'submitted_form') AND (c.item_id > 0))", pg_form_reply_sql('c'), 'alias');
	pg_assert_same('(NOT ' . pg_form_reply_sql() . ')', pg_form_reply_out_sql(), 'leave out');
	pg_assert_same(pg_form_reply_sql(), pg_form_reply_sql("comments; DROP TABLE x"), 'an unsafe alias falls back');
	pg_assert_same(pg_form_reply_sql(), pg_form_reply_sql(array('c')), 'a non-string alias falls back');
}

// Answered: the newest published comment of the thread, on any page or
// none, is by a signed-in person other than the submitter.
function test_form_reply_answered_sql()
{
	$sql = pg_form_answered_sql();

	pg_assert_contains("answer_comment.item_type = 'submitted_form'", $sql, 'the thread type');
	pg_assert_contains('answer_comment.item_id = forms.id', $sql, 'the submission');
	pg_assert_contains("answer_comment.published = '1'", $sql, 'published only');
	pg_assert_contains('answer_comment.created_user_id > 0', $sql, 'a guest never answers');
	pg_assert_contains('answer_comment.created_user_id <> forms.user_id', $sql, 'not the submitter');
	pg_assert_false(strpos($sql, 'page_id') !== false, 'any page or none');
	pg_assert_contains('FROM comments AS answer_comment FORCE INDEX (item_id) WHERE', $sql, 'found from the submission\'s own comments, not by walking the site\'s');
	pg_assert_contains('answer_comment.item_id = f.id', pg_form_answered_sql('f'), 'forms alias');
	pg_assert_contains('answer_comment.created_user_id <> f.user_id', pg_form_answered_sql('f'), 'forms alias, the submitter');
}

// The last word decides: the author is asked of the newest published comment
// alone, so a visitor who writes after a reply opens the record again. Who
// wrote it is no condition of the search, else an older reply would be found
// behind the visitor's words.
function test_form_reply_answered_by_the_newest_comment()
{
	$sql = pg_form_answered_sql();

	pg_assert_contains('ORDER BY answer_comment.created_timestamp DESC, answer_comment.id DESC LIMIT 1', $sql, 'the newest; of one second the later row');

	$where = (string) strstr($sql, ' WHERE ');
	pg_assert_true($where !== '', 'the search');
	pg_assert_false(strpos($where, 'created_user_id') !== false, 'the author does not narrow the search');
	pg_assert_true((strpos($sql, '(COALESCE(') === 0) && (substr($sql, -9) === ', 0) = 1)'), 'a thread without a comment is 0, never NULL, under NOT');
}

// The text is trimmed and its line breaks made "\n"; nothing else changes.
function test_form_reply_message_normalised()
{
	pg_assert_same("Hello\nthere", pg_form_reply_message("  Hello\r\nthere \n"), 'trim and CRLF');
	pg_assert_same("a\nb", pg_form_reply_message("a\rb"), 'CR');
	pg_assert_same('<b>&amp;</b>', pg_form_reply_message('<b>&amp;</b>'), 'stored as typed');
	pg_assert_same('', pg_form_reply_message('   '), 'blank');
	pg_assert_same('', pg_form_reply_message(array('x')), 'array');
	pg_assert_same('', pg_form_reply_message(null), 'missing');
}

// The write refuses what it cannot write before any query.
function test_form_reply_write_refuses_without_values()
{
	pg_assert_same(0, pg_form_reply_write(0, 1, 'Hi'), 'no submission');
	pg_assert_same(0, pg_form_reply_write(5, 0, 'Hi'), 'no person');
	pg_assert_same(0, pg_form_reply_write(5, 1, " \r\n "), 'no text');
	pg_assert_same(array(), pg_form_reply_rows(0), 'no submission, no rows');
}

// The write makes the reply row and nothing else.
function test_form_reply_write_touches_comments_only()
{
	$source = pg_test_function_source('pg_form_reply_write');

	pg_assert_contains('INSERT INTO comments', $source, 'the row');
	pg_assert_contains("VALUES (0, ?, 'submitted_form', ?, ?, 1,", $source, 'no page, published');

	foreach (array('submitted_form_info', 'notifications', 'pg_announce', 'send_email', 'pg_comment_', 'watchers') as $other) {
		pg_assert_false(strpos($source, $other) !== false, 'writes no ' . $other);
	}
}

/**
 * Every file that queries comments (FROM or JOIN), with its class:
 * leaves_out  lists across pages or by-id screens that must not show a reply
 * site        names a page or follows submitted_form_info.newest_comment_id
 * waiting     comments waiting for approval (published 0)
 * reviews     a product's item type, or a kind other than comment
 * attachments a comment's file; a reply has none
 * by_id       a comment id a reply never carries (mail, bell, Fediverse)
 * recount     joins page
 * meets       meets a reply on purpose
 * own         includes/fn/form_reply.php
 */
function form_reply_test_classes()
{
	return array(
		'add_comment.php'                                => 'site',
		'duplicate_page_f.php'                           => 'site',
		'edit_comment.php'                               => 'leaves_out',
		'edit_page.php'                                  => 'site',
		'edit_pages.php'                                 => 'site',
		'includes/fn/file_open.php'                      => 'attachments',
		'get_form_item_view.php'                         => 'site',
		'get_form_list_view.php'                         => 'site',
		'get_form_view_directory_screen_content.php'     => 'site',
		'get_page.php'                                   => 'site',
		'get_search_results.php'                         => 'site',
		'get_sitemap_info.php'                           => 'site',
		'includes/api/resources/comments.php'            => 'leaves_out',
		'includes/dashboard/brief.php'                   => 'waiting',
		'includes/dashboard/v2/cards/goals.php'          => 'leaves_out',
		'includes/dashboard/v2/cards/pipeline.php'       => 'leaves_out',
		'includes/dashboard/v2/cards/queue.php'          => 'waiting',
		'includes/dashboard/v2/figures.php'              => 'leaves_out',
		'includes/dashboard/widgets/widget_25.php'       => 'waiting',
		'includes/dashboard/widgets/widget_7.php'        => 'leaves_out',
		'includes/explorer/handle_file_usage.php'        => 'attachments',
		'includes/explorer/recycle_bin.php'              => 'site',
		'includes/fn/activitypub_comments.php'           => 'site',
		'includes/fn/activitypub_moderation.php'         => 'by_id',
		'includes/fn/comment_announce.php'               => 'by_id',
		'includes/fn/comment_likes.php'                  => 'site',
		'includes/fn/comment_own.php'                    => 'site',
		'includes/fn/comment_record_threads.php'         => 'site',
		'includes/fn/comment_list_edit.php'              => 'leaves_out',
		'includes/fn/comment_delete.php'                 => 'attachments',
		'includes/fn/comments.php'                       => 'meets',
		'includes/fn/content.php'                        => 'site',
		'includes/fn/form_reply.php'                     => 'own',
		'includes/fn/form_saved_once.php'                => 'site',
		'includes/fn/forms.php'                          => 'site',
		'includes/fn/mail.php'                           => 'by_id',
		'includes/fn/output.php'                         => 'site',
		'includes/fn/page_copy_parts.php'                => 'site',
		'includes/fn/privacy.php'                        => 'meets',
		'includes/fn/privacy_export.php'                 => 'meets',
		'includes/fn/privacy_kept_threads.php'           => 'meets',
		'includes/fn/privacy_still_running.php'          => 'meets',
		'includes/fn/product_questions.php'              => 'reviews',
		'includes/fn/reviews.php'                        => 'reviews',
		'includes/fn/widgets.php'                        => 'site',
		'includes/fn/widgets_comments.php'               => 'site',
		'includes/fn/widgets_comments_recent.php'        => 'site',
		'includes/forms/comment_form.php'                => 'reviews',
		'includes/import/write_comment.php'              => 'site',
		'includes/migrations/2026.11.0.php'              => 'recount',
		'includes/notifications.php'                     => 'by_id',
		'includes/record_files.php'                      => 'attachments',
		'includes/translate/reach.php'                   => 'attachments',
		'includes/workspace/assist_names.php'            => 'by_id',
		'includes/workspace/assist_upkeep.php'           => 'leaves_out',
		'includes/workspace/change_open.php'             => 'by_id',
		'includes/workspace/change_screen_warning.php'   => 'by_id',
		'includes/workspace/scheduled.php'               => 'waiting',
		'includes/workspace/site_keeper_own_draft.php'   => 'meets',
		'job.php'                                        => 'waiting',
		'update_search_index.php'                        => 'site',
	);
}

// The PHP files under pinegrap/ that query comments, paths relative to it.
function form_reply_test_comment_readers()
{
	$root = PG_FUNCTIONS_DIR;
	$found = array();
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $file) {
		if (!$file->isFile() || (substr($file->getFilename(), -4) !== '.php')) {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

		if (strpos($path, 'data/') === 0) {
			continue;
		}

		if (preg_match('/\b(FROM|JOIN)\s+`?comments`?\b/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $path;
		}
	}

	sort($found);

	return $found;
}

// A file that queries comments and is not sorted fails until it is.
function test_form_reply_every_comment_reader_is_sorted()
{
	$classes = form_reply_test_classes();
	$found = form_reply_test_comment_readers();

	foreach ($found as $path) {
		pg_assert_true(isset($classes[$path]), $path . ' queries comments: sort it in form_reply_test_classes() (would it show a reply?)');
	}

	foreach (array_keys($classes) as $path) {
		pg_assert_true(in_array($path, $found, true), $path . ' no longer queries comments: take it off the list');
	}
}

// The lists across pages and the by-id screens leave replies out through
// the helper.
function test_form_reply_readers_leave_replies_out()
{
	foreach (form_reply_test_classes() as $path => $class) {
		if ($class === 'leaves_out') {
			pg_assert_contains('pg_form_reply_out_sql(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path), $path);
		}
	}

	pg_assert_contains('pg_form_reply_out_sql()', form_reply_test_function('includes/fn/comment_list_edit.php', 'pg_comment_list_sql'), 'Comments and its quick edit');
	pg_assert_contains('pg_form_reply_out_sql()', form_reply_test_function('includes/dashboard/widgets/widget_7.php', 'pg_dashboard_activity_kinds'), 'Activity card (count and list share $comment_where)');
	pg_assert_contains('pg_form_reply_out_sql()', form_reply_test_function('includes/api/resources/comments.php', 'api_comment_load_or_fail'), 'API by id');
	pg_assert_contains('$where = array(pg_form_reply_out_sql());', form_reply_test_function('includes/api/resources/comments.php', 'api_comments_list'), 'API list');
	pg_assert_contains("' AND ' . pg_form_reply_out_sql() . pg_comment_live_page_sql(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php'), 'pipeline spans and count');
	pg_assert_contains('$since . " AND " . pg_form_reply_out_sql()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php'), 'comments figure');
	pg_assert_contains('(id = \'" . $id . "\') AND " . pg_form_reply_out_sql()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_comment.php'), 'Edit Comment');
}

// One function's source read from its file, without loading the file.
function form_reply_test_function($path, $function)
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
	$start = strpos($code, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($code, "\n}", $start);

	return ($end === false) ? substr($code, $start) : substr($code, $start, $end - $start + 2);
}

// No query writes the mark by hand: the three columns' test lives in the
// helper alone.
function test_form_reply_mark_written_once()
{
	foreach (form_reply_test_comment_readers() as $path) {
		if ($path === 'includes/fn/form_reply.php') {
			continue;
		}

		pg_assert_false((bool) preg_match('/page_id\s*=\s*0\)\s*AND\s*\(\w+\.item_type\s*=\s*\'submitted_form\'/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path)), $path . ' writes the reply mark by hand');
	}
}

// Comments' list query leaves replies out with and without a filter.
function test_form_reply_comment_list_sql_where()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');

	$out = pg_form_reply_out_sql();

	pg_assert_true(substr(pg_comment_list_sql('', 0, false, false), -strlen('WHERE ' . $out)) === 'WHERE ' . $out, 'no filter');
	pg_assert_contains('WHERE ' . $out . ' AND ((comments.rating > 0))', pg_comment_list_sql('WHERE (comments.rating > 0)', 0, false, false), 'a filter');
	pg_assert_contains('WHERE ' . $out . " AND (comments.id = '7')", pg_comment_list_sql('', 7, false, false), 'by id');
}

// The subject: "Re:" and the form's name, else the reference code.
function test_form_reply_subject()
{
	pg_assert_same('Re: Contact', pg_form_reply_subject('Contact', 'ABC'), 'form name');
	pg_assert_same('Re: Contact us', pg_form_reply_subject("  Contact\n us ", ''), 'one line');
	pg_assert_same('Re: ABC', pg_form_reply_subject('', 'ABC'), 'reference code without a name');
	pg_assert_same('Re:', pg_form_reply_subject(null, ''), 'neither');
}

// Nothing to send, or too long, is refused before any mail.
function test_form_reply_message_error()
{
	pg_assert_true(pg_form_reply_message_error('') !== '', 'empty');
	pg_assert_same('', pg_form_reply_message_error('Thanks'), 'a reply');
	pg_assert_same('', pg_form_reply_message_error(str_repeat('ş', pg_form_reply_max_length())), 'at the limit, in characters');
	pg_assert_true(pg_form_reply_message_error(str_repeat('a', pg_form_reply_max_length() + 1)) !== '', 'over the limit');
	pg_assert_true(pg_form_reply_send(5, 1, "  \n ") !== '', 'a blank reply is refused before any query');
}

// The send: plain text at once, From the site, Reply-To the person who
// answers, and the row written only after the mailer took it.
function test_form_reply_send_mails_then_writes()
{
	$source = pg_test_function_source('pg_form_reply_send');

	pg_assert_contains("'format'             => 'plain_text'", $source, 'plain text');
	pg_assert_contains("'from_email_address' => EMAIL_ADDRESS", $source, 'from the site');
	pg_assert_contains("'reply_to'", $source, 'reply-to');
	pg_assert_contains('pg_form_reply_check(', $source, 'the card\'s checks first');
	pg_assert_contains('pg_form_reply_subject(', pg_test_function_source('pg_form_reply_check'), 'the subject');
	pg_assert_false(strpos($source, "'queue'") !== false, 'sent at once, not queued');

	$mail = strpos($source, 'email(array(');
	$refused = strpos($source, 'if (!$sent)');
	$write = strpos($source, 'pg_form_reply_write(');

	pg_assert_true(($mail !== false) && ($refused > $mail) && ($write > $refused), 'written once the mailer took it');
}

function form_reply_test_quote(array $answers, $code = 'ABC-1')
{
	return pg_form_reply_quote($answers, array('message' => 'Your message', 'code' => 'Reference code'), $code);
}

// The text under the reply: a separator, the visitor's message, the
// reference code last. One answer needs no label; several carry theirs.
function test_form_reply_quote_order_and_labels()
{
	pg_assert_same("----------\nYour message\n\nIs it in stock?\n\nReference code: ABC-1", form_reply_test_quote(array(array('label' => 'Message', 'text' => 'Is it in stock?'))), 'one answer');
	pg_assert_same("----------\nYour message\n\nQuestion:\nHow much?\n\nNotes:\nBy Friday\n\nReference code: ABC-1", form_reply_test_quote(array(
		array('label' => 'Question', 'text' => 'How much?'),
		array('label' => '<b>Notes</b> &amp; more:', 'text' => ''),
		array('label' => ' <b>Notes</b>: ', 'text' => 'By Friday'),
	)), 'several, in the order given, an empty one left out, the label as text');
	pg_assert_contains("\n\nR&D <2:\nx", form_reply_test_quote(array(array('label' => 'A', 'text' => 'y'), array('label' => 'R&amp;D &lt;2', 'text' => 'x'))), 'entities of a label');
	pg_assert_contains("Your message\n\ny\n\nB:\nx", form_reply_test_quote(array(array('label' => '', 'text' => 'y'), array('label' => 'B', 'text' => 'x'))), 'no label, no line for it');
}

// Without a text area answer only the reference code is added; with neither
// nothing is.
function test_form_reply_quote_without_a_message()
{
	pg_assert_same("----------\nReference code: ABC-1", form_reply_test_quote(array()), 'no text area');
	pg_assert_same("----------\nReference code: ABC-1", form_reply_test_quote(array(array('label' => 'Message', 'text' => " \r\n "))), 'left blank');
	pg_assert_same("----------\nYour message\n\nHi", form_reply_test_quote(array(array('label' => 'Message', 'text' => 'Hi')), ''), 'no code');
	pg_assert_same('', form_reply_test_quote(array(), ''), 'neither');
}

// The visitor's words stay as typed: "<" is no markup, line ends are kept.
function test_form_reply_quote_keeps_the_text()
{
	pg_assert_contains("\n\nif a<b &amp; <b>c</b>\nsecond\n\nthird\n\n", form_reply_test_quote(array(array('label' => 'M', 'text' => "if a<b &amp; <b>c</b>\r\nsecond\r\n\rthird\n"))), 'as typed');
}

// 2,000 characters in all, labels included, the last one a "…"; the
// reference code is never cut.
function test_form_reply_quote_is_cut()
{
	$message = function ($quote) {
		return substr($quote, strlen("----------\nYour message\n\n"), -strlen("\n\nReference code: ABC-1"));
	};

	$whole = str_repeat('ş', 2000);
	pg_assert_same($whole, $message(form_reply_test_quote(array(array('label' => 'M', 'text' => $whole)))), 'at the limit');

	$cut = $message(form_reply_test_quote(array(array('label' => 'M', 'text' => $whole . 'x'))));
	pg_assert_same(str_repeat('ş', 1999) . '…', $cut, 'over the limit, in characters');

	$several = $message(form_reply_test_quote(array(array('label' => 'One', 'text' => str_repeat('a', 1500)), array('label' => 'Two', 'text' => str_repeat('b', 1500)))));
	pg_assert_same(2000, mb_strlen($several, 'UTF-8'), 'several count together, labels included');
	pg_assert_contains("\n\nTwo:\nb", $several, 'the second is cut, not dropped');
}

// A rich text answer is stored as HTML and quoted as its words; any other
// answer is text already.
function test_form_reply_answer_text()
{
	pg_assert_same("Hello there\nline two\n\na < b & c", pg_form_reply_answer_text("<p>Hello\n <b>there</b><br />line two</p>\n<p>a &lt; b &amp;&nbsp;c</p>", 'html'), 'html');
	pg_assert_same("one\ntwo", pg_form_reply_answer_text('<style>p{}</style><ul><li>one</li><li>two</li></ul>', 'html'), 'a list, no style');
	pg_assert_same('<p>a &lt; b</p>', pg_form_reply_answer_text('<p>a &lt; b</p>', 'standard'), 'typed in a plain box');
}

// What is quoted: the form's text areas the visitor saw, in form order, and
// no other field. The words are in the site's source language, never in the
// panel language of whoever replies.
function test_form_reply_quote_reads_text_areas_only()
{
	$source = pg_test_function_source('pg_form_reply_quote_for');

	pg_assert_contains("form_fields.type = 'text area'", $source, 'text areas only');
	pg_assert_contains('form_fields.office_use_only = 0', $source, 'a field the visitor never saw is not shown');
	pg_assert_contains('ORDER BY form_fields.sort_order, form_fields.id', $source, 'form order');
	pg_assert_contains('pg_tr_hold_language(', $source, 'not the panel language');
	pg_assert_contains('pg_tr_source_language()', $source, 'the site\'s language');
}

// The e-mail carries the quote; the kept reply and the length check do not.
function test_form_reply_send_quotes_in_the_mail_only()
{
	$source = pg_test_function_source('pg_form_reply_send');

	pg_assert_contains("'body'               => pg_form_reply_mail_body(\$message, pg_form_reply_quote_for(\$submitted_form_id))", $source, 'the mail');
	pg_assert_contains('pg_form_reply_write($submitted_form_id, $user_id, $message)', $source, 'kept as typed');
	pg_assert_contains('pg_form_reply_check($submitted_form_id, $message)', $source, 'the typed text is measured');
	pg_assert_same("Yes.\n\n----------\nReference code: A", pg_form_reply_mail_body('Yes.', "----------\nReference code: A"), 'under the text');
	pg_assert_same('Yes.', pg_form_reply_mail_body('Yes.', ''), 'nothing to add');
}

// The checks before any mail, with a code the API answers by: the text is
// refused before any query.
function test_form_reply_check_refuses_the_text_first()
{
	$check = pg_form_reply_check(5, '');
	pg_assert_same('message', $check['code'], 'empty');
	pg_assert_same(pg_form_reply_message_error(''), $check['text'], 'the card\'s words');

	$long = pg_form_reply_check(5, str_repeat('a', pg_form_reply_max_length() + 1));
	pg_assert_same('message', $long['code'], 'too long');

	$source = pg_test_function_source('pg_form_reply_check');
	foreach (array("'no_address'", "'conversation'", "'not_found'") as $code) {
		pg_assert_contains($code, $source, $code);
	}
	pg_assert_false(strpos($source, 'email(') !== false, 'the check sends nothing');

	$outcome = null;
	pg_form_reply_send(5, 1, ' ', $outcome);
	pg_assert_same(array('code' => 'message', 'id' => 0), $outcome, 'the send says which refusal');
}

// The API reaches replies through its own reply routes only, and through
// these helpers: GET /comments keeps leaving them out (sorted above).
function test_form_reply_api_reply_routes_use_the_helpers()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/form_reply.php');

	pg_assert_false((bool) preg_match('/\b(FROM|JOIN)\s+`?comments`?\b/', $code), 'no query of its own on comments');
	pg_assert_contains('api_form_submission_replies_for(', form_reply_test_function('includes/api/resources/form_reply.php', 'api_form_submission_replies'), 'the route answers the shared list');
	pg_assert_contains('pg_form_reply_rows(', form_reply_test_function('includes/api/resources/form_reply.php', 'api_form_submission_replies_for'), 'the list is the card\'s');
	pg_assert_contains('pg_form_reply_send(', form_reply_test_function('includes/api/resources/form_reply.php', 'api_form_submission_reply'), 'the send is the card\'s');
	pg_assert_contains('pg_form_answered_sql(', form_reply_test_function('includes/api/resources/forms.php', 'api_form_submission_select'), 'answered is the screen\'s');
}

function form_reply_test_card($state)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	return pg_form_reply_card($state + array('id' => 7, 'address' => 'a@example.com', 'conversation_url' => '', 'rows' => array(), 'message' => '', 'error' => ''));
}

// The card: the box with an address, a sentence without one, the
// conversation's link instead of the box.
function test_form_reply_card_states()
{
	$card = form_reply_test_card(array());
	pg_assert_contains('a@example.com', $card['card'], 'the address');
	pg_assert_contains('name="reply_message" form="pg_form_reply"', $card['card'], 'the box posts the reply form');
	pg_assert_contains('name="reply_send"', $card['card'], 'the button');
	pg_assert_contains('pg-button-quiet', $card['card'], 'a quiet button');
	pg_assert_contains('id="pg_form_reply" action="edit_submitted_form.php?id=7"', $card['form'], 'the separate form');

	$none = form_reply_test_card(array('address' => ''));
	pg_assert_false(strpos($none['card'], '<textarea') !== false, 'no address, no box');
	pg_assert_same('', $none['form'], 'no address, no form');

	$talk = form_reply_test_card(array('conversation_url' => 'https://example.com/talk?r=A&b'));
	pg_assert_false(strpos($talk['card'], '<textarea') !== false, 'a conversation, no box');
	pg_assert_contains('href="https://example.com/talk?r=A&amp;b" target="_blank"', $talk['card'], 'the conversation opens in a new tab');
	pg_assert_same('', $talk['form'], 'a conversation, no form');
}

// A refused reply keeps its text in the marked box; the replies are escaped.
function test_form_reply_card_error_and_rows()
{
	$card = form_reply_test_card(array('message' => '<b>hi</b>', 'error' => 'Refused <x>'));
	pg_assert_contains('&lt;b&gt;hi&lt;/b&gt;</textarea>', $card['card'], 'the text stays in the box');
	pg_assert_contains('is-invalid', $card['card'], 'the box marked');
	pg_assert_false(strpos($card['card'], 'Refused') !== false, 'the reason is the panel feedback, not printed twice');

	$rows = form_reply_test_card(array('rows' => array(
		array('message' => "Line <1>\nLine 2", 'created_timestamp' => time() - 60, 'created_username' => 'ayse<'),
		array('message' => 'Older', 'created_timestamp' => time() - 3600, 'created_username' => ''),
	)));
	pg_assert_contains('Line &lt;1&gt;<br />', $rows['card'], 'the text escaped, lines kept');
	pg_assert_contains('ayse&lt;', $rows['card'], 'who, escaped');
	pg_assert_true(strpos($rows['card'], 'Line &lt;1&gt;') < strpos($rows['card'], 'Older'), 'in the order given, newest first');

	// The account is gone (LEFT JOIN gives no username): the name stored on
	// the row when the reply was written still says who answered.
	$gone = form_reply_test_card(array('rows' => array(
		array('message' => 'Hello', 'created_timestamp' => time() - 60, 'created_username' => null, 'name' => 'mehmet<'),
	)));
	pg_assert_contains('mehmet&lt;', $gone['card'], 'the stored name of a deleted account');
	pg_assert_false(strpos($gone['card'], 'Unknown') !== false, 'not Unknown while a name is stored');
}

// A colleague's reply written after the card was drawn is found; an older
// one, the person's own and a card that did not say what it showed are not.
function test_form_reply_newer_by_a_colleague()
{
	$rows = array(
		array('id' => '9', 'created_user_id' => '4', 'created_username' => 'ayse'),
		array('id' => '8', 'created_user_id' => '3', 'created_username' => 'mehmet'),
	);

	pg_assert_same('9', pg_form_reply_newer($rows, '8', 3)['id'], 'a colleague answered meanwhile');
	pg_assert_same('9', pg_form_reply_newer($rows, '0', 3)['id'], 'the card showed no reply');
	pg_assert_same(null, pg_form_reply_newer($rows, '9', 3), 'the card showed it');
	pg_assert_same(null, pg_form_reply_newer(array($rows[0]), '8', 4), 'the person\'s own reply');
	pg_assert_same('8', pg_form_reply_newer($rows, '7', 4)['id'], 'a colleague\'s reply under the person\'s own');
	pg_assert_same(null, pg_form_reply_newer($rows, null, 3), 'nothing said');
	pg_assert_same(null, pg_form_reply_newer($rows, 'x', 3), 'not a number');
	pg_assert_same(null, pg_form_reply_newer(array(), '0', 3), 'no reply');
}

// The card posts the newest reply it shows, and the screen asks before it
// mails.
function test_form_reply_card_says_which_reply_it_showed()
{
	$card = form_reply_test_card(array('rows' => array(
		array('id' => '12', 'message' => 'New', 'created_timestamp' => time() - 60, 'created_username' => 'ayse'),
		array('id' => '5', 'message' => 'Old', 'created_timestamp' => time() - 3600, 'created_username' => 'ayse'),
	)));
	pg_assert_contains('<input type="hidden" name="reply_seen" value="12">', $card['form']);

	$first = form_reply_test_card(array());
	pg_assert_contains('<input type="hidden" name="reply_seen" value="0">', $first['form'], 'no reply yet');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$asks = strpos($screen, 'pg_form_reply_newer(');
	pg_assert_true(($asks !== false) && ($asks < strpos($screen, 'pg_form_reply_send($id')), 'the screen asks before it mails');
}

// The submission also opened a support request: the card names it, its state
// and its last answer, and posts the answer it showed. The link is only for
// someone who may open the request.
function test_form_reply_card_names_the_support_request()
{
	$request = array('id' => 4, 'status' => 'waiting', 'last_out_at' => time() - 60, 'url' => 'messages_mail.php?conversation=4');
	$card = form_reply_test_card(array('request' => $request));
	pg_assert_contains('<a class="pg-link-secondary" href="messages_mail.php?conversation=4">#T4</a>', $card['card'], 'the request, linked');
	pg_assert_contains(h(lang('Waiting for the customer')), $card['card'], 'its state');
	pg_assert_contains(h(lang('Last answer')), $card['card'], 'its last answer');
	pg_assert_true(strpos($card['card'], '#T4') < strpos($card['card'], '<textarea'), 'above the box');
	pg_assert_contains('name="request_seen" value="' . $request['last_out_at'] . '"', $card['form'], 'the answer it showed');

	$closed = form_reply_test_card(array('request' => array('url' => '', 'last_out_at' => 0) + $request));
	pg_assert_contains('#T4', $closed['card'], 'the number for whoever may not open it');
	pg_assert_false(strpos($closed['card'], 'messages_mail.php') !== false, 'without a link');
	pg_assert_contains(h(lang('Not answered')), $closed['card'], 'no answer yet');

	$none = form_reply_test_card(array());
	pg_assert_false(strpos($none['card'], '#T') !== false, 'no request, no line');
}

// An answer sent from the support request after the card was drawn holds the
// first press back, as a colleague's reply does.
function test_form_reply_request_answered_meanwhile()
{
	$request = array('id' => 4, 'status' => 'waiting', 'last_out_at' => 200, 'url' => '');
	pg_assert_true(pg_form_reply_request_newer($request, '0'), 'answered since');
	pg_assert_false(pg_form_reply_request_newer($request, '200'), 'the card showed it');
	pg_assert_false(pg_form_reply_request_newer($request, null), 'nothing said');
	pg_assert_false(pg_form_reply_request_newer($request, 'x'), 'not a number');
	pg_assert_false(pg_form_reply_request_newer(null, '0'), 'no request');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$asks = strpos($screen, 'pg_form_reply_request_newer(');
	pg_assert_true(($asks !== false) && ($asks < strpos($screen, 'pg_form_reply_send($id')), 'the screen asks before it mails');
}

// "Answered" over the two places a submission is answered from, run on real
// rows: what each case's last word is, and what the condition says.
function test_form_reply_answered_in_either_place()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE forms (id INTEGER, user_id INTEGER)');
	$db->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, item_type TEXT, item_id INTEGER, published TEXT, created_user_id INTEGER, created_timestamp INTEGER)');
	$db->exec('CREATE INDEX item_id ON comments (item_id)');
	$db->exec('CREATE TABLE ws_mail_conversations (id INTEGER, source TEXT, source_id INTEGER, customer_email TEXT, last_in_at INTEGER, last_out_at INTEGER)');
	$db->exec('CREATE TABLE ws_mail_items (conversation_id INTEGER, direction TEXT, user_id INTEGER, send_state TEXT, to_list TEXT, cc_list TEXT, sent_at INTEGER, created_at INTEGER)');

	// name => the request's (last_in_at, last_out_at) or null, comments
	// (user, time), outgoing items (user, state, sent_at, created_at), answered.
	$cases = array(
		'nobody wrote'                                => array(array(100, 0), array(), array(), 0),
		'answered from the request'                   => array(array(100, 200), array(), array(array(5, 'sent', 200, 200)), 1),
		'the customer mailed after it'                => array(array(300, 200), array(), array(array(5, 'sent', 200, 200)), 0),
		'replied from the card'                       => array(array(100, 0), array(array(5, 200)), array(), 1),
		'the customer mailed after the reply'         => array(array(300, 0), array(array(5, 200)), array(), 0),
		'a visitor wrote on the site after an answer' => array(array(100, 200), array(array(0, 300)), array(), 0),
		'the request answered after the visitor'      => array(array(100, 400), array(array(0, 300)), array(), 1),
		'an answer of the same second'                => array(array(200, 200), array(), array(), 1),
		'an answer waiting for its time'              => array(array(100, 200), array(), array(array(5, 'later', 0, 200)), 0),
		'an answer in the queue'                      => array(array(100, 200), array(), array(array(5, 'queued', 0, 200)), 0),
		'one left, a later one waits'                 => array(array(100, 300), array(), array(array(5, 'sent', 200, 200), array(5, 'later', 0, 300)), 1),
		'an automatic answer, another waits'          => array(array(100, 300), array(), array(array(0, 'sent', 150, 150), array(5, 'later', 0, 300)), 0),
		'no request, no word'                         => array(null, array(), array(), 0),
		'no request, a reply'                         => array(null, array(array(5, 200)), array(), 1),
		'no request, the visitor last'                => array(null, array(array(5, 200), array(0, 300)), array(), 0),
		'an older reply written later'                => array(null, array(array(0, 300), array(5, 200)), array(), 0),
		'two of one second, the later row'            => array(null, array(array(0, 300), array(5, 300)), array(), 1),
	);
	$id = 0;

	foreach ($cases as $case) {
		$id++;
		$db->exec("INSERT INTO forms VALUES ($id, 0)");

		foreach ($case[1] as $comment) {
			$db->exec("INSERT INTO comments (item_type, item_id, published, created_user_id, created_timestamp) VALUES ('submitted_form', $id, '1', $comment[0], $comment[1])");
		}

		if ($case[0] !== null) {
			$db->exec("INSERT INTO ws_mail_conversations VALUES ($id + 1000, 'form', $id, 'a@example.com', {$case[0][0]}, {$case[0][1]})");
		}

		foreach ($case[2] as $item) {
			$db->exec("INSERT INTO ws_mail_items VALUES ($id + 1000, 'out', $item[0], '$item[1]', 'a@example.com', '', $item[2], $item[3])");
		}
	}

	// SQLite spells two of the functions and the index asked for otherwise.
	$run = function ($sql) use ($db) {
		return $db->query(preg_replace(array('/\bGREATEST\(/', '/\bIF\(/', '/\bFORCE INDEX \((\w+)\)/'), array('MAX(', 'IIF(', 'INDEXED BY $1'), $sql))->fetchAll(PDO::FETCH_COLUMN);
	};
	$said = $run('SELECT ' . pg_form_answered_sql('forms', true) . ' FROM forms ORDER BY id');
	$waiting = $run('SELECT id FROM forms WHERE NOT ' . pg_form_answered_sql('forms', true));

	foreach (array_keys($cases) as $i => $name) {
		pg_assert_same($cases[$name][3], (int) $said[$i], $name);
		pg_assert_same($cases[$name][3] === 0, in_array($i + 1, array_map('intval', $waiting), true), $name . ', the filter');
	}
}

// A site without the Workspace's mail tables is asked for its comments alone.
function test_form_reply_answered_without_requests()
{
	pg_assert_false(strpos(pg_form_answered_sql('forms', false), 'ws_mail') !== false, 'no table that may be missing');
	pg_assert_same(pg_form_answered_sql('forms', false), pg_form_answered_sql(), 'no schema known, no request');
	pg_assert_contains('request_word.source_id = f.id', pg_form_answered_sql('f', true), 'the forms alias');
}

// The mailbox the customer's answer comes to: only one that is still read.
function test_form_reply_request_address()
{
	pg_assert_same('help@example.com', pg_form_reply_request_address(array('enabled' => '1', 'address' => ' help@example.com ')), 'read');
	pg_assert_same('', pg_form_reply_request_address(array('enabled' => '0', 'address' => 'help@example.com')), 'switched off');
	pg_assert_same('', pg_form_reply_request_address(array('enabled' => '1', 'address' => '+441632960000')), 'no e-mail address');
	pg_assert_same('', pg_form_reply_request_address(null), 'removed');
}

// A reply from the card stands in the request too; the person who wrote it
// is not held back by it, an answer from the request holds them.
function test_form_reply_own_copy_holds_nobody()
{
	$request = array('id' => 4, 'status' => 'waiting', 'last_out_at' => 300, 'answered_at' => 100, 'url' => '');
	pg_assert_false(pg_form_reply_request_newer($request, '100'), 'only the copy is newer');
	pg_assert_true(pg_form_reply_request_newer(array('answered_at' => 400) + $request, '100'), 'answered from the request');
	pg_assert_contains('name="request_seen" value="100"', form_reply_test_card(array('request' => $request))['form'], 'the card posts the same time');
}

// One e-mail: the reply is mailed once, threaded into the request, and the
// request gets the row, the line and the state without sending anything.
function test_form_reply_send_writes_the_request()
{
	$send = pg_test_function_source('pg_form_reply_send');
	pg_assert_same(1, substr_count($send, 'email(array('), 'one e-mail');
	pg_assert_true(strpos($send, 'pg_form_reply_request_write(') > strpos($send, 'pg_form_reply_write('), 'the request after the mail and the reply');

	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('EMAIL_ADDRESS', 'shop@example.co.uk');
$GLOBALS['sql'] = array(); $GLOBALS['lines'] = array(); $GLOBALS['card'] = array('id' => 9, 'channel_id' => 3, 'deleted_at' => 0); $GLOBALS['archived'] = 0;
class db { public static $con; }
function db($sql) { $GLOBALS['sql'][] = $sql; return true; }
function db_q($sql, $values) { $GLOBALS['sql'][] = $sql . ' ' . json_encode($values); return true; }
function db_item($sql) { return null; }
function mysqli_insert_id_stub() { return 77; }
function ws_mail_hash($id, $other) { return 'h'; }
function ws_person_name($id) { return 'Ann'; }
function ws_channel($id) { return array('id' => 3, 'archived_at' => $GLOBALS['archived']); }
function ws_message($id) { return $GLOBALS['card']; }
function ws_mail_message_body($text) { return $text; }
function ws_mail_message_write($channel, $parent, $item, $body, $file, $name, $now) { $GLOBALS['lines'][] = array($channel, $parent, $item, $body); return 5; }
function ws_mail_notice_answered($conversation) {}
function ws_message_touch($id) {}
$source = file_get_contents($pg_dir . '/includes/fn/form_reply.php');
eval('?>' . str_replace(array('mysqli_insert_id(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');"), array('mysqli_insert_id_stub()', ''), $source));
$request = array('conversation' => array('id' => 4, 'box_id' => 2, 'channel_id' => 3, 'message_id' => 9), 'box' => null, 'reply_to' => '');
$thread = array('message_id' => 'pg.f1.a@example.co.uk', 'answered' => null, 'headers' => array());
$out = array('id' => pg_form_reply_request_write($request, $thread, 5, 'a@example.com', 'Re: Contact [#T4]', 'Hello'));
$out['sql'] = implode("\n", $GLOBALS['sql']);
$out['lines'] = $GLOBALS['lines'];
$GLOBALS['lines'] = array(); $GLOBALS['card']['deleted_at'] = 1;
pg_form_reply_request_write($request, $thread, 5, 'a@example.com', 'Re', 'Hello');
$GLOBALS['card']['deleted_at'] = 0; $GLOBALS['archived'] = 1;
pg_form_reply_request_write($request, $thread, 5, 'a@example.com', 'Re', 'Hello');
$out['hidden'] = $GLOBALS['lines'];
$GLOBALS['archived'] = 0; $GLOBALS['card']['channel_id'] = 8;
pg_form_reply_request_write($request, $thread, 5, 'a@example.com', 'Re', 'Moved');
$out['moved'] = $GLOBALS['lines'];
echo json_encode($out);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(77, $result['id'] ?? ($result['error'] ?? ''), 'the item');
	pg_assert_same(array(array(3, 9, 77, 'Hello')), $result['lines'], 'the typed text under the card');
	pg_assert_contains("status = 'waiting', closed_at = 0", $result['sql'], 'waits for the customer, a closed one too');
	pg_assert_contains('first_reply_at = IF(first_reply_at = 0', $result['sql'], 'the first answer once');
	pg_assert_contains('"Ann"', $result['sql'], 'who wrote it');
	pg_assert_same(array(), $result['hidden'], 'no line under a deleted card or in an archived channel');
	pg_assert_same(array(array(3, 0, 77, 'Moved')), $result['moved'], 'a request moved away from its card: the line stands in its channel now');
}
