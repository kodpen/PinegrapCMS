<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the accessibility statement (includes/fn/widgets_accessibility.php):
 * the conformance claimed from fixed finding sets, the known limitations
 * order, the settings made safe, and escaping in the printable statement.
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

// Three checks of the registry's severities, without reading it.
function _a11y_statement_test_rules()
{
	return array(
		'a11y_img_alt'      => array('severity' => 'error', 'criterion' => '1.1.1', 'level' => 'A'),
		'a11y_contrast'     => array('severity' => 'warning', 'criterion' => '1.4.3', 'level' => 'AA'),
		'a11y_target_size'  => array('severity' => 'notice', 'criterion' => '2.5.8', 'level' => 'AA'),
	);
}

function test_a11y_statement_conformance_verdict()
{
	$rules = _a11y_statement_test_rules();
	$none = array();
	$warn = array('a11y_contrast' => array('pages' => 3, 'occurrences' => 9));
	$err = array('a11y_img_alt' => array('pages' => 2, 'occurrences' => 2)) + $warn;

	pg_assert_same('unchecked', pg_a11y_conformance($none, $rules, 0, 10, 0), 'no full pass: no claim, never "full"');
	pg_assert_same('unchecked', pg_a11y_conformance($err, $rules, 2, 10, 0), 'findings but no full pass yet');
	pg_assert_same('full', pg_a11y_conformance($none, $rules, 0, 10, 1700000000), 'a finished pass with no finding');
	pg_assert_same('partial', pg_a11y_conformance($warn, $rules, 0, 10, 1700000000), 'warnings only');
	pg_assert_same('partial', pg_a11y_conformance($err, $rules, 4, 10, 1700000000), 'errors on fewer than half the pages');
	pg_assert_same('none', pg_a11y_conformance($err, $rules, 5, 10, 1700000000), 'errors on half the pages');
	pg_assert_same('full', pg_a11y_conformance(array('a11y_retired' => array('pages' => 4)), $rules, 0, 10, 1700000000), 'a code no rule names is not a finding');
	pg_assert_same('full', pg_a11y_conformance(array('a11y_contrast' => array('pages' => 0)), $rules, 0, 10, 1700000000), 'a row with no page is not a finding');
}

function test_a11y_statement_limits_order()
{
	$limits = pg_a11y_statement_limits(array(
		'a11y_target_size' => array('pages' => 9, 'occurrences' => 30),
		'a11y_contrast'    => array('pages' => 4, 'occurrences' => 5),
		'a11y_img_alt'     => array('pages' => 1, 'occurrences' => 1),
	), _a11y_statement_test_rules());

	pg_assert_same(array('a11y_img_alt', 'a11y_contrast', 'a11y_target_size'), array_column($limits, 'code'), 'errors first, then warnings, then notices');
	pg_assert_same(4, $limits[1]['pages'], 'the page count');
	pg_assert_same('AA', $limits[1]['level'], 'the level');
	pg_assert_false(isset($limits[0]['rank']), 'no sort key left in the rows');
}

function test_a11y_statement_clean_settings()
{
	$clean = pg_a11y_statement_clean(array('organisation' => "  Kodpen  ", 'date' => '2026-02-30', 'scope' => array('x'), 'extra' => 'y'));

	pg_assert_same('Kodpen', $clean['organisation'], 'trimmed');
	pg_assert_same('', $clean['date'], 'an impossible date is dropped');
	pg_assert_same('', $clean['scope'], 'a non-text value is dropped');
	pg_assert_false(isset($clean['extra']), 'only the card fields are kept');
	pg_assert_same('2026-11-02', pg_a11y_statement_clean(array('date' => '2026-11-02'))['date'], 'a real date is kept');
	pg_assert_same(200, mb_strlen(pg_a11y_statement_clean(array('organisation' => str_repeat('ş', 300)))['organisation'], 'UTF-8'), 'cut at the limit in characters');
	pg_assert_same(array_keys(pg_a11y_statement_fields()), array_keys(pg_a11y_statement_clean('not an array')), 'every field, even from nothing');
}

