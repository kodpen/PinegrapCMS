<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Translations screen's helpers in
 * includes/translate/screen.php: what a page answered the search engines as
 * the page list shows it, the places the texts that keep a page out come
 * from and their order, which records count toward a page's verdict (a
 * record view's, never a list's), and the text ids "keep as in the source
 * and approve" accepts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');

// A stored answer of 1 or 0; no row means the page was not drawn since.
function test_translations_screen_verdict_state()
{
	$verdicts = array(4 => 1, 7 => 0);

	pg_assert_same('indexed', pg_tr_screen_verdict_state($verdicts, 4), 'indexable');
	pg_assert_same('noindex', pg_tr_screen_verdict_state($verdicts, 7), 'kept out');
	pg_assert_same('unknown', pg_tr_screen_verdict_state($verdicts, 9), 'not drawn since');
	pg_assert_same('noindex', pg_tr_screen_verdict_state($verdicts, '7'), 'a page id as a string');
	pg_assert_same('unknown', pg_tr_screen_verdict_state(null, 4), 'no answers read');
	pg_assert_same('indexed', pg_tr_screen_verdict_state($verdicts, 4, false), 'own setting open');
}

// A page its own SEO setting closes is kept out in every language, whatever
// its translations: the stored answer is not read.
function test_translations_screen_verdict_state_own_noindex()
{
	$verdicts = array(4 => 1, 7 => 0);

	pg_assert_same('own_noindex', pg_tr_screen_verdict_state($verdicts, 4, true), 'stored 1');
	pg_assert_same('own_noindex', pg_tr_screen_verdict_state($verdicts, 7, true), 'stored 0');
	pg_assert_same('own_noindex', pg_tr_screen_verdict_state($verdicts, 9, true), 'no row');
	pg_assert_same('own_noindex', pg_tr_screen_verdict_state(null, 4, true), 'no answers read');
}

// "Keep as in the source" writes the source only when the incoming-text
// sanitizer would keep it as it is; otherwise nothing ('').
function test_translations_screen_accept_source_text()
{
	pg_assert_same('Plain name', pg_tr_accept_source_text('Plain name', 'text'), 'a plain name');
	pg_assert_same('Plain name', pg_tr_accept_source_text('  Plain   name ', 'text'), 'whitespace is normalised, not a change');
	pg_assert_same('', pg_tr_accept_source_text('Size <M>', 'text'), 'angle brackets would be stripped');
	pg_assert_same('', pg_tr_accept_source_text('Ali <ali@example.com>', 'text'), 'an address in brackets');
	pg_assert_same('', pg_tr_accept_source_text('A &amp; B', 'text'), 'an entity would be decoded');
	pg_assert_same('', pg_tr_accept_source_text('Note <!--pg-x-->', 'text'), 'a pipeline marker would be defused');
	pg_assert_same('A & B', pg_tr_accept_source_text('A & B', 'text'), 'a bare ampersand stays');
	pg_assert_same('<strong>Ok</strong>', pg_tr_accept_source_text('<strong>Ok</strong>', 'inline'), 'inline markup the editor allows');
	pg_assert_same('Fish & chips <em>now</em>', pg_tr_accept_source_text('Fish & chips <em>now</em>', 'inline'), 'an inline source in its stored form');
	pg_assert_same('', pg_tr_accept_source_text('   ', 'text'), 'an empty source');
}

// The page itself first, its title and description next, then what it
// places with the most texts first; equal counts by kind and name.
function test_translations_screen_reason_lines_order()
{
	$rows = array(
		array('owner_type' => 'menu', 'owner_id' => '3', 'count' => '2'),
		array('owner_type' => 'form_records', 'owner_id' => '44', 'count' => '112'),
		array('owner_type' => 'page_seo', 'owner_id' => '1', 'count' => '1'),
		array('owner_type' => 'shared', 'owner_id' => '12', 'count' => '2'),
		array('owner_type' => 'page', 'owner_id' => '1', 'count' => '3'),
	);
	$names = array('menu:3' => 'Main', 'form_records:44' => 'ARAÇLAR', 'shared:12' => 'Header');

	$lines = pg_tr_screen_reason_lines($rows, $names);

	pg_assert_same(array('page', 'page_seo', 'form_records', 'menu', 'shared'), array_column($lines, 'kind'), 'order');
	pg_assert_same(array('kind' => 'form_records', 'id' => 44, 'name' => 'ARAÇLAR', 'count' => 112), $lines[2], 'a line');
	pg_assert_same('', $lines[0]['name'], 'the page needs no name');
}

