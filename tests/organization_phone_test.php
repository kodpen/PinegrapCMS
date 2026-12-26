<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The organization's phone number (includes/fn/organization_address.php):
 * how it is stored, when it is a link that dials, what the quote page, the
 * invoice, the payment reminder and the structured data print, and that none
 * of them changes by a byte while there is none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settings_cards.php');

function organization_phone_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_organization_phone_is_kept_as_typed()
{
	pg_assert_same('+90 (212) 555 12 34', pg_organization_phone_clean("  +90 (212)\t555  12 34\n"));
	pg_assert_same('1-800-FLOWERS', pg_organization_phone_clean('1-800-FLOWERS'), 'no form is forced');
	pg_assert_same('0212 555 12 34 / 0212 555 12 35', pg_organization_phone_clean('0212 555 12 34 / 0212 555 12 35'));
	pg_assert_same('', pg_organization_phone_clean(" \t\xC2\xA0 "), 'blanks alone are nothing');
	pg_assert_same('', pg_organization_phone_clean(null));
	pg_assert_same('', pg_organization_phone_clean(array('1')));
	pg_assert_same(100, mb_strlen(pg_organization_phone_clean(str_repeat('ş', 300)), 'UTF-8'), 'cut between letters');
	pg_assert_same('<b>1</b>', pg_organization_phone_clean('<b>1</b>'), 'escaped where it is printed');
}

function test_organization_phone_link()
{
	foreach (array(
		'0212 555 12 34' => 'tel:02125551234',
		'+90 (212) 555 12 34' => 'tel:+902125551234',
		'444 1 234' => 'tel:4441234',
		'(02) 5550 1234 ext. 5' => 'tel:0255501234',
		'(02) 5550 1234 x5' => 'tel:0255501234',
		'(02) 5550 1234x5' => 'tel:0255501234',
		'0212 555 12 34 dahili 5' => 'tel:02125551234',
		'0212 555 12 34, 5' => 'tel:02125551234',
		'0212 555 12 34 / 0212 555 12 35' => 'tel:02125551234',
		'0212 555 12 34; 0212 555 12 35' => 'tel:02125551234',
		'0212 555 12 34 (3 lines)' => 'tel:02125551234',
		'0212 555 12 34 (09:00-18:00)' => 'tel:02125551234',
		'0212 555 12 34 (Moda)' => 'tel:02125551234',
		'00 90 212 555 12 34' => 'tel:+902125551234',
		'0090 (212) 555-1234' => 'tel:+902125551234',
		'001 212 555 0142' => 'tel:+12125550142',
		'0011 61 2 5550 1234' => 'tel:001161255501234',
		'+49 (0)171 1234567' => 'tel:+491711234567',
		'+39 06 555 1234' => 'tel:+39065551234',
		'(303) 555-0142' => 'tel:3035550142',
		'8 (495) 555-12-34' => 'tel:84955551234',
		'0212 - 555 12 34' => 'tel:02125551234',
		'0212.555.12.34' => 'tel:02125551234',
		'112' => 'tel:112',
		'13 12 34' => 'tel:131234',
	) as $typed => $link) {
		pg_assert_same($link, pg_organization_phone_call($typed), $typed);
	}
}

// No link is better than one that calls somebody else.
function test_organization_phone_no_link_where_the_number_is_not_certain()
{
	foreach (array(
		'', '   ', '12', 'ask at the desk', '1-800-FLOWERS', '1 800 FLOWERS', '1-800-555-FLOW', '1-800-FLOWERS ext 12', '0212 555 12 34abc',
		'0212 555 12 34 - 0212 555 12 35', '0212 555 12 34 0212 555 12 35', '444 1 234 444 1 235', '555 1234 - 555 1235',
		'+90 212 555 12 34 +90 212 555 12 35', '+90 0212 555 12 34', '+2 010 1234 5678', '+0 212 555 12 34', '0212 555 12 34 # 5', '*123#', str_repeat('9', 100),
		'<b>0212 555 12 34</b>', '"><script>alert(1)</script>',
	) as $typed) {
		pg_assert_same('', pg_organization_phone_call($typed), $typed);
	}
}

function test_organization_phone_html()
{
	pg_assert_same('', pg_organization_phone_html(''));
	pg_assert_same('<a href="tel:+902125551234"><bdi dir="ltr">+90 212 555 12 34</bdi></a>', pg_organization_phone_html('+90 212 555 12 34'));
	pg_assert_same('<bdi dir="ltr">+90 212 555 12 34</bdi>', pg_organization_phone_html('+90 212 555 12 34', false));
	pg_assert_same('<bdi dir="ltr">1-800-FLOWERS</bdi>', pg_organization_phone_html('1-800-FLOWERS'));
	pg_assert_same('<bdi dir="ltr">&lt;b&gt;0212 555 12 34&lt;/b&gt;</bdi>', pg_organization_phone_html('<b>0212 555 12 34</b>'));
}

