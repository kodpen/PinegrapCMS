<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the organization's address in the footers of campaigns and mails
 * (pg_mail_organization_line() and pg_mail_organization_html() in
 * includes/fn/mail.php, pg_mail_footer_address() in email_designs.php): the
 * order of the organization's country, and the same bytes as before where that
 * is the footers' own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function mail_footer_address_order_test_organization($country, $changes = array())
{
	return $changes + array('name' => 'A & B', 'address_1' => '1 Mill Street', 'address_2' => 'Floor 2', 'city' => 'Town', 'state' => 'ST', 'zip_code' => '12345', 'country' => $country);
}

function test_mail_footer_address_order_of_a_country()
{
	$tokyo = mail_footer_address_order_test_organization('Japan', array('name' => '山田商店', 'address_1' => '丸の内1-1', 'address_2' => '', 'city' => '千代田区', 'state' => '東京都', 'zip_code' => '100-0001'));
	pg_assert_same('山田商店 〒100-0001 東京都 千代田区 丸の内1-1 Japan', pg_mail_organization_line($tokyo), 'the sender\'s name stays first');
	pg_assert_same('山田商店, 〒100-0001, 東京都, 千代田区, 丸の内1-1, Japan', pg_mail_footer_address($tokyo));
	pg_assert_contains("山田商店\n〒100-0001\n東京都\n千代田区\n丸の内1-1\nJapan<br>", pg_mail_commercial_content_html($tokyo, ''));

	$leeds = mail_footer_address_order_test_organization('United Kingdom', array('address_2' => '', 'state' => ''));
	pg_assert_same('A & B, 1 Mill Street, Town, 12345, United Kingdom', pg_mail_footer_address($leeds));
	pg_assert_same("A &amp; B\n\t1 Mill Street\n\tTown\n\t12345\n\tUnited Kingdom", pg_mail_organization_html($leeds, "\n\t"));
	pg_assert_same('Acme', pg_mail_organization_line(array('name' => 'Acme', 'country' => '')), 'no address');
}

function test_mail_footer_address_order_other_countries_keep_todays_bytes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
	$kept = array_diff(array_keys(pg_sales_map_iso_countries()), array_keys(pg_address_order_data()['addresses']));
	$bad = array();
	pg_assert_true(count($kept) > 100, 'the countries of the software\'s own order');

	foreach (array_merge($kept, array('US', 'USA', 'United States', 'Germany', 'Turkey', 'TÜRKİYE', 'Türkiye', 'Atlantis', '')) as $country) {
		$organization = mail_footer_address_order_test_organization($country);

		if ((pg_mail_organization_line($organization) !== rtrim('A & B 1 Mill Street Floor 2 Town ST 12345 ' . $country))
			|| (pg_mail_footer_address($organization) !== rtrim('A & B, 1 Mill Street, Floor 2, Town ST 12345 ' . $country))
			|| (pg_mail_commercial_content_html($organization, '') !== "A &amp; B\n1 Mill Street\nFloor 2\nTown ST 12345 " . $country . '<br>')) {
			$bad[] = $country;
		}
	}

	pg_assert_same(array(), $bad);
	pg_assert_same("A &amp; B\n1 Mill Street\n\nTown  12345 Germany<br>", pg_mail_commercial_content_html(mail_footer_address_order_test_organization('Germany', array('address_2' => '', 'state' => '')), ''), 'an empty part keeps its place');
}
