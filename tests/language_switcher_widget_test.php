<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Language Switcher system widget on a page in another
 * language: inside a navigation with "Smart active state" on, the row of the
 * language served is the current one (pg_apply_smart_active() compares a
 * link carrying hreflang by its language, never by its address), and the
 * names the widget prints are kept out of the language pass (translate="no"
 * stamped by _pg_sw_language_stamp_links(), honoured by
 * pg_tr_render_db_words()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

// A smart-active navigation holding a menu link to the page and a switcher
// whose rows link the page in English (the source) and Turkish, as the
// widget draws them before the page's last pass adds the language prefix
// to the other links.
function language_switcher_widget_test_nav($source_href, $target_href)
{
	return '<!--pg-active:begin--><ul class="navbar-nav">'
		. '<li class="nav-item"><a class="nav-link" href="' . $source_href . '">About</a></li>'
		. '<li class="nav-item"><div class="dropdown">'
		. '<button class="btn btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown"><span translate="no">X</span></button>'
		. '<ul class="dropdown-menu">'
		. '<li><a class="dropdown-item" href="' . $source_href . '" hreflang="en" lang="en" translate="no">English</a></li>'
		. '<li><a class="dropdown-item" href="' . $target_href . '" hreflang="tr" lang="tr" translate="no">Türkçe</a></li>'
		. '</ul></div></li></ul><!--pg-active:end-->';
}

// The navigation drawn in a separate PHP process, where the language
// directory of a page in Turkish (LANGUAGE_PATH) can be set: the runner's
// own constants are shared by every test.
function language_switcher_widget_test_drawn()
{
	static $drawn = null;

	if ($drawn !== null) {
		return $drawn;
	}

	$drawn = array();

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return $drawn;
	}

	$cases = array(
		'source'       => array('/about', array('page_name' => 'about', 'language' => 'en'), '/about', '/tr/about'),
		'target'       => array('/tr/about', array('page_name' => 'about', 'language' => 'tr'), '/about', '/tr/about'),
		'target_query' => array('/tr/about?x=1', array('page_name' => 'about', 'language' => 'tr'), '/about?x=1', '/tr/about?x=1'),
		'target_home'  => array('/tr/', array('page_name' => 'index', 'home' => true, 'language' => 'tr'), '/', '/tr/'),
	);

	foreach ($cases as $key => $case) {
		$cases[$key][2] = language_switcher_widget_test_nav($case[2], $case[3]);
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglangsw');

	if ($file === false) {
		return $drawn;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('PATH', '/');\n"
		. "define('LANGUAGE_PATH', '/tr/');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$cases = ' . var_export($cases, true) . ";\n"
		. "\$out = array();\n"
		. "foreach (\$cases as \$key => \$case) {\n"
		. "    \$_SERVER['REQUEST_URI'] = \$case[0];\n"
		. "    \$out[\$key] = pg_apply_smart_active(\$case[2], \$case[1]);\n"
		. "}\n"
		. "echo json_encode(\$out);\n");

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'drawn: ' . implode("\n", array_slice($out, 0, 8)));
	$decoded = json_decode(implode("\n", $out), true);
	$drawn = is_array($decoded) ? $decoded : array();

	return $drawn;
}

// The languages marked current in a drawn navigation, by hreflang.
function language_switcher_widget_test_current($html)
{
	preg_match_all('~<a class="dropdown-item active" href="[^"]*" hreflang="([a-z]+)"[^>]*aria-current="page"~', (string) $html, $m);

	return $m[1];
}

function language_switcher_widget_test_case($key, $current)
{
	$drawn = language_switcher_widget_test_drawn();

	if (!pg_assert_true(isset($drawn[$key]), $key . ': drawn')) {
		return;
	}

	$html = $drawn[$key];

	pg_assert_same(array($current), language_switcher_widget_test_current($html), $key . ': the row of the language served is the current one');
	pg_assert_same(1, substr_count($html, 'aria-current="page"') - 1, $key . ': one other link is current, the menu link to the page');
	pg_assert_contains('<a class="nav-link active" href="', $html, $key . ': the menu link to the page is still marked');
	pg_assert_contains('<button class="btn btn-sm dropdown-toggle" type="button"', $html, $key . ': the switcher button is not lit as a section');
}

function test_language_switcher_smart_active_source_page()
{
	language_switcher_widget_test_case('source', 'en');
}

function test_language_switcher_smart_active_target_page()
{
	language_switcher_widget_test_case('target', 'tr');
}

function test_language_switcher_smart_active_target_page_with_query()
{
	language_switcher_widget_test_case('target_query', 'tr');
}

function test_language_switcher_smart_active_target_home_page()
{
	language_switcher_widget_test_case('target_home', 'tr');
}

