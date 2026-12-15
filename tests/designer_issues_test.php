<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Check for issues" window's shape (assets/js/
 * pg_design_issues.js): each page's Publish check findings gathered into
 * the window's groups over the whole design, their counts and order, a
 * check that could not run kept apart, and the group shown at opening.
 * The script runs under Node; on a machine without Node the runs are
 * skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The decoded JSON `$expr` prints after the script is loaded; null without
// Node.
function designer_issues_test_eval($expr)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsdiss');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_design_issues.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Two pages' findings in the shape PgPublishFindings gives them.
function designer_issues_test_pages()
{
	return '[{ key: "p1", name: "Home", found: ['
		. '{ id: "a", group: "a11y", level: "look", code: "img_alt" },'
		. '{ id: "b", group: "links", level: "block", code: "link_broken" },'
		. '{ id: "c", group: "weight", level: "look", code: "img_no_size" },'
		. '{ id: "d", group: "seo", level: "failed", code: "seo_failed" }'
		. '] }, { key: "p2", name: "About", found: ['
		. '{ id: "e", group: "content", level: "look", code: "sample_text" },'
		. '{ id: "f", group: "a11y", level: "block", code: "a11y_page_title" },'
		. '{ id: "g", group: "links", level: "look", code: "link_empty" }'
		. '] }, { key: "p3", name: "Contact", found: null }]';
}

// The window's groups, in order; the Publish check's groups map onto them,
// Weight and Content together under "Before publishing".
function test_designer_issues_groups()
{
	$got = designer_issues_test_eval('[PgDesignIssues.groups(), ["a11y", "links", "seo", "weight", "content", "other"].map(function (g) {'
		. ' return PgDesignIssues.groupOf({ group: g }); })]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('html', 'links', 'seo', 'publish'), $got[0]);
	pg_assert_same(array('html', 'links', 'seo', 'publish', 'publish', 'publish'), $got[1]);
}

// Every page's findings in one list: by group, blocking first, then the
// pages' order; counts per group; a failed check named per group, not
// counted; a page that could not be checked listed apart.
function test_designer_issues_gather()
{
	$got = designer_issues_test_eval('PgDesignIssues.gather(' . designer_issues_test_pages() . ')');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('f', 'a', 'b', 'g', 'c', 'e'), array_map(function ($r) { return $r['finding']['id']; }, $got['rows']));
	pg_assert_same(array('html', 'p2', 'About', 'block'), array($got['rows'][0]['group'], $got['rows'][0]['key'], $got['rows'][0]['page'], $got['rows'][0]['level']));
	pg_assert_same(array('html' => 2, 'links' => 2, 'seo' => 0, 'publish' => 2), $got['counts']);
	pg_assert_same(6, $got['total']);
	pg_assert_same(2, $got['blocking']);
	pg_assert_same(array('html' => array(), 'links' => array(), 'seo' => array('Home'), 'publish' => array()), $got['failed']);
	pg_assert_same(array('Contact'), $got['unchecked']);
	pg_assert_same(2, $got['checked']);
}

// Nothing found anywhere: empty rows and zero counts.
function test_designer_issues_gather_empty()
{
	$got = designer_issues_test_eval('PgDesignIssues.gather([{ key: "p1", name: "Home", found: [] }, null])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got['rows']);
	pg_assert_same(0, $got['total']);
	pg_assert_same(array(), $got['unchecked']);
	pg_assert_same(1, $got['checked']);
}

// The group shown: the one asked for when it has something, else the first
// with findings, else the first with a failed check, else the first.
function test_designer_issues_pick()
{
	$got = designer_issues_test_eval('(function () { var s = PgDesignIssues.gather(' . designer_issues_test_pages() . ');'
		. ' var none = PgDesignIssues.gather([]);'
		. ' var failed = PgDesignIssues.gather([{ key: "p", name: "P", found: [{ id: "x", group: "seo", level: "failed" }] }]);'
		. ' return [PgDesignIssues.pick(s, "links"), PgDesignIssues.pick(s, "seo"), PgDesignIssues.pick(s, ""),'
		. ' PgDesignIssues.pick(none, "links"), PgDesignIssues.pick(failed, ""), PgDesignIssues.inGroup(s, "links").map(function (r) { return r.finding.id; })]; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('links', 'seo', 'html', 'html', 'seo', array('b', 'g')), $got);
}