// Rows of the same place are added up; a place with nothing pending and a
// malformed row are left out.
function test_translations_screen_reason_lines_merge_and_skip()
{
	$lines = pg_tr_screen_reason_lines(array(
		array('owner_type' => 'shared', 'owner_id' => 5, 'count' => 2),
		array('owner_type' => 'shared', 'owner_id' => 5, 'count' => 3),
		array('owner_type' => 'menu', 'owner_id' => 1, 'count' => 0),
		array('count' => 4),
		'junk',
	));

	pg_assert_same(1, count($lines), 'one line');
	pg_assert_same(5, $lines[0]['count'], 'added up');
	pg_assert_same(array(), pg_tr_screen_reason_lines(null), 'nothing given');
}

// Positive whole numbers, each once; anything else is dropped, and more
// than the limit is refused as a whole.
function test_translations_screen_string_ids()
{
	pg_assert_same(array(3, 9, 12), pg_tr_screen_string_ids(array(3, '9', 3, '12')), 'numbers and numeric strings, once');
	pg_assert_same(array(5), pg_tr_screen_string_ids(array(0, -2, '1.5', 'x', '07a', null, array(1), 5.0, 5)), 'malformed ids dropped');
	pg_assert_same(array(), pg_tr_screen_string_ids('3,4'), 'not a list');
	pg_assert_same(array(), pg_tr_screen_string_ids(null), 'nothing given');
	pg_assert_same(array(1, 2), pg_tr_screen_string_ids(array(1, 2), 2), 'at the limit');
	pg_assert_same(array(), pg_tr_screen_string_ids(array(1, 2, 3), 2), 'over the limit');
	pg_assert_same(array(1), pg_tr_screen_string_ids(array(1, 1, 1), 1), 'repeats do not count against the limit');
}

// The forms whose records count toward a page's verdict: those a record
// view includes in the translation. A list's records never keep a page out.
function test_translations_screen_record_view_forms()
{
	$configs = array(
		'{"regionType":"form_item_view","custom_form_page_id":14,"translate_records":true}',
		'{"regionType":"form_list_view","custom_form_page_id":21,"translate_records":true}',
		'{"regionType":"blog_list","form_page_id":22,"translate_records":true}',
		'{"regionType":"form_item_view","custom_form_page_id":30}',
		'{"regionType":"form_item_view","form_page_id":14,"translate_records":1}',
		'not json',
		null,
	);

	pg_assert_same(array(14), pg_tr_record_view_forms($configs), 'record views that include their records, once');
	pg_assert_same(array(), pg_tr_record_view_forms(array()), 'no widgets');
}

// The texts of a list's records are left out of "Keeping pages out of
// search"; a record view's stay, as they keep the record's own page out.
function test_translations_screen_blocking_records_sql()
{
	pg_assert_same("u.owner_type <> 'form_records' AND u.owner_type <> 'campaign_profile'", pg_tr_screen_blocking_records_sql(array()), 'no record view');
	pg_assert_same("(u.owner_type <> 'form_records' OR u.owner_id IN (14,30)) AND u.owner_type <> 'campaign_profile'", pg_tr_screen_blocking_records_sql(array(14, '30', 14, 0, -2)), 'record views');
}

// The owners a page's "Why?" counts: a list page loses the records its list
// includes, a record view page keeps its form's.
function test_translations_screen_verdict_owners()
{
	$owners = array(array('page', 5), array('page_seo', 5), array('shared', 12), array('form_records', 21), array('form_records', 14), array('menu', 3));

	pg_assert_same(
		array(array('page', 5), array('page_seo', 5), array('shared', 12), array('form_records', 14), array('menu', 3)),
		pg_tr_verdict_owners($owners, array(14)),
		'the record view\'s form stays'
	);
	pg_assert_same(4, count(pg_tr_verdict_owners($owners, array())), 'a list page');
	pg_assert_same(array(), pg_tr_verdict_owners(null, array(14)), 'nothing given');
}

