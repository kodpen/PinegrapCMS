<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names a design template's pages open with
 * (pg_design_template_open_names() in includes/fn/designer.php): plain
 * letters in every panel language, one name a page, every link of a
 * template on one of its pages, and a site whose pages were made under the
 * names with accented letters.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

// Every shipped template read in each language, by one process a language
// (lang() speaks one a request), side by side. language => template id =>
// array('names' => key => name, 'dead' => page keys a link names that the
// template has no page for).
function _test_tpl_page_names_read($languages)
{
	$code = <<<'PHP'
<?php
error_reporting(E_ALL & ~E_DEPRECATED);
define('SOFTWARE_LANGUAGE', $argv[1]);
require $argv[2];
$out = array();
foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
	$tpl = _pg_tpl_include($file);
	if (!is_array($tpl) || empty($tpl['pages'])) continue;
	$names = pg_design_template_open_names($tpl['pages'], false, function () { return true; });
	$links = array();
	array_walk_recursive($tpl, function ($value) use (&$links) {
		if (is_string($value) && preg_match_all('/\{\{(?:page|tab|page_name):([a-z0-9_-]+)\}\}/', $value, $m)) $links += array_flip($m[1]);
	});
	$out[basename($file, '.php')] = array('names' => $names, 'dead' => array_keys(array_diff_key($links, $names)));
	unset($tpl);
}
echo "\n@@", json_encode($out);
PHP;
	$script = tempnam(sys_get_temp_dir(), 'pgtpl');
	file_put_contents($script, $code);
	$running = array();
	foreach ($languages as $language) {
		$pipes = array();
		$file = tempnam(sys_get_temp_dir(), 'pgtpl');
		$process = proc_open(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $script, $language, PG_FUNCTIONS_DIR . '/functions.php'))),
			array(1 => array('file', $file, 'w'), 2 => array('file', $file . '.err', 'w')), $pipes);
		$running[$language] = array($process, $file);
	}
	$out = array();
	foreach ($running as $language => $run) {
		if (is_resource($run[0])) proc_close($run[0]);
		$text = (string) file_get_contents($run[1]);
		$at = strrpos($text, '@@');
		$out[$language] = ($at === false) ? null : json_decode(substr($text, $at + 2), true);
		@unlink($run[1]);
		@unlink($run[1] . '.err');
	}
	@unlink($script);
	return $out;
}

function test_design_template_page_names_are_plain_in_every_language()
{
	$languages = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*') as $path) {
		$languages[basename($path, '.json')] = true;
	}
	$languages = array_keys($languages);
	pg_assert_contains('tr', $languages, 'the panel languages are found');

	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	foreach (_test_tpl_page_names_read($languages) as $language => $templates) {
		pg_assert_same(count($files), is_array($templates) ? count($templates) : 0, "$language: every template is read");
		foreach (is_array($templates) ? $templates : array() as $id => $read) {
			$odd = array_filter($read['names'], function ($name) { return !preg_match('/^[A-Za-z0-9][A-Za-z0-9-]*$/', $name); });
			pg_assert_same(array(), $odd, "$language, $id: every name in plain letters");
			pg_assert_same(count($read['names']), count(array_unique(array_map('strtolower', $read['names']))), "$language, $id: no two pages of one name");
			pg_assert_same(array(), $read['dead'], "$language, $id: every link is to a page of the template");
		}
	}
}

function test_design_template_page_names_plain_letters()
{
	foreach (array(
		'menü' => 'menu',
		'şimdi' => 'simdi',
		'événement' => 'evenement',
		'bilans de santé' => 'bilans-de-sante',
		'Größen' => 'Grossen',
		' iletisim ' => 'iletisim',
		'hakkimizda' => 'hakkimizda',
		'_Uye_Girisi[1]' => '_Uye_Girisi[1]',
		'galeri/yaz şenliği' => 'galeri/yaz-senligi',
		'меню' => 'menyu',
		'菜单' => '',
		'' => '',
	) as $given => $want) {
		pg_assert_same($want, pg_design_template_plain_name($given), "\"$given\"");
	}
	pg_assert_same('menu', pg_design_template_page_name(array('key' => 'menu', 'name' => '菜单')), 'a name no table can write falls back to the key');
	pg_assert_same('faq', pg_design_template_page_name(array('key' => 'faq')), 'no name');
	pg_assert_same('page', pg_design_template_page_name(array('key' => '', 'name' => array())), 'neither');
}

