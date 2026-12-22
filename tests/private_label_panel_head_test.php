<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's head under Private label branding
 * (includes/fn/output.php, assets/css/backend.src.css): the brand's logo is
 * drawn as it was given, in its own proportions, the tab title has no
 * separator left from the software's name, and the application name is the
 * site's. Without a private label the head keeps Pinegrap's name and logo.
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

function test_private_label_head_software_title()
{
	pg_assert_same('', pg_panel_software_title(true, '26.11'), 'private label: neither the name nor its separator');
	pg_assert_same('Pinegrap 26.11 | ', pg_panel_software_title(false, '26.11'), 'the software and its version');
	pg_assert_same('Pinegrap | ', pg_panel_software_title(false, ''), 'no version');

	$software = pg_panel_software_title(true, '26.11');
	pg_assert_same('Orders - example.com', pg_panel_secure_title('Orders', false, 'Acme', 'example.com', $software), 'a staff screen of the secure header');
	pg_assert_same('example.com', pg_panel_secure_title('', false, 'Acme', 'example.com', $software), 'no screen name');
}

function test_private_label_head_application_name()
{
	pg_assert_same('Pinegrap CMS', pg_panel_application_name(false, 'Acme', 'example.com'), 'no private label');
	pg_assert_same('Acme &amp; Co', pg_panel_application_name(true, ' Acme & Co ', 'example.com'), 'the organization name, escaped');
	pg_assert_same('example.com', pg_panel_application_name(true, '', 'example.com'), 'the host when there is none');
}

function test_private_label_head_logo_as_given()
{
	$logo = pg_panel_brand_logo('/files/acme "wide".svg', 'Acme &amp; Co');

	pg_assert_same('<span class="pg-brand-logo"><img src="/files/acme &quot;wide&quot;.svg" alt="Acme &amp; Co"></span>', $logo);
	pg_assert_false((bool) preg_match('/style=|<a |<li/', $logo), 'no inline style, and no link or list item inside the bar\'s own');
}

function test_private_label_head_both_headers_ask()
{
	foreach (array('output_header', 'output_header_secure') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains('pg_panel_software_title(', $source, $function . ' title');
		pg_assert_contains('pg_panel_application_name(', $source, $function . ' application name');
		pg_assert_false(strpos($source, "\$software_title = ' | '") !== false, $function . ' has no lone separator');
		pg_assert_false(strpos($source, 'Pinegrap CMS') !== false, $function . ' does not fix the application name');
	}

	$header = pg_test_function_source('output_header');
	pg_assert_contains('pg_panel_brand_logo(LOGO_URL, ', $header, 'the brand\'s logo');
	pg_assert_contains('. pg_logo_markup()', $header, 'Pinegrap\'s own logo');
	pg_assert_false(strpos($header, 'rotate3d') !== false, 'nothing is mirrored');
}

function test_private_label_head_logo_rules()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/\n\.pg-brand-logo > img\s*\{([^}]*)\}/', $css, $match), 'the logo has a rule');
	foreach (array('width: auto;', 'height: 36px;', 'max-width: 100%;', 'object-fit: contain;') as $rule) {
		pg_assert_contains($rule, $match[1], 'the logo keeps its proportions');
	}
}
