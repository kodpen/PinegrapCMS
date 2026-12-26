<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The barcode label template in Site Settings > Ecommerce > Store: who may
 * change it, the address that opens its drawer, and the one form the drawer
 * and the product screen's dialog share.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');

function settings_label_template_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/\nfunction ' . $name . '\(.*?\n\}\n/s', $source, $match), $name . '() is found');

	return $match[0] ?? '';
}

function test_settings_label_template_who_may_save()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_true(pg_product_label_template_may_save(array('role' => $role, 'manage_ecommerce' => '')), 'role ' . $role);
	}

	pg_assert_true(pg_product_label_template_may_save(array('role' => 3, 'manage_ecommerce' => '1')), 'a basic user with the commerce right');
	pg_assert_false(pg_product_label_template_may_save(array('role' => 3, 'manage_ecommerce' => '')), 'a basic user without it');
	pg_assert_false(pg_product_label_template_may_save(array()), 'nobody');
}

function test_settings_label_template_button_drawer_and_action_ask_one_rule()
{
	$pane = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');

	pg_assert_same(1, preg_match('/if \(pg_product_label_template_may_save\(\$user\)\) \{.*?\n\}\n/s', $pane, $match), 'the pane asks it');
	pg_assert_contains("'pgset-label-template'", $match[0]);
	pg_assert_contains('$label_template_button = ', $match[0]);

	pg_assert_same(1, preg_match('/function pg_panel_save_barcode_template\(.*?\n\}\n/s', $panel, $match));
	pg_assert_contains('!pg_product_label_template_may_save($user)', $match[0]);
}

function test_settings_label_template_address_names_the_drawer()
{
	if (!defined('PG_SETTINGS_ENTRY')) {
		define('PG_SETTINGS_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	pg_assert_same(array('commerce', 'pgset-label-template'), pg_settings_legacy_anchors()['barcode_label_template'] ?? null);
}

function test_settings_label_template_one_form_in_both_places()
{
	$form = settings_label_template_test_function('pgLabelTemplateForm');
	$dialog = settings_label_template_test_function('editBarcodeTemplate');

	pg_assert_contains("action: 'save_barcode_template'", $form);
	pg_assert_contains('pgLabelTemplateForm($modal[0]', $dialog);
	pg_assert_false(strpos($dialog, 'LabelEditor') !== false, 'the dialog keeps no form of its own');

	// Both can stand on one page, so the form reads nothing by an id of its own.
	pg_assert_false(strpos($form, "$('#") !== false);
	pg_assert_false((bool) preg_match('/(?<![.\w])(confirm|alert)\(/', $form), 'no browser dialog');
}
