<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of an address and a full name in the order of their country
 * (pinegrap/includes/fn/address_order.php), of the shipped data and of the
 * tool that builds it (tools/build_address_order.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/build_address_order.php');

function address_order_test_address($country, $changes = array())
{
	return $changes + array(
		'first_name' => 'Ada', 'last_name' => 'Lee', 'company' => 'Acme', 'address_1' => '1 Mill Street', 'address_2' => 'Floor 2',
		'city' => 'Town', 'state' => 'ST', 'zip_code' => '12345', 'country' => $country, 'country_label' => 'Country',
	);
}

// Every way an address is written today, for a country that keeps it.
function address_order_test_own()
{
	return array(
		'document'  => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', '12345 Town ST', 'Country'),
		'plain'     => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', '12345 Town ST', 'Country'),
		'receipt'   => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town, ST 12345', 'Country'),
		'slip'      => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town, ST 12345', 'Country'),
		'panel'     => array('Ada Lee · Acme', '1 Mill Street', 'Floor 2', 'Town, ST 12345, Country'),
		'parts'     => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town', 'ST', '12345', 'Country'),
		'print'     => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town / ST', '12345', 'Country'),
		'recipient' => array('Ada Lee', 'Acme, 1 Mill Street, Floor 2, Town, ST, 12345, Country'),
		'line'      => array('Ada Lee, Acme, 1 Mill Street, Floor 2, Town, ST, 12345 Country'),
		'contact'   => array('1 Mill Street Floor 2 Town, ST 12345 Country'),
	);
}

function test_address_order_other_countries_keep_todays_text()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
	$listed = pg_address_order_data()['addresses'];
	$kept = array_diff(array_keys(pg_sales_map_iso_countries()), array_keys($listed));
	pg_assert_true(count($kept) > 100, 'the countries of the software\'s own order');

	foreach ($kept as $code) {
		foreach (address_order_test_own() as $writing => $lines) {
			$got = pg_address_lines(address_order_test_address($code), $writing);

			if ($got !== $lines) {
				pg_assert_same($lines, $got, $code . ' ' . $writing);
			}
		}
	}

	foreach (array('TR', 'DE', 'IT', 'ES', 'PL', 'PT', 'DK', 'NO', 'GR', 'CZ', 'FR', 'NL', 'AT', 'BE', 'CH', 'SE', 'FI') as $code) {
		pg_assert_true(in_array($code, $kept, true), $code);
	}

	pg_assert_same(address_order_test_own()['panel'], pg_address_lines(address_order_test_address(''), 'panel'), 'no country');
	pg_assert_same(address_order_test_own()['panel'], pg_address_lines(address_order_test_address('Atlantis'), 'panel'), 'an unknown one');
}

function test_address_order_of_a_country()
{
	$cases = array(
		'AU' => array('Acme', 'Ada Lee', '1 Mill Street', 'Floor 2', 'Town ST 12345', 'Country'),
		'US' => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town, ST 12345', 'Country'),
		'GB' => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', 'Town, ST', '12345', 'Country'),
		'BR' => array('Acme', 'Ada Lee', '1 Mill Street', 'Floor 2', 'Town-ST', '12345', 'Country'),
		'HU' => array('Lee Ada', 'Acme', 'Town, ST', '1 Mill Street', 'Floor 2', '12345', 'Country'),
		'JP' => array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2, Town, ST', '12345', 'Country'),
	);

	foreach ($cases as $code => $lines) {
		foreach (array_keys(address_order_test_own()) as $writing) {
			pg_assert_same($lines, pg_address_lines(address_order_test_address($code), $writing), $code . ' ' . $writing);
		}
	}

	pg_assert_same($cases['AU'], pg_address_lines(address_order_test_address('Australia')), 'an older order keeps the name');
}

