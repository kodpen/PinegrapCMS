<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the country a phone number without a country code is read by
 * (includes/fn/sms.php): the person's own, else the site's; Turkey's rule
 * where it holds; the forms a number is looked up by; the consent of a number
 * whose reading changed; and the campaign's count of numbers that cannot be
 * read. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

// The site in a country for the length of one call.
function sms_number_country_test_site($country, $call)
{
	pg_sms_site_country($country);

	try {
		return $call();
	} finally {
		pg_sms_site_country('');
	}
}

function sms_number_country_test_row($id, $phone, $country = '', $iys = '')
{
	return array('id' => (string) $id, 'phone' => $phone, 'country' => $country, 'iys' => $iys);
}

function sms_number_country_test_answer($contact_id, $status, $id = 1)
{
	return array('id' => $id, 'created_at' => 1000 + $id, 'contact_id' => $contact_id, 'channel' => 'sms', 'purpose' => 'marketing', 'status' => $status);
}

// Why a marketing text may not go to the number, from rows and answers.
function sms_number_country_test_permission($found, $rows, $number)
{
	return pg_sms_marketing_permissions_of($found, pg_sms_marketing_answers($rows), array($number))[$number];
}

// typed, the site's country, the number.
function test_sms_number_country_local_forms()
{
	$table = array(
		array('0532 111 22 33', 'TR', '905321112233'),
		array('532 111 22 33', 'TR', '905321112233'),
		array('90 532 111 22 33', 'TR', '905321112233'),
		array('0212 111 22 33', 'TR', ''),
		array('07911 000 111', 'GB', '447911000111'),
		array('7911 000111', 'GB', '447911000111'),
		array('44 7911 000111', 'GB', '447911000111'),
		array('44 (0)7911 000111', 'GB', '447911000111'),
		array('0171 1234567', 'DE', '491711234567'),
		array('4915112345678', 'DE', '4915112345678'),
		array('(555) 123-4567', 'US', '15551234567'),
		array('1 555 123 4567', 'US', '15551234567'),
		array('604-555-0123', 'CA', '16045550123'),
		array('555-0123', 'US', ''),
		array('011 44 7911 000111', 'US', ''),
		array('06 12 34 56 78', 'FR', '33612345678'),
		array('333 1234567', 'IT', '393331234567'),
		array('393 1234567', 'IT', '393931234567'),
		array('39 393 1234567', 'IT', '393931234567'),
		array('06 12345678', 'IT', '390612345678'),
		array('612 34 56 78', 'ES', '34612345678'),
		array('34 612 34 56 78', 'ES', '34612345678'),
		array('47 12 34 56', 'NO', '4747123456'),
		array('20 12 34 56', 'DK', '4520123456'),
		array('501 234 567', 'PL', '48501234567'),
		array('91234 56789', 'IN', '919123456789'),
		array('55 99123-4567', 'BR', '5555991234567'),
		array('8 916 123 45 67', 'RU', '79161234567'),
		array('701 234 56 78', 'KZ', '77012345678'),
		array('06 20 123 4567', 'HU', '36201234567'),
		array('8 29 123 45 67', 'BY', '375291234567'),
		array('611 1234', 'IS', '3546111234'),
		array('12345', 'GB', ''),
		array('yok', 'GB', ''),
	);

	foreach ($table as $row) {
		pg_assert_same($row[2], pg_sms_number_read($row[0], '', $row[1]), $row[0] . ' in ' . $row[1]);
	}
}

// The person's own country goes before the site's; one nobody knows counts
// as none.
function test_sms_number_country_own_before_site()
{
	pg_assert_same('33612345678', pg_sms_number_read('0612345678', 'FR', 'GB'));
	pg_assert_same('905321112233', pg_sms_number_read('05321112233', 'TR', 'GB'));
	pg_assert_same('', pg_sms_number_read('02121112233', 'TR', 'GB'), 'a Turkish landline of a British shop');

	sms_number_country_test_site('GB', function () {
		pg_assert_same('447911000111', pg_sms_number('07911 000 111'));
		pg_assert_same('447911000111', pg_sms_number('07911 000 111', 'Q9'));
		pg_assert_same('491711234567', pg_sms_number('0171 1234567', 'Germany'), 'a country kept by its name');
		pg_assert_same('33612345678', pg_sms_number('0612345678', array('', 'fr')));
		pg_assert_same('33612345678', pg_sms_number('0612345678', pg_sms_contact_countries(array('home_country' => 'FR', 'business_country' => 'DE'))));
		pg_assert_same('445321112233', pg_sms_number('0532 111 22 33'), 'no Turkish mobile in a British shop');
	});

	pg_assert_same('905321112233', pg_sms_number('0532 111 22 33'), 'a site whose country cannot be told');
}

