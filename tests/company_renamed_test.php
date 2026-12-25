<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A company that changed its name, address or e-mail address: the texts the
 * software itself stored, the seller an older invoice was issued by, and what
 * the screen says still holds the old name (includes/fn/company_renamed.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
}

function company_renamed_test_identity($changes = array())
{
	return $changes + array(
		'organization_name' => "Old & Sons' Ltd", 'organization_address_1' => '1 Old Street', 'organization_address_2' => '',
		'organization_city' => 'Oldtown', 'organization_state' => 'OT', 'organization_zip_code' => '11111', 'organization_country' => 'USA',
		'organization_logo' => 'old.png', 'erp_seller_vkn' => '1234567890', 'erp_seller_tax_office' => 'Old Office', 'email_address' => 'old@example.test',
	);
}

function company_renamed_test_new()
{
	return company_renamed_test_identity(array('organization_name' => 'Güneş $1 & Co', 'organization_address_1' => '5 New Road', 'organization_address_2' => 'Floor 2'));
}

function test_company_renamed_footer_of_a_waiting_campaign()
{
	$old = company_renamed_test_identity();
	$new = company_renamed_test_new();
	$link = '<a href="https://www.shop.test/view" style="color: #666666">View</a><br>';
	$body = '<p>Old &amp; Sons&#039; Ltd says hello</p><div class="software_email_footer" style="padding: 5px">' . "\n   " . $link
		. "\n   Old &amp; Sons&#039; Ltd\n   1 Old Street\n   \n   Oldtown OT 11111 USA<br>" . '<a href="#">unsubscribe</a></div></body>';
	$changed = pg_company_renamed_body($body, $old, $new);

	pg_assert_contains('Güneş $1 &amp; Co', $changed, 'the footer carries the new name, a dollar sign as text');
	pg_assert_contains('5 New Road', $changed, 'and the new address');
	pg_assert_contains('Floor 2', $changed, 'with a line it did not have');
	pg_assert_same(false, strpos($changed, '1 Old Street'), 'the old address is gone');
	pg_assert_contains('<p>Old &amp; Sons&#039; Ltd says hello</p>', $changed, 'what a person wrote stays');
	pg_assert_contains($link, $changed, 'the links stay');
	pg_assert_contains('<a href="#">unsubscribe</a></div></body>', $changed, 'and what follows');

	$design = '<td class="x" data-pg-mail-address="1">Old &amp; Sons\' Ltd, 1 Old Street, Oldtown OT 11111 USA</td>';
	pg_assert_same('<td class="x" data-pg-mail-address="1">Güneş $1 &amp; Co, 5 New Road, Floor 2, Oldtown OT 11111 USA</td>',
		pg_company_renamed_body($design, $old, $new), 'the address element of a design');

	$own = '<td data-pg-mail-address>Another firm, Elsewhere</td><div class="software_email_footer">Another firm<br></div>';
	pg_assert_same($own, pg_company_renamed_body($own, $old, $new), 'a footer that says something else stays');

	$blank = array_fill_keys(array_keys($old), '');
	pg_assert_same('<div class="software_email_footer"> <br></div>', pg_company_renamed_body('<div class="software_email_footer"> <br></div>', $blank, $new), 'a site without a name had no footer to change');
}

