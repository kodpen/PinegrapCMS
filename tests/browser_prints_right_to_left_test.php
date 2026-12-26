<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the papers the browser prints on a paper written from right to
 * left: the direction each one states, and the Latin address, name, code or
 * amount that keeps its own order in an Arabic or Hebrew line. A paper
 * written from left to right is compared to the letter.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What a callback writes while the page speaks a language.
function _test_browser_print_in($language, $write)
{
	return pg_tr_hold_language($language, $write);
}

function _test_browser_print_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_browser_print_value_keeps_its_order()
{
	foreach (array('ar', 'he', 'fa', 'ar-AE') as $language) {
		foreach (array('1234 Any Street', '+1 212 555 0100', '-$10.00', 'D-10/A', 'Acme Ltd.') as $value) {
			pg_assert_same('<bdi>' . $value . '</bdi>', _test_browser_print_in($language, function () use ($value) {
				return pg_rtl_isolate($value);
			}), $language . ': ' . $value);
		}

		pg_assert_same('', _test_browser_print_in($language, function () {
			return pg_rtl_isolate('');
		}), 'nothing stays nothing');
	}

	foreach (array('en', 'tr') as $language) {
		_test_browser_print_in($language, function () use ($language) {
			pg_assert_same('1234 Any Street', pg_rtl_isolate('1234 Any Street'), $language);
			pg_assert_same('<bdi>شارع النهضة 3B</bdi>', pg_rtl_isolate('شارع النهضة 3B'), $language);
		});
	}
}

function test_browser_print_house_number_after_an_arabic_street()
{
	pg_assert_same('<bdi>Villa 12, شارع الوصل <bdi>7A</bdi></bdi>', pg_rtl_isolate('Villa 12, شارع الوصل 7A'));
	pg_assert_same('<bdi>&quot;Any&quot; רחוב הרצל <bdi>5a</bdi></bdi>', pg_rtl_isolate('&quot;Any&quot; רחוב הרצל 5a'));
	pg_assert_same('<bdi>شارع 3B, Dubai</bdi>', pg_rtl_isolate('شارع 3B, Dubai'), 'begins in Arabic');
	pg_assert_same('<bdi>Omar حسن 12</bdi>', pg_rtl_isolate('Omar حسن 12'), 'a number alone goes with its words');
	pg_assert_same('<bdi><a href="/7a">Any شارع 7A</a></bdi>', pg_rtl_isolate('<a href="/7a">Any شارع 7A</a>'), 'markup is not written into');
}

function test_browser_print_whole_address()
{
	$address = array('address_1' => '1234 Any Street', 'city' => 'Springfield', 'state' => 'IL', 'zip_code' => '62701', 'country' => 'US', 'country_label' => '');

	pg_assert_same('1234 Any Street<br />Springfield, IL 62701', pg_address_html($address, 'slip'));
	pg_assert_contains('<bdi>1234 Any Street</bdi>', _test_browser_print_in('ar', function () use ($address) {
		return pg_address_html($address, 'slip');
	}));
}

function test_browser_print_rule_for_texts()
{
	$rule = 'p{unicode-bidi:plaintext;text-align:-webkit-match-parent;text-align:match-parent}';

	pg_assert_same('', pg_rtl_paper_css('p'), 'left to right');
	pg_assert_same('', pg_rtl_paper_css('p', 'Any text'));
	pg_assert_same($rule, pg_rtl_paper_css('p', 'نص'), 'a cell with an Arabic answer');
	pg_assert_same($rule, _test_browser_print_in('he', function () {
		return pg_rtl_paper_css('p');
	}));
	pg_assert_same('', pg_rtl_block_attr('<p>Any text</p>'));
	pg_assert_same(' dir="auto"', pg_rtl_block_attr('<p>نص</p>'));
}

// The papers built by functions, drawn in a process of their own: they need
// the site's address, which is a constant.
function _test_browser_print_papers()
{
	static $papers = null;

	if ($papers !== null) {
		return $papers;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpaper');
	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('PATH', '/');\n"
		. "define('OUTPUT_PATH', '/');\n"
		. "define('SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME', 'example.test');\n"
		. "define('HOSTNAME_SETTING', 'example.test');\n"
		. "define('DATE_FORMAT', 'month_day');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. "foreach (array('volunteer_hours', 'volunteer_hours_view', 'volunteer_certificate', 'course_certificate', 'event_tickets_page') as \$module) { require_once PG_FUNCTIONS_DIR . '/includes/fn/' . \$module . '.php'; }\n"
		. <<<'PAPERS'
$write = array(
	'poster' => function () {
		return pg_volunteer_poster_page(array('id' => 1, 'name' => 'Food bank (north)'), '1234 Any Street');
	},
	'volunteer' => function () {
		return pg_volunteer_certificate_html(array('name' => 'Jane Doe Jr.', 'programme' => 'Food bank (north)', 'from' => '2026-01-01', 'to' => '2026-11-30', 'minutes' => 60, 'code' => '16-ABC'), 'Any Charity Inc.', '');
	},
	'course' => function () {
		return pg_course_certificate_html(array('name' => 'Jane Doe Jr.', 'course' => 'Baking', 'completed_at' => 1790000000, 'code' => '16-ABC'), 'Any Charity Inc.', '');
	},
	'ticket' => function () {
		return pg_event_ticket_card_html(array('state' => 'void', 'number' => 1, 'count' => 1, 'title' => 'Any Charity Inc.', 'when' => '24/12/2026', 'place' => '1234 Any Street', 'name' => 'Jane Doe Jr.', 'code' => '16-ABC', 'show_code' => false, 'used_on' => '', 'ics_url' => ''));
	},
);
$drawn = array();
foreach (array('ar', 'en') as $language) {
	foreach ($write as $name => $paper) {
		$drawn[$language][$name] = pg_tr_hold_language($language, $paper);
	}
}
echo json_encode($drawn);
PAPERS
	);

	$out = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$papers = json_decode(implode("\n", $out), true);
	pg_assert_true(($code === 0) && is_array($papers), 'drawn: ' . implode("\n", array_slice($out, 0, 8)));

	return is_array($papers) ? $papers : array();
}

