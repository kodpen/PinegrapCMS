<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one page's findings of the SEO link graph
 * (pg_seo_link_graph_findings(), includes/fn/link_resolve.php): an orphan is
 * a page nothing links to, but the home page is reached by the site's own
 * address and is never one; a page more than three clicks from it is deep.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function seo_link_graph_findings_test_severities()
{
	return array('orphan_page' => 'warning', 'depth_too_deep' => 'notice');
}

// A one-page site: the home page links only to itself.
function test_seo_link_graph_findings_home_page_is_never_an_orphan()
{
	pg_assert_same(array(), pg_seo_link_graph_findings(1, array(), array(1 => 0), 1, seo_link_graph_findings_test_severities()), 'the home page with no incoming link');

	$orphan = pg_seo_link_graph_findings(7, array(), array(1 => 0), 1, seo_link_graph_findings_test_severities());
	pg_assert_same(array('orphan_page'), array_keys($orphan), 'another page nothing links to');
	pg_assert_same('warning', $orphan['orphan_page']['severity']);
	pg_assert_same(1, $orphan['orphan_page']['occurrences']);
}

function test_seo_link_graph_findings_depth()
{
	$severities = seo_link_graph_findings_test_severities();

	pg_assert_same(array(), pg_seo_link_graph_findings(7, array(7 => 2), array(7 => 3), 1, $severities), 'three clicks');

	$deep = pg_seo_link_graph_findings(7, array(7 => 2), array(7 => 4), 1, $severities);
	pg_assert_same(array('depth_too_deep'), array_keys($deep), 'four clicks');
	pg_assert_same('4', $deep['depth_too_deep']['detail']);

	pg_assert_same(array(), pg_seo_link_graph_findings(7, array(7 => 1), array(), 1, $severities), 'linked but off the click path');
}
