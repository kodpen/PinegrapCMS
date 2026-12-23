<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a site form sent, gone back to and sent again
 * (includes/fn/form_sent_once.php): the same form with the same answers made
 * a second submission, a second contact and two more e-mails.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_sent_once.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_sent_once.php');
}

// A posted form of the given drawing.
function _test_form_sent_post($answers = array(), $drawing = 1)
{
	return $answers + array(
		'page_id' => '472', 'send_to' => '/mailing-list', 'token' => 'aa', '12' => 'Ada', '13' => array('a', 'b'),
		'pg_form_issued' => '1764400000.' . str_repeat('ab', 16), 'pg_form_drawing' => str_pad(dechex($drawing), 32, 'a', STR_PAD_LEFT));
}

function _test_form_sent_file($path, $name = 'cv.pdf')
{
	return array('14' => array('name' => $name, 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => 0, 'size' => (int) filesize($path)));
}

function test_form_sent_once_the_same_drawing_and_answers_are_found()
{
	$post = _test_form_sent_post();
	$kept = pg_form_sent_once_keep(null, pg_form_sent_once_key($post, array()), '/thanks?r=ABC');

	pg_assert_same('/thanks?r=ABC', pg_form_sent_once_find($kept, pg_form_sent_once_key($post, array()))['url'] ?? null, 'sent again as it was');

	$again = array('token' => 'bb', 'pg_form_issued' => '1764400050.' . str_repeat('cd', 16),
		'captcha_validation' => 'k2', 'captcha_submitted_answer' => '7', 'captcha_correct_answer' => '3',
		'cf-turnstile-response' => 't', 'h-captcha-response' => 'h') + $post;
	pg_assert_same('/thanks?r=ABC', pg_form_sent_once_find($kept, pg_form_sent_once_key($again, array()))['url'] ?? null, 'what the page loaded again on Back draws anew is no answer');
	pg_assert_same('/thanks?r=ABC', pg_form_sent_once_find($kept, pg_form_sent_once_key(array_reverse($post, true), array()))['url'] ?? null, 'the order of the fields does not count');
}

function test_form_sent_once_changed_answers_and_a_new_drawing_are_new()
{
	$post = _test_form_sent_post();
	$kept = pg_form_sent_once_keep(array(), pg_form_sent_once_key($post, array()), '/thanks');
	$find = function ($other) use ($kept) {
		return pg_form_sent_once_find($kept, pg_form_sent_once_key($other, array()));
	};

	pg_assert_same(null, $find(array('12' => 'Grace') + $post), 'another answer');
	pg_assert_same(null, $find(array('13' => array('a')) + $post), 'one choice less');
	pg_assert_same(null, $find(_test_form_sent_post(array(), 2)), 'the form opened anew, same answers');
	pg_assert_same(null, $find(array('page_id' => '473') + $post), 'another form');
	pg_assert_same(null, $find(array('save_button' => 'Save') + $post), 'saved for later is not submitted');
	pg_assert_same(null, pg_form_sent_once_find(null, pg_form_sent_once_key($post, array())), 'a visitor who sent nothing: the same drawing from the page cache');
}

function test_form_sent_once_needs_a_drawing()
{
	foreach (array('', 'x', array(str_repeat('ab', 16)), str_repeat('AB', 16), str_repeat('ab', 16) . "\n") as $drawing) {
		$post = array('pg_form_drawing' => $drawing) + _test_form_sent_post();
		pg_assert_same('', pg_form_sent_once_key($post, array()), 'no drawing is named');
	}

	pg_assert_same(array(), pg_form_sent_once_keep(null, '', '/thanks'), 'nothing is kept without one');
	pg_assert_same(null, pg_form_sent_once_find(array('' => array('url' => '/x')), ''), 'and nothing found');
}

function test_form_sent_once_an_attached_file_is_an_answer()
{
	$one = tempnam(sys_get_temp_dir(), 'pgf');
	$same = tempnam(sys_get_temp_dir(), 'pgf');
	$other = tempnam(sys_get_temp_dir(), 'pgf');
	file_put_contents($one, 'first');
	file_put_contents($same, 'first');
	file_put_contents($other, 'secon');

	$post = _test_form_sent_post();
	$key = pg_form_sent_once_key($post, _test_form_sent_file($one));

	pg_assert_same($key, pg_form_sent_once_key($post, _test_form_sent_file($same)), 'the same file, uploaded to another temporary name');
	pg_assert_true($key !== pg_form_sent_once_key($post, _test_form_sent_file($other)), 'another file of the same name and size');
	pg_assert_true($key !== pg_form_sent_once_key($post, _test_form_sent_file($same, 'cv2.pdf')), 'another name');
	pg_assert_true($key !== pg_form_sent_once_key($post, array()), 'no file');

	$list = array('14' => array('name' => array('a'), 'type' => array(''), 'tmp_name' => array('/tmp/x'), 'error' => array(0), 'size' => array(1)));
	pg_assert_true(pg_form_sent_once_key($post, $list) !== '', 'a file sent as a list is read without a warning');

	array_map('unlink', array($one, $same, $other));
}

