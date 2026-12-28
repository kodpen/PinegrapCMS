<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a Messages element on the page itself does with the
 * messages it has shown (includes/fn/designer_messages.php): a classic form
 * region of the same page leaves them out of its own boxes, they are gone
 * from the session once the request ends, and the page that shows them is
 * never kept by the page cache.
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

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

// Runs $callback with these liveforms in the session and nothing shown yet,
// then puts back what was there.
function page_messages_shown_test_with($forms, $callback)
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$shown = &pg_messages_shown_state();
	$before = $shown;
	$shown = array();
	$_SESSION = array('software' => array('token' => 't', 'liveforms' => $forms));

	try {
		$callback();
	} finally {
		$shown = $before;
		if ($saved === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $saved;
		}
	}
}

// A form sent with one field refused and one filled in.
function page_messages_shown_test_form()
{
	return array(
		'name'     => array('value' => 'Ada'),
		'email'    => array('value' => 'x', 'error' => true, 'error_message' => 'Enter your e-mail'),
		'notices'  => array('Saved as a draft'),
		'warnings' => array('The file was not kept'),
	);
}

function test_page_messages_shown_region_leaves_out_what_the_element_printed()
{
	page_messages_shown_test_with(array('183' => array(0 => page_messages_shown_test_form())), function () {
		$form = new liveform('183');
		pg_assert_contains('Enter your e-mail</p>', $form->output_errors(), 'without the element the region prints its box');

		pg_messages_shown_note('183', 0, $_SESSION['software']['liveforms']['183'][0]);

		pg_assert_same(false, strpos((string) $form->output_errors(), 'software_error'), 'no second error box');
		pg_assert_contains('__pgFieldErrors', (string) $form->output_errors(), 'the marks under the fields stay');
		pg_assert_same('', $form->output_notices());
		pg_assert_same('', $form->get_warnings());
		pg_assert_true($form->check_field_error('email'), 'the field is still marked');
		pg_assert_same('x', $form->get_field_value('email'), 'what was typed stays');
	});
}

// A region that checks while it draws marks after the element was filled.
function test_page_messages_shown_later_message_is_printed_by_the_region()
{
	page_messages_shown_test_with(array('183' => array(0 => page_messages_shown_test_form())), function () {
		pg_messages_shown_note('183', 0, $_SESSION['software']['liveforms']['183'][0]);
		$form = new liveform('183');
		$form->mark_error('phone', 'Enter your phone');
		$form->add_notice('Two places left');
		$html = (string) $form->output_errors();
		pg_assert_contains('Enter your phone</p>', $html);
		pg_assert_same(false, strpos($html, 'Enter your e-mail</p>'), 'the shown sentence is not repeated');
		pg_assert_contains('Two places left', $form->output_notices());
		pg_assert_same(false, strpos($form->output_notices(), 'Saved as a draft'));

		pg_messages_shown_take();
		$left = $_SESSION['software']['liveforms']['183'][0];
		pg_assert_same('Enter your phone', $left['phone']['error_message'], 'an unseen message is not used up');
		pg_assert_same(array('Two places left'), $left['notices']);
	});
}

// Another form, and another index of the same form, are not touched.
function test_page_messages_shown_only_the_form_shown()
{
	$forms = array('183' => array(0 => page_messages_shown_test_form(), 7 => page_messages_shown_test_form()), 'login' => array(0 => page_messages_shown_test_form()));
	page_messages_shown_test_with($forms, function () use ($forms) {
		pg_messages_shown_note('183', 0, $forms['183'][0]);
		$login = new liveform('login');
		pg_assert_contains('Enter your e-mail</p>', $login->output_errors());
		pg_messages_shown_take();
		pg_assert_same($forms['183'][7], $_SESSION['software']['liveforms']['183'][7]);
		pg_assert_same($forms['login'], $_SESSION['software']['liveforms']['login']);
	});
}

function test_page_messages_shown_are_taken_at_the_end()
{
	page_messages_shown_test_with(array('183' => array(0 => page_messages_shown_test_form())), function () {
		pg_messages_shown_note('183', 0, $_SESSION['software']['liveforms']['183'][0]);
		pg_messages_shown_take();
		pg_assert_same(array('name' => array('value' => 'Ada'), 'email' => array('value' => 'x')),
			$_SESSION['software']['liveforms']['183'][0], 'the typed values stay, the messages go');
	});
}