function test_design_template_page_names_are_numbered_and_kept_for_a_carried_design()
{
	$pages = array(
		array('key' => 'menu', 'name' => 'menü'),
		array('key' => 'card', 'name' => 'Menu'),
		array('key' => 'visit', 'name' => 'ziyaret'),
	);
	$free = function ($name) { return $name !== 'ziyaret'; };

	pg_assert_same(array('menu' => 'menu', 'card' => 'Menu-2', 'visit' => 'ziyaret-2'),
		pg_design_template_open_names($pages, false, $free), 'two names that meet in plain letters are told apart');
	pg_assert_same(array('menu' => 'menü', 'card' => 'Menu', 'visit' => 'ziyaret-2'),
		pg_design_template_open_names($pages, true, $free), 'a design carried from another site keeps its addresses');
	pg_assert_contains("'keep_names' => true", pg_test_function_source('pg_migration_import_design'), 'the Migration asks for that');
}

function test_design_template_page_names_replace_finds_the_pages_of_the_old_names()
{
	$tpl = array('pages' => array(
		array('key' => 'home', 'name' => 'anasayfa'),
		array('key' => 'menu', 'name' => 'menü'),
		array('key' => 'health', 'name' => 'bilans de santé'),
	));
	$names = pg_design_template_page_names($tpl, function () { return true; });
	$written = pg_design_template_written_names($tpl, $names);

	pg_assert_same(array('home' => 'anasayfa', 'menu' => 'menu', 'health' => 'bilans-de-sante'), $names, 'the names the tabs open with');
	pg_assert_same(array('menu' => 'menü', 'health' => 'bilans de santé'), $written, 'the names as written, where they differ');

	$found = pg_design_template_clashes($names, array(
		array('page_id' => 1, 'page_name' => 'Menü', 'page_home' => 'no'),
		array('page_id' => 2, 'page_name' => 'bilans de santé', 'page_home' => 'no'),
		array('page_id' => 3, 'page_name' => 'menu', 'page_home' => 'no'),
		array('page_id' => 4, 'page_name' => 'blog', 'page_home' => 'no'),
	), $written);
	pg_assert_same(array(1 => 'menu', 2 => 'health', 3 => 'menu'), array_column($found['pages'], 'key', 'page_id'), 'pages of the old and of the new names');

	$free = function () { return true; };
	$address = function ($name) { return '/' . encode_url_path($name); };
	$plan = pg_design_template_replace_plan(array(
		array('tab' => 'a', 'key' => 'menu', 'name' => 'menu-2'),
		array('tab' => 'b', 'key' => 'health', 'name' => 'bilans-de-sante'),
	), $names, $free, $address, $written);
	pg_assert_same(array('a' => 'menu'), $plan['names'], 'the numbered tab gets the plain name');
	pg_assert_same(array('/menu-2' => '/menu'), $plan['map'], 'and the links follow');

	// Tabs opened before the names were in plain letters.
	$plan = pg_design_template_replace_plan(array(
		array('tab' => 'a', 'key' => 'menu', 'name' => 'menü-2'),
		array('tab' => 'b', 'key' => 'health', 'name' => 'bilans de santé'),
	), $names, $free, $address, $written);
	pg_assert_same(array('a' => 'menü'), $plan['names'], 'a design already open keeps the names it opened with');
}

function test_design_template_page_names_gallery_finds_old_and_new_pages()
{
	$tpl = array('pages' => array(
		array('key' => 'menu', 'name' => 'menü'),
		array('key' => 'visit', 'name' => 'ziyaret'),
	));
	$ids = function ($rows) use ($tpl) {
		$list = array();
		foreach ($rows as $id => $name) $list[] = array('page_id' => $id, 'page_name' => $name);
		return array_map(function ($hit) { return $hit['id']; }, pg_sw_template_page_map_of($tpl, $list));
	};

	pg_assert_same(array('menu' => 5, 'visit' => 6), $ids(array(5 => 'menu', 6 => 'ziyaret-2')), 'a design opened now');
	pg_assert_same(array('menu' => 5, 'visit' => 6), $ids(array(5 => 'menü-2', 6 => 'ziyaret')), 'a design opened before');
}