// A site in Turkey reads 05… and 5… as before, whatever its contact's country
// says; other numbers of a contact abroad can now be read there.
function test_sms_number_country_site_in_turkey_keeps_its_rule()
{
	foreach (array('TR', '') as $site) {
		foreach (array('', 'TR', 'DE', 'US', 'IT') as $country) {
			foreach (array('0532 111 22 33', '5321112233', '905321112233', '9005321112233') as $typed) {
				pg_assert_same('905321112233', pg_sms_number_read($typed, $country, $site), $typed . ' ' . $country);
			}
		}

		pg_assert_same('', pg_sms_number_read('07911000111', '', $site));
		pg_assert_same('491711234567', pg_sms_number_read('0171 1234567', 'DE', $site));
	}
}

// A number with its country code reads the same everywhere.
function test_sms_number_country_code_wins()
{
	foreach (array('', 'TR', 'GB', 'US', 'IT') as $country) {
		foreach (array('+49 171 1234567' => '491711234567', '0049 171 1234567' => '491711234567', '+90 0532 111 22 33' => '905321112233', '+90 212 111 22 33' => '', '+53 5123 4567' => '5351234567') as $typed => $number) {
			pg_assert_same($number, pg_sms_number_read($typed, $country, $country), $typed . ' ' . $country);
		}
	}
}

// The 0 people write in brackets after a country code is no part of the
// number, except where numbers keep theirs; without the brackets the digits
// stand as typed. A yes or a no kept with such a number is found.
function test_sms_number_country_bracket_zero()
{
	foreach (array('+44 (0)7911 000111' => '447911000111', '0044 (0) 7911-000111' => '447911000111', '(+44)(0)7911 000111' => '447911000111',
		'+49 (0)171 1234567' => '491711234567', '+90 (0)532 111 22 33' => '905321112233', '+39 (0)6 12345678' => '390612345678',
		'+44 7911 (0)00111' => '447911000111', '+4407911000111' => '4407911000111', '+44 (7911) 000111' => '447911000111') as $typed => $number) {
		foreach (array('', 'TR', 'GB') as $country) {
			pg_assert_same($number, pg_sms_number_read($typed, $country, $country), $typed);
		}
	}

	$found = array(sms_number_country_test_row(1, '+44 (0)7911 000111'));
	pg_assert_same('', sms_number_country_test_permission($found, array(sms_number_country_test_answer(1, 'granted')), '447911000111'));
	pg_assert_same(lang('The recipient refused marketing messages by SMS.'), sms_number_country_test_permission($found, array(sms_number_country_test_answer(1, 'refused')), '447911000111'));
	pg_assert_true(pg_sms_number_near('+44 (0)7911 000111', '4407911000111'), 'a text queued under the number as it was read before');
}

// Whatever a number is read as, the lookup by that number has the form it was
// typed in, or a refusal could not be found.
function test_sms_number_country_variants_hold_every_reading()
{
	$typed = array('5321112233', '05321112233', '905321112233', '9005321112233', '07911000111', '7911000111', '447911000111',
		'4407911000111', '0612345678', '3331234567', '3931234567', '393931234567', '15551234567', '5551234567', '89161234567',
		'79161234567', '9123456789', '55991234567', '06201234567', '80291234567', '6111234', '0049171123456', '+4407911000111', '37506123456', '+44 (0)7911 000111', '0049 (0) 171 1234567', '+39 (0)6 12345678');
	$read = 0;

	foreach (array_keys(pg_ad_conversion_calling_codes()) as $country) {
		foreach ($typed as $phone) {
			foreach (array('GB', 'TR') as $site) {
				$number = pg_sms_number_read($phone, $country, $site);

				if ($number !== '') {
					$read++;
					pg_assert_true(pg_sms_number_near($phone, $number), $phone . ' of ' . $country . ' as ' . $number);
					pg_assert_same($number, pg_sms_number_read(pg_sms_dial($number), $country, $site), $number . ' read back');
				}
			}
		}
	}

	pg_assert_true($read > 5000, 'numbers were read');
}