// Why a translation is flagged suspicious, as the row's Details says it: the
// source given back word for word, a length out of proportion, or else the
// neighbour's translation.
function test_translations_screen_suspicious_reason()
{
	$same = lang('The translation is the same as the source text.');
	$length = lang('The length of the translation is out of proportion to the source text.');

	pg_assert_same($same, pg_tr_screen_suspicious_reason('Ücretsiz kargo', 'Ücretsiz kargo'), 'given back as it was');
	pg_assert_same($same, pg_tr_screen_suspicious_reason('Evet', ' EVET '), 'case and spaces aside');
	pg_assert_same($length, pg_tr_screen_suspicious_reason('Evet', 'Yes, of course, we would be glad to help you with that'), 'too long');
	pg_assert_same($length, pg_tr_screen_suspicious_reason('Siparişler aynı gün kargoya verilir.', 'Yes'), 'too short');
	pg_assert_same(lang('This may be the translation of the text before or after it.'), pg_tr_screen_suspicious_reason('Konser Bileti', 'Sorry, this product is currently unavailable.'), 'of an ordinary length: the neighbour\'s');
}

// "Used in:": one line a place, a page's title and description folded into
// the page, pages first, each with its icon and the scope of the screen
// that lists its texts (none for a shared component or a menu).
function test_translations_screen_use_lines()
{
	$uses = array(
		array('owner_type' => 'menu', 'owner_id' => 3),
		array('owner_type' => 'page_seo', 'owner_id' => 5),
		array('owner_type' => 'shared', 'owner_id' => 12),
		array('owner_type' => 'page', 'owner_id' => 5),
		array('owner_type' => 'product', 'owner_id' => 8),
		array('owner_type' => 'page', 'owner_id' => 2),
		array('owner_type' => 'ui', 'owner_id' => 0),
		array('owner_type' => 'form_records', 'owner_id' => 14),
		array('owner_type' => 'file', 'owner_id' => 40),
		'not a row',
	);
	$names = array('page:5' => 'Gift baskets', 'page:2' => 'Home', 'menu:3' => 'Main', 'shared:12' => 'Footer', 'product:8' => 'Gift basket', 'form_records:14' => 'Orders', 'file:40' => 'new-year-banner');

	$lines = pg_tr_screen_use_lines($uses, $names);

	pg_assert_same(8, count($lines), 'one line a place');
	pg_assert_same(array('page', 5, 'Gift baskets'), array($lines[0]['kind'], $lines[0]['id'], $lines[0]['label']), 'pages first, by name; title and description folded into the page');
	pg_assert_same(array('page', 2, 'Home'), array($lines[1]['kind'], $lines[1]['id'], $lines[1]['label']), 'the next page');
	pg_assert_same(array('page_id' => 5), $lines[0]['scope'], 'a page opens its own texts');
	pg_assert_same('bi-file-earmark-text', $lines[0]['icon'], 'a page\'s icon');
	pg_assert_same(lang(array('string' => 'Shared component "{var:1}"', 'vars' => array('Footer'))), $lines[2]['label'], 'a shared component');
	pg_assert_same(null, $lines[2]['scope'], 'a shared component has no list of its own');
	pg_assert_same(lang(array('string' => 'Menu "{var:1}"', 'vars' => array('Main'))), $lines[3]['label'], 'a menu');
	pg_assert_same(array('group' => 'catalog'), $lines[4]['scope'], 'a product opens the catalog');
	pg_assert_same(array('group' => 'forms'), $lines[5]['scope'], 'a form\'s records open the forms');
	pg_assert_same(array('group' => 'pictures'), $lines[6]['scope'], 'a picture opens the Images');
	pg_assert_same(array('group' => 'ui'), $lines[7]['scope'], 'the cookie window');
	pg_assert_same(array(), pg_tr_screen_use_lines(null, array()), 'nothing given');
}

// A machine write leaves a reviewed translation alone unless forced; a
// reviewed write and a text with no translation are always written.
function test_translations_screen_reviewed_kept_status()
{
	pg_assert_true(pg_tr_reviewed_kept_status('reviewed', 'machine', false), 'a machine answer keeps off a reviewed one');
	pg_assert_same(false, pg_tr_reviewed_kept_status('reviewed', 'machine', true), 'forced');
	pg_assert_same(false, pg_tr_reviewed_kept_status('reviewed', 'reviewed', false), 'a reviewed write');
	pg_assert_same(false, pg_tr_reviewed_kept_status('machine', 'machine', false), 'a machine one is replaced');
	pg_assert_same(false, pg_tr_reviewed_kept_status(null, 'machine', false), 'no translation yet');
}

