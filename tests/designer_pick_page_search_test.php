<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the search of the Visual Page Editor's Select Page window (a
 * page of another design added as a tab, assets/js/style_designer.src.js):
 * which pages a typed search keeps, by name or title, with the Turkish i
 * letters read alike. The filter is cut out of the source and run under
 * Node; on a machine without Node those cases are skipped.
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

// The source of one function of the editor, from its header to the first
// line that closes a block at the function's indent; '' when it is not there.
function designer_pick_page_search_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n    }\n", $from);

	return ($to === false) ? '' : substr($source, $from, $to + 6 - $from);
}

// Runs $code after the filter; its `out` comes back decoded. Null without
// Node.
function designer_pick_page_search_run($code)
{
	$fn = designer_pick_page_search_function('_pgTabsPickRows');
	pg_assert_true($fn !== '', 'the editor has _pgTabsPickRows()');

	if ($fn === '' || !function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpick');
	file_put_contents($file, $fn . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A page whose name or title starts with a Turkish capital İ is found by a
// lower-case search: JavaScript lowers İ to i and a combining dot, so
// "ile" did not find "İletişim". The dotless ı reads as i, and the spaces
// typed around the words are not part of the search.
function test_designer_pick_page_search_turkish_i()
{
	$res = designer_pick_page_search_run(
		'var pages = [{ page_id: 3, page_name: "İletişim", page_title: "" }, { page_id: 4, page_name: "hakkimizda", page_title: "Hakkımızda" },'
		. ' { page_id: 5, page_name: "Ana Sayfa" }, { page_id: 6, page_name: "kampanya", page_title: "İndirimler" }];'
		. ' var names = function (q) { return _pgTabsPickRows(pages, q).map(function (p) { return p.page_id; }); };'
		. ' out = [names("ile"), names("İLETİŞİM"), names("ILETIŞIM"), names("hakkımız"), names("indirim"), names(" ana "), names(""), names("yok")];'
	);

	if ($res === null) {
		return;
	}

	pg_assert_same(array(3), $res[0], 'a lower-case search finds the name under its capital İ');
	pg_assert_same(array(3), $res[1], 'the name typed in Turkish capitals');
	pg_assert_same(array(3), $res[2], 'the name typed with a plain capital I');
	pg_assert_same(array(4), $res[3], 'a dotless ı in the search finds the title');
	pg_assert_same(array(6), $res[4], 'a title under a capital İ');
	pg_assert_same(array(5), $res[5], 'the spaces around the words are left out');
	pg_assert_same(array(3, 4, 5, 6), $res[6], 'an empty search keeps every page');
	pg_assert_same(array(), $res[7], 'a search nothing holds keeps none');
}
