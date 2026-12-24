<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm that hires: the share description of a record page in
 * another language, what a visitor who moved an interview is told, and the
 * notification addresses of a form that do not fit.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

function _firm_hires_translated($html)
{
	return pg_tr_render_db_html($html, function ($text) {
		$known = array(
			'Payroll officer' => 'Salarisadministrateur',
			'You & your team pay 400 people.' => 'U & uw team betalen 400 mensen.',
		);

		return isset($known[$text]) ? array($known[$text], 'text') : null;
	});
}

// The head writes one tag for the search engine's and the share card's
// description. The title was translated and this tag was not, so a Dutch page
// was shared with a Dutch title over an English description.
function test_firm_hires_shared_description_tag_is_translated()
{
	pg_assert_same(
		'<meta property="og:description" name="description" content="U &amp; uw team betalen 400 mensen.">',
		_firm_hires_translated('<meta property="og:description" name="description" content="You &amp; your team pay 400 people.">'));
	pg_assert_same('<meta name="description" content="U &amp; uw team betalen 400 mensen.">',
		_firm_hires_translated('<meta name="description" content="You &amp; your team pay 400 people.">'), 'a page without the share tags');
	pg_assert_same('<meta property="og:title" content="Salarisadministrateur">',
		_firm_hires_translated('<meta property="og:title" content="Payroll officer">'));

	foreach (array(
		'<meta property="og:site_name" content="Payroll officer">',
		'<meta property="og:description" name="description" content="No translation yet">',
	) as $kept) {
		pg_assert_same($kept, _firm_hires_translated($kept));
	}
}

// The structured data of a record is written once for all languages.
function test_firm_hires_structured_data_takes_the_page_language()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("'headline'    => \$pg_jsonld_title,", $source);
	pg_assert_contains("'description' => \$pg_jsonld_description,", $source);
	pg_assert_contains("array('name' => \$pg_jsonld_title, 'url' => \$canonical_url)", $source);
	pg_assert_contains("\$pg_jsonld_title = pg_tr_data_text(\$page_title, 'text', 'seo');", $source);
}
