<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the legal check of a "Describe it" plan reads from the
 * site (pg_site_legal_site(), includes/fn/site_legal.php) and for the
 * checkout page a Terms Page is written to, run in a PHP process of its
 * own over a small stand-in for the page and checkout tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $body over the tables $data: `page` (id => name, folder), `express`
 * and `preview` (list of page id, terms page id), `bin` (folder ids) and
 * `kvkk` (the page set). Null when this host runs no process.
 */
function _site_legal_site_run($data, $body)
{
	if (!function_exists('exec') || !function_exists('proc_open')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglegal');
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
$GLOBALS['t'] = json_decode($argv[2], true);
$GLOBALS['sql'] = array();
define('ECOMMERCE_KVKK_PAGE_ID', isset($t['kvkk']) ? $t['kvkk'] : 0);

function lang($text) { return $text; }
function e($v) { return addslashes((string) $v); }
function pg_schema_has() { return true; }
function pg_recycle_bin_folder_ids() { return $GLOBALS['t']['bin']; }
function pg_designer_not_binned_sql_for($ids, $column) { return $ids ? " AND $column NOT IN (" . implode(',', $ids) . ")" : ''; }
function pg_recycle_page_binned($id) { $p = $GLOBALS['t']['page']; return isset($p[$id]) && in_array($p[$id][1], $GLOBALS['t']['bin'], true); }
function get_page_name($id) { $p = $GLOBALS['t']['page']; return isset($p[$id]) ? $p[$id][0] : ''; }
function pg_express_order_page_row_add($id) { $GLOBALS['t']['express'][] = array($id, 0); }
function db($sql) { $GLOBALS['sql'][] = $sql; return true; }

// The pages outside the folders the statement names, by its LIMIT; a
// statement with LIKE takes the names holding one of its words, those of
// its page ids first.
function db_items($sql)
{
	$out = array();
	$ids = preg_match('/page_id IN \(([\d,]+)\)/', $sql, $m) ? explode(',', $m[1]) : array();
	$out_of = preg_match('/page_folder NOT IN \(([\d,]+)\)/', $sql, $m) ? explode(',', $m[1]) : array();
	preg_match_all("/LIKE '%([^']*)%'/", $sql, $like);
	$pages = $GLOBALS['t']['page'];
	uasort($pages, function ($a, $b) { return strcasecmp($a[0], $b[0]); });
	foreach (array(true, false) as $first) {
		foreach ($pages as $id => $p) {
			$named = in_array((string) $id, $ids, true);
			$takes = !$like[1];
			foreach ($like[1] as $w) {
				$takes = $takes || preg_match('/' . str_replace('%', '.*', $w) . '/i', $p[0]);
			}
			if ($named === $first && ($named || $takes) && !in_array((string) $p[1], $out_of, true)) {
				$out[] = array('page_id' => $id, 'page_name' => $p[0]);
			}
		}
	}
	return array_slice($out, 0, preg_match('/LIMIT (\d+)/', $sql, $m) ? (int) $m[1] : null);
}

// The first checkout row: with JOIN only one whose page is there, outside
// the folders named; with p. its Terms Page too.
function db_value($sql)
{
	$t = $GLOBALS['t'];
	$out_of = preg_match('/NOT IN \(([\d,]+)\)/', $sql, $m) ? explode(',', $m[1]) : array();
	$live = function ($id) use ($t, $out_of) { return isset($t['page'][$id]) && !in_array((string) $t['page'][$id][1], $out_of, true); };
	foreach ($t[strpos($sql, 'express_order_pages') !== false ? 'express' : 'preview'] as $r) {
		if (preg_match("/page_id = '(\d+)'/", $sql, $m) && (int) $m[1] !== $r[0]) continue;
		if (strpos($sql, 'terms_page_id > 0') !== false && !$r[1]) continue;
		if (strpos($sql, 'JOIN page c') !== false && !$live($r[0])) continue;
		if (strpos($sql, 'JOIN page p') !== false && !$live($r[1])) continue;
		if (strpos($sql, 'COUNT(') !== false) return 1;
		return preg_match('/SELECT (t\.)?terms_page_id/', $sql) ? $r[1] : $r[0];
	}
	return strpos($sql, 'COUNT(') !== false ? 0 : null;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php';
PHP;

	file_put_contents($file, "<?php\nini_set('memory_limit', '256M');\n" . $script . "\necho json_encode(call_user_func(function () {\n" . $body . "\n}));\n");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' '
		. escapeshellarg(json_encode($data + array('page' => array(), 'express' => array(), 'preview' => array(), 'bin' => array()))) . ' 2>&1', $lines);
	@unlink($file);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true($out !== null, 'the process answered: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

// A page in the Recycle Bin is not on the site: it is neither found by its
// name nor by a setting, nor listed for "It is at…".
function test_site_legal_site_leaves_out_the_bin()
{
	$out = _site_legal_site_run(array(
		'page'    => array(3 => array('about', 1), 4 => array('pgbin_4_privacy-policy', 9), 5 => array('pgbin_5_kvkk', 9), 6 => array('pgbin_6_terms', 9), 7 => array('checkout', 1), 8 => array('sales-terms', 1), 10 => array('pgbin_10_checkout', 9)),
		'express' => array(array(7, 6), array(10, 8)),
		'bin'     => array(9),
		'kvkk'    => 5,
	), '$s = pg_site_legal_site(); $out = array("pages" => array_keys($s["pages"]), "terms" => $s["terms"], "rows" => array());
	foreach (pg_site_legal_rows(array("data" => true, "shop" => true), $s) as $r) { $out["rows"][$r["key"]] = $r["status"]; }
	return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(3, 7, 8), $out['pages'], 'only the pages outside the bin');
	pg_assert_same('missing', $out['rows']['privacy'], 'a policy in the bin is not a policy');
	pg_assert_same('missing', $out['rows']['kvkk'], 'the page set is in the bin');
	pg_assert_same(0, $out['terms'], 'a Terms Page in the bin, and one of a checkout in the bin, do not count');
	pg_assert_same('missing', $out['rows']['terms']);
}

// The settings are not pointed at a page in the bin, and the Terms Page
// goes to a checkout page that is on the site.
function test_site_legal_setup_leaves_out_the_bin()
{
	$out = _site_legal_site_run(array(
		'page'    => array(5 => array('pgbin_5_kvkk', 9), 7 => array('checkout', 1), 8 => array('sales-terms', 1), 2 => array('pgbin_2_checkout', 9)),
		'express' => array(array(1, 0), array(2, 0), array(7, 0)),
		'bin'     => array(9),
	), '$items = pg_site_legal_settings_setup(array(array("key" => "kvkk", "page" => 5, "on" => 0), array("key" => "terms", "page" => 8, "on" => 0)), array());
	return array("sql" => $GLOBALS["sql"], "keys" => array_column($items, "key"), "on" => pg_site_legal_checkout_page(2));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array("UPDATE express_order_pages SET terms_page_id = '8' WHERE page_id = '7'"), $out['sql'], 'no KVKK write, and the first checkout page still on the site');
	pg_assert_same(array('terms'), $out['keys']);
	pg_assert_same(array('table' => 'express_order_pages', 'id' => 7), $out['on'], 'a checkout page binned since the run gives way to the site\'s');
}

// A site of more pages than the picker lists: the page a setting names and a
// page named after an item are read all the same, so the owner's own KVKK
// page is not called missing (and written over by "Make it in this design").
function test_site_legal_site_reads_past_the_picker()
{
	$out = _site_legal_site_run(array('kvkk' => 9001, 'express' => array(array(9004, 9002))),
		'for ($i = 1; $i <= 600; $i++) { $GLOBALS["t"]["page"][$i] = array(sprintf("blog-%04d", $i), 1); }
	$GLOBALS["t"]["page"] += array(9001 => array("data-notice", 1), 9002 => array("our-sale-rules", 1), 9003 => array("privacy-policy", 1), 9004 => array("order", 1), 9005 => array("wholesale", 1));
	$s = pg_site_legal_site();
	$out = array("count" => count($s["pages"]), "last" => array_slice(array_values($s["pages"]), -3));
	foreach (pg_site_legal_rows(array("data" => true, "shop" => true), $s) as $r) { $out["rows"][$r["key"]] = $r["page"] ? $r["page"]["id"] : 0; }
	return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same(9001, $out['rows']['kvkk'], 'the KVKK page set in the settings');
	pg_assert_same(9002, $out['rows']['terms'], 'the checkout\'s Terms Page');
	pg_assert_same(9003, $out['rows']['privacy'], 'a page recognised by its name');
	pg_assert_same(503, $out['count'], 'the picker\'s pages and those three');
	pg_assert_same(array('data-notice', 'our-sale-rules', 'privacy-policy'), $out['last'], 'in name order');
}

// The save reads what the settings point at now: a live page chosen since the
// plan stays, one in the bin or the same page gives way.
function test_site_legal_setup_reads_the_settings_again()
{
	$data = array(
		'page'    => array(3 => array('our-notice', 1), 5 => array('kvkk', 1), 6 => array('our-terms', 1), 7 => array('checkout', 1), 8 => array('sales-terms', 1), 9 => array('pgbin_9_old', 9)),
		'express' => array(array(7, 6)),
		'bin'     => array(9),
		'kvkk'    => 3,
	);
	$body = '$items = pg_site_legal_settings_setup(array(array("key" => "kvkk", "page" => 5, "on" => 0), array("key" => "terms", "page" => 8, "on" => 0)), array());
	return array("sql" => count($GLOBALS["sql"]), "tone" => array_column($items, "tone", "key"));';
	$out = _site_legal_site_run($data, $body);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('sql' => 0, 'tone' => array('kvkk' => 'warning', 'terms' => 'warning')), $out, 'both chosen since: both kept and said');
	pg_assert_same(2, _site_legal_site_run(array('kvkk' => 9, 'express' => array(array(7, 9))) + $data, $body)['sql'], 'pages in the bin give way');
	pg_assert_same(2, _site_legal_site_run(array('kvkk' => 5, 'express' => array(array(7, 8))) + $data, $body)['sql'], 'the same pages are written again');
}