function test_a11y_statement_print_view_escapes()
{
	$settings = pg_a11y_statement_clean(array('organisation' => '<b>Org</b>', 'contact' => 'a11y@example.com', 'date' => '2026-11-02'));
	$data = array('summary' => array('a11y_img_alt' => array('pages' => 2, 'occurrences' => 3)), 'error_pages' => 2, 'pages' => 10, 'last_run' => 1700000000);
	$parts = pg_a11y_statement_parts($settings, $data, _a11y_statement_test_rules(), 'example.com');
	$html = pg_a11y_statement_html($parts);

	pg_assert_same('partial', $parts['verdict'], 'the verdict travels with the parts');
	pg_assert_same(1, count($parts['rows']), 'one limitation row');
	pg_assert_false(strpos($html, '<b>Org</b>'), 'the organisation is escaped');
	pg_assert_true(strpos($html, '&lt;b&gt;Org&lt;/b&gt;') !== false, 'and shown');
	pg_assert_true(strpos($html, 'a11y@example.com') !== false, 'the contact is shown');
	pg_assert_false(strpos($html, 'Enforcement procedure'), 'no enforcement section without its text');

	$flags = pg_a11y_statement_flags(pg_a11y_statement_parts(pg_a11y_statement_clean(array()), array('summary' => array(), 'error_pages' => 0, 'pages' => 0, 'last_run' => 0), array(), 'example.com'));
	pg_assert_false($flags['a11y_assessed'], 'not assessed before the first pass');
	pg_assert_false($flags['no_limitations'], 'no "nothing found" before the first pass');
}

function test_a11y_statement_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['accessibility_statement']), 'panel label');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("_render_system_widget_accessibility_statement(", $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'accessibility_statement'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'accessibility_statement': {", $js, 'has a starter tree');
	pg_assert_contains("accessibility_statement: SW_ACCESSIBILITY_STATEMENT_TOKEN_GROUPS", $js, 'has a token palette');
	pg_assert_contains("{ accessibility_statement: 1, cart_link: 1,", $js, 'draws no Messages block');
}

function test_a11y_statement_assessment_claims_only_pages_checked()
{
	$a = pg_a11y_assessment_text(31, 31, true);
	pg_assert_contains('automatic check of 31 published pages every night.', $a, 'every page, nightly');
	pg_assert_contains('automatic check of 29 of 31 published pages every night.', pg_a11y_assessment_text(29, 31, true), 'pages not rendered are not claimed');
	pg_assert_false(strpos(pg_a11y_assessment_text(31, 31, false), 'every night'), 'no nightly claim while the job is off');
	pg_assert_false(strpos(pg_a11y_assessment_text(29, 31, false), 'every night'), 'nor with a short pass');

	$data = array('summary' => array(), 'error_pages' => 0, 'pages' => 29, 'scope_pages' => 31, 'nightly' => false, 'last_run' => 1700000000);
	$html = pg_a11y_statement_html(pg_a11y_statement_parts(pg_a11y_statement_clean(array()), $data, _a11y_statement_test_rules(), 'example.com'));
	pg_assert_contains('automatic check of 29 of 31 published pages.', $html, 'the print view says it');
}

function test_a11y_statement_unchecked_claims_no_limitations()
{
	$flags = pg_a11y_statement_flags(pg_a11y_statement_parts(pg_a11y_statement_clean(array()), array('summary' => array(), 'error_pages' => 0, 'pages' => 0, 'last_run' => 0), array(), 'example.com'));
	pg_assert_false($flags['no_limitations'], 'before the first full pass the widget never says nothing was found');
	pg_assert_true($flags['a11y_unchecked'], 'it says the limitations follow the first check');

	$flags = pg_a11y_statement_flags(pg_a11y_statement_parts(pg_a11y_statement_clean(array()), array('summary' => array(), 'error_pages' => 0, 'pages' => 4, 'last_run' => 1700000000), array(), 'example.com'));
	pg_assert_true($flags['no_limitations'], 'a finished pass with nothing found');
	pg_assert_false($flags['a11y_unchecked'], 'and checked');
}

function test_a11y_statement_widget_has_assessment_section()
{
	$data = array('summary' => array(), 'error_pages' => 0, 'pages' => 29, 'scope_pages' => 31, 'nightly' => false, 'last_run' => 1700000000);
	$parts = pg_a11y_statement_parts(pg_a11y_statement_clean(array()), $data, _a11y_statement_test_rules(), 'example.com');
	pg_assert_contains('automatic check of 29 of 31 published pages.', $parts['tokens']['__a11y_assessment'], 'the widget has the assessment approach as a token');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("'__a11y_assessment'", $js, 'in the token palette and the starter');
	pg_assert_contains("['a11y_unchecked',", $js, 'the not-yet-checked flag is in the flag palette');
}

function test_a11y_statement_dates_in_site_format()
{
	pg_assert_same('2 November 2026', pg_a11y_statement_date_text('2026-11-02', 'day_month'), 'day first');
	pg_assert_same('November 2, 2026', pg_a11y_statement_date_text('2026-11-02', 'month_day'), 'month first');
	pg_assert_same('', pg_a11y_statement_date_text(''), 'no date, nothing');

	$settings = pg_a11y_statement_clean(array('date' => '2026-11-02'));
	$data = array('summary' => array(), 'error_pages' => 0, 'pages' => 3, 'last_run' => strtotime('2026-11-01 12:00:00'));
	$parts = pg_a11y_statement_parts($settings, $data, _a11y_statement_test_rules(), 'example.com');

	pg_assert_same(pg_a11y_statement_date_text('2026-11-02'), $parts['tokens']['__a11y_date'], 'the statement date as the site writes a date');
	pg_assert_false(strpos($parts['tokens']['__a11y_date'], '2026-11-02'), 'no ISO date for a visitor');
	pg_assert_false(strpos($parts['tokens']['__a11y_last_check'], '2026-11-01'), 'nor for the last check');
	pg_assert_contains(h($parts['tokens']['__a11y_date']), pg_a11y_statement_html($parts), 'the print view writes the same date');
}

function test_a11y_statement_widget_keeps_line_breaks()
{
	$settings = pg_a11y_statement_clean(array('contact' => "Main Street 1\n34000 Istanbul & <Co>", 'feedback' => "Line one\r\nLine two"));
	$data = array('summary' => array(), 'error_pages' => 0, 'pages' => 0, 'last_run' => 0);
	$parts = pg_a11y_statement_parts($settings, $data, _a11y_statement_test_rules(), 'example.com');
	$tree = json_encode(array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => '^^__a11y_contact^^'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => '^^__a11y_feedback^^'), 'children' => array()),
	)));
	$html = _render_system_widget_accessibility_statement($tree, 7, array(), 'live', $parts);

	pg_assert_contains('Main Street 1<br>', $html, 'a postal address keeps its lines');
	pg_assert_contains('34000 Istanbul &amp; &lt;Co&gt;', $html, 'escaped once');
	pg_assert_false(strpos($html, '&amp;amp;'), 'never twice');
	pg_assert_contains('Line one<br>', $html, 'the feedback text keeps its lines');
}