// "Translate again": the ticked texts split into those sent and the reviewed
// ones left as they are without the dialog's tick.
function test_translations_screen_again_split()
{
	$statuses = array(4 => 'machine', 7 => 'reviewed', 9 => null, 12 => 'reviewed');

	pg_assert_same(array('send' => array(4, 9), 'kept' => array(7, 12)), pg_tr_screen_again_split(array(4, 7, 9, 12), $statuses, false), 'reviewed ones kept');
	pg_assert_same(array('send' => array(4, 7, 9, 12), 'kept' => array()), pg_tr_screen_again_split(array(4, 7, 9, 12), $statuses, true), 'replace the reviewed ones as well');
	pg_assert_same(array('send' => array(4), 'kept' => array()), pg_tr_screen_again_split(array(4, 30), $statuses, false), 'an id with no text is dropped');
	pg_assert_same(array('send' => array(), 'kept' => array()), pg_tr_screen_again_split(array(), $statuses, false), 'nothing ticked');
}

// The note on contents left out of the translation: above the whole site's
// texts and the group "Forms", under an empty search alone, nowhere else.
function test_translations_screen_left_out_place()
{
	pg_assert_same('top', pg_tr_screen_left_out_place(0, '', '', true), 'the whole site');
	pg_assert_same('top', pg_tr_screen_left_out_place(0, '', '', false), 'the whole site, a filter with no text');
	pg_assert_same('top', pg_tr_screen_left_out_place(0, 'forms', '', true), 'the group Forms');
	pg_assert_same('top', pg_tr_screen_left_out_place(0, '', 'harbour', true), 'a search that found texts');
	pg_assert_same('empty', pg_tr_screen_left_out_place(0, '', 'harbour', false), 'a search that found none has it once');
	pg_assert_same('empty', pg_tr_screen_left_out_place(0, 'forms', 'harbour', false), 'in Forms too');
	pg_assert_same('empty', pg_tr_screen_left_out_place(12, '', 'harbour', false), 'and on a page');
	pg_assert_same('', pg_tr_screen_left_out_place(12, '', '', true), 'a page\'s own texts');
	pg_assert_same('', pg_tr_screen_left_out_place(0, 'catalog', '', true), 'another group');
	pg_assert_same('', pg_tr_screen_left_out_place(0, 'catalog', 'harbour', false), 'a search in another group');
}

// Three names at most, a link only for who may change the design.
function test_translations_screen_left_out_note()
{
	$form = function ($name, $id) {
		return array('name' => $name, 'page' => array('page_id' => $id, 'page_style' => 3));
	};
	$one = array(5 => $form('News <b>', 21));
	$four = array(5 => $form('Authors', 21), 6 => $form('Events', 22), 7 => $form('News', 23), 8 => $form('Recipes', 24));

	pg_assert_same('', pg_tr_screen_left_out_html(array(), true), 'nothing left out, no note');

	$html = pg_tr_screen_left_out_html($one, false);
	pg_assert_contains('News &lt;b&gt;', $html, 'the name is escaped');
	pg_assert_same(false, strpos($html, '<a '), 'plain text for who may not change the design');
	pg_assert_contains(h(lang('Its contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.')), $html);

	$html = pg_tr_screen_left_out_html($four, true);
	pg_assert_same(3, substr_count($html, '<a href="'), 'three names');
	pg_assert_contains('edit_system_style.php?id=3&amp;page=21"', $html, 'the page that draws the records');
	pg_assert_same(false, strpos($html, 'Recipes'));
	pg_assert_contains(h(lang(array('string' => 'and {var:1} more', 'vars' => '1'))), $html);
	pg_assert_contains(h(lang('Their contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.')), $html, 'several names');

	pg_assert_same(false, strpos(pg_tr_screen_left_out_html(array_slice($four, 0, 3, true), true), h(lang(array('string' => 'and {var:1} more', 'vars' => '0')))), 'three names have no rest');
}