function test_organization_phone_does_not_break_on_paper()
{
	pg_assert_same("+90\xC2\xA0(212)\xC2\xA0555\xC2\xA012\xC2\xA034", pg_organization_phone_unbroken('+90 (212) 555 12 34'));
	pg_assert_same('', pg_organization_phone_unbroken(''));
	$long = '+90 (212) 555 12 34 / +90 (212) 555 12 35 ext. 5';
	pg_assert_same($long, pg_organization_phone_unbroken($long), 'a longer text wraps rather than runs off the sheet');
}

// What the invoice template printed before it knew the phone.
function organization_phone_test_template_before()
{
	return str_replace('{{#seller.phone}} &nbsp;<span dir="ltr">{{seller.phone}}</span>{{/seller.phone}}', '', erp_invoice_default_template(), $count) . (($count === 1) ? '' : 'the phone stands once');
}

function organization_phone_test_seller($phone)
{
	return array('seller' => array('title' => 'Acme', 'address_lines' => array(array('text' => '12 Mill Lane')), 'vkn' => '1', 'email' => 'shop@example.com', 'phone' => $phone),
		'invoice' => array('title' => 'INVOICE', 'full_number' => 'A-1'), 'language' => 'en');
}

function test_organization_phone_on_the_invoice()
{
	$data = organization_phone_test_seller('');
	pg_assert_same(erp_template_render(organization_phone_test_template_before(), $data), erp_template_render(erp_invoice_default_template(), $data), 'no phone: byte for byte as before');

	unset($data['seller']['phone']);
	pg_assert_same(erp_template_render(organization_phone_test_template_before(), $data), erp_template_render(erp_invoice_default_template(), $data), 'a caller without the field');

	$html = erp_template_render(erp_invoice_default_template(), organization_phone_test_seller('0212 <555> & 1'));
	pg_assert_contains('shop@example.com &nbsp;<span dir="ltr">0212 &lt;555&gt; &amp; 1</span>', $html, 'on the line of the e-mail address, which adds no line');

	// Only the invoice's template, which the quote prints from too.
	foreach (array('waybill_default', 'reconciliation_default', 'purchase_order') as $template) {
		pg_assert_false(strpos(organization_phone_test_source('includes/erp/templates/' . $template . '.html'), 'seller.phone') !== false, $template);
	}

	pg_assert_contains("'phone' => pg_organization_phone(),", organization_phone_test_source('includes/erp/document.php'));
	pg_assert_contains("'seller.phone' => lang('Organization Phone'),", organization_phone_test_source('erp_settings.php'), 'the placeholder reference names it');
}

// The buyer's order sheet names the company of the order's day, its number too.
function test_organization_phone_on_the_order_summary()
{
	$source = organization_phone_test_source('order_invoice_print.php');
	pg_assert_contains("<?php endforeach; ?><?= (\$company['phone'] !== '') ? '<div class=\"to\">' . pg_organization_phone_html(\$company['phone'], false) . \"</div>\\n\" : '' ?>\n", $source, 'on the line of the address, so that no number adds no blank');
	pg_assert_true(strpos($source, "/includes/fn/company_renamed.php'") < strpos($source, 'pg_organization_phone_html('), 'its module is loaded');
}

function test_organization_phone_on_the_quote_page()
{
	$before = '<p class="pg-cart-quote-meta mt-5 mb-0">' . str_replace('{address}', '<a href="mailto:shop@example.com?subject=Q-1"><bdi dir="ltr">shop@example.com</bdi></a>',
		h(lang(array('string' => 'Do you have a question about this quote? Write to {var:1}.', 'vars' => '{address}')))) . '</p>';
	pg_assert_same($before, erp_quote_contact_html('shop@example.com', 'Q-1', ''), 'no phone: byte for byte as before');
	pg_assert_same('', erp_quote_contact_html('', 'Q-1', ''));

	$both = erp_quote_contact_html('shop@example.com', 'Q-1', '0212 555 12 34');
	pg_assert_contains('href="mailto:shop@example.com?subject=Q-1"', $both);
	pg_assert_contains('<a href="tel:02125551234"><bdi dir="ltr">0212 555 12 34</bdi></a>', $both);
	pg_assert_same(1, substr_count(erp_quote_contact_html('', 'Q-1', '0212 555 12 34'), '<a '), 'the number alone');

	// A number that reads as the other's mark stays a number.
	pg_assert_same(1, substr_count(erp_quote_contact_html('shop@example.com', 'Q-1', '{address}'), 'mailto:'));
}