function test_address_order_in_the_countrys_letters()
{
	$tokyo = array('first_name' => '太郎', 'last_name' => '山田', 'company' => '山田商店', 'address_1' => '丸の内1-1', 'city' => '千代田区', 'state' => '東京都', 'zip_code' => '100-0001', 'country' => 'JP', 'country_label' => 'Japan');
	pg_assert_same(array('〒100-0001', '東京都', '千代田区', '丸の内1-1', '山田商店', '山田 太郎', 'Japan'), pg_address_lines($tokyo));
	$beijing = array('first_name' => '小明', 'last_name' => '王', 'address_1' => '建国路1号', 'district' => '朝阳区', 'city' => '北京市', 'zip_code' => '100000', 'country' => 'CN');
	pg_assert_same(array('100000', '北京市朝阳区', '建国路1号', '王 小明', 'CN'), pg_address_lines($beijing), 'the district after the town, nothing between');
	pg_assert_same(array('GD 深圳市', '南山路', 'CN'), pg_address_lines(array('address_1' => '南山路', 'city' => '深圳市', 'state' => 'GD', 'country' => 'CN')), 'a code keeps a space');
	$seoul = array('first_name' => '민준', 'last_name' => '김', 'address_1' => '테헤란로 1', 'city' => '강남구', 'state' => '서울특별시', 'zip_code' => '06232', 'country' => 'KR');
	pg_assert_same(array('서울특별시 강남구', '테헤란로 1', '김 민준', '06232', 'KR'), pg_address_lines($seoul));
	pg_assert_same(array('Ada Lee', 'Acme', '1 Mill Street', 'Floor 2', '12345 Town ST', 'Country'), pg_address_lines(address_order_test_address('HK')), 'Hong Kong in Latin letters');
}

function test_address_order_missing_fields_leave_nothing()
{
	$fields = array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country_label');
	$bad = array();

	// Each country of an order of its own, and one that has none, with every
	// single field and every pair of fields missing.
	foreach (array_merge(array_keys(pg_address_order_data()['addresses']), array('DE')) as $code) {
		foreach ($fields as $i => $one) {
			foreach (array_slice($fields, $i) as $two) {
				foreach (array('receipt', 'panel') as $writing) {
					foreach (pg_address_lines(address_order_test_address($code, array($one => '', $two => ' ')), $writing) as $line) {
						if (preg_match('/^[\s,·\-\/〒]|[\s,·\-\/]$|,\s*,|  |·\s*·/u', $line)) {
							$bad[] = $code . ': ' . $line;
						}
					}
				}
			}
		}
	}

	pg_assert_same(array(), $bad);
	pg_assert_same(array(), pg_address_lines(array()));
	pg_assert_same(array('東京都', 'JP'), pg_address_lines(array('state' => '東京都', 'country' => 'JP')), 'no postcode, no sign');
}

function test_address_order_old_address_in_one_text()
{
	pg_assert_same(array('5 High St, Leeds LS1 1AA', 'GB'), pg_address_lines(array('address_1' => '5 High St, Leeds LS1 1AA', 'country' => 'GB')));
}

