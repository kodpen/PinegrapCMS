<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of "If User has already submitted form in the past, then show"
 * (custom_form_pages.return_type): one rule for the classic form page, the
 * designed form and the post.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A form that shows a message, asked for a signed-in visitor with one answer.
function _cf_answered($form = array(), $signed_in = true, $answers = 1, $sees_form = false, $page_on_site = true)
{
	return pg_cf_answered_before(
		$form + array('return_type' => 'message', 'return_message' => '<p>You already sent it.</p>', 'return_page_id' => '0'),
		$signed_in,
		$sees_form,
		function () use ($answers) { return $answers; },
		function () use ($page_on_site) { return $page_on_site; }
	);
}

function test_cf_answered_message_and_page()
{
	pg_assert_same('message', _cf_answered(), 'a signed-in visitor who sent it reads the message');
	pg_assert_same('page', _cf_answered(array('return_type' => 'page', 'return_page_id' => '12')), 'or is taken to the page');
	pg_assert_same('', _cf_answered(array('return_type' => 'custom_form')), 'or sees the form again, as set');
	pg_assert_same('', _cf_answered(array('return_type' => '')), 'an empty type is the form');
	pg_assert_same('', pg_cf_answered_before(array(), true, false, function () { return 1; }, function () { return true; }), 'and so is a form without a row');
}

function test_cf_answered_only_a_known_visitor_with_an_answer()
{
	pg_assert_same('', _cf_answered(array(), false), 'a visitor who is not signed in is never recognised');
	pg_assert_same('', _cf_answered(array(), true, 0), 'one without an answer sees the form');
	pg_assert_same('', _cf_answered(array(), true, 1, true), 'staff from the panel and the editor see the form');
}

// The designer wrote "message" with an empty text for every form it created.
function test_cf_answered_needs_something_to_show()
{
	foreach (array('', '   ', '<p></p>', '<p>&nbsp;</p>', "<p>\xC2\xA0</p>") as $empty) {
		pg_assert_same('', _cf_answered(array('return_message' => $empty)), 'no text, the form: ' . $empty);
	}
	pg_assert_same('message', _cf_answered(array('return_message' => '<img src="/files/done.png">')), 'a picture is something to show');
	pg_assert_same('', _cf_answered(array('return_type' => 'page', 'return_page_id' => '0')), 'no page chosen, the form');
	pg_assert_same('', _cf_answered(array('return_type' => 'page', 'return_page_id' => '12'), true, 1, false, false), 'a page that is gone, the form');
}

// Nothing is read from the database for a form that has no such rule.
function test_cf_answered_asks_the_database_last()
{
	$asked = 0;
	$ask = function () use (&$asked) { $asked++; return 1; };
	pg_cf_answered_before(array('return_type' => 'custom_form'), true, false, $ask, $ask);
	pg_cf_answered_before(array('return_type' => 'message', 'return_message' => ''), true, false, $ask, $ask);
	pg_cf_answered_before(array('return_type' => 'message', 'return_message' => 'Sent.'), false, false, $ask, $ask);
	pg_assert_same(0, $asked);
}

// A draft is not an answer, and neither is a record whose fee is not paid.
function test_cf_answered_records_that_count()
{
	$where = pg_cf_answers_where(7, 3, false, true);
	pg_assert_true(strpos($where, "forms.page_id = '7'") !== false && strpos($where, "forms.user_id = '3'") !== false, $where);
	pg_assert_true(strpos($where, "forms.complete = '1'") !== false, 'a draft does not count');
	pg_assert_contains('AND NOT (forms.order_id > 0 AND forms.paid_at = 0)', $where, 'nor a record whose fee was never paid');
	pg_assert_same(false, strpos($where, 'orders'), 'however its order ended: a cancelled one waits for no payment, but it is no answer either');
	pg_assert_false(strpos(pg_cf_answers_where(7, 3, false, false), 'paid_at') !== false, 'the fee columns are named only once they are there');
	pg_assert_false(strpos(pg_cf_answers_where(7, 3, true, true), 'complete') !== false, 'the classic page still leads to a draft');
}

// Whoever is led back to the form after a refused post must read the message
// there, so the word that shows the form to staff leaves the address.
function test_cf_answered_address_without_the_panel()
{
	pg_assert_same('/contact', pg_cf_answered_address('/contact?from=control_panel'));
	pg_assert_same('/contact?a=1&b=x%20y', pg_cf_answered_address('/contact?a=1&from=control_panel&b=x%20y'));
	pg_assert_same('/contact?a=1', pg_cf_answered_address('/contact?a=1'));
	pg_assert_true(pg_cf_answered_from_panel('/contact?from=control_panel'));
	pg_assert_false(pg_cf_answered_from_panel('/contact?from=mail'));
	pg_assert_false(pg_cf_answered_from_panel('/contact?from[]=control_panel'));
	pg_assert_false(pg_cf_answered_from_panel(array('x')));
}

function test_cf_answered_asked_by_both_draws_and_the_post()
{
	$classic = file_get_contents(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	pg_assert_true(strpos($classic, 'pg_cf_answered_screen(') !== false, 'the classic page');

	$widgets = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$body = substr($widgets, strpos($widgets, 'function _render_system_widget_custom_form('), 12000);
	$asked = strpos($body, 'pg_cf_answered_screen(');
	pg_assert_true($asked !== false, 'the designed form');
	pg_assert_true(strpos($body, "_confirmation'] === 'true'") < $asked, 'after the confirmation of the answer just sent');
	pg_assert_true(strpos($body, "['kind'] === 'replace'") < $asked, 'a payment already begun is still taken');
	pg_assert_true($asked < strpos($body, 'pg_cf_apply_field_bindings($tree_decoded'), 'before any field is drawn');

	$post = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	$asked = strpos($post, 'pg_cf_answered_screen(');
	pg_assert_true($asked !== false, 'the post');
	pg_assert_true(strpos($post, 'pg_form_sent_once_open(') < $asked, 'the same drawing sent twice ends on its confirmation');
	pg_assert_true($asked < strpos($post, 'INSERT INTO forms ('), 'before anything is stored');
}

function test_cf_answered_setting_as_the_designer_reads_and_writes_it()
{
	pg_assert_same('custom_form', pg_cf_return_type_shown('message', '', 0), 'what older designer forms carry reads as the form');
	pg_assert_same('message', pg_cf_return_type_shown('message', 'Sent.', 0));
	pg_assert_same('page', pg_cf_return_type_shown('page', '', 12));
	pg_assert_same('custom_form', pg_cf_return_type_shown('page', 'Sent.', 0));
	pg_assert_same('custom_form', pg_cf_return_type_shown('anything', 'Sent.', 12));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_true(preg_match("/'return_type'\s*=>\s*'custom_form'/", $source) === 1, 'a new designer form shows the form');
	pg_assert_false(preg_match("/'return_type'\s*=>\s*'message'/", $source) === 1);
}

// A page of the design named by the setting travels with a template.
function test_cf_answered_page_travels_with_the_design()
{
	$out = pg_dtc_tokenize_form(array('return_type' => 'page', 'return_page_id' => 12), array('page_ids' => array(12 => 'thanks')));
	pg_assert_same('{{tab:thanks}}', $out['return_page_id']);
}

function test_cf_answered_setting_in_the_designer()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('return_type', 'return_message', 'return_page_id') as $key) {
		pg_assert_true(strpos($js, 'data-s="' . $key . '"') !== false, $key);
	}
	pg_assert_true(preg_match("/\['confirmation_page_id'[^\]]*'return_page_id'\]\.indexOf/", $js) === 1, 'an unsaved page can be chosen');
}