// A no stops the number however its contact's phone is read: by its own
// country now, by the Turkish rule it was read by before, or as raw text.
function test_sms_number_country_refusal_found_by_any_reading()
{
	$refusals = array(
		'the new reading'          => array('447911000111', '07911 000 111', 'GB'),
		'no country any more'      => array('447911000111', '07911 000 111', ''),
		'another country now'      => array('447911000111', '07911 000 111', 'DE'),
		'the old Turkish reading'  => array('905321112233', '0532 111 22 33', 'GB'),
		'bare digits, as Turkish'  => array('905321112233', '5321112233', 'US'),
		'with the code, no plus'   => array('447911000111', '447911000111', 'FR'),
		'with the plus'            => array('447911000111', '+44 7911 000111', 'FR'),
	);

	sms_number_country_test_site('GB', function () use ($refusals) {
		foreach ($refusals as $name => $case) {
			list($number, $phone, $country) = $case;
			$found = array(sms_number_country_test_row(1, $phone, $country), sms_number_country_test_row(2, '+' . $number));
			$yes = sms_number_country_test_answer(2, 'granted', 2);

			pg_assert_same('', sms_number_country_test_permission(array($found[1]), array($yes), $number), $name . ': the yes alone');
			// Said as the other contact's no where the number is only near.
			$reason = (pg_sms_number($phone, $country) === $number) ? 'The recipient refused marketing messages by SMS.' : 'Another contact whose number may be the same refused marketing messages by SMS.';
			pg_assert_same(lang($reason),
				sms_number_country_test_permission($found, array(sms_number_country_test_answer(1, 'refused'), $yes), $number), $name);
		}

		// What İYS holds against the contact stops it the same way.
		pg_assert_same(lang('Another contact whose number may be the same refused marketing messages by SMS.'),
			sms_number_country_test_permission(array(sms_number_country_test_row(1, '05321112233', 'GB', 'refused'), sms_number_country_test_row(2, '+905321112233')),
				array(sms_number_country_test_answer(2, 'granted')), '905321112233'));
	});
}

// The read of many numbers at once keeps the same rules: a no kept the local
// way stops its number beside another contact's yes, and the other numbers go.
function test_sms_number_country_batch_read_finds_the_local_refusal()
{
	sms_number_country_test_site('GB', function () {
		$found = array(
			sms_number_country_test_row(1, '07911 000 111'), sms_number_country_test_row(2, '+44 7911 000111'),
			sms_number_country_test_row(3, '0171 1234567', 'DE'), sms_number_country_test_row(4, '+90 532 111 22 33'),
			sms_number_country_test_row(5, '0532 111 22 33'), sms_number_country_test_row(6, '+44 7700 900123', '', 'refused'),
		);
		$answers = pg_sms_marketing_answers(array(
			sms_number_country_test_answer(1, 'refused', 1), sms_number_country_test_answer(2, 'granted', 2), sms_number_country_test_answer(3, 'granted', 3),
			sms_number_country_test_answer(4, 'granted', 4), sms_number_country_test_answer(5, 'refused', 5), sms_number_country_test_answer(6, 'granted', 6),
		));

		pg_assert_same(array(
			447911000111 => lang('The recipient refused marketing messages by SMS.'),
			491711234567 => '',
			905321112233 => lang('Another contact whose number may be the same refused marketing messages by SMS.'),
			447700900123 => '',
			33612345678  => lang('The recipient has not consented to marketing messages by SMS.'),
		), pg_sms_marketing_permissions_of($found, $answers, array('447911000111', '491711234567', '905321112233', '447700900123', '33612345678')));
	});

	pg_assert_contains('pg_sms_marketing_permissions_of($found, $answers, $chunk)', pg_test_function_source('pg_sms_marketing_permissions'));
}

// A yes counts for the number its contact has, never for the one the same
// digits are elsewhere.
function test_sms_number_country_yes_is_for_its_own_number()
{
	sms_number_country_test_site('GB', function () {
		$yes = array(sms_number_country_test_answer(1, 'granted'));
		$none = lang('The recipient has not consented to marketing messages by SMS.');
		$found = array(sms_number_country_test_row(1, '5551234567', 'US'));

		pg_assert_same('', sms_number_country_test_permission($found, $yes, '15551234567'));
		pg_assert_same($none, sms_number_country_test_permission($found, $yes, '905551234567'), 'a Turkish mobile with the same digits');

		// A yes beside somebody else's number that never answered.
		$found[] = sms_number_country_test_row(2, '+905551234567');
		pg_assert_same($none, sms_number_country_test_permission($found, $yes, '905551234567'));
	});
}

// A stop is written for the contacts the number is of; the others only when
// it is nobody's.
function test_sms_number_country_stop_contacts()
{
	sms_number_country_test_site('GB', function () {
		$found = array(sms_number_country_test_row(1, '0532 111 22 33'), sms_number_country_test_row(2, '+90 532 111 22 33'));

		pg_assert_same(array(2 => ''), pg_sms_marketing_contacts_pick($found, '905321112233'));
		pg_assert_same(array(1 => ''), pg_sms_marketing_contacts_pick($found, '905321112233', true));
		pg_assert_same(array(1 => ''), pg_sms_marketing_contacts_pick($found, '445321112233'));
	});
}