// A footer stored before footers followed the country's order holds the
// software's own; one stored since holds the country's. Both are found.
function test_company_renamed_footer_in_either_order()
{
	$changes = array('organization_name' => 'Régi Kft', 'organization_address_1' => 'Váci utca 1', 'organization_address_2' => '', 'organization_city' => 'Budapest',
		'organization_state' => '', 'organization_zip_code' => '1051', 'organization_country' => 'Hungary');
	$old = company_renamed_test_identity($changes);
	$new = company_renamed_test_identity(array('organization_name' => 'Új Kft') + $changes);
	$organization = pg_company_mail_organization($old);
	$before = "Régi Kft\nVáci utca 1\n\nBudapest  1051 Hungary";
	$since = pg_mail_organization_html($organization);
	pg_assert_same("Régi Kft\nBudapest\nVáci utca 1\n1051\nHungary", $since);

	foreach (array($before, $since) as $line) {
		pg_assert_same("<div class=\"software_email_footer\"><br>\nÚj Kft\nBudapest\nVáci utca 1\n1051\nHungary<br></div>",
			pg_company_renamed_body('<div class="software_email_footer"><br>' . $line . '<br></div>', $old, $new), $line);
	}

	foreach (array('Régi Kft, Váci utca 1, Budapest 1051 Hungary', pg_mail_footer_address($organization)) as $line) {
		pg_assert_same('<td data-pg-mail-address="1">Új Kft, Budapest, Váci utca 1, 1051, Hungary</td>',
			pg_company_renamed_body('<td data-pg-mail-address="1">' . $line . '</td>', $old, $new), $line);
	}
}

function test_company_renamed_seller_of_an_older_document()
{
	$a = company_renamed_test_identity(array('organization_name' => 'First'));
	$b = company_renamed_test_identity(array('organization_name' => 'Second'));
	$history = pg_company_history_add(pg_company_history_add('', $a, 1000), $b, 2000);

	pg_assert_same('First', pg_company_history_at($history, 999)['organization_name'], 'before the first change');
	pg_assert_same('Second', pg_company_history_at($history, 1000)['organization_name'], 'between the two');
	pg_assert_same(null, pg_company_history_at($history, 2000), 'after the last one the settings are read');
	pg_assert_same(null, pg_company_history_at($history, 0), 'no known moment');
	pg_assert_same(null, pg_company_history_at('not json', 5), 'nothing kept');
	pg_assert_same(false, strpos($history, 'old@example.test'), 'the e-mail address is no part of a document\'s seller');

	$long = '';
	for ($i = 1; $i <= 60; $i++) {
		$long = pg_company_history_add($long, company_renamed_test_identity(array('organization_name' => str_repeat('ş', 3000) . $i)), $i * 10);
	}
	pg_assert_true(strlen($long) <= 65535, 'it fits its row');
	pg_assert_contains('60', pg_company_history_at($long, 599)['organization_name'], 'the newest are the ones kept');
}

function test_company_renamed_what_changed()
{
	$old = company_renamed_test_identity();

	pg_assert_same(array(), pg_company_renamed_values($old, $old), 'nothing changed');
	pg_assert_same(array("Old & Sons' Ltd", '1 Old Street'), pg_company_renamed_values($old, company_renamed_test_new()), 'the old name and address line');
	pg_assert_same(array(), pg_company_renamed_values(array('organization_name' => 'AB') + $old, $old), 'two letters are found in everything');
}

function test_company_renamed_search()
{
	list($where, $values) = pg_company_renamed_where(array('a', 'b'), "Old & Sons'", 'New');
	pg_assert_same(substr_count($where, '?'), count($values), 'a value for each mark');
	pg_assert_contains('%Old &amp; Sons&#039;%', implode("\n", $values), 'as HTML writes it');

	list($where, $values) = pg_company_renamed_where(array('a'), 'Acme', 'Acme Group');
	pg_assert_contains('REPLACE(a, ?', $where, 'a place that already has the longer new name does not count');
	pg_assert_same(array('Acme Group', '%Acme%'), $values, 'the new name is taken out first');
}

function test_company_renamed_is_called_where_the_name_is_saved()
{
	foreach (array('includes/settings/general.save.php', 'includes/fn/settings_fields.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$before = strpos($source, 'pg_company_identity()');
		$after = strpos($source, 'pg_company_renamed(');

		pg_assert_true(($before !== false) && ($after !== false) && ($before < $after), $file . ' reads the old values and follows the change');
	}

	pg_assert_contains('erp_invoice_seller_kept(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php'), 'an invoice is drawn with the seller it was issued by');
}
