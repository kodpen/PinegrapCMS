<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a satisfaction survey's message and its answer page
 * (includes/fn/feedback_answer.php, feedback.php): the signed links, the
 * e-mail's buttons, the SMS text and kind, where an answer stands, what the
 * page takes from a post, the review invitation, the sender the job finds,
 * the channels it sends, the page's rules and its firewall allowance.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/feedback_answer.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue_list.php';

function feedback_answer_test_survey($overrides = array())
{
	return array_merge(array(
		'id' => 3, 'kind' => PG_FEEDBACK_NPS, 'touchpoint' => 'booking', 'purpose' => 0, 'review_invite' => 1,
		'texts' => array(
			'question' => array('en' => 'How likely?', 'tr' => 'Ne kadar olası?'),
			'comment' => array('en' => 'Why?'),
			'extra' => array(
				array('type' => 'choice', 'label' => array('en' => 'Branch', 'tr' => 'Şube'), 'choices' => array('en' => array('North', 'South'), 'tr' => array('Kuzey', 'Güney'))),
				array('type' => 'text', 'label' => array('en' => 'Staff name'), 'choices' => array()),
			),
		),
	), $overrides);
}

function test_feedback_answer_links_are_signed_at_the_due_time()
{
	$key = str_repeat('k', 32);
	$links = pg_feedback_links('https://example.com/pinegrap/feedback.php', 41, 1800000000, PG_FEEDBACK_NPS, $key);

	pg_assert_same(11, count($links['scores']), 'a link per NPS score');
	pg_assert_same(5, count(pg_feedback_links('p', 41, 1800000000, PG_FEEDBACK_CSAT, $key)['scores']), 'a link per CSAT score');
	pg_assert_same($links['page'] . '&s=0', $links['scores'][0], 'the score in the link');

	$token = substr($links['page'], strpos($links['page'], '?t=') + 3);
	pg_assert_same(41, pg_feedback_token_check($token, 'answer', 1800000060, $key), 'the answer token names the row');
	pg_assert_same(pg_feedback_token_hash(pg_feedback_token_make('answer', 41, 1800000000, $key)), pg_feedback_token_hash($token), 'the hash the queue stored');

	$stop = substr($links['stop'], strpos($links['stop'], '?x=') + 3);
	pg_assert_same(41, pg_feedback_token_check($stop, 'stop', 1800000060, $key), 'the stop token names the row');
	pg_assert_same(0, pg_feedback_token_check($stop, 'answer', 1800000060, $key), 'a stop token never answers');
	pg_assert_same(array(), pg_feedback_links('p', 41, 1800000000, PG_FEEDBACK_NPS, ''), 'no key, no links');
}

function test_feedback_answer_mail_has_a_link_per_score_and_the_stop()
{
	$links = pg_feedback_links('https://example.com/feedback.php', 7, 1800000000, PG_FEEDBACK_CSAT, str_repeat('k', 32));
	$html = pg_feedback_mail_html(PG_FEEDBACK_CSAT, 'How <was> it?', 'Tell us', $links);

	pg_assert_same(6, substr_count($html, '<a '), 'five scores and the stop');
	pg_assert_contains(h($links['scores'][5]), $html, 'the score link escaped');
	pg_assert_contains(h($links['stop']), $html, 'Don\'t ask me again');
	pg_assert_contains('How &lt;was&gt; it?', $html, 'the question escaped');
	pg_assert_false(strpos($html, 'review') !== false, 'no review invitation in the message');
	pg_assert_false(strpos(pg_feedback_mail_html(PG_FEEDBACK_CSAT, 'Q', 'C'), '<a ') !== false, 'a preview leads nowhere');
}

function test_feedback_answer_sms_text()
{
	pg_assert_same('Shop: How was it? https://x/f?t=a', pg_feedback_sms_text('Shop', 'How was it?', 'https://x/f?t=a', false));
	pg_assert_same('How was it? https://x/f?t=a', pg_feedback_sms_text('', 'How was it?', 'https://x/f?t=a', false), 'no store name');
	pg_assert_contains(lang(array('string' => 'Reminder: {var:1}', 'vars' => array('How was it?'))), pg_feedback_sms_text('Shop', 'How was it?', 'u', true));
}

function test_feedback_answer_sms_kind_is_transactional()
{
	pg_assert_same(false, pg_sms_kinds()['feedback'], 'a service survey is no commercial message');
	pg_assert_true(isset(pg_sms_queue_list_kinds()['feedback']), 'labelled on the queue');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_answer.php');
	pg_assert_contains("((int) \$survey['purpose'] === 1) ? 'marketing' : 'feedback'", $source, 'a commercial survey goes as the commercial kind');
}