function test_form_sent_once_keeps_a_bounded_list_of_fingerprints()
{
	$kept = array();
	$first = pg_form_sent_once_key(_test_form_sent_post(array(), 0), array());

	for ($i = 0; $i < PG_FORM_SENT_ONCE_KEPT + 5; $i++) {
		$kept = pg_form_sent_once_keep($kept, pg_form_sent_once_key(_test_form_sent_post(array(), $i), array()), '/x');
	}

	pg_assert_same(PG_FORM_SENT_ONCE_KEPT, count($kept));
	pg_assert_same(null, pg_form_sent_once_find($kept, $first), 'the oldest is gone');
	pg_assert_true(strpos(serialize($kept), 'Ada') === false, 'the answers are not kept');
	pg_assert_true(preg_match('/^[0-9a-f]{64}\z/', (string) key($kept)) === 1, 'a digest is');
}

function test_form_sent_once_every_drawing_has_its_own_key()
{
	$first = pg_cf_issued_field();

	pg_assert_same(1, preg_match('/<input type="hidden" name="pg_form_drawing" value="([0-9a-f]{32})"><script>/', $first, $one));
	pg_assert_same(1, preg_match('/name="pg_form_drawing" value="([0-9a-f]{32})"/', pg_cf_issued_field(), $two));
	pg_assert_true($one[1] !== $two[1], 'two forms drawn in the same second');
	pg_assert_contains('back_forward', $first, 'Back puts the first key back');
}

function test_form_sent_once_notice_place()
{
	$note = '<p id="n">$1</p>';

	pg_assert_same('<body class="a"><main><p id="n">$1</p><div class="confirmation_message alert alert-success">Thanks</div></main></body>',
		pg_form_sent_again_insert('<body class="a"><main><div class="confirmation_message alert alert-success">Thanks</div></main></body>', $note), 'above the confirmation message');
	pg_assert_same('<body class="a"><p id="n">$1</p><main></main></body>', pg_form_sent_again_insert('<body class="a"><main></main></body>', $note), 'at the top of any other page');
	pg_assert_same('<p id="n">$1</p>text', pg_form_sent_again_insert('text', $note), 'a page without a body');
}

function test_form_sent_once_notice_is_said_once()
{
	$saved = $_SESSION ?? null;
	$_SESSION = array('software' => array('form_sent_again' => array('at' => time(), 'saved' => false)));

	$first = pg_form_sent_again_notice_inject('<body></body>');
	pg_assert_contains(h(lang('This form was received already, so nothing was sent again.')), $first);
	pg_assert_contains('role="status"', $first);
	pg_assert_same('<body></body>', pg_form_sent_again_notice_inject('<body></body>'), 'not on the next page');

	$_SESSION['software']['form_sent_again'] = array('at' => time(), 'saved' => true);
	pg_assert_contains(h(lang('This form was saved already, so nothing was saved again. To add another one, open an empty form.')), pg_form_sent_again_notice_inject('<body></body>'), 'a form saved for later');

	$_SESSION['software']['form_sent_again'] = array('at' => time() - 3600, 'saved' => false);
	pg_assert_same('<body></body>', pg_form_sent_again_notice_inject('<body></body>'), 'a page never opened leaves no late notice');

	$_SESSION = $saved;
}

function test_form_sent_once_custom_form_asks_first_and_keeps_last()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$token = strpos($source, "\nvalidate_token_field();");
	$ask = strpos($source, 'pg_form_sent_once_open(');
	$write = strpos($source, 'INSERT INTO forms (');
	$member = strpos($source, 'because you are a member or have been a member');
	$captcha = strpos($source, 'validate_captcha_answer($liveform)');

	pg_assert_true(($token !== false) && ($token < $ask), 'after the form token');
	pg_assert_true(($ask < $member) && ($ask < $captcha) && ($ask < $write), 'before a check the first submission changed the answer of');

	$quiz = strpos($source, "pg_form_sent_once_remember(URL_SCHEME . HOSTNAME . pg_safe_redirect_path(\$send_to)");
	$fee = strpos($source, 'pg_form_payment_start(');
	pg_assert_true(($fee !== false) && ($fee < $quiz), 'a failed quiz is kept with its result');
	pg_assert_same(4, substr_count($source, 'pg_form_sent_once_remember('), 'saved for later, a failed quiz, the message and the next page');
	pg_assert_contains('pg_form_sent_again_notice_inject($content)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/courses.php'));
}
