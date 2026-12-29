<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's texts call the page editor by the one name its menu gives it,
 * Page Design Studio, and lead to settings by the names their screens carry.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_design_studio_name_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_page_design_studio_has_one_name_in_the_panels_texts()
{
	foreach (array(
		'translations.php',
		'includes/api/resources/design.php',
		'includes/workspace/assist_areas.php',
		'includes/templates/edit_auto_dialog.php',
		'includes/settings/features.php',
		'includes/fn/calendar_pages.php',
	) as $file) {
		preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*)'/", page_design_studio_name_source($file), $match);

		foreach ($match[1] as $text) {
			pg_assert_same(0, preg_match('/visual (page )?(editor|designer)/i', $text), $file . ': ' . $text);
		}
	}
}

function test_texts_name_the_settings_as_their_screens_do()
{
	$designer = page_design_studio_name_source('assets/js/style_designer.src.js');

	pg_assert_same(false, strpos($designer, 'Settings → E-Commerce'), 'the category is Ecommerce');
	pg_assert_same(false, strpos($designer, 'Settings → Security'), 'there is no Security category');
	pg_assert_contains('Site Settings › Ecommerce › Payment methods', $designer);
	pg_assert_contains('Site Settings › Accounts and sign-in › Remember me', $designer);
	pg_assert_contains('Site Settings › Ecommerce', page_design_studio_name_source('includes/fn/tax_eu_rates.php'));
	pg_assert_contains('System tools › Application Access', page_design_studio_name_source('includes/workspace/agents.php'));
	pg_assert_same(false, strpos(page_design_studio_name_source('includes/workspace/mail_settings.php'), 'Settings › Connections'), 'Connections is a system tool');
}