function test_feedback_answer_state()
{
	$now = 1800000000;

	pg_assert_same('open', pg_feedback_answer_state(array('status' => PG_FEEDBACK_SENT, 'answered_at' => 0), $now));
	pg_assert_same('changeable', pg_feedback_answer_state(array('status' => PG_FEEDBACK_ANSWERED, 'answered_at' => $now - 6 * 86400), $now), '6 days: still changed');
	pg_assert_same('answered', pg_feedback_answer_state(array('status' => PG_FEEDBACK_ANSWERED, 'answered_at' => $now - 8 * 86400), $now), '8 days: kept');

	foreach (array(PG_FEEDBACK_QUEUED, PG_FEEDBACK_CANCELLED, PG_FEEDBACK_NO_ANSWER) as $status) {
		pg_assert_same('closed', pg_feedback_answer_state(array('status' => $status, 'answered_at' => 0), $now), (string) $status);
	}
}

function test_feedback_answer_input()
{
	$survey = feedback_answer_test_survey();

	pg_assert_same(null, pg_feedback_answer_input(array(), $survey, 'en', 'en'), 'no score');
	pg_assert_same(null, pg_feedback_answer_input(array('score' => '11'), $survey, 'en', 'en'), 'out of range');
	pg_assert_same(null, pg_feedback_answer_input(array('score' => array('5')), $survey, 'en', 'en'), 'not a value');
	pg_assert_same(0, pg_feedback_answer_input(array('score' => '0'), $survey, 'en', 'en')['score'], '0 is an NPS answer');

	$answer = pg_feedback_answer_input(array(
		'score' => '9', 'comment' => "  Good\r\nservice\x07  ", 'extra' => array('Güney', str_repeat('a', 400)),
	), $survey, 'tr', 'en');

	pg_assert_same("Good\nservice", $answer['comment'], 'trimmed, control characters dropped');
	pg_assert_same(array('question' => 'Branch', 'answer' => 'South'), $answer['answers'][0], 'a choice kept in the first language');
	pg_assert_same(PG_FEEDBACK_SHORT_MAX, mb_strlen($answer['answers'][1]['answer']), 'a short text cut');

	$other = pg_feedback_answer_input(array('score' => '9', 'extra' => array('West', '')), $survey, 'en', 'en');
	pg_assert_same(array(), $other['answers'], 'a choice not offered and an empty text are left out');
	pg_assert_same(PG_FEEDBACK_COMMENT_MAX, mb_strlen(pg_feedback_answer_input(array('score' => '9', 'comment' => str_repeat('ç', 2500)), $survey, 'en', 'en')['comment']));
}

function test_feedback_answer_review_invitation_is_the_same_for_every_score()
{
	$survey = feedback_answer_test_survey();

	pg_assert_same('https://search.google.com/local/writereview?placeid=ChIJ%2Bab', pg_feedback_review_url($survey, 'ChIJ+ab', ''));
	pg_assert_same('', pg_feedback_review_url($survey, '', ''), 'no place set');
	pg_assert_same('', pg_feedback_review_url(feedback_answer_test_survey(array('review_invite' => 0)), 'ChIJ', ''), 'switched off');
	pg_assert_same('https://x/products/cup#software_add_comment', pg_feedback_review_url(feedback_answer_test_survey(array('touchpoint' => 'delivery')), 'ChIJ', 'https://x/products/cup#software_add_comment'), 'a delivery: the product');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/feedback.php');
	pg_assert_contains('pg_feedback_review_url_of($fb_survey, $fb_row)', $page, 'the invitation is given no score');
}

function test_feedback_answer_texts_in()
{
	$survey = feedback_answer_test_survey();

	pg_assert_same(array('question' => 'Ne kadar olası?', 'comment' => 'Why?'), pg_feedback_texts_in($survey, 'tr', 'en'), 'own language, else the first');
	pg_assert_same(pg_feedback_default_texts(PG_FEEDBACK_NPS)['question'], pg_feedback_texts_in(feedback_answer_test_survey(array('texts' => pg_feedback_texts_decode(null))), 'en', 'en')['question'], 'the default');
}

function test_feedback_answer_job_finds_the_sender()
{
	pg_assert_same('pg_feedback_message_send', pg_feedback_sender());
	pg_assert_same(array('email', 'sms', 'whatsapp'), pg_feedback_message_channels(), 'WhatsApp too, its rows held by the due channel condition');

	$sends = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
	pg_assert_contains('$whatsapp_ready = pg_feedback_whatsapp_ready_surveys();', $sends, 'a WhatsApp survey that cannot be sent keeps its rows waiting');
}

