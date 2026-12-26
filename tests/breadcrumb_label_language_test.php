<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the label of a catalog widget's path (pg_sw_say_labels(),
 * includes/fn/widgets_parts.php): said in the page's language on a page in
 * another language and on a site with one, never a text to translate
 * (includes/translate/extract.php), so a page whose own texts are all
 * translated and reviewed is open to the search engines. A label written in
 * the designer stays as typed and is translated as every text of the page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');

// The saved page drawn in $language in a process of its own, which has the
// store the runner lacks; null where that cannot run.
function _breadcrumb_label_run($language)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) return null;
	$out = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/breadcrumb_label_run.php') . ' ' . escapeshellarg($language) . ' 2>&1', $out, $code);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(($code === 0) && is_array($answer), 'the page is drawn: ' . implode("\n", $out));
	return is_array($answer) ? $answer : null;
}

function test_breadcrumb_label_leaves_a_translated_page_open()
{
	foreach (array('de' => 'Breadcrumb', 'es' => 'Ruta de navegación', 'ar' => 'Breadcrumb') as $language => $label) {
		$page = _breadcrumb_label_run($language);
		if ($page === null) return;
		pg_assert_same($label, $page['stored']['label'], $language . ': said in the page\'s language');
		pg_assert_same(array('Mağazamız', 'Kart'), $page['stored']['texts'], $language . ': no text of the site');
		pg_assert_same(0, $page['stored']['missing'], $language . ': nothing missing');
		pg_assert_false($page['stored']['noindex'], $language . ': open to the search engines');
	}
}

function test_breadcrumb_label_of_the_designer_is_a_text_of_the_page()
{
	$page = _breadcrumb_label_run('es');
	if ($page === null) return;
	pg_assert_same('T:Neredesiniz', $page['own']['label'], 'translated');
	pg_assert_false($page['own']['noindex'], 'and open');
	pg_assert_same('Neredesiniz', $page['untranslated']['label'], 'as typed without a translation');
	pg_assert_same(1, $page['untranslated']['missing'], 'counted as missing');
	pg_assert_true($page['untranslated']['noindex'], 'and closed');
}

function test_breadcrumb_label_on_a_site_with_one_language()
{
	$page = _breadcrumb_label_run('');
	if ($page === null) return;
	pg_assert_same('Sayfa Yolu', $page['stored']['label'], 'the site\'s language');
	pg_assert_same('Neredesiniz', $page['own']['label'], 'the designer\'s own stays');
}

// Which navs are a catalog path: any other element keeps its label.
function test_breadcrumb_label_only_on_a_catalog_path()
{
	list($nav) = pg_sw_part_catalog_breadcrumb('mb-3');
	pg_assert_same(0, pg_sw_breadcrumb_label_at($nav), 'the part');

	$own = $nav;
	$own['props']['_attrs'][0]['value'] = 'Breadcrumb';
	pg_assert_same(-1, pg_sw_breadcrumb_label_at($own), 'a label with a capital was typed');

	$tag = $nav;
	$tag['props']['tag'] = 'div';
	pg_assert_same(-1, pg_sw_breadcrumb_label_at($tag), 'another element');

	$plain = $nav;
	$plain['children'] = array(array('type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Home'), 'children' => array()));
	pg_assert_same(-1, pg_sw_breadcrumb_label_at($plain), 'links written by hand');
	$json = json_encode(array('type' => 'root', 'props' => array(), 'children' => array($plain)));
	pg_assert_same($json, pg_sw_say_labels($json), 'and the tree comes back as it is');

	$section = $plain;
	$section['props']['_bindings'] = array('section' => 'breadcrumb');
	pg_assert_same(0, pg_sw_breadcrumb_label_at($section), 'a section binding not turned into the list yet');

	pg_assert_same(-1, pg_sw_breadcrumb_label_at(null), 'no node');
	pg_assert_same('', pg_sw_say_labels(''), 'no tree');
	pg_assert_same('{"breadcrumb"', pg_sw_say_labels('{"breadcrumb"'), 'broken JSON');
}

// The one door every render of a widget passes says the label.
function test_breadcrumb_label_said_at_the_widget_door()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains('= pg_sw_say_labels(pg_sw_default_parts_apply(', $source, 'after the default parts');
}
