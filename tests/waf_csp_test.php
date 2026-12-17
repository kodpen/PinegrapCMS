<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Content-Security-Policy header and its violation reports in
 * waf.php: reading both report body shapes browsers send, and finishing the
 * policy header line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/waf.php');

// The report-uri shape (application/csp-report): one report under csp-report.
function test_waf_csp_parse_report_uri_shape()
{
	$raw = json_encode(array('csp-report' => array(
		'document-uri'       => 'https://example.com/shop/item?id=4',
		'violated-directive' => 'script-src-elem',
		'effective-directive' => 'script-src-elem',
		'blocked-uri'        => 'https://www.googletagmanager.com/gtag/js?id=G-1',
	)));

	pg_assert_same(
		array(array('d' => 'script-src-elem', 'b' => 'https://www.googletagmanager.com', 'p' => '/shop/item')),
		waf_csp_report_parse($raw)
	);
}

// The Reporting API shape (application/reports+json): a list of reports, the
// violation in camelCase under body; other report types are left out.
function test_waf_csp_parse_reporting_api_shape()
{
	$raw = json_encode(array(
		array('type' => 'csp-violation', 'url' => 'https://example.com/a', 'body' => array(
			'documentURL'        => 'https://example.com/a',
			'effectiveDirective' => 'img-src',
			'blockedURL'         => 'http://tracker.example.net:8080/p.gif',
		)),
		array('type' => 'deprecation', 'body' => array('id' => 'x')),
		array('type' => 'csp-violation', 'body' => array(
			'documentURL'        => 'https://example.com/b',
			'effectiveDirective' => 'script-src-elem',
			'blockedURL'         => 'inline',
		)),
	));

	pg_assert_same(
		array(
			array('d' => 'img-src', 'b' => 'http://tracker.example.net:8080', 'p' => '/a'),
			array('d' => 'script-src-elem', 'b' => 'inline', 'p' => '/b'),
		),
		waf_csp_report_parse($raw)
	);
}

// Bodies that are not a report record nothing.
function test_waf_csp_parse_refuses_non_reports()
{
	pg_assert_same(array(), waf_csp_report_parse(''));
	pg_assert_same(array(), waf_csp_report_parse('not json'));
	pg_assert_same(array(), waf_csp_report_parse('"text"'));
	pg_assert_same(array(), waf_csp_report_parse(json_encode(array('csp-report' => array('blocked-uri' => 'inline')))));
	pg_assert_same(array(), waf_csp_report_parse(json_encode(array(array('type' => 'csp-violation', 'body' => 'x')))));
}

// A Reporting API batch is read up to its cap, never in full.
function test_waf_csp_parse_caps_a_batch()
{
	$reports = array();

	for ($i = 0; $i < 50; $i++) {
		$reports[] = array('type' => 'csp-violation', 'body' => array('effectiveDirective' => 'img-src', 'blockedURL' => 'https://h' . $i . '.example'));
	}

	pg_assert_same(20, count(waf_csp_report_parse(json_encode($reports))));
}

// The report endpoint is added unless the policy has a report directive of
// its own; a source that merely contains the word does not count.
function test_waf_csp_finish_adds_report_uri()
{
	pg_assert_same(
		"default-src 'self'; connect-src https://report-uri.com; report-uri /pg/csp_report.php",
		waf_csp_policy_finish("default-src 'self'; connect-src https://report-uri.com;", '/pg/csp_report.php')
	);
	pg_assert_same(
		"default-src 'self'; report-uri https://x.report-uri.com/r",
		waf_csp_policy_finish("default-src 'self'; report-uri https://x.report-uri.com/r", '/pg/csp_report.php')
	);
	pg_assert_same(
		"Report-To csp; default-src 'self'",
		waf_csp_policy_finish("Report-To csp; default-src 'self'", '/pg/csp_report.php')
	);
	pg_assert_same("default-src 'self'", waf_csp_policy_finish("default-src 'self'", ''));
}

// Every control character of a stored policy becomes a space: a header is one
// line, and PHP drops a header that carries a NUL byte.
function test_waf_csp_finish_folds_control_characters()
{
	pg_assert_same(
		"default-src 'self'; img-src https:",
		waf_csp_policy_finish("default-src 'self';\r\n\timg-src\0https:", '')
	);
}

// A long field is cut without splitting a UTF-8 character, so the store
// still encodes.
function test_waf_csp_report_cut_keeps_utf8_whole()
{
	$cut = waf_csp_report_cut('/' . str_repeat('ğ', 100), 160);

	pg_assert_same(159, strlen($cut));
	pg_assert_true(is_string(json_encode($cut)));
	pg_assert_same('/abc', waf_csp_report_cut('/abc', 160));
}
