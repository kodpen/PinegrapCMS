<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words of an address's warnings: a city or state box left empty or
 * filled too long is named as its label is for the country that was sent
 * (pg_address_required_error(), pg_address_liveform_lengths()), and no door
 * that takes an address writes a sentence of its own.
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

function test_address_required_words_follow_the_country()
{
	foreach (array('TR' => array('District', 'Province'), 'Türkiye' => array('District', 'Province'),
		'US' => array('City', 'State / Province'), '' => array('City', 'State / Province')) as $country => $words) {
		pg_assert_same($words[0] . ' is required.', pg_address_required_error('city', $country), 'city, ' . $country);
		pg_assert_same($words[1] . ' is required.', pg_address_required_error('state', $country), 'state, ' . $country);
	}
}

function test_address_too_long_words_follow_the_sent_country()
{
	$told = function ($prefix, $country) {
		$form = new liveform('address_required_words');
		$form->assign_field_value($prefix . 'country', $country);
		$form->assign_field_value($prefix . 'city', str_repeat('ş', 51));
		$form->assign_field_value($prefix . 'state', str_repeat('i', 51));
		pg_address_liveform_lengths($form, $prefix);
		$texts = $form->field_error_texts();
		$form->remove();

		return array($texts[$prefix . 'city'] ?? '', $texts[$prefix . 'state'] ?? '');
	};

	foreach (array('', 'billing_', 'business_', 'shipping_12_') as $prefix) {
		pg_assert_same(array('District can be at most 50 characters long.', 'Province can be at most 50 characters long.'), $told($prefix, 'TR'), $prefix);
		pg_assert_same(array('City can be at most 50 characters long.', 'State / Province can be at most 50 characters long.'), $told($prefix, 'DE'), $prefix);
	}
}

function test_address_doors_write_no_sentence_of_their_own()
{
	foreach (array('express_order.php', 'submit_order.php', 'shipping_address_and_arrival.php', 'billing_information.php', 'affiliate_sign_up_form.php',
		'includes/fn/address_book.php', 'includes/fn/order_send_again.php', 'includes/api/resources/storefront_cart_shipping.php',
		'includes/api/resources/store_lookups.php', 'includes/forms/verified_shipping_address_form.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("pg_address_required_error('city', ", $source, $file);
		pg_assert_contains("pg_address_required_error('state', ", $source, $file);
		pg_assert_same(0, preg_match('~(?:City|State|State/Province) is required~', $source), $file);
	}
}
