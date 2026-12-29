<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the organization's address was typed by somebody
 * (includes/fn/organization_address.php), what the set-up card and the
 * go-live check say of it, and that a document or a mail draws nothing for
 * an empty one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_designs.php');

function organization_address_test_legal($state, $documents, $facts = array(), $purpose = 'shop')
{
	return pg_launch_journey_rule('legal', $facts + array('kvkk_text' => true, 'consent_enabled' => true, 'legal_documents' => $documents, 'seller_address' => $state), $purpose);
}

function test_organization_address_state()
{
	pg_assert_same('empty', pg_organization_address_state(array()), 'nothing');
	pg_assert_same('empty', pg_organization_address_state(array('address_1' => ' ', 'city' => '', 'country' => 'TÜRKİYE')), 'the country alone');

	foreach (pg_organization_address_samples() as $sample) {
		pg_assert_same('sample', pg_organization_address_state($sample), 'the whole sample');
		pg_assert_same('sample', pg_organization_address_state(array('city' => 'Ankara') + $sample), 'the sample street in another town');
		pg_assert_same('sample', pg_organization_address_state(array('address_1' => '') + $sample), 'what is left of a sample');
		pg_assert_same('typed', pg_organization_address_state(array('address_1' => 'Mithatpaşa Cad. 12') + $sample), 'a street of its own');
	}

	pg_assert_same('typed', pg_organization_address_state(array('address_2' => 'PO Box 7', 'city' => 'Anytown')), 'a second line of its own');
}

function test_organization_address_legal_row()
{
	foreach (array('empty' => 'no_address', 'sample' => 'sample_address') as $state => $reason) {
		$row = organization_address_test_legal($state, true);
		pg_assert_same(array('todo', 'blocker', $reason), array($row['state'], $row['level'], $row['reason']), $state . ' on a contract is a must-fix');
		$row = organization_address_test_legal($state, false);
		pg_assert_same(array('todo', 'warning', $reason), array($row['state'], $row['level'], $row['reason']), $state . ' without the documents is a warning');

		$row['key'] = 'legal';
		pg_assert_same('#settings/general/pgset-organization', pg_launch_journey_step_url($row), 'Do it opens Organization');
		pg_assert_same(pg_organization_address_line($state), pg_launch_journey_step_line($row, array()), 'its line');
	}

	pg_assert_same('done', organization_address_test_legal('typed', true)['state'], 'a typed address');
	pg_assert_same('no_legal_documents', organization_address_test_legal('typed', false)['reason'], 'the documents\' own warning after it');
	pg_assert_same('blocker', organization_address_test_legal('empty', true, array('shop' => true), 'company')['level'], 'a company that sells');
	pg_assert_same('done', organization_address_test_legal('empty', false, array('shop' => false), 'company')['state'], 'a site without a shop is not asked');
	pg_assert_same('blocker', organization_address_test_legal('empty', true, array('consent_enabled' => false))['level'], 'ahead of a warning');
}

// What the readers that take the settings' constants answer for one address,
// in a process of its own: a constant defined here would reach every test.
function organization_address_test_readers($street, $city)
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("PG_API_ENTRY", true);'
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; }'
		. 'function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }'
		. 'function pg_transliterate_to_ascii($text) { return (string) $text; }'
		. 'foreach (array("NAME" => "Acme", "ADDRESS_1" => ' . var_export($street, true) . ', "ADDRESS_2" => "", "CITY" => ' . var_export($city, true) . ', "STATE" => "", "ZIP_CODE" => "", "COUNTRY" => "Utopia") as $name => $value) { define("ORGANIZATION_" . $name, $value); }'
		. 'foreach (array("list_paging", "order_view", "address_order", "organization_address", "legal_documents", "mail") as $module) { require_once(PG_FUNCTIONS_DIR . "/includes/fn/" . $module . ".php"); }'
		. 'echo "<<<" . json_encode(array("legal" => pg_legal_document_seller()["address"], "mail" => pg_mail_organization_line(pg_mail_organization()))) . ">>>";';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	pg_assert_same(1, preg_match('/<<<(.*)>>>/s', $output, $match), $output);

	return json_decode($match[1], true);
}

function test_organization_address_legal_documents_seller()
{
	pg_assert_same('', organization_address_test_readers('', '')['legal'], 'the country alone is no address');
	pg_assert_same("12 Mill Lane\nBath\nUtopia", organization_address_test_readers('12 Mill Lane', 'Bath')['legal']);

	// The line goes with its label.
	foreach (array('contract', 'preinfo') as $type) {
		foreach (array('en' => 'Address', 'tr' => 'Adres') as $language => $label) {
			$template = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/legal_documents/' . $type . '.' . $language . '.html');
			pg_assert_contains('[[' . $label . ': ^^seller_address^^<br>]]', $template, $type . ' ' . $language);
		}
	}
}

function test_organization_address_mail_organization()
{
	pg_assert_same('Acme', organization_address_test_readers('', '')['mail'], 'the country alone is no address');
	pg_assert_same('Acme 12 Mill Lane Bath Utopia', organization_address_test_readers('12 Mill Lane', 'Bath')['mail']);
	pg_assert_same('Acme', pg_mail_footer_address(array('name' => 'Acme', 'country' => 'TÜRKİYE')), 'an e-mail design\'s footer');
}

function test_organization_address_erp_seller_locality()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	pg_assert_same('', erp_seller_locality(array('address_1' => '', 'city' => '', 'state' => '', 'zip_code' => '', 'country' => 'Utopia')));
}

function test_organization_address_html_of_the_print_views()
{
	pg_assert_same('', pg_organization_address_html(array('address_1' => ' ', 'city' => ''), 'Utopia'), 'the country alone is no address');
	pg_assert_same('12 Mill &amp; Lane<br />Bath, Avon BA1<br />Utopia', pg_organization_address_html(array('address_1' => '12 Mill & Lane', 'address_2' => '', 'city' => 'Bath', 'state' => 'Avon', 'zip_code' => 'BA1'), 'Utopia'));
	pg_assert_same('12 Mill Lane', pg_organization_address_html(array('address_1' => '12 Mill Lane'), ''), 'no empty line for a missing town');
	pg_assert_same('Avon BA1', pg_organization_address_html(array('state' => 'Avon', 'zip_code' => 'BA1'), ''), 'no comma before a state without a town');

	foreach (array('print_packing_slip', 'print_order') as $view) {
		pg_assert_contains("pg_organization_address_html(\$company, pg_order_view_country(\$company['country']))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $view . '.php'), $view);
	}
}

function test_organization_address_campaign_footers()
{
	// pg_mail_organization() leaves out a country that stands alone.
	foreach (array('send_email_campaign.php', 'email_campaign_job.php') as $file) {
		pg_assert_contains('$organization = pg_mail_organization_line(pg_mail_organization());', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'the plain text campaign');
	}

	pg_assert_contains("' . pg_mail_commercial_content_html(pg_mail_organization(), \$email_preferences_url) . '", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php'), 'the HTML campaign\'s fixed footer');
}