function test_address_order_html()
{
	pg_assert_same('Ada Lee<br />A &amp; B<br />Austin, TX 78701<br />US', pg_address_html(array('first_name' => 'Ada', 'last_name' => 'Lee', 'address_1' => 'A & B', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US')));
	pg_assert_contains('<bdi>برج 3B</bdi>', pg_address_html(array('address_1' => 'برج 3B', 'country' => 'AE')));
}

function test_address_order_address_block_sets_the_name_apart()
{
	$html = pg_order_view_address_block(address_order_test_address('AU', array('salutation' => 'Ms')));
	pg_assert_contains('>Acme<br><span class="pg-address-name">Ms Ada Lee</span><br>1 Mill Street', $html, 'the company first in Australia');
	pg_assert_contains('<span class="pg-address-name">Ms Ada Lee</span> · Acme<br>', pg_order_view_address_block(address_order_test_address('TR', array('salutation' => 'Ms'))));
}

function test_address_order_person_name()
{
	$cases = array(
		array('山田 太郎', '太郎', '山田', 'JP'), array('山田 太郎', '太郎', '山田', 'US'), array('Taro Yamada', 'Taro', 'Yamada', 'JP'),
		array('김 민준', '민준', '김', ''), array('Nagy János', 'János', 'Nagy', 'HU'), array('Nagy János', 'János', 'Nagy', 'Hungary'),
		array('János Nagy', 'János', 'Nagy', 'AT'), array('Nguyễn Văn An', 'Văn An', 'Nguyễn', 'VN'), array('สมชาย ใจดี', 'สมชาย', 'ใจดี', 'TH'),
		array('Ada Lee', 'Ada', 'Lee', 'TR'), array('Ada', ' Ada ', '', 'HU'), array('Nagy', '', 'Nagy', 'HU'), array('', null, null, 'HU'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[0], pg_person_name($case[1], $case[2], $case[3]), $case[0] . ' ' . $case[3]);
	}

	pg_assert_same('Dr Nagy János Jr', pg_person_name('János', 'Nagy', 'HU', 'Dr', 'Jr'));
}

// The screens, mails and prints of an order write no order of their own.
function test_address_order_writers_ask_the_one_function()
{
	$files = array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php', 'get_order_preview.php', 'get_view_order_screen_content.php',
		'get_shipping_method.php', 'order_invoice_print.php', 'print_order.php', 'print_packing_slip.php', 'includes/fn/organization_address.php',
		'includes/fn/order_summary_sheet.php', 'includes/fn/widgets_shipping_method.php', 'includes/fn/widgets_lists_order.php',
		'includes/fn/widgets_account.php', 'includes/fn/widgets_order_preview.php', 'includes/fn/legal_documents.php', 'includes/fn/returns.php',
		'includes/fn/shipping.php', 'includes/fn/contact_list.php', 'includes/templates/my_account_system.php');

	foreach ($files as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true((bool) preg_match('/\bpg_(address_(lines|html|rows)|organization_address_html)\(/', $source), $file);
		pg_assert_false((bool) preg_match("/first_name[^;\\n]{0,20} \\. ' ' \\. [^;\\n]{0,30}last_name[^;\\n]*(address|billing_information|customer)/", $source), $file);
	}
}

// -- the tool -----------------------------------------------------------------

function test_address_order_tool_reads_the_source()
{
	$java = 'map.put("JE", "{\"name\":\"CHANNEL" + " ISLANDS\",\"fmt\":\"%N%n%O%n%A%n%C%nJERSEY%n%Z\"}");' . "\n"
		. '    map.put("DE",' . "\n" . '        "{\"fmt\":\"%N%n%O%n%A%n%Z %C\"}");' . "\n"
		. 'map.put("ZZ", "{\"fmt\":\"%N%n%O%n%A%n%C\"}"); map.put("QA", "{\"name\":\"QATAR\"}");'
		. 'map.put("HK", "{\"lang\":\"zh-Hant\",\"lfmt\":\"%N%n%O%n%A%n%C%n%S\",\"fmt\":\"%S%n%C%n%A%n%O%n%N\"}");';
	$regions = pg_address_order_regions($java);
	pg_assert_same('CHANNEL ISLANDS', $regions['JE']['name']);
	pg_assert_same(array(
		'HK' => array('Han', '%Z%n%S%n%C%D%n%A%n%O%n%N', ''),
		'JE' => '%N%n%O%n%A%n%D %C, %S%n%Z',
	), pg_address_order_countries($regions, function () { return 'Hant'; }));
}

function test_address_order_tool_formats()
{
	pg_assert_same('%O%n%N%n%A%n%Z %C', pg_address_order_format('%O%n%N%n%A%nCH-%Z %C %X'));
	pg_assert_same('%A%n%C %Z', pg_address_order_format('%A%n%C PR %Z'));
	pg_assert_same('〒%Z%n%S', pg_address_order_format('〒%Z%n%S'), 'a sign stays');
	pg_assert_true(pg_address_order_is_own('%N%n%O%n%A%n%Z %C %S'));
	pg_assert_true(pg_address_order_is_own('%O%n%N%n%A%n%Z %C'), 'the company above the person is no difference of order');
	pg_assert_false(pg_address_order_is_own('%O%n%N%n%A%n%C %S %Z'), 'the postcode after the town is one');
	pg_assert_same('%N%n%O%n%A, %D %C, %S%n%Z', pg_address_order_whole('%N%n%O%n%A, %S%n%Z'), 'the town between the street and the state');
}

function test_address_order_the_town_is_what_the_source_labels_so()
{
	$county = array('label_overrides' => array(array('field' => 'S', 'label' => 'Oraș', 'lang' => 'ro'), array('field' => 'S', 'label' => 'City/town', 'lang' => 'en')));
	pg_assert_same('%Z %C %S', pg_address_order_town($county, '%Z %S %C'));
	pg_assert_same('%Z %S %C', pg_address_order_town(array('label_overrides' => array(array('field' => 'S', 'label' => 'Region'))), '%Z %S %C'));

	$address = array('address_1' => 'Strada Memorandumului 1', 'city' => 'Cluj-Napoca', 'state' => 'CJ', 'zip_code' => '400114');
	pg_assert_same(array('Strada Memorandumului 1', '400114 Cluj-Napoca CJ', 'RO'), pg_address_lines(array('country' => 'RO') + $address));
	$latvia = array('address_1' => 'Kr. Barona street 7', 'city' => 'Riga', 'zip_code' => 'LV-1073', 'country' => 'LV');
	pg_assert_same(array('Kr. Barona street 7', 'Riga, LV-1073', 'LV'), pg_address_lines($latvia));
	pg_assert_same(array('Kr. Barona street 7', 'Ainaži, Salacgrīvas nov., LV-4035', 'LV'), pg_address_lines(array('city' => 'Ainaži', 'state' => 'Salacgrīvas nov.', 'zip_code' => 'LV-4035') + $latvia));
}

function test_address_order_tool_names()
{
	$names = pg_address_order_names(
		array('ja' => array('ja', 'hu'), 'hu' => array('hu'), 'en' => array('ja'), 'de' => array('hu')),
		array('ja' => 'ja-Jpan-JP', 'hu' => 'hu-Latn-HU', 'en' => 'en-Latn-US', 'de' => 'de-Latn-DE', 'und-Jpan' => 'ja-Jpan-JP',
			'und-JP' => 'ja-Jpan-JP', 'und-HU' => 'hu-Latn-HU', 'und-DE' => 'de-Latn-DE')
	);
	pg_assert_same(array('scripts' => 'Han|Hiragana|Katakana', 'countries' => array('HU' => 'Latin')), $names);
}

function test_address_order_data_file()
{
	$data = pg_address_order_data();
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/geo/address_order.php');
	pg_assert_same($file, pg_address_order_file($data['addresses'], array('scripts' => $data['family_first_scripts'], 'countries' => $data['family_first_countries'])), 'as the tool writes it');

	foreach (array('CC-BY 4.0', 'Unicode License', substr(PG_ADDRESS_ORDER_COMMIT, 0, 12), PG_ADDRESS_ORDER_CLDR, PG_ADDRESS_ORDER_READ) as $word) {
		pg_assert_contains($word, $file);
	}

	foreach ($data['addresses'] as $code => $formats) {
		foreach ((array) $formats as $i => $format) {
			if (is_array($formats) && (($i === 0) || ($format === ''))) {
				continue;
			}

			foreach (str_split('NOADCSZ') as $field) {
				pg_assert_same(1, substr_count($format, '%' . $field), $code . ' %' . $field);
			}
		}
	}
}

/**
 * pg_person_name() writes a Hungarian or a Japanese buyer family name first
 * only when it is told the country: a query that leaves the column out makes
 * the same order read "Anna Kovács" in one place and "Kovács Anna" in another.
 */
function test_address_order_the_queries_read_the_country_the_name_is_written_by()
{
	$reads = array(
		'includes/fn/returns.php'                => array('SELECT id, order_number, user_id, billing_first_name', 'order_returns.*,'),
		'add_return.php'                         => array('SELECT id, order_number, status, type, payment_method, order_date,'),
		'view_return.php'                        => array('SELECT id, order_number, status, (total + gift_card_discount) AS order_money'),
		'includes/fn/customer_values.php'        => array("'SELECT id, order_number, billing_first_name"),
		'includes/fn/delivery_problems.php'      => array('shipment_problems.*,'),
		'includes/api/resources/event_tickets.php' => array('SELECT event_tickets.id, event_tickets.order_id'),
		'includes/workspace/refs.php'            => array('SELECT id, order_number, status, total, billing_first_name'),
		'includes/dashboard/widgets/widget_9.php' => array('AS gift_card_owed,'),
	);

	foreach ($reads as $file => $starts) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($starts as $start) {
			$at = strpos($source, $start);
			pg_assert_true($at !== false, $file . ' holds the query');
			// The columns stand before FROM; the refund list's marker is after the names.
			$from = max(0, $at - (($start === 'AS gift_card_owed,') ? 700 : 0));
			$query = substr($source, $from, strpos($source, 'FROM', $at) - $from);
			pg_assert_contains('billing_last_name', $query, $file . ' reads the name');
			pg_assert_contains('billing_country', $query, $file . ' reads the country beside the name');
		}
	}

	foreach (array('includes/dashboard/widgets/widget_7.php') as $file) {
		pg_assert_contains("\$row['billing_country'] ?? '')", file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' passes the country on');
	}
}
