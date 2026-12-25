<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP cards' long intros (accounting rules, late payment fee, e-Fatura
 * threshold, stock planning) and the e-document providers' lines: one line
 * on the card, the whole text behind "How does this work?" on Site Settings
 * › Accounting and on ERP Settings alike. The names the cards post stay the
 * same; the Paraşüt switch and its identity number field read plainly.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');

function erp_settings_intros_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The names a source posts: name="…", the hidden card flags included.
function erp_settings_intros_test_names($file)
{
	preg_match_all('/\bname="([a-z0-9_]+)"/', erp_settings_intros_test_source($file), $match);
	$names = array_values(array_unique($match[1]));
	sort($names);

	return $names;
}

function test_erp_settings_intros_cards_post_the_same_names()
{
	pg_assert_same(array(
		'erp_efatura_general_threshold', 'erp_efatura_web_threshold', 'erp_fiscal_year_day', 'erp_fiscal_year_month', 'erp_remainder_limit', 'late_fee_rate', 'late_fee_tax_rate',
		'vat_exemption_code', 'vat_net_withholding',
	), erp_settings_intros_test_names('includes/erp/settings_cards.php'), 'the ERP cards post the same names');

	// Stock planning's three boxes are named by erp_stock_plan_settings_fields().
	pg_assert_contains('name="\' . $field . \'"', erp_settings_intros_test_source('includes/erp/settings_cards.php'), 'stock planning\'s boxes keep their names');
	pg_assert_contains("array('safety' => 'stock_plan_safety_days', 'cover' => 'stock_plan_cover_days', 'dead' => 'stock_plan_dead_days')", erp_settings_intros_test_source('includes/erp/stock_plan.php'), 'the three stock planning names');

	// "form" names the template's form element, posted by none.
	pg_assert_same(array(
		'doc', 'efatura_threshold', 'fiscal_year', 'form', 'late_fee', 'remainder', 'reset', 'rules', 'stock_plan', 'submit', 'template',
	), erp_settings_intros_test_names('erp_settings.php'), 'ERP Settings posts the same names');
}

function test_erp_settings_intros_every_card_line_is_one_line()
{
	foreach (array('erp-rules', 'fiscal-year', 'late-fee', 'remainder', 'efatura-threshold', 'stock-plan') as $card) {
		$help = pg_accounting_cards_help($card);
		pg_assert_true(count($help) > 0, $card . ' has its help');

		foreach ($help as $key => $item) {
			pg_assert_true(strlen($item['line']) <= 130, $card . ' ' . $key . ': one line, at most 130 characters: ' . $item['line']);
			pg_assert_true(strlen($item['more']) > strlen($item['line']), $card . ' ' . $key . ': the drawer says more than the line');
			pg_assert_true($item['title'] !== '', $card . ' ' . $key . ': the drawer names it');
		}
	}

	pg_assert_same(array(), pg_accounting_cards_help('erp'), 'a row with no card help');
}

function test_erp_settings_intros_cards_keep_the_whole_text()
{
	$whole = array(
		'late-fee' => 'A monthly rate on what a customer owes past the due date, counted day by day until it is paid. The account screen and the reconciliation letter screen show what an account has run up and write it on a sales invoice draft for you to check and issue; nothing is charged by itself.',
		'efatura-threshold' => 'A seller outside e-Fatura must join it from the seventh month of the year after its gross sales reached one of these amounts. System Status weighs this year\'s completed orders against them and warns from four fifths on. The tax authority changes the amounts; enter the ones in force. 0 switches a warning off.',
		'stock-plan' => 'Stock Planning works out every night, per product, when it runs out and how many to order. These days shape it from the next night on.',
	);

	foreach ($whole as $card => $text) {
		pg_assert_same(lang($text), pg_accounting_cards_help($card)['intro']['more'], $card . ': the old intro stands in the drawer');
	}

	$rules = pg_accounting_cards_help('erp-rules');
	pg_assert_same(lang('A 0% line on an e-document has to say why it carries no VAT. A line takes its product\'s code when the product has one, otherwise this one; empty leaves the line without a code. Which code fits your sales is for your accountant to say.'), $rules['exemption']['more'], 'the exemption code\'s whole help');

	$source = erp_settings_intros_test_source('includes/erp/settings_cards.php');

	pg_assert_contains("pg_accounting_guide_button('erp-rules')", $source, 'the rules card carries its button');
	pg_assert_contains('pg_accounting_guide_button($card)', $source, 'an intro carries its button');

	foreach (array('fiscal-year', 'late-fee', 'remainder', 'efatura-threshold', 'stock-plan') as $card) {
		pg_assert_contains("return erp_settings_card_intro('" . $card . "')", $source, $card . ': the card opens with its button and line');
	}

	pg_assert_false(strpos($source, '<p class="fg-secondary">\' . lang(\'A monthly rate') !== false, 'no long intro on the card');
}