// A switcher row of a language other than the one served is never marked,
// even with no other candidate in the fragment.
function test_language_switcher_smart_active_unserved_language_not_marked()
{
	$html = '<!--pg-active:begin--><ul class="dropdown-menu"><li><a class="dropdown-item active" href="/" hreflang="en" aria-current="page">English</a></li></ul><!--pg-active:end-->';

	pg_assert_same('<ul class="dropdown-menu"><li><a class="dropdown-item" href="/" hreflang="en">English</a></li></ul>',
		pg_apply_smart_active($html, array('home' => true, 'language' => 'tr')));
}

// A lookup that knows the name of the source language in Turkish.
function language_switcher_widget_test_lookup($value, $formats)
{
	foreach ($formats as $format) {
		if (($format === 'text') && (pg_tr_normalize($value, 'text') === 'English')) {
			return array('İngilizce', 'text');
		}
	}

	return null;
}

function test_language_switcher_name_marked_kept_in_row()
{
	$row = '<li><a class="dropdown-item" href="/" hreflang="en" lang="en" translate="no">English</a></li>';

	pg_assert_same($row, pg_tr_render_db_words($row, 'language_switcher_widget_test_lookup'), 'a row inside an <li>');
}

function test_language_switcher_name_marked_kept_alone()
{
	$link = '<div class="x"><a class="dropdown-item" href="/" hreflang="en" lang="en" translate="no">English</a></div>';
	$span = '<button type="button"><i class="bi"></i><span translate="no">English</span></button>';

	pg_assert_same($link, pg_tr_render_db_words($link, 'language_switcher_widget_test_lookup'), 'a link alone');
	pg_assert_same($span, pg_tr_render_db_words($span, 'language_switcher_widget_test_lookup'), 'the button\'s name');
	pg_assert_same('<p><span class="notranslate"><b>English</b></span></p>', pg_tr_render_db_words('<p><span class="notranslate"><b>English</b></span></p>', 'language_switcher_widget_test_lookup'), 'notranslate marks its subtree');
}

// The lookup works on the same words when nothing marks them.
function test_language_switcher_name_unmarked_translated()
{
	pg_assert_same('<li><a href="/">İngilizce</a></li>', pg_tr_render_db_words('<li><a href="/">English</a></li>', 'language_switcher_widget_test_lookup'));
	pg_assert_same('<span>İngilizce</span>', pg_tr_render_db_words('<span>English</span>', 'language_switcher_widget_test_lookup'));
}

function test_language_switcher_hold_marked_round_trip()
{
	$html = '<p>A <span translate="no">b <span>c</span> d</span> e <img translate="no" src="x"> <div class="notranslate">f';
	$held = array();
	$out = pg_tr_hold_marked($html, $held);

	pg_assert_same('<p>A <!--pg-tr-held:0--> e <img translate="no" src="x"> <!--pg-tr-held:1-->', $out, 'nested same-name tags counted; void tag kept; unclosed holds the rest');
	pg_assert_same($html, pg_tr_release_marked($out, $held));
}

function test_language_switcher_stamps_names_translate_no()
{
	$tree = array('type' => 'root', 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'span', '_bindings' => array('text' => '__current_language_label'))),
		array('type' => 'semantic', 'props' => array('tag' => 'i')),
		array('type' => 'content', 'props' => array('_bindings' => array('href' => '__language_url', 'text' => '__language_label'),
			'_attrs' => array(array('name' => 'translate', 'value' => 'yes')))),
	));

	_pg_sw_language_stamp_links($tree);

	pg_assert_same(array(array('name' => 'translate', 'value' => 'no')), $tree['children'][0]['props']['_attrs'], 'the button\'s name');
	pg_assert_false(isset($tree['children'][1]['props']['_attrs']), 'an unbound element is left alone');
	pg_assert_same(array(
		array('name' => 'translate', 'value' => 'yes'),
		array('name' => 'hreflang', 'value' => '^^__language_code^^'),
		array('name' => 'lang', 'value' => '^^__language_code^^'),
	), $tree['children'][2]['props']['_attrs'], 'the operator\'s own translate attribute is kept');
}

// A switcher whose rows are drawn as buttons (EN | TR side by side): the
// served language's row keeps its marking, the other row loses the one its
// tokens set by hand.
function test_language_switcher_smart_active_button_rows()
{
	$html = '<!--pg-active:begin--><div class="btn-group">'
		. '<a class="btn btn-sm btn-outline-secondary active" href="/about" hreflang="en" aria-current="page">EN</a>'
		. '<a class="btn btn-sm btn-outline-secondary" href="/tr/about" hreflang="tr">TR</a>'
		. '</div><!--pg-active:end-->';

	pg_assert_same('<div class="btn-group">'
		. '<a class="btn btn-sm btn-outline-secondary" href="/about" hreflang="en">EN</a>'
		. '<a class="btn btn-sm btn-outline-secondary active" href="/tr/about" hreflang="tr" aria-current="page">TR</a>'
		. '</div>', pg_apply_smart_active($html, array('page_name' => 'about', 'language' => 'tr')));
}
