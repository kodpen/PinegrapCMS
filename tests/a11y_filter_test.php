<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Accessibility report's findings filter: a check's code or a
 * criterion's number (includes/fn/a11y.php, view_accessibility.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');

function a11y_filter_rules()
{
	return array(
		'a11y_img_alt'     => array('criterion' => '1.1.1'),
		'a11y_form_label'  => array('criterion' => '1.3.1'),
		'a11y_idref_broken' => array('criterion' => '1.3.1'),
	);
}

function test_a11y_filter_codes()
{
	$rules = a11y_filter_rules();

	pg_assert_same(array('a11y_img_alt'), pg_a11y_filter_codes('a11y_img_alt', $rules), 'a check');
	pg_assert_same(array('a11y_img_alt'), pg_a11y_filter_codes('1.1.1', $rules), 'a criterion with one check');
	pg_assert_same(array('a11y_form_label', 'a11y_idref_broken'), pg_a11y_filter_codes('1.3.1', $rules), 'a criterion with two checks');

	foreach (array('', '1.3', '9.9.9', 'a11y_nothing', "1.3.1' OR 1=1", array('1.3.1'), null) as $unknown) {
		pg_assert_same(array(), pg_a11y_filter_codes($unknown, $rules), 'unknown: ' . json_encode($unknown));
	}
}

function test_a11y_filter_sql()
{
	pg_assert_same("(LEFT(seo_issue.code, 5) = 'a11y_')", pg_a11y_filter_sql(array()));
	pg_assert_same("(seo_issue.code IN ('a11y_form_label', 'a11y_idref_broken'))", pg_a11y_filter_sql(array('a11y_form_label', 'a11y_idref_broken')));
	pg_assert_same("(seo_issue.code IN ('a11y_x'))", pg_a11y_filter_sql(array("a11y_x')")), 'nothing else reaches the query');
}

function test_a11y_filter_options_name_a_criterion_with_several_checks()
{
	$options = pg_a11y_filter_options(a11y_filter_rules());

	pg_assert_same(array('', 'a11y_img_alt', '1.3.1', 'a11y_form_label', 'a11y_idref_broken'), array_map('strval', array_keys($options)));
	pg_assert_contains('1.3.1 ', $options['1.3.1']);
}

function test_a11y_filter_label()
{
	$rules = pg_a11y_rules();

	pg_assert_same('1.4.3 ' . lang('Contrast (Minimum)'), pg_a11y_filter_label('1.4.3', $rules));
	pg_assert_same('1.4.3 ' . pg_a11y_issue_label('a11y_contrast'), pg_a11y_filter_label('a11y_contrast', $rules));
	pg_assert_same('', pg_a11y_filter_label('9.9.9', $rules));
}

// The links scroll to a heading that can take the focus.
function test_a11y_filter_links_end_at_the_findings_heading()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_accessibility.php');

	pg_assert_contains("\$findings_anchor = '#a11y-findings';", $source);
	pg_assert_contains('id="a11y-findings" tabindex="-1"', $source);
	pg_assert_same(3, substr_count($source, '$findings_anchor . '), 'criterion, result and Show all findings');
}
