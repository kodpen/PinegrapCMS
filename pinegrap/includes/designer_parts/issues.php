<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designer part 'issues', read by pg_designer_part_files()
 * (includes/fn/output.php).
 *
 * The "Check for issues" window: every page's Publish check findings in
 * one window, by group, each with "Show". Its pure shape
 * (window.PgDesignIssues), then the part. Handed where the Publish check
 * is, whose part checks the pages.
 *
 * Memory: docs/memory/designer/designer-check-for-issues.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

return array(
	'sources' => array(
		'assets/js/pg_design_issues.js',
		'assets/js/style_designer_issues.js',
	),
	'when'    => 'publishcheck',
);