function test_feedback_answer_page_rules()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/feedback.php');

	foreach (array("header('Cache-Control: no-store, private');", "header('X-Robots-Tag: noindex, nofollow');", "header('Referrer-Policy: no-referrer');", "header('X-Frame-Options: DENY');") as $header) {
		pg_assert_contains($header, $page);
	}

	pg_assert_contains("if (\$fb_post) {\n    validate_token_field();\n}", $page, 'every form post checks the token');
	pg_assert_contains("hash_equals(\$fb_session, \$_POST['token'])", $page, 'the score write checks the token itself');
	pg_assert_same(3, substr_count($page, 'pg_feedback_answer_write(') + substr_count($page, 'pg_feedback_stop('), 'two answer writes and the stop');
	pg_assert_same(0, preg_match('/\$_GET\[[^\]]+\][^;]*pg_feedback_(answer_write|stop)\(/', $page), 'a GET writes nothing');

	foreach (array("\$fb_action === 'score'", "\$fb_action === 'send'", "\$fb_action === 'stop'") as $action) {
		pg_assert_contains($action, $page, 'only from a post: ' . $action);
	}

	pg_assert_contains("\$fb_action = (\$fb_post && ", $page, 'an action is read from a post only');

	$waf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');
	$start = strpos($waf, 'function waf_sensitive_scripts()');
	pg_assert_true(strpos(substr($waf, $start, strpos($waf, "\n}\n", $start) - $start), "'feedback.php'") !== false, 'counted on the sensitive allowance');
}

function test_feedback_answer_write_keeps_the_first_answer_time()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_answer.php');

	pg_assert_contains("answered_at = IF(answered_at = 0, '\" . (int) \$now . \"', answered_at)", $source);
	pg_assert_contains("\$where = \$score_only ? \"(status = \" . PG_FEEDBACK_SENT . \")\"", $source, 'the page\'s own write never overwrites an answer');
	pg_assert_contains('PG_FEEDBACK_CHANGE_DAYS * 86400', $source);
}