// Short and broken numbers are no form of anybody's number, however many a
// list has; a number has about ten forms.
function test_sms_number_country_broken_numbers_are_near_nothing()
{
	$found = array();

	foreach (array('', '0', '00', '000', '1', '12', '123', '1234', '12345', '000111', '11', '07911', '7911', '44', '+44', '+', 'x', '0532', '532111') as $i => $broken) {
		$found[] = sms_number_country_test_row($i + 1, $broken);
	}

	foreach (array('447911000111', '905321112233', '15551234567', '491711234567', '3546111234', '77012345678') as $number) {
		pg_assert_same(array(), pg_sms_marketing_contacts_pick($found, $number, true), $number);
		pg_assert_true(count(pg_sms_number_variants($number)) < 12, $number . ' has few forms');
	}
}

// A merge keeps a refusal of the same number, read by each contact's country.
function test_sms_number_country_merge_keeps_the_refusal()
{
	sms_number_country_test_site('GB', function () {
		$keep = array('mobile_phone' => '+44 7911 000111', 'iys_sms_status' => 'approved');

		foreach (array('GB', '', 'FR') as $country) {
			pg_assert_same(array('iys_sms_status' => 'refused'), pg_contact_merge_iys($keep,
				array(array('mobile_phone' => '07911 000 111', 'home_country' => $country, 'iys_sms_status' => 'refused')), '+44 7911 000111'), 'refused ' . $country);
		}

		pg_assert_same(array(), pg_contact_merge_iys(array('iys_sms_status' => '') + $keep,
			array(array('mobile_phone' => '07911 000 111', 'home_country' => 'FR', 'iys_sms_status' => 'approved')), '+44 7911 000111'), 'an approval of another number');
	});
}

// İYS is told Turkish numbers only, each read by its own country.
function test_sms_number_country_iys_push()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

	sms_number_country_test_site('GB', function () {
		$row = array('phone' => '05321112233', 'home_country' => null, 'business_country' => null, 'order_phone' => '0532 111 22 33', 'order_country' => 'TR');

		pg_assert_same(array('phone' => '+445321112233', 'order_phone' => '+905321112233'), pg_iys_push_row_read($row));
		pg_assert_same(array('+905321112233'), pg_iys_push_numbers(array('status' => 'refused') + pg_iys_push_row_read($row)));
	});

	$home = pg_iys_push_row_read(array('phone' => '0532 111 22 33', 'home_country' => '', 'business_country' => '', 'order_phone' => null, 'order_country' => null));
	pg_assert_same(array('phone' => '+905321112233', 'order_phone' => ''), $home);
}

// One text a number, however two contacts write it; an excluded contact's
// number is left out by any form; a number nobody can read is counted.
function test_sms_number_country_campaign()
{
	$included = array(
		array('id' => '1', 'mobile_phone' => '07911 000 111'),
		array('id' => '2', 'mobile_phone' => '+44 7911 000111', 'home_country' => 'DE'),
		array('id' => '3', 'mobile_phone' => '06 12 34 56 78', 'home_country' => '', 'business_country' => 'FR'),
		array('id' => '4', 'mobile_phone' => '12345'),
		array('id' => '4', 'mobile_phone' => '12345'),
		array('id' => '5', 'mobile_phone' => 'none'),
		array('id' => '6', 'mobile_phone' => '+90 532 111 22 33'),
		array('id' => '7', 'mobile_phone' => '  '),
	);
	$excluded = array(array('id' => '5', 'mobile_phone' => 'none'), array('id' => '9', 'mobile_phone' => '0532 111 22 33'));

	sms_number_country_test_site('GB', function () use ($included, $excluded) {
		pg_assert_same(array(447911000111 => 1, 33612345678 => 3), pg_sms_campaign_audience_pick($included, $excluded));
		pg_assert_same(array(4), pg_sms_campaign_unreadable_pick($included, $excluded));
		pg_assert_same(array(4, 5), pg_sms_campaign_unreadable_pick($included, array()));
	});
}

// The site's country: the organization's, a sample address's never.
function test_sms_number_country_of_the_site()
{
	pg_assert_same('GB', pg_sms_site_country_pick('GB', false, 'TRY', 'US'));
	pg_assert_same('TR', pg_sms_site_country_pick('US', true, 'TRY', 'US'), 'a Turkish shop that kept the sample address');
	pg_assert_same('DE', pg_sms_site_country_pick('', false, 'EUR', 'DE'));
	pg_assert_same('', pg_sms_site_country_pick('', false, 'EUR', ''));
}

// Digits kept with their country code are never read again without the plus.
function test_sms_number_country_kept_digits_get_their_plus()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains("pg_whatsapp_enqueue(pg_sms_dial(\$number), ", $source('includes/workspace/flow_whatsapp_box.php'));
	pg_assert_contains("pg_whatsapp_enqueue(pg_sms_dial((string) \$conversation['customer_phone']), ", $source('includes/workspace/mail_phone.php'));
	pg_assert_contains("\$row['phone'] = pg_sms_dial((string) \$row['phone']);", $source('includes/fn/feedback_sends.php'));
}