// The mail to a customer, HTML and the plain text made of it, in a process of
// its own: ORGANIZATION_NAME defined here would reach every test.
function test_organization_phone_in_the_payment_reminder()
{
	$code = 'error_reporting(E_ALL); ini_set("display_errors", "1"); define("PG_API_ENTRY", true); define("ORGANIZATION_NAME", "Acme"); define("EMAIL_ADDRESS", "shop@example.com");'
		. 'require_once(' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '); require_once(PG_FUNCTIONS_DIR . "/includes/erp/bootstrap.php");'
		. '$out = array(); foreach (array("", "0212 555 12 34", "<b>1</b>") as $phone) { $html = erp_overdue_customer_mail_html("Ada", array(), false, $phone); $out[] = array($html, convert_html_to_text($html)); }'
		. '$out[] = array(erp_overdue_customer_mail_html("Ada", array(), false), ""); echo "<<<" . json_encode($out) . ">>>";';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	pg_assert_same(1, preg_match('/<<<(.*)>>>/s', $output, $match), substr($output, 0, 600));
	$out = json_decode($match[1], true);
	$line = '<br><bdi dir="ltr">0212 555 12 34</bdi>';

	pg_assert_contains('Acme<br>shop@example.com' . $line . '</p>', $out[1][0], 'under the e-mail address');
	pg_assert_same($out[0][0], str_replace($line, '', $out[1][0]), 'no phone: byte for byte the mail without the line');
	pg_assert_same($out[0][0], $out[3][0]);
	pg_assert_contains('0212 555 12 34', $out[1][1], 'in the plain text');
	pg_assert_false(strpos($out[1][1], 'tel:') !== false, 'with no address of a link after it');
	pg_assert_contains('&lt;b&gt;1&lt;/b&gt;', $out[2][0]);

	$source = organization_phone_test_source('includes/erp/notify.php');
	pg_assert_contains('$documents, $has_second, $phone)', $source);
	pg_assert_contains('$phone = pg_organization_phone();', $source);
}

function test_organization_phone_in_the_structured_data()
{
	$before = pg_organization_jsonld('Example', 'https://example.com/', null);
	pg_assert_same($before, pg_organization_jsonld('Example', 'https://example.com/', null, ''));
	pg_assert_false(isset($before['telephone']));

	$data = pg_organization_jsonld('Example', 'https://example.com/', null, '0212 "555" </script>');
	pg_assert_same('0212 "555" </script>', $data['telephone']);
	pg_assert_same($data, json_decode((string) json_encode($data), true), 'valid JSON');

	$seo = organization_phone_test_source('includes/fn/seo.php');
	pg_assert_same(1, substr_count($seo, 'pg_organization_phone()'), 'the home page\'s Organization alone');
}

// One function reads the row; the others ask it.
function test_organization_phone_has_one_reader()
{
	foreach (array('includes/fn', 'includes/erp', 'includes/settings', 'includes/workspace', '') as $folder) {
		foreach ((array) glob(PG_FUNCTIONS_DIR . '/' . $folder . '/*.php') as $file) {
			if (basename($file) !== 'organization_address.php') {
				pg_assert_same(0, preg_match('/pg_config_text\(\s*[\'"]organization_phone/', (string) pg_test_read_source($file)), $file);
			}
		}
	}
}

// An old paper names the phone of its day, as its address.
function test_organization_phone_of_the_papers_day()
{
	pg_assert_true(in_array('organization_phone', pg_company_seller_fields(), true));

	$kept = pg_company_history_add('', array('organization_name' => 'Acme', 'organization_phone' => '444 1 234'), 1000);
	pg_assert_same('444 1 234', pg_company_paper(pg_company_history_at($kept, 999))['phone']);
	pg_assert_same(null, pg_company_history_at($kept, 1000), 'today\'s from then on');

	// Details kept before the phone existed.
	$older = '[{"until":1000,"organization_name":"Acme"}]';
	pg_assert_same('', pg_company_paper(pg_company_history_at($older, 999))['phone']);
}

function test_organization_phone_settings()
{
	$field = pg_settings_field_catalogue()['organization_phone'];
	pg_assert_same(array('config_text', 'organization_phone', 'text', 100, 'pgset-organization'), array($field['store'], $field['key'], $field['kind'], $field['limit'], $field['card']));
	pg_assert_same('444 1 234', pg_settings_field_value('organization_phone', '  444  1 234 '));

	$save = organization_phone_test_source('includes/settings/general.save.php');
	$at = strpos($save, "pg_config_text_save('organization_phone', pg_settings_field_value('organization_phone', post_value('organization_phone')))");
	pg_assert_true(($at !== false) && ($at > strpos($save, '$company_before = pg_company_identity();')) && ($at < strpos($save, '$company_said = pg_company_renamed(')), 'written between the old details and what follows them');
	pg_assert_contains("if (isset(\$_POST['organization_phone'])) {", $save, 'a form without the box empties nothing');
	pg_assert_contains('name="organization_phone" id="organization_phone"', organization_phone_test_source('includes/settings/general.php'));
}

function test_organization_phone_in_the_erp_settings()
{
	foreach (array('pane', 'screen', 'screen_only') as $place) {
		pg_assert_same('', erp_settings_phone_html('', $place), 'nothing without a number: ' . $place);
	}

	pg_assert_contains('href="#settings/general/pgset-organization"', erp_settings_phone_html('444 1 234', 'pane'));
	$none = erp_settings_phone_html('444 <1> 234', 'screen_only');
	pg_assert_false(strpos($none, '<a ') !== false, 'no link for a person without Site Settings');
	pg_assert_contains('<bdi dir="ltr">444 &lt;1&gt; 234</bdi>', $none);

	foreach (array('pane', 'screen_only') as $place) {
		pg_assert_false(strpos(erp_settings_phone_html('444 1 234', $place), '<input') !== false, 'only to read: ' . $place);
	}
}
