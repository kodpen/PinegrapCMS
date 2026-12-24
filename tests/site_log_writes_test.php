<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for Site Log lines on actions that change data: the two order
 * exports, every Cloudflare Tools action and the Site Log's own Delete
 * buttons write a translated line on their success path only.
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

function site_log_writes_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

/**
 * The text between the first $start after $from and the first $end after it.
 */
function site_log_writes_slice($source, $start, $end, $from = 0)
{
	$a = strpos($source, $start, $from);
	if ($a === false) {
		return '';
	}
	$b = strpos($source, $end, $a + strlen($start));
	return ($b === false) ? substr($source, $a) : substr($source, $a, $b - $a);
}

// Both exports count the orders the UPDATE changed and the card data cleared,
// and write the lines after the loop, never one per order. They do it through
// pg_order_export_done(), once.
function test_site_log_writes_order_exports()
{
	$source = site_log_writes_source('includes/fn/order_export.php');
	pg_assert_same(1, substr_count($source, 'pg_order_export_done(pg_order_export_marked($marks));'), 'one place for the multiple files and the single file export');
	pg_assert_same(0, substr_count($source, 'order(s) were exported.'), 'no line of their own');

	$block = site_log_writes_slice(site_log_writes_source('includes/fn/order_status.php'), 'function pg_order_export_done(', "\n}\n");

	pg_assert_true($block !== '', 'the function is found');
	pg_assert_true((bool) preg_match('/mysqli_affected_rows\(db::\$con\) > 0\)\s*\{\s*\$exported\+\+;/', $block), 'counts the orders the UPDATE changed');
	pg_assert_true((bool) preg_match('/if \(pg_order_card_data_clear\(\$order\[\'id\'\]\)\) \{\s*\$cleared\+\+;/', $block), 'counts the card data cleared');
	pg_assert_contains("'{var:1} order(s) were exported.'", $block, 'export line');
	pg_assert_contains("'Card data was removed from {var:1} order(s).'", $block, 'card data line');
	pg_assert_same(2, substr_count($block, 'log_activity(lang('), 'two lines');
	pg_assert_true(strpos($block, 'log_activity(') > strpos($block, 'catch (Throwable'), 'after the loop');
}

// Each Cloudflare action logs inside its success branch, next to its notice.
function test_site_log_writes_cloudflare_actions()
{
	$source = site_log_writes_source('cloudflare.php');

	$notices = array(
		"'Record added successfully.'",
		"'Record updated successfully.'",
		"'Record deleted successfully.'",
		"'Cloudflare development mode updated to {var:1}.'",
		"'Under Attack Mode updated to {var:1}.'",
		"'Always Use HTTPS updated to {var:1}.'",
		"'Cache successfully purged.'",
		"'The cache rule was written. Check it through Cloudflare in a minute.'",
	);

	foreach ($notices as $notice) {
		$at = strpos($source, $notice);
		pg_assert_true($at !== false, $notice . ' notice found');
		$else = strrpos(substr($source, 0, (int) $at), '} else {');
		$branch = site_log_writes_slice($source, '} else {', "\n        }", (int) $else);
		pg_assert_contains('log_activity(lang(', $branch, $notice . ' branch writes a line');
	}

	// Eight actions above; the edge check writes its lines in the shared
	// self-test (pg_image_vary_test_run()), which the button calls.
	pg_assert_same(8, substr_count($source, 'log_activity(lang('), 'one line per action, none on failure');
	pg_assert_contains('pg_image_vary_test_run($_SESSION[\'sessionusername\'])', $source, 'the edge check logs as the signed-in user');
	pg_assert_same(3, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image_vary_check.php'), 'log_activity(lang('), 'the self-test: passed, taken back, original');

	// A deleted record is named by its type and name, read before the DELETE.
	$delete = site_log_writes_slice($source, "if (\$action === 'delete_record') {", "// Development Mode toggle");
	$get = strpos($delete, "cf_request('GET'");
	$del = strpos($delete, "cf_request('DELETE'");
	pg_assert_true(($get !== false) && ($del !== false) && ($get < $del), 'the record is read before it is deleted');
}

// The Site Log's own Delete buttons leave a line after the delete.
function test_site_log_writes_site_log_deletes()
{
	$source = site_log_writes_source('view_log.php');

	$site = site_log_writes_slice($source, "isset(\$_POST['delete_all_site_logs']) && (MASS_DELETION === true)", "No site log were deleted");
	$delete = strpos($site, 'DELETE FROM log');
	$line = strpos($site, "log_activity(lang(array(\n                'string' => '{var:1} site log(s) were deleted.'");
	pg_assert_true(($delete !== false) && ($line !== false) && ($delete < $line), 'site logs: line written after the DELETE');

	$errors = site_log_writes_slice($source, "isset(\$_POST['delete_all_error_logs'])", "No error_log files were deleted.");
	$unlink = strrpos($errors, '@unlink(');
	$line = strpos($errors, "log_activity(lang(array('string' => '{var:1} error_log file(s) deleted.'");
	pg_assert_true(($unlink !== false) && ($line !== false) && ($unlink < $line), 'error logs: line written after the unlink loop');
}