function test_a11y_statement_page_count_phrase()
{
	pg_assert_same('1 page', pg_a11y_pages_text(1), 'one page is singular');
	pg_assert_same('3 pages', pg_a11y_pages_text(3), 'more pages are plural');

	$data = array('summary' => array('a11y_img_alt' => array('pages' => 1, 'occurrences' => 1)), 'error_pages' => 1, 'pages' => 10, 'last_run' => 1700000000);
	$row = pg_a11y_statement_parts(pg_a11y_statement_clean(array()), $data, _a11y_statement_test_rules(), 'example.com')['rows'][0];
	pg_assert_same('1', $row['__limit_pages'], 'the bare number stays for trees saved before the phrase token');
	pg_assert_same('1 page', $row['__limit_pages_text'], 'the row carries the whole phrase');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_false(strpos($js, "asPlain('span', '', ' ' + _sdT('pages')"), 'the starter adds no fixed plural label after the count');
	pg_assert_contains("'__limit_pages_text'", $js, 'the starter and the palette use the phrase token');
}

// The designer's canvas shows the statement's date as the page writes it: the
// server hands it over, so the order, the zone and the language are the page's.
function test_a11y_statement_canvas_date_is_the_pages()
{
	$designer = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	pg_assert_same(1, preg_match('/\n    function _sdStatementDate\(\) \{\n.*?\n    \}\n/s', $designer, $match), '_sdStatementDate()');
	pg_assert_contains("'statement' => pg_a11y_statement_date_text(date('Y-m-d'))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'), 'the screen hands it over');

	$file = tempnam(sys_get_temp_dir(), 'pga11y');
	file_put_contents($file, "function _sdT(text) { return text; }\nfunction _sdDateSample() { return 'digits'; }\nvar software_date_samples = { statement: 'November 2, 2026' };\n"
		. ($match[0] ?? '') . "\nvar out = [_sdStatementDate()]; software_date_samples = null; out.push(_sdStatementDate()); console.log(JSON.stringify(out));");
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	if ($code === 0) {
		pg_assert_same(array('November 2, 2026', 'digits'), json_decode(implode('', $lines), true));
	} else {
		pg_assert_contains('not found', implode('', $lines), 'only a machine without Node skips this');
	}
}
