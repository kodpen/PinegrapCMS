<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for names with ı, İ, ş, ğ, ü, ö, ç in searches typed without the
 * marks or in the other case, and in lists put in order: the Workspace
 * pickers, the assistant's row search, the visitor report's groups, the
 * catalog page and the panel's filter boxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');

function turkish_letters_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The text from $from up to and with the first $to after it.
function turkish_letters_test_cut($source, $from, $to)
{
	$start = strpos($source, $from);

	if ($start === false) {
		return '';
	}

	$end = strpos($source, $to, $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start + strlen($to));
}

// What a script prints as JSON, or null where Node does not run.
function turkish_letters_test_node($script)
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

	$file = tempnam(sys_get_temp_dir(), 'pgturkish');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// window with the two folds the files under test read, cut from their files.
function turkish_letters_test_window()
{
	$kit = turkish_letters_test_cut(turkish_letters_test_source('assets/js/workspace.js'), '    function foldText(value) {', "\n    }\n");
	$panel = turkish_letters_test_cut(turkish_letters_test_source('assets/js/backend.src.js'), 'window.pgFoldTR = function (s) {', "\n};\n");

	pg_assert_true(($kit !== '') && ($panel !== ''), 'the folds are found');

	return "var window = {};\n" . $kit . $panel . "window.PGWsKit = { foldText: foldText };\n";
}

function test_turkish_letters_workspace_people_pickers()
{
	foreach (array('workspace_task_read.js', 'workspace_task_fields.js') as $file) {
		$source = turkish_letters_test_source('assets/js/' . $file);
		$words = turkish_letters_test_cut($source, 'var words = window.PGWsKit', ';');
		$test = turkish_letters_test_cut($source, 'if (words && ', '{');
		pg_assert_true(($words !== '') && ($test !== ''), $file);

		$found = turkish_letters_test_node(turkish_letters_test_window() . '
function finds(typed, name) {
	var search = { value: typed }, member = { name: name };
	' . $words . '
	' . $test . ' return false; }
	return true;
}
console.log(JSON.stringify([finds("irem", "İrem Kaya"), finds("sule", "Şule"), finds("ISIK", "Işık"), finds("ŞULE", "şule"), finds("Jürgen", "JÜRGEN"), finds("ali", "Veli Can")]));');

		if ($found !== null) {
			pg_assert_same(array(true, true, true, true, true, false), $found, $file);
		}
	}
}