// A survey row keeps its number as E.164 digits (pg_feedback_record_facts()):
// it goes to the SMS and WhatsApp queues with its plus. Bare, a foreign
// number was refused and Cuba's 53 5… went to a Turkish mobile.
function test_feedback_message_number_with_plus()
{
	pg_assert_same('', pg_sms_number('447911123456'), 'bare foreign digits are no number');
	pg_assert_same('447911123456', pg_sms_number(pg_sms_dial('447911123456')));

	pg_assert_contains("pg_sms_enqueue(pg_sms_dial((string) \$row['recipient']), ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_answer.php'));
	pg_assert_contains("pg_whatsapp_enqueue(pg_sms_dial((string) \$row['recipient']), ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/feedback_whatsapp.php'));
}

// A score link other than the answer given, opened within the 7 days, shows
// the form with that score chosen for Send. Before, the page said "Your
// answer has been saved" and kept the old score.
function test_feedback_answer_other_score_link_opens_the_form()
{
	pg_assert_true(pg_feedback_answer_form_open('open', false, false, null, 0), 'not answered yet');
	pg_assert_true(pg_feedback_answer_form_open('changeable', false, false, 9, 3), 'another score from the e-mail');
	pg_assert_true(pg_feedback_answer_form_open('changeable', false, true, null, 3), 'Change my answer');
	pg_assert_true(pg_feedback_answer_form_open('changeable', true, false, null, 3), 'a post shown again');
	pg_assert_true(pg_feedback_answer_form_open('changeable', false, false, 0, 3), 'NPS 0 is a score');
	pg_assert_same(false, pg_feedback_answer_form_open('changeable', false, false, 3, 3), 'the same score: thank you');
	pg_assert_same(false, pg_feedback_answer_form_open('changeable', false, false, null, 3), 'the page link: thank you');
	pg_assert_same(false, pg_feedback_answer_form_open('answered', false, false, 9, 3), 'no longer changeable');
	pg_assert_same(false, pg_feedback_answer_form_open('closed', true, true, 9, 3));
	pg_assert_contains('pg_feedback_answer_form_open($fb_state, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/feedback.php'));
}

// "Send me a test" opens the answer page in test mode: a link signed for the
// survey and the person who asked, good for 7 days, naming no answer row.
function test_feedback_test_link_is_signed_for_the_survey_and_the_person()
{
	$key = str_repeat('k', 32);
	$at = 1800000000;
	$token = pg_feedback_test_token_make(12, 5, $at, $key);

	pg_assert_same(array('survey_id' => 12, 'user_id' => 5), pg_feedback_test_token_check($token, $at + 60, $key), 'a fresh link names the survey and the person');
	pg_assert_same(array('survey_id' => 12, 'user_id' => 5), pg_feedback_test_token_check($token, $at + 7 * 86400, $key), 'good on the seventh day');
	pg_assert_same(null, pg_feedback_test_token_check($token, $at + 7 * 86400 + 1, $key), 'expired after 7 days');
	pg_assert_same(null, pg_feedback_test_token_check(pg_feedback_test_token_make(12, 5, $at + 3600, $key), $at, $key), 'never issued ahead of the clock');
	pg_assert_same(null, pg_feedback_test_token_check($token, $at + 60, str_repeat('j', 32)), 'another site\'s key');
	pg_assert_same(null, pg_feedback_test_token_check($token, $at + 60, ''), 'no key');
	pg_assert_same('', pg_feedback_test_token_make(0, 5, $at, $key), 'no survey, no link');
	pg_assert_same('', pg_feedback_test_token_make(12, 0, $at, $key), 'no person, no link');

	$parts = explode('.', $token);
	$parts[0] = base_convert('13', 10, 36);
	pg_assert_same(null, pg_feedback_test_token_check(implode('.', $parts), $at + 60, $key), 'another survey in a tampered link');
	$parts = explode('.', $token);
	$parts[3] = str_repeat('0', 64);
	pg_assert_same(null, pg_feedback_test_token_check(implode('.', $parts), $at + 60, $key), 'a forged signature');
	pg_assert_same(null, pg_feedback_test_token_check($token . 'x', $at + 60, $key), 'a broken link');
	pg_assert_same(null, pg_feedback_test_token_check(array($token), $at + 60, $key), 'not a string');

	// A test link and a real one never stand for each other.
	pg_assert_same(0, pg_feedback_token_check($token, 'answer', $at + 60, $key), 'a test link answers no row');
	pg_assert_same(null, pg_feedback_test_token_check(pg_feedback_token_make('answer', 12, $at, $key), $at + 60, $key), 'a real link is no test link');
}

function test_feedback_test_mail_links_open_the_answer_page_in_test_mode()
{
	$key = str_repeat('k', 32);
	$links = pg_feedback_test_links('https://example.com/feedback.php', 12, 5, 1800000000, PG_FEEDBACK_CSAT, $key);
	$token = pg_feedback_test_token_make(12, 5, 1800000000, $key);

	pg_assert_same('https://example.com/feedback.php?p=' . $token, $links['page'], 'the page in test mode');
	pg_assert_same(5, count($links['scores']), 'a link per score');
	pg_assert_same($links['page'] . '&s=3', $links['scores'][3], 'the score in the link');
	pg_assert_same($links['page'] . '&stop=1', $links['stop'], 'Don\'t ask me again opens the test too');
	pg_assert_same(array(), pg_feedback_test_links('p', 12, 5, 1800000000, PG_FEEDBACK_CSAT, ''), 'no key, no links');

	$survey = feedback_answer_test_survey(array('kind' => PG_FEEDBACK_CSAT));
	$mail = pg_feedback_survey_test_mail($survey, 'staff@example.com', $links);
	pg_assert_same(6, substr_count($mail['body'], '<a '), 'five scores and the stop lead to the test page');
	pg_assert_contains(h($links['scores'][1]), $mail['body'], 'the score link escaped');
	pg_assert_same(0, substr_count(pg_feedback_survey_test_mail($survey, 'staff@example.com')['body'], '<a '), 'without links the buttons still draw');
}

// The test page draws the real one but writes nothing: no answer row, no
// feedback.received or low-score follow-up, no "Don't ask me again".
function test_feedback_test_page_writes_nothing()
{
	$row = pg_feedback_test_row();
	pg_assert_same(0, $row['id'], 'the test row is no stored row');
	pg_assert_same('open', pg_feedback_answer_state($row, 1800000000), 'drawn as an unanswered survey');
	pg_assert_same('', pg_feedback_review_url_of(array('review_invite' => 1, 'touchpoint' => 'delivery'), $row), 'no order behind a test');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/feedback.php');

	$lines = explode("\n", $page);
	$score_branch = false;

	// Every write but the score endpoint's (which takes only a real answer
	// link) sits behind !$fb_test on its own line or the line before.
	foreach ($lines as $at => $line) {
		if (strpos($line, "if (\$fb_action === 'score')") === 0) {
			$score_branch = true;
		} elseif ($score_branch && ($line === '}')) {
			$score_branch = false;
		}

		if (!$score_branch && preg_match('/pg_feedback_(answer_write|answered|stop)\(/', $line)) {
			pg_assert_true((strpos($line, '!$fb_test') !== false) || (strpos($lines[$at - 1] ?? '', '!$fb_test') !== false), 'not reached in test mode: ' . trim($line));
		}
	}

	pg_assert_contains("pg_feedback_answer_find(\$_POST['t'] ?? '', \$fb_now)", $page, 'the score write takes only a real answer link');
	pg_assert_contains('data-pg-feedback-autosave', $page);
	pg_assert_contains("(\$fb_state === 'open') && !\$fb_test", $page, 'the test page posts no score on opening');
	pg_assert_contains("lang('This is a test of the answer page. Nothing you send here is saved.')", $page, 'the strip on top');
}
