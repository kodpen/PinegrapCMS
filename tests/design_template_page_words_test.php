<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for small words of the design templates that contradicted their own
 * page: a title written twice, a price or a shop that is not there, and a
 * status, label or figure whose shared key reads wrong in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_page_words_source($file)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $file);
}

function test_bakery_favourites_page_has_one_title()
{
	$source = _test_page_words_source('pinegrap-bakery/shop.php');
	pg_assert_false(strpos($source, "\$page_header(lang('Favourites')") !== false, 'the list writes the title itself');
}

function test_brewery_calendar_promises_no_price()
{
	pg_assert_false(strpos(_test_page_words_source('pinegrap-brewery/events.php'), 'what it costs to come in') !== false, 'most sample events name no price');
}

// Without the shop there is no pass to buy, so the page speaks of
// registering only.
function test_events_tickets_page_speaks_of_buying_only_with_the_shop()
{
	$file = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-events.php';
	$pick = function ($tpl) {
		foreach ($tpl['pages'] as $page) if ($page['key'] === 'tickets') return $page['meta_description'] . json_encode($page['tree']);
		return '';
	};
	$on = $pick(pg_design_template_shop_on(function () use ($file) { return include $file; }));
	pg_assert_contains(lang('Do I still need to register after buying?'), $on, 'with the shop, the question after buying');
	$source = _test_page_words_source('pinegrap-events/tickets.php');
	pg_assert_contains('$shop_on = pg_design_template_shop_on();', $source, 'one answer to whether the shop is on');
	if (!_pg_tpl_requirement_met('ecommerce')) {
		$off = $pick(include $file);
		pg_assert_contains(lang('Register for the conference, choose your pass and we send you an invoice; most of our other events are free.'), $off, 'without it, the registration');
		foreach (array('buying', 'Buy online', 'buy online') as $word) pg_assert_false(strpos($off, $word) !== false, "without the shop no \"$word\"");
	}
}

function test_gym_product_reviews_name_no_membership()
{
	$source = _test_page_words_source('pinegrap-gym/members.php');
	foreach (array('A member of this plan?', 'Review this membership') as $text) {
		pg_assert_false(strpos($source, $text) !== false, "a gift card has the same page: $text");
	}
}

// A key shared with another meaning reads wrong here ("Alınan", "Satılan",
// "Güncelle"): these places have keys of their own.
function test_statuses_and_labels_have_their_own_keys()
{
	$wrong = array(
		'pinegrap-market/requests.php'   => array("lang('Received')"),
		'pinegrap-market/sellers.php'    => array("'title'     => lang('Reviews')", "lang('The shop')"),
		'pinegrap-gallery/parts.php'     => array("lang('Sold')"),
		'pinegrap-charity/campaigns.php' => array("'label' => lang('Update')"),
		'pinegrap-charity/donate.php'    => array("lang('gift'), lang('Gift')", "'5,000', "),
		'pinegrap-charity/account.php'   => array("'5,000', 'amount'"),
		'pinegrap-charity/parts.php'     => array("'figure' => '48,000'", "'figure' => '6,500'"),
	);
	foreach ($wrong as $file => $texts) {
		$source = _test_page_words_source($file);
		foreach ($texts as $text) {
			$found = strpos(str_replace("lang('5,000', ", '', $source), $text) !== false;
			pg_assert_false($found, "$file: $text");
		}
	}
}