// The forms a widget draws on a public page and none includes; the page is the
// visitor's one, a record's page before a list's. An inbox is not named.
function test_translations_screen_records_left_out_finder()
{
	if (!function_exists('PgTrLeftOutTest\\pg_tr_record_forms_left_out')) {
		$source = '';

		foreach (array('pg_tr_record_widget_types', 'pg_tr_widget_record_form', 'pg_tr_record_forms', 'pg_tr_record_form_page', 'pg_tr_record_forms_left_out') as $name) {
			$source .= pg_test_function_source($name) . "\n";
		}

		eval('namespace PgTrLeftOutTest; class S { public static $components = array(), $rows = array(), $sql = array(); } ' . $source . <<<'PHP'

			function db_items($sql) {
				S::$sql[] = $sql;
				return (strpos($sql, 'FROM shared_components') !== false) ? S::$components : S::$rows;
			}
			function pg_designer_not_binned_sql() { return ' AND NOT_BINNED'; }
			function get_access_control_type($folder) { return ((int) $folder === 1) ? 'public' : 'private'; }
			function pg_sw_first_viewable_page($pages, $test) {
				foreach ($pages as $page) { if ($test($page['page_folder'])) { return $page; } }
				return null;
			}
			function pg_sw_widget_pages($type, $test) {
				$pages = array();
				foreach (S::$components as $row) {
					$config = json_decode($row['system_region_config'], true);
					if (($config['regionType'] === $type) && $test($config)) { $pages = array_merge($pages, $row['pages']); }
				}
				return $pages;
			}
PHP
		);
	}

	$widget = function ($type, $form, $included, $pages) {
		return array('pages' => $pages, 'system_region_config' => json_encode(array('regionType' => $type, 'custom_form_page_id' => $form, 'translate_records' => $included)));
	};
	$page = function ($id, $folder) {
		return array('page_id' => $id, 'page_folder' => $folder, 'page_style' => 9);
	};

	\PgTrLeftOutTest\S::$components = array(
		$widget('form_list_view', 5, false, array($page(50, 1))),
		$widget('form_item_view', 5, false, array($page(51, 2), $page(52, 1))),
		$widget('form_list_view', 6, false, array($page(60, 1))),
		$widget('form_item_view', 6, true, array($page(61, 1))),
		$widget('blog_list', 7, false, array($page(70, 1))),
		$widget('form_list_view', 9, false, array($page(90, 2))),
		$widget('form_item_view', 9, false, array($page(91, 2))),
		$widget('form_list_view', 8, false, array())
	);
	\PgTrLeftOutTest\S::$rows = array(
		array('page_id' => 7, 'page_name' => 'stories', 'form_name' => ''),
		array('page_id' => 5, 'page_name' => 'article-form', 'form_name' => 'News'),
		array('page_id' => 8, 'page_name' => 'unseen', 'form_name' => 'Archive'),
		array('page_id' => 9, 'page_name' => 'contact', 'form_name' => 'Contact')
	);

	$forms = \PgTrLeftOutTest\pg_tr_record_forms_left_out();
	$sql = end(\PgTrLeftOutTest\S::$sql);

	pg_assert_same(array(5, 7), array_keys($forms), 'by name, without the form no page draws and the contact form of the inbox');
	pg_assert_same('News', $forms[5]['name']);
	pg_assert_same(52, $forms[5]['page']['page_id'], 'a visitor\'s record page');
	pg_assert_same('stories', $forms[7]['name'], 'a form with no name goes by its page\'s');
	pg_assert_same(70, $forms[7]['page']['page_id'], 'an earlier type name of the list');
	pg_assert_contains('IN (5,7,9,8)', $sql, 'one widget that includes the records takes the form out');
	pg_assert_contains('NOT_BINNED', $sql);
	pg_assert_contains("forms.complete = '1'", $sql);
	pg_assert_same(61, \PgTrLeftOutTest\pg_tr_record_form_page(6)['page_id'], 'the record\'s page before the list\'s');
	pg_assert_same(null, \PgTrLeftOutTest\pg_tr_record_form_page(0));
	pg_assert_same(91, \PgTrLeftOutTest\pg_tr_record_form_page(9)['page_id'], 'one known form is found behind a sign-in too');
	pg_assert_same(null, \PgTrLeftOutTest\pg_tr_record_form_page(9, true));

	\PgTrLeftOutTest\S::$components[] = $widget('form_list_view', 9, false, array($page(92, 1)));
	$forms = \PgTrLeftOutTest\pg_tr_record_forms_left_out();
	pg_assert_same(array(9, 5, 7), array_keys($forms), 'the same form with a public list is named');
	pg_assert_same(92, $forms[9]['page']['page_id'], 'and leads to that list');
}