function test_turkish_letters_workspace_chats_and_labels()
{
	$side = turkish_letters_test_source('assets/js/workspace_side.js');
	$finding = turkish_letters_test_cut($side, 'var finding = ', ';');
	$fits = turkish_letters_test_cut($side, 'function nameFits(name) {', "\n        }\n");
	$labels = turkish_letters_test_source('assets/js/workspace_task_labels.js');
	$lower = turkish_letters_test_cut($labels, 'var lower = ', 'var chosen');
	$filter = turkish_letters_test_cut($labels, 'var rows = groupRows(group[0], group[2]).filter(', "\n                });\n");
	pg_assert_true(($finding !== '') && ($fits !== '') && ($lower !== '') && ($filter !== ''), 'the parts are found');

	$found = turkish_letters_test_node(turkish_letters_test_window() . '
function chat(typed, name) { var talksOnly = true, state = { find: typed }; ' . $finding . $fits . ' return nameFits(name); }
function label(words, name) {
	var exact = false, group = ["team", "", [{ name: name }]];
	function groupRows(key, rows) { return rows; }
	' . $lower . ' = 0;
	' . $filter . '
	return [rows.length, exact];
}
console.log(JSON.stringify([chat("irem", "İrem"), chat("sule", "Şule"), chat("x", "Şule"), label("iade", "İADE"), label("sikayet", "Şikayet"), label("ışık", "IŞIK"), label("kir", "Kır")]));');

	if ($found !== null) {
		pg_assert_same(array(true, true, false, array(1, true), array(1, false), array(1, true), array(1, false)), $found);
	}
}

function test_turkish_letters_assistant_row_search()
{
	$cells = array('1' => 'Cam Şişe', '2' => array('Yıldız', 'İZMİR'));

	foreach (array('cam sise', 'ŞİŞE', 'YILDIZ', 'yildiz', 'izmir', 'İzmir') as $word) {
		pg_assert_true(ws_record_ai_cells_hold($cells, $word), $word);
	}

	pg_assert_false(ws_record_ai_cells_hold($cells, 'kase'));

	$columns = array(array('id' => 7, 'table_id' => 3, 'options' => json_encode(array('choices' => array(array('key' => 's1', 'label' => 'Hazır'))))));
	pg_assert_same(1, count(ws_record_ai_status_like($columns, 'HAZIR')), 'a status label in capitals');
	pg_assert_contains("ws_text_like_sql('cells', trim(\$try))", turkish_letters_test_source('includes/workspace/record_ai.php'));
}

function test_turkish_letters_visitor_report_groups()
{
	foreach (array(array('Şişli', 'SISLI'), array('İstanbul', 'istanbul'), array('Çanta ', 'canta'), array('Café', 'CAFE'), array('Straße', 'strasse')) as $pair) {
		pg_assert_same(pg_visitor_report_group_key($pair[0]), pg_visitor_report_group_key($pair[1]), $pair[0]);
	}

	pg_assert_true(pg_visitor_report_group_key('Kır') !== pg_visitor_report_group_key('Kir'), 'ı is a letter of its own in the collation');

	$names = array('Zarf', 'Çanta', 'jant', 'Bardak', 'ıslak', 'Şapka', 'izmir', 'Dolap');
	usort($names, 'pg_visitor_report_group_compare');
	pg_assert_same(array('Bardak', 'Çanta', 'Dolap', 'izmir', 'ıslak', 'jant', 'Şapka', 'Zarf'), $names);

	pg_assert_same(false, strpos(turkish_letters_test_source('view_visitor_report.php'), 'mb_strtolower(trim('));
}

function test_turkish_letters_catalog_order()
{
	$items = array();

	foreach (array('Zarf', 'Çanta', 'İğne', 'Bardak', 'Şapka', 'Dolap') as $name) {
		$items[] = array('name' => $name, 'sort_order' => '0');
	}

	$items[] = array('name' => 'Zil', 'sort_order' => '-1');
	$items[] = array('name' => 'Ayna', 'sort_order' => '10');
	$items[] = array('name' => 'Yay', 'sort_order' => '2');

	if (class_exists('Collator')) {
		pg_assert_same(array('Zil', 'Bardak', 'Çanta', 'Dolap', 'İğne', 'Şapka', 'Zarf', 'Yay', 'Ayna'), array_column(pg_catalog_browse_sort($items), 'name'));
	}

	pg_assert_same(array('1', '2'), array_column(pg_catalog_browse_sort(array(array('id' => '1', 'name' => 'A'), array('id' => '2', 'name' => 'A'))), 'id'), 'equal names keep their order');
	pg_assert_same(array(), pg_catalog_browse_sort(array()));
	pg_assert_same(false, strpos(turkish_letters_test_source('get_catalog.php'), 'array_multisort'));
}

function test_turkish_letters_panel_filter_boxes()
{
	$install = turkish_letters_test_cut(turkish_letters_test_source('assets/js/pg_install.js'), '    function foldText(text) {', "\n    }\n");
	pg_assert_true($install !== '', 'the installer has a fold');

	$found = turkish_letters_test_node($install . 'console.log(JSON.stringify([foldText("ÇİÇEK Işık"), foldText("Größe"), foldText("Café")]));');

	if ($found !== null) {
		pg_assert_same(array('cicek isik', 'große', 'café'), $found);
	}

	$chat = turkish_letters_test_cut(turkish_letters_test_source('assets/js/chat_backend.src.js'), '    function applyFilter() {', "\n    }\n");
	$found = turkish_letters_test_node(turkish_letters_test_window() . $chat . '
var document = { documentElement: { lang: "tr" } }, state = {};
function finds(typed, name) {
	var row = { getAttribute: function () { return name; } };
	state = { query: typed, listBody: { querySelectorAll: function (what) { return (what === "[data-pg-chat-search]") ? [row] : []; }, querySelector: function () { return null; } } };
	applyFilter();
	return !row.hidden;
}
console.log(JSON.stringify([finds("ISTANBUL", "İstanbul Ofis"), finds("sule", "Şule"), finds(" WILLIAM ", "William"), finds("ali", "Can")]));');

	if ($found !== null) {
		pg_assert_same(array(true, true, true, false), $found, 'chat');
	}

	foreach (array('assets/js/translations.js', 'assets/js/api_app_access.js', 'assets/js/pg_image_editor_data.js', 'includes/api/app_agent_view.php', 'includes/workspace/assistant_use.php') as $file) {
		pg_assert_contains('window.pgFoldTR', turkish_letters_test_source($file), $file);
		pg_assert_same(false, strpos(turkish_letters_test_source($file), '.toLocaleLowerCase()'), $file);
	}
}