function test_erp_settings_intros_both_places_draw_the_drawers()
{
	$pane = erp_settings_intros_test_source('includes/settings/accounting.php');
	pg_assert_contains('erp_settings_cards_guide()', $pane, 'the pane adds the cards\' drawers to its own');

	$screen = erp_settings_intros_test_source('erp_settings.php');
	pg_assert_contains('erp_settings_cards_guide()', $screen, 'ERP Settings draws the cards\' drawers');
	pg_assert_contains('pg_accounting_guide_drawer(', $screen, 'as drawers of the screen');

	$drawer = pg_accounting_guide_drawer('late-fee', 'Late payment fee', '<p>Body</p>');
	pg_assert_contains('<dialog class="drawer drawer-end pg-set-drawer" id="pg-acc-guide-late-fee"', $drawer, 'the id the card\'s button opens');
	pg_assert_contains('aria-labelledby="pg-acc-guide-late-fee_title"', $drawer, 'named by its title');
	pg_assert_contains('Late payment fee', $drawer, 'the card\'s name under the title');
	pg_assert_contains('<p>Body</p>', $drawer, 'the body');
	pg_assert_contains('data-bs-dismiss="drawer"', $drawer, 'a close button');
}

function test_erp_settings_intros_edoc_provider_lines()
{
	foreach (array('includes/erp/edoc/parasut.php', 'includes/erp/edoc/isbasi.php') as $file) {
		$source = erp_settings_intros_test_source($file);
		pg_assert_true((bool) preg_match("/'line' => lang\('((?:[^'\\\\]|\\\\.)*)'\)/", $source, $line), $file . ': a line of its own');
		pg_assert_true(strlen(stripslashes($line[1])) <= 130, $file . ': one line: ' . $line[1]);
		pg_assert_contains("'description' => lang('Cloud pre-accounting by", $source, $file . ': the whole description is kept');
	}

	$prep = erp_settings_intros_test_source('includes/settings/prep.php');
	pg_assert_contains("\$erp_edoc_info['line']", $prep, 'the radio shows the line');
	pg_assert_contains('$erp_edoc_guide[]', $prep, 'the description goes to the drawer');
	pg_assert_contains('$erp_edoc_guide', erp_settings_intros_test_source('includes/settings/accounting.php'), 'E-Invoice\'s drawer holds it');
	pg_assert_contains("'line' => ''", erp_settings_intros_test_source('includes/erp/edoc/registry.php'), 'a driver without a line');
}

function test_erp_settings_intros_parasut_keys_read_plainly()
{
	$pane = erp_settings_intros_test_source('includes/settings/accounting.php');
	pg_assert_contains("pg_accounting_settings_switch('enable_parasut', \$enable_parasut_checked !== '', lang('Use Paraşüt')", $pane, 'the switch is Use Paraşüt');
	pg_assert_contains("lang('Field that holds the VKN/TCKN')", $pane, 'the identity number field');

	foreach (array('includes/settings/accounting.php', 'connections.php', 'includes/fn/parasut.php', 'includes/erp/edoc/parasut.php') as $file) {
		$source = erp_settings_intros_test_source($file);
		pg_assert_false(strpos($source, 'Enable Parasut Configuration') !== false, $file . ': the old switch name is gone');
		pg_assert_false(strpos($source, 'Select field to used as') !== false, $file . ': the old field label is gone');
	}

	pg_assert_contains("h(lang('Use Paraşüt'))", erp_settings_intros_test_source('connections.php'), 'Connections names the switch so');
	pg_assert_same('Paraşüt\'ü kullan', erp_settings_intros_test_tr('Use Paraşüt'), 'the Turkish');
	pg_assert_same('VKN/TCKN\'nin tutulduğu alan', erp_settings_intros_test_tr('Field that holds the VKN/TCKN'), 'the Turkish');
}

// A key's Turkish, from the shards.
function erp_settings_intros_test_tr($key)
{
	$map = pg_test_language_map('tr');

	return isset($map[$key]) ? (string) $map[$key] : '';
}

function test_erp_settings_intros_drawer_entry_without_a_title()
{
	$body = pg_accounting_guide_body(array(array('title' => '', 'text' => 'The whole intro.')));
	pg_assert_false(strpos($body, 'pg-field-label') !== false, 'an intro is not headed by the card\'s name twice');
	pg_assert_contains('The whole intro.', $body, 'its text');
}