function test_browser_print_volunteer_poster()
{
	$papers = _test_browser_print_papers();
	$arabic = (string) ($papers['ar']['poster'] ?? '');
	$english = (string) ($papers['en']['poster'] ?? '');

	pg_assert_contains('<html lang="ar" dir="rtl">', $arabic);
	pg_assert_contains('<h1 class="mb-2"><bdi>1234 Any Street</bdi></h1>', $arabic);
	pg_assert_contains('<bdi>Food bank (north)</bdi>', $arabic);
	pg_assert_contains('<html lang="en">', $english);
	pg_assert_contains('<h1 class="mb-2">1234 Any Street</h1>', $english);
	pg_assert_contains('<style>@media print { .pg-poster-tools { display: none; } }</style>', $english);
}

function test_browser_print_certificates_and_tickets()
{
	$papers = _test_browser_print_papers();

	foreach (array('volunteer', 'course', 'ticket') as $name) {
		$english = (string) ($papers['en'][$name] ?? '');

		pg_assert_contains('<bdi>Any Charity Inc.</bdi>', (string) ($papers['ar'][$name] ?? ''), $name);
		pg_assert_contains('Any Charity Inc.', $english, $name . ' in English');
		pg_assert_same(false, strpos($english, '<bdi'), $name . ' in English');
	}

	pg_assert_contains('<bdi>1234 Any Street</bdi>', (string) ($papers['ar']['ticket'] ?? ''));
}

function test_browser_print_scripts_state_their_direction()
{
	$pages = array(
		'order_invoice_print.php'                  => "pg_tr_dir_attr(lang(array('info' => true)))",
		'includes/fn/signature.php'                => "<html lang=\"' . h(\$language) . '\"' . pg_tr_dir_attr(\$language) . '>",
		'queue_poster.php'                         => "pg_tr_dir_attr(\$poster_language)",
		'volunteer_certificate.php'                => "pg_tr_dir_attr(lang(array('info' => '')))",
		'certificate.php'                          => "pg_tr_dir_attr(lang(array('info' => '')))",
		'includes/fn/widgets_accessibility.php'    => "pg_tr_dir_attr(lang(array('info' => '')))",
		'workspace_channel_export.php'             => "pg_tr_dir_attr(lang(array('info' => '')))",
		'workspace_notes_export.php'               => "pg_tr_dir_attr(lang(array('info' => '')))",
		'cart_quote.php'                           => 'pg_guest_page_html_attrs()',
		'erp_quote.php'                            => 'pg_guest_page_html_attrs()',
	);

	foreach ($pages as $file => $direction) {
		pg_assert_contains($direction, _test_browser_print_source($file), $file);
	}
}

function test_browser_print_scripts_set_their_values_apart()
{
	$values = array(
		'order_invoice_print.php'   => array("h((string)\$it['product_name'])", 'h($fmt($unit))', 'h($fmt($line))', "h('#' . (string)\$order['order_number'])", "h((string)\$order['reference_code'])", "h((string)\$order['transaction_id'])", "h((string)\$order['special_offer_code'])", 'h($contents)'),
		'includes/fn/signature.php' => array('nl2br(h($value))', "h(\$record['consent_text'])", "h(\$record['user_agent'])"),
		'queue_poster.php'          => array("h(\$poster_place['name'])", "h(\$poster_place['address'])", "h(\$service['name'])", 'h($poster_site)', 'h($poster_url)'),
		'print_packing_slip.php'    => array("h(\$ship_to['phone_number'])", "h(\$order_item['name'])", "h(\$order_item['short_description'])"),
		'print_pick_list.php'       => array("h(\$line['name'])", "h(\$line['code'])", 'h($recipient)'),
		'print_order.php'           => array("h(\$order_item['short_description'])", 'h($product_name)', 'h($billing_company)', 'h($billing_phone_number)'),
		'cart_quote.php'            => array("h(\$line['name'])"),
		'erp_quote.php'             => array("h((string) \$line['description'])", "h((string) \$quote['account_title'])"),
	);

	foreach ($values as $file => $list) {
		foreach ($list as $value) {
			pg_assert_contains('pg_rtl_isolate(' . $value, _test_browser_print_source($file), $file);
		}
	}

	pg_assert_contains("array_map('pg_rtl_isolate', array_map('h', \$shipping['parcels']))", _test_browser_print_source('order_invoice_print.php'), 'tracking numbers one by one');
	pg_assert_contains('<span dir="auto" style="font-size:${num(el.fontSize', _test_browser_print_source('assets/js/backend.src.js'), 'a text of the barcode label');
}
