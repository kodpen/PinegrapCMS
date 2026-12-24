<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The refusal of Add to Cart on a product that was taken off sale meanwhile:
 * read once on the page the buyer is sent back to, in place of the page's own
 * sentence, and never on the next product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
require_once(__DIR__ . '/helpers/source_reader.php');

const CATALOG_GONE_SENTENCE = 'This product is not on sale at the moment.';

// The gone page's answer for a form $mark has written on, and what of the
// form is left in the session.
function catalog_gone_refusal_answer($mark)
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array('token' => 'x'));

	$form = new liveform('catalog_detail');
	$mark($form);
	$html = pg_catalog_gone_answer_html($form, '<div class="software_error">' . CATALOG_GONE_SENTENCE . '</div>');
	$left = $_SESSION['software']['liveforms']['catalog_detail'][0] ?? null;

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}

	return array($html, $left);
}

function test_catalog_gone_refusal_is_read_once()
{
	list($html, $left) = catalog_gone_refusal_answer(function ($form) {
		$form->assign_field_value('quantity', '1');
		$form->mark_error('product_id', 'Sorry, Gift Basket is not currently available.', false);
	});

	pg_assert_contains('Sorry, Gift Basket is not currently available.</p>', $html);
	pg_assert_contains('alert-danger', $html, 'in the red box');
	pg_assert_true(strpos($html, lang('An error occurred')) === false, 'without the heading');
	pg_assert_true(strpos($html, CATALOG_GONE_SENTENCE) === false, 'in place of the page\'s own sentence');
	pg_assert_same(null, $left, 'nothing is left for the next product');
}

// A product deleted meanwhile: "make sure you complete the selections" says
// nothing on a page without any.
function test_catalog_gone_other_errors_leave_with_the_page()
{
	list($html, $left) = catalog_gone_refusal_answer(function ($form) {
		$form->mark_error('product_id', 'Please complete the selections.');
	});

	pg_assert_contains(CATALOG_GONE_SENTENCE, $html, 'the page\'s own sentence');
	pg_assert_true(strpos($html, 'complete the selections') === false);
	pg_assert_same(null, $left);
}

function test_catalog_gone_notice_is_still_read()
{
	list($html, $left) = catalog_gone_refusal_answer(function ($form) {
		$form->add_notice('We no longer keep your address.');
	});

	pg_assert_contains('We no longer keep your address.', $html);
	pg_assert_contains(CATALOG_GONE_SENTENCE, $html);
	pg_assert_same(null, $left);
}

function test_catalog_gone_visitor_by_a_link()
{
	list($html) = catalog_gone_refusal_answer(function () {});

	pg_assert_contains(CATALOG_GONE_SENTENCE, $html);
	pg_assert_same(1, substr_count($html, 'software_error'));
}

function test_catalog_refusal_pending_takes_refusals_alone()
{
	pg_assert_same('', pg_catalog_refusal_pending(null));
	pg_assert_same('', pg_catalog_refusal_pending(array('quantity' => array('value' => '1'), 'notices' => array('Added.'))));
	pg_assert_same('', pg_catalog_refusal_pending(array('quantity' => array('error' => true, 'error_message' => 'No.'))), 'an ordinary error');
	pg_assert_same('', pg_catalog_refusal_pending(array('product_id' => array('error' => false, 'error_message' => 'No.', 'error_heading' => false))), 'taken back');
	pg_assert_same('No.', pg_catalog_refusal_pending(array('product_id' => array('error' => true, 'error_message' => 'No.', 'error_heading' => false))));
}

// The designed page draws its layout, Messages node included, before it knows
// there is no product: the refusal is read out before that.
function test_catalog_gone_refusal_on_the_designed_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	$start = strpos($source, 'function _render_system_widget_catalog_item_view(');
	$read = strpos($source, '$_civ_refusal = pg_catalog_refusal_pending(', $start);
	$drawn = strpos($source, "if (\$split['loop_children'] === null) {", $start);
	$shown = strpos($source, "\$_civ_lf->mark_error('product_id', \$_civ_refusal, false);", $start);

	pg_assert_true(($read !== false) && ($read < $drawn), 'read before the layout is drawn');
	pg_assert_true(($shown !== false) && ($drawn < $shown), 'shown in the message area');
}