// A form that held messages alone leaves no empty entry: that would read as a
// form somebody sent and keep the visit out of the page cache.
function test_page_messages_shown_leave_no_empty_form()
{
	page_messages_shown_test_with(array('note' => array(0 => array('notices' => array('Hello')))), function () {
		pg_assert_false(pg_page_cache_session_anonymous($_SESSION), 'pending: the session is personal');
		pg_messages_shown_note('note', 0, $_SESSION['software']['liveforms']['note'][0]);
		pg_messages_shown_take();
		pg_assert_same(array('software' => array('token' => 't')), $_SESSION);
		pg_assert_true(pg_page_cache_session_anonymous($_SESSION), 'shown: the next page may come from the cache');
	});
}

// A form that drew itself took its entry away: nothing comes back.
function test_page_messages_shown_entry_already_gone()
{
	page_messages_shown_test_with(array('183' => array(0 => page_messages_shown_test_form())), function () {
		pg_messages_shown_note('183', 0, $_SESSION['software']['liveforms']['183'][0]);
		unset($_SESSION['software']['liveforms']);
		pg_messages_shown_take();
		pg_assert_same(array('software' => array('token' => 't')), $_SESSION);
	});
}

// An e-mail drawn in the same request, and any other held back draw, reads
// the form as it is.
function test_page_messages_shown_not_in_a_held_back_draw()
{
	page_messages_shown_test_with(array('183' => array(0 => page_messages_shown_test_form())), function () {
		pg_messages_shown_note('183', 0, $_SESSION['software']['liveforms']['183'][0]);
		$form = new liveform('183');
		$was = pg_seo_rendering();
		pg_seo_rendering(true);
		$html = (string) $form->output_errors();
		pg_seo_rendering($was);
		pg_assert_contains('Enter your e-mail</p>', $html);
	});
}

// The answer that shows messages belongs to one visitor, whatever its
// session holds by the time the cache decides.
function test_page_messages_shown_page_is_never_kept()
{
	$request = array('ttl' => 300, 'method' => 'GET', 'status' => 200, 'rendered_html_page' => true, 'access_control_type' => 'public',
		'session' => array('software' => array('token' => 't')), 'session_name' => 'PHPSESSID');
	$free = pg_page_cache_decide($request);
	pg_assert_true($free['cacheable'], 'the same page without messages is kept: ' . $free['reason']);

	page_messages_shown_test_with(array('note' => array(0 => array('notices' => array('Hello')))), function () use ($request) {
		// The first reason names the answer; another test may have given one.
		$reasons = &pg_page_cache_personal_reasons();
		$kept = $reasons;
		$reasons = array();
		pg_messages_shown_note('note', 0, $_SESSION['software']['liveforms']['note'][0]);
		$answer = pg_page_cache_decide(array('personal' => pg_page_cache_personal()) + $request);
		$reasons = $kept;
		pg_assert_same(array('cacheable' => false, 'reason' => 'personal_messages'), $answer);
	});

	// And a visitor with messages waiting is not answered from a kept page.
	$mark = pg_page_cache_session_mark(array('software' => array('token' => 't', 'liveforms' => array('note' => array(0 => array('notices' => array('Hello')))))));
	pg_assert_same('2', $mark);
	pg_assert_same('marker', pg_page_cache_serve_check(array('ttl' => 300, 'file' => true, 'generation_known' => true, 'method' => 'GET',
		'uri' => '/a', 'host' => 'a.test', 'hostname' => 'a.test', 'cookies' => array(PG_PAGE_CACHE_MARKER => $mark))));
}

function test_page_messages_shown_only_used_up_where_seen()
{
	pg_assert_true(pg_messages_draw_seen(array('REQUEST_METHOD' => 'GET'), 200));
	pg_assert_true(pg_messages_draw_seen(array('REQUEST_METHOD' => 'POST'), 200));
	pg_assert_false(pg_messages_draw_seen(array('REQUEST_METHOD' => 'HEAD'), 200));
	pg_assert_false(pg_messages_draw_seen(array('REQUEST_METHOD' => 'GET', 'HTTP_SEC_PURPOSE' => 'prefetch'), 200));
	pg_assert_false(pg_messages_draw_seen(array('REQUEST_METHOD' => 'GET'), 302), 'a redirect shows nothing');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$at = strpos($source, 'Messages placeholder expansion');
	pg_assert_contains('pg_messages_shown_note($lf_name, $lf_idx, $lf_data);', substr($source, $at, 3000));
}
