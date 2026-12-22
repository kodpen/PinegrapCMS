<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > SEO, the rows drawn open: one column, group labels,
 * pg-switch rows with one line of help, the two code fields of Search
 * engines folded with "Empty" or their line count, the share card's colours
 * as swatches with their value, the Google Merchant fields two a row; the
 * names the save reads stay.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_settings_open.php');

function settings_seo_open_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_seo_open_code_lines()
{
	pg_assert_same(0, pg_seo_settings_code_lines(''), 'empty');
	pg_assert_same(0, pg_seo_settings_code_lines(" \n\r\n "), 'blank');
	pg_assert_same(1, pg_seo_settings_code_lines('User-agent: *'), 'one line');
	pg_assert_same(2, pg_seo_settings_code_lines("User-agent: *\r\nDisallow: /\r\n\r\n"), 'trailing blank lines left out, CRLF counted once');
	pg_assert_same(3, pg_seo_settings_code_lines("a\n\nb"), 'an inner blank line counts');
	pg_assert_same(2, pg_seo_settings_code_lines("a\rb"), 'a lone CR is a line break');
}

function test_settings_seo_open_code_fold()
{
	$fold = pg_seo_settings_code_fold('additional_robots_content', 'Additional robots.txt Content', "User-agent: *\nDisallow: /", '<i>editor</i>');

	pg_assert_contains('<details class="pg-sub-fold" id="additional_robots_content_fold">', $fold, 'a folded sub-row the robots button opens');
	pg_assert_contains('<span class="pg-sub-fold-name">Additional robots.txt Content</span><span class="pg-sub-fold-state">2 lines</span>', $fold, 'its name and state');
	pg_assert_contains('<label for="additional_robots_content" class="visually-hidden">Additional robots.txt Content</label>', $fold, 'the field keeps its label');
	pg_assert_contains('<textarea name="additional_robots_content" id="additional_robots_content" class="form-control">User-agent: *' . "\n" . 'Disallow: /</textarea><i>editor</i>', $fold, 'the field, then its editor');
	pg_assert_false(strpos($fold, ' open') !== false, 'folded');

	$empty = pg_seo_settings_code_fold('x', 'A & B', '<b>');
	pg_assert_contains('A &amp; B', $empty, 'the name escaped');
	pg_assert_contains('&lt;b&gt;</textarea>', $empty, 'the value escaped');
}

function test_settings_seo_open_switch_group_swatch()
{
	$on = pg_seo_settings_switch('llms_txt', true, 'Publish llms.txt', 'A short guide.');

	pg_assert_contains('<input type="checkbox" class="pg-switch" value="1" checked="checked" id="llms_txt" name="llms_txt" aria-describedby="llms_txt_help"/>', $on, 'a pg-switch posting 1 under its name');
	pg_assert_contains('<p class="pg-field-help pg-text-meta fg-secondary mb-0" id="llms_txt_help">A short guide.</p>', $on, 'one line of help tied to it');

	$off = pg_seo_settings_switch('share_card', false, 'Share card');
	pg_assert_false(strpos($off, 'checked') !== false, 'off');
	pg_assert_false(strpos($off, 'aria-describedby') !== false, 'no help, no tie');

	pg_assert_contains('<div id="pgsub-app" class="col-12"><h3 class="pg-group-label mb-0">Installed Application</h3></div>', pg_seo_settings_group('Installed Application', 'pgsub-app'), 'a group keeps its anchor');
	pg_assert_contains('<div class="col-12"><h3 class="pg-group-label mb-0">IndexNow</h3></div>', pg_seo_settings_group('IndexNow'), 'a group with none');

	$swatch = pg_seo_settings_swatch('share_card_background', 'Card Background', '#ffffff');
	pg_assert_contains('<input type="color" name="share_card_background" id="share_card_background" class="form-control form-control-color pg-seo-swatch" value="#ffffff"', $swatch, 'the colour field keeps its name and value');
	pg_assert_contains('>#FFFFFF</span>', $swatch, 'its value beside it');
	pg_assert_contains('class="col-12 md:col-6"', $swatch, 'two a row from 768 px');
}

// The pane: no old switch, no popover, the code fields folded, the link at
// the end of Search engines, and every name the save reads still posted.
function test_settings_seo_open_pane()
{
	$seo = settings_seo_open_test_source('includes/settings/seo.php');
	$prep = settings_seo_open_test_source('includes/settings/prep.php');
	$prep_seo = substr($prep, strpos($prep, '// ── SEO card: share-image pickers'), strpos($prep, '$waf_verify_bots_checked') - strpos($prep, '// ── SEO card: share-image pickers'));
	$prep_waf = substr($prep, strpos($prep, '$output_waf_ai_block = '), strpos($prep, '$waf_mode_monitor_checked') - strpos($prep, '$output_waf_ai_block = '));

	foreach (array('seo.php' => $seo, 'prep.php SEO blocks' => $prep_seo, 'prep.php AI block' => $prep_waf) as $where => $source) {
		pg_assert_false(strpos($source, '<div class="switch">') !== false, $where . ': no old switch');
		pg_assert_false(strpos($source, 'popover') !== false, $where . ': no popover');
		pg_assert_false(strpos($source, '<h6') !== false, $where . ': group labels as the helper draws them');
	}

	pg_assert_contains("pg_seo_settings_code_fold('additional_sitemap_content'", $seo, 'the sitemap field folded');
	pg_assert_contains("pg_seo_settings_code_fold('additional_robots_content'", $seo, 'the robots field folded');
	pg_assert_contains('document.getElementById("additional_robots_content_fold")', $seo, 'Block All Search Engines opens the fold');
	pg_assert_true(strpos($seo, 'search_audits.php') > strpos($seo, 'id="pgsub-indexnow"'), 'Search and audits after IndexNow, at the row\'s end');
	pg_assert_contains('connections-row', $seo, 'IndexNow as a connect row');

	$names = array();
	foreach (array($seo, $prep_seo, $prep_waf) as $source) {
		preg_match_all('/\bname="([a-z0-9_]+)"/', $source, $match);
		preg_match_all("/pg_seo_settings_(?:switch|code_fold|swatch)\\('([a-z0-9_]+)'/", $source, $helper);
		$names = array_merge($names, $match[1], $helper[1]);
	}

	foreach (array('title', 'meta_description', 'additional_sitemap_content', 'additional_robots_content', 'max_image_preview_large', 'main_host_redirect',
		'share_card', 'share_card_background', 'share_card_color', 'strutured_data', 'custom_jsonld', 'merchant_country', 'merchant_shipping_rate',
		'merchant_transit_days_min', 'merchant_transit_days_max', 'merchant_return_days', 'merchant_return_fees',
		'robots_ai_rules', 'robots_ai_training', 'llms_txt', 'additional_llms_content', 'waf_allow_ai_fetchers', 'waf_allow_ai_search', 'waf_refresh_ranges') as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' still posted');
	}
}
